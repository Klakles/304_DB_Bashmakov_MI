<?php
declare(strict_types=1);

/*
 * ЛР 7. Консольный PHP-сценарий.
 * Список студентов действующих групп из БД успеваемости (ЛР 6).
 * Подключение через PDO, подготовленные запросы.
 */

// Консоль Windows в UTF-8, чтобы псевдографика и русский текст не ломались
if (function_exists('sapi_windows_cp_set')) {
    sapi_windows_cp_set(65001);
}

// Полифил: длина UTF-8 строки без расширения mbstring
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        return (int) preg_match_all('/./us', $string);
    }
}

// --- Подключение к БД (при первом запуске создаётся из скрипта ЛР 6) ---
$dbFile = __DIR__ . DIRECTORY_SEPARATOR . 'faculty.db';
if (!file_exists($dbFile)) {
    $initSql = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Task06' . DIRECTORY_SEPARATOR . 'db_init.sql';
    if (!file_exists($initSql)) {
        fwrite(STDERR, "Не найден Task06/db_init.sql для создания базы!\n");
        exit(1);
    }
    $tmp = new PDO('sqlite:' . $dbFile);
    $tmp->exec(file_get_contents($initSql));
    unset($tmp);
}

$pdo = new PDO('sqlite:' . $dbFile, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Текущий учебный год (начинается в сентябре)
$year = (int) date('Y');
if ((int) date('n') < 9) {
    $year--;
}

// CTE: номер группы и курс вычисляются из года поступления
$cte = 'WITH calc AS (
            SELECT g.id AS gid,
                   (:ay - g.admission_year + 1) AS course,
                   g.group_suffix AS suf,
                   d.name AS direction,
                   d.level
            FROM study_groups g
            JOIN directions d ON d.id = g.direction_id
         ),
         active AS (
            SELECT gid,
                   course * 100 + suf AS gnum,
                   course,
                   CASE level WHEN \'бакалавриат\' THEN 4 ELSE 2 END AS dur,
                   direction
            FROM calc
         )';

// --- Номера действующих групп берём ИЗ БАЗЫ, а не из кода ---
$stmt = $pdo->prepare($cte . '
    SELECT DISTINCT gnum FROM active
    WHERE course BETWEEN 1 AND dur
    ORDER BY gnum');
$stmt->execute([':ay' => $year]);
$groupNumbers = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

if ($groupNumbers === []) {
    echo "В базе нет действующих групп.\n";
    exit(0);
}

// --- Ввод номера группы с валидацией ---
echo 'Доступные номера действующих групп: ' . implode(', ', $groupNumbers) . PHP_EOL;
$filter = null;
while (true) {
    echo 'Введите номер группы (Enter — все группы): ';
    $line = fgets(STDIN);
    $line = $line === false ? '' : trim($line);
    if ($line === '') {
        break;
    }
    if (ctype_digit($line) && in_array((int) $line, $groupNumbers, true)) {
        $filter = (int) $line;
        break;
    }
    echo 'Ошибка: группы "' . $line . '" нет среди действующих (' . implode(', ', $groupNumbers) . '). Повторите ввод.' . PHP_EOL;
}

// --- Выборка студентов (подготовленный запрос) ---
$sql = $cte . '
    SELECT a.gnum AS group_number,
           a.direction AS direction,
           s.last_name || \' \' || s.first_name || COALESCE(\' \' || s.middle_name, \'\') AS fio,
           s.gender AS gender,
           s.birth_date AS birth_date,
           s.id AS student_card
    FROM students s
    JOIN active a ON a.gid = s.group_id
    WHERE a.course BETWEEN 1 AND a.dur';
$params = [':ay' => $year];
if ($filter !== null) {
    $sql .= ' AND a.gnum = :gnum';
}
$sql .= ' ORDER BY a.gnum, s.last_name';

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':ay', $year, PDO::PARAM_INT);
if ($filter !== null) {
    $stmt->bindValue(':gnum', $filter, PDO::PARAM_INT);
}
$stmt->execute();
$rows = $stmt->fetchAll();

// --- Таблица с псевдографикой ---
$headers = ['№ группы', 'Направление подготовки', 'ФИО', 'Пол', 'Дата рожд.', 'Студ. билет'];
$table = [];

foreach ($rows as $r) {
    $table[] = [
        (string) $r['group_number'],
        (string) $r['direction'],
        (string) $r['fio'],
        $r['gender'] === 'м' ? 'муж' : 'жен',
        (string) $r['birth_date'],
        (string) $r['student_card'],
    ];
}

function mb_pad(string $s, int $width): string
{
    return $s . str_repeat(' ', max(0, $width - mb_strlen($s)));
}

function border(string $left, string $mid, string $right, array $widths): string
{
    $parts = [];
    foreach ($widths as $w) {
        $parts[] = str_repeat('─', $w + 2);
    }
    return $left . implode($mid, $parts) . $right;
}

$widths = [];
foreach ($headers as $i => $h) {
    $widths[$i] = mb_strlen($h);
}
foreach ($table as $row) {
    foreach ($row as $i => $cell) {
        $widths[$i] = max($widths[$i], mb_strlen($cell));
    }
}

echo border('┌', '┬', '┐', $widths) . PHP_EOL;
$cells = [];
foreach ($headers as $i => $h) {
    $cells[] = ' ' . mb_pad($h, $widths[$i]) . ' ';
}
echo '│' . implode('│', $cells) . '│' . PHP_EOL;
echo border('├', '┼', '┤', $widths) . PHP_EOL;
foreach ($table as $row) {
    $cells = [];
    foreach ($row as $i => $cell) {
        $cells[] = ' ' . mb_pad($cell, $widths[$i]) . ' ';
    }
    echo '│' . implode('│', $cells) . '│' . PHP_EOL;
}
echo border('└', '┴', '┘', $widths) . PHP_EOL;
echo 'Всего студентов: ' . count($table) . PHP_EOL;	