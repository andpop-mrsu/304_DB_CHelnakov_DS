<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();
$weekdays = getWeekdays();

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
$doctorId = isset($_GET['doctor_id']) && ctype_digit((string)$_GET['doctor_id']) ? (int)$_GET['doctor_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
        $id = (int)$_POST['id'];
    }
    if (isset($_POST['doctor_id']) && ctype_digit((string)$_POST['doctor_id'])) {
        $doctorId = (int)$_POST['doctor_id'];
    }
}

if ($id === null) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT s.*, d.last_name, d.first_name, d.middle_name
     FROM doctor_schedules s
     INNER JOIN doctors d ON s.doctor_id = d.id
     WHERE s.id = :id'
);
$stmt->execute([':id' => $id]);
$item = $stmt->fetch();

if (!$item) {
    http_response_code(404);
    exit('Запись графика не найдена.');
}

$doctorId = (int)$item['doctor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $del = $pdo->prepare('DELETE FROM doctor_schedules WHERE id = :id');
    $del->execute([':id' => $id]);
    header('Location: schedule.php?doctor_id=' . $doctorId . '&msg=deleted');
    exit;
}

$fullName = trim($item['last_name'] . ' ' . $item['first_name'] . ' ' . ($item['middle_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Удаление интервала графика</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Удаление интервала работы</h1>
            <nav>
                <a class="btn" href="schedule.php?doctor_id=<?= (int)$doctorId ?>">К графику врача</a>
            </nav>
        </header>

        <div class="card">
            <p>Удалить интервал из графика врача <strong><?= e($fullName) ?></strong>?</p>
            <p>
                <?= e($weekdays[(int)$item['day_of_week']] ?? (string)$item['day_of_week']) ?>:
                <strong><?= e($item['start_time']) ?> — <?= e($item['end_time']) ?></strong>
            </p>
            <form method="post" action="">
                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                <input type="hidden" name="doctor_id" value="<?= (int)$doctorId ?>">
                <div class="form-actions">
                    <button type="submit" class="btn btn-danger">Удалить</button>
                    <a class="btn" href="schedule.php?doctor_id=<?= (int)$doctorId ?>">Отмена</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
