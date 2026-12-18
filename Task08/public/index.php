<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();
$stmt = $pdo->prepare(
    "SELECT
        d.id,
        d.last_name,
        d.first_name,
        d.middle_name,
        d.phone,
        d.salary_percent,
        d.hire_date,
        d.dismissal_date,
        d.is_active,
        s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON d.specialization_id = s.id
     ORDER BY d.last_name ASC, d.first_name ASC"
);
$stmt->execute();
$doctors = $stmt->fetchAll();

$statusMessage = match ($_GET['msg'] ?? '') {
    'saved' => 'Данные врача сохранены.',
    'deleted' => 'Запись врача удалена.',
    'dismissed' => 'Врач переведён в статус уволенных (история работ сохранена).',
    default => null,
};
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Стоматологическая клиника — Врачи</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Врачи стоматологической клиники</h1>
            <nav>
                <a class="btn btn-primary" href="index.php">Врачи</a>
                <a class="btn" href="doctor_form.php">Добавить врача</a>
                <a class="btn" href="appointment_form.php">Предварительная запись</a>
                <a class="btn" href="appointments.php">Журнал записей</a>
            </nav>
        </header>

        <?php if ($statusMessage !== null): ?>
            <div class="alert alert-success"><?= e($statusMessage) ?></div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>ФИО врача</th>
                    <th>Специализация</th>
                    <th>Телефон</th>
                    <th>Процент</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($doctors) === 0): ?>
                    <tr>
                        <td colspan="6" class="muted">Список врачей пуст.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($doctors as $doctor): ?>
                        <?php $fullName = trim($doctor['last_name'] . ' ' . $doctor['first_name'] . ' ' . ($doctor['middle_name'] ?? '')); ?>
                        <tr>
                            <td><?= e($fullName) ?></td>
                            <td><?= e($doctor['specialization_name']) ?></td>
                            <td><?= e($doctor['phone']) ?></td>
                            <td><?= e(number_format((float)$doctor['salary_percent'], 1, '.', '')) ?>%</td>
                            <td>
                                <?php if ((int)$doctor['is_active'] === 1): ?>
                                    <span class="badge badge-active">Работает</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Уволен (<?= e($doctor['dismissal_date']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a class="btn btn-sm" href="doctor_form.php?id=<?= (int)$doctor['id'] ?>">Редактировать</a>
                                <a class="btn btn-sm btn-danger" href="doctor_delete.php?id=<?= (int)$doctor['id'] ?>">Удалить</a>
                                <a class="btn btn-sm" href="schedule.php?doctor_id=<?= (int)$doctor['id'] ?>">График</a>
                                <a class="btn btn-sm" href="services_rendered.php?doctor_id=<?= (int)$doctor['id'] ?>">Оказанные услуги</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="footer-actions">
            <a class="btn btn-primary" href="doctor_form.php">Добавить</a>
            <a class="btn" href="appointment_form.php">Предварительная запись к врачу</a>
        </div>
    </div>
</body>
</html>
