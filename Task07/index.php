<?php
declare(strict_types=1);

/*
 * ЛР 7. Веб-приложение: список студентов действующих групп.
 * Режим шаблонизатора: без echo, альтернативный синтаксис PHP.
 * PDO + подготовленные запросы.
 */

// --- Подключение к БД (создаётся из скрипта ЛР 6 при первом запуске) ---
$dbFile = __DIR__ . DIRECTORY_SEPARATOR . 'faculty.db';
if (!file_exists($dbFile)) {
    $initSql = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Task06' . DIRECTORY_SEPARATOR . 'db_init.sql';
    if (!file_exists($initSql)) {
        http_response_code(500);
        exit('Не найден Task06/db_init.sql для создания базы!');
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

// --- Номера действующих групп ИЗ БАЗЫ (для раскрывающегося списка) ---
$stmt = $pdo->prepare($cte . '
    SELECT DISTINCT gnum FROM active
    WHERE course BETWEEN 1 AND dur
    ORDER BY gnum');
$stmt->bindValue(':ay', $year, PDO::PARAM_INT);
$stmt->execute();
$groupNumbers = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

// --- Валидация номера, пришедшего из формы ---
$filter = null;
$invalid = false;
if (isset($_GET['group']) && $_GET['group'] !== '') {
    $raw = (string) $_GET['group'];
    if (ctype_digit($raw) && in_array((int) $raw, $groupNumbers, true)) {
        $filter = (int) $raw;
    } else {
        $invalid = true;
    }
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
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Студенты действующих групп</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; }
        table { border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #444; padding: 6px 10px; }
        th { background: #e8e8e8; }
        .error { color: #b00020; font-weight: bold; }
    </style>
</head>
<body>
<h1>Студенты действующих групп</h1>

<form method="get" action="index.php">
    <label for="group">Номер группы:</label>
    <select name="group" id="group">
        <option value="">— все группы —</option>
        <?php foreach ($groupNumbers as $g): ?>
        <option value="<?= $g ?>"<?php if ($filter === $g): ?> selected<?php endif; ?>><?= $g ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">Показать</button>
</form>

<?php if ($invalid): ?>
    <p class="error">Ошибка: номера группы «<?= htmlspecialchars((string) $_GET['group']) ?>» нет среди действующих.</p>
<?php endif; ?>

<table>
    <thead>
    <tr>
        <th>№ группы</th>
        <th>Направление подготовки</th>
        <th>ФИО</th>
        <th>Пол</th>
        <th>Дата рождения</th>
        <th>Студ. билет</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= (int) $r['group_number'] ?></td>
            <td><?= htmlspecialchars((string) $r['direction'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string) $r['fio'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= $r['gender'] === 'м' ? 'муж' : 'жен' ?></td>
            <td><?= htmlspecialchars((string) $r['birth_date'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= (int) $r['student_card'] ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?>
        <tr><td colspan="6">Нет студентов по заданному фильтру.</td></tr>
    <?php endif; ?>
    </tbody>
</table>

<p>Всего студентов: <?= count($rows) ?></p>
</body>
</html>