<?php

declare(strict_types=1);

$dbPath = __DIR__ . DIRECTORY_SEPARATOR . 'dental_clinic.db';
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$doctorsStmt = $pdo->prepare(
    "SELECT id, last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS full_name
     FROM doctors
     ORDER BY last_name ASC, first_name ASC"
);
$doctorsStmt->execute();
$doctors = $doctorsStmt->fetchAll();

$validDoctorIds = array_column($doctors, 'id');
$rawDoctorId = isset($_GET['doctor_id']) ? trim((string)$_GET['doctor_id']) : '';
$selectedDoctorId = null;
$validationError = null;

if ($rawDoctorId !== '') {
    if (ctype_digit($rawDoctorId) && in_array((int)$rawDoctorId, $validDoctorIds, true)) {
        $selectedDoctorId = (int)$rawDoctorId;
    } else {
        $validationError = 'Указан некорректный номер врача.';
    }
}

$procedures = [];
if ($validationError === null) {
    $sql = "SELECT
                d.id AS doctor_id,
                d.last_name || ' ' || d.first_name || COALESCE(' ' || d.middle_name, '') AS doctor_name,
                pp.performed_at AS work_date,
                s.name AS service_name,
                printf('%.2f', pp.price_applied * pp.quantity) AS cost
            FROM performed_procedures pp
            INNER JOIN doctors d ON pp.doctor_id = d.id
            INNER JOIN services s ON pp.service_id = s.id";

    $params = [];
    if ($selectedDoctorId !== null) {
        $sql .= " WHERE d.id = :doctor_id";
        $params[':doctor_id'] = $selectedDoctorId;
    }
    $sql .= " ORDER BY d.last_name ASC, pp.performed_at ASC";

    $proceduresStmt = $pdo->prepare($sql);
    $proceduresStmt->execute($params);
    $procedures = $proceduresStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги клиники</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 32px auto;
            max-width: 1000px;
            padding: 0 16px;
            color: #1e293b;
            background: #f8fafc;
        }
        h1 {
            margin-bottom: 20px;
            font-size: 24px;
        }
        .filter-form {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-bottom: 20px;
            padding: 16px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }
        select, button {
            padding: 8px 12px;
            font-size: 14px;
            border: 1px solid #94a3b8;
            border-radius: 6px;
        }
        button {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
            cursor: pointer;
        }
        button:hover {
            background: #1d4ed8;
        }
        .error {
            padding: 12px 16px;
            margin-bottom: 16px;
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
            border-radius: 6px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            border: 1px solid #cbd5e1;
        }
        th, td {
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            text-align: left;
        }
        th {
            background: #e2e8f0;
            font-weight: 600;
        }
        td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .empty {
            padding: 20px;
            text-align: center;
            color: #64748b;
            background: #ffffff;
            border: 1px solid #cbd5e1;
        }
    </style>
</head>
<body>
    <h1>Услуги, оказанные врачами клиники</h1>

    <form class="filter-form" method="get" action="">
        <label for="doctor_id">Врач:</label>
        <select id="doctor_id" name="doctor_id">
            <option value="">Все врачи</option>
            <?php foreach ($doctors as $doctor): ?>
                <option value="<?= (int)$doctor['id'] ?>" <?= $selectedDoctorId === (int)$doctor['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)$doctor['id'] . ' — ' . $doctor['full_name'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Показать</button>
    </form>

    <?php if ($validationError !== null): ?>
        <div class="error"><?= htmlspecialchars($validationError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php elseif (count($procedures) === 0): ?>
        <div class="empty">Для выбранного врача оказанные услуги не найдены.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Номер врача</th>
                    <th>ФИО врача</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th>Стоимость</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($procedures as $item): ?>
                    <tr>
                        <td class="num"><?= (int)$item['doctor_id'] ?></td>
                        <td><?= htmlspecialchars($item['doctor_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($item['work_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($item['service_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="num"><?= htmlspecialchars($item['cost'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
