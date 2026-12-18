<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();
$doctorId = isset($_GET['doctor_id']) && ctype_digit((string)$_GET['doctor_id']) ? (int)$_GET['doctor_id'] : null;

if ($doctorId === null) {
    header('Location: index.php');
    exit;
}

$docStmt = $pdo->prepare(
    'SELECT d.*, s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON d.specialization_id = s.id
     WHERE d.id = :id'
);
$docStmt->execute([':id' => $doctorId]);
$doctor = $docStmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

$schedStmt = $pdo->prepare(
    'SELECT id, day_of_week, start_time, end_time
     FROM doctor_schedules
     WHERE doctor_id = :doctor_id
     ORDER BY day_of_week ASC, start_time ASC'
);
$schedStmt->execute([':doctor_id' => $doctorId]);
$schedules = $schedStmt->fetchAll();

$weekdays = getWeekdays();
$fullName = trim($doctor['last_name'] . ' ' . $doctor['first_name'] . ' ' . ($doctor['middle_name'] ?? ''));

$statusMessage = match ($_GET['msg'] ?? '') {
    'saved' => 'Интервал рабочего графика сохранён.',
    'deleted' => 'Интервал рабочего графика удалён.',
    default => null,
};
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>График работы врача</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>График работы: <?= e($fullName) ?> (<?= e($doctor['specialization_name']) ?>)</h1>
            <nav>
                <a class="btn" href="index.php">К списку врачей</a>
            </nav>
        </header>

        <?php if ($statusMessage !== null): ?>
            <div class="alert alert-success"><?= e($statusMessage) ?></div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>День недели</th>
                    <th>Начало работы</th>
                    <th>Окончание работы</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($schedules) === 0): ?>
                    <tr>
                        <td colspan="4" class="muted">График работы пока не задан.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($schedules as $row): ?>
                        <tr>
                            <td><?= e($weekdays[(int)$row['day_of_week']] ?? (string)$row['day_of_week']) ?></td>
                            <td><?= e($row['start_time']) ?></td>
                            <td><?= e($row['end_time']) ?></td>
                            <td class="actions">
                                <a class="btn btn-sm" href="schedule_form.php?id=<?= (int)$row['id'] ?>&doctor_id=<?= (int)$doctorId ?>">Редактировать</a>
                                <a class="btn btn-sm btn-danger" href="schedule_delete.php?id=<?= (int)$row['id'] ?>&doctor_id=<?= (int)$doctorId ?>">Удалить</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="footer-actions">
            <a class="btn btn-primary" href="schedule_form.php?doctor_id=<?= (int)$doctorId ?>">Добавить интервал работы</a>
            <a class="btn" href="index.php">Назад к врачам</a>
        </div>
    </div>
</body>
</html>
