<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id']) && ctype_digit((string)$_POST['cancel_id'])) {
    $cancelStmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = :id");
    $cancelStmt->execute([':id' => (int)$_POST['cancel_id']]);
    header('Location: appointments.php?msg=cancelled');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT
        a.id,
        a.start_time,
        a.end_time,
        a.status,
        a.notes,
        sv.name AS service_name,
        d.last_name || ' ' || d.first_name || COALESCE(' ' || d.middle_name, '') AS doctor_name,
        p.last_name || ' ' || p.first_name || COALESCE(' ' || p.middle_name, '') AS patient_name
     FROM appointments a
     INNER JOIN services sv ON a.service_id = sv.id
     INNER JOIN doctors d ON a.doctor_id = d.id
     INNER JOIN patients p ON a.patient_id = p.id
     ORDER BY a.start_time DESC"
);
$stmt->execute();
$appointments = $stmt->fetchAll();

$statusLabels = [
    'scheduled' => 'Запланирован',
    'completed' => 'Выполнен',
    'cancelled' => 'Отменён',
    'no_show' => 'Неявка',
];

$statusMessage = match ($_GET['msg'] ?? '') {
    'created' => 'Предварительная запись успешно создана.',
    'cancelled' => 'Запись отменена.',
    default => null,
};
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Журнал предварительной записи</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Журнал предварительной записи</h1>
            <nav>
                <a class="btn" href="index.php">Врачи</a>
                <a class="btn btn-primary" href="appointment_form.php">Новая запись</a>
            </nav>
        </header>

        <?php if ($statusMessage !== null): ?>
            <div class="alert alert-success"><?= e($statusMessage) ?></div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Начало</th>
                    <th>Окончание</th>
                    <th>Услуга</th>
                    <th>Врач</th>
                    <th>Пациент</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($appointments) === 0): ?>
                    <tr>
                        <td colspan="7" class="muted">Записей пока нет.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($appointments as $app): ?>
                        <tr>
                            <td><?= e($app['start_time']) ?></td>
                            <td><?= e($app['end_time']) ?></td>
                            <td><?= e($app['service_name']) ?></td>
                            <td><?= e($app['doctor_name']) ?></td>
                            <td><?= e($app['patient_name']) ?></td>
                            <td><?= e($statusLabels[$app['status']] ?? $app['status']) ?></td>
                            <td class="actions">
                                <?php if ($app['status'] === 'scheduled'): ?>
                                    <form method="post" action="" style="display:inline;">
                                        <input type="hidden" name="cancel_id" value="<?= (int)$app['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Отменить</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
