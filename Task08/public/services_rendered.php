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

$stmt = $pdo->prepare(
    "SELECT
        pp.performed_at,
        sv.name AS service_name,
        p.last_name || ' ' || p.first_name || COALESCE(' ' || p.middle_name, '') AS patient_name,
        pp.quantity,
        pp.price_applied,
        pp.doctor_percent,
        (pp.price_applied * pp.quantity) AS total_cost,
        (pp.price_applied * pp.quantity * pp.doctor_percent / 100.0) AS doctor_income
     FROM performed_procedures pp
     INNER JOIN services sv ON pp.service_id = sv.id
     INNER JOIN patients p ON pp.patient_id = p.id
     WHERE pp.doctor_id = :doctor_id
     ORDER BY pp.performed_at DESC"
);
$stmt->execute([':doctor_id' => $doctorId]);
$procedures = $stmt->fetchAll();

$totalRevenue = 0.0;
$totalSalary = 0.0;
foreach ($procedures as $row) {
    $totalRevenue += (float)$row['total_cost'];
    $totalSalary += (float)$row['doctor_income'];
}

$fullName = trim($doctor['last_name'] . ' ' . $doctor['first_name'] . ' ' . ($doctor['middle_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги врача</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Оказанные услуги: <?= e($fullName) ?> (<?= e($doctor['specialization_name']) ?>)</h1>
            <nav>
                <a class="btn" href="index.php">К списку врачей</a>
            </nav>
        </header>

        <table>
            <thead>
                <tr>
                    <th>Дата выполнения</th>
                    <th>Услуга</th>
                    <th>Пациент</th>
                    <th>Кол-во</th>
                    <th>Стоимость</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($procedures) === 0): ?>
                    <tr>
                        <td colspan="5" class="muted">Оказанные услуги отсутствуют.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($procedures as $row): ?>
                        <tr>
                            <td><?= e($row['performed_at']) ?></td>
                            <td><?= e($row['service_name']) ?></td>
                            <td><?= e($row['patient_name']) ?></td>
                            <td><?= (int)$row['quantity'] ?></td>
                            <td><?= e(number_format((float)$row['total_cost'], 2, '.', ' ')) ?> ₽</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (count($procedures) > 0): ?>
            <p>
                <strong>Общая стоимость оказанных услуг:</strong> <?= e(number_format($totalRevenue, 2, '.', ' ')) ?> ₽
                &nbsp;|&nbsp;
                <strong>Начисление врачу:</strong> <?= e(number_format($totalSalary, 2, '.', ' ')) ?> ₽
            </p>
        <?php endif; ?>

        <div class="footer-actions">
            <a class="btn" href="index.php">Назад к врачам</a>
        </div>
    </div>
</body>
</html>
