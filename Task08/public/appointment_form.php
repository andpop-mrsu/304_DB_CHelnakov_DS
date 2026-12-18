<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();

$servicesStmt = $pdo->prepare(
    'SELECT s.id, s.name, s.duration_minutes, s.price, c.name AS category_name
     FROM services s
     INNER JOIN service_categories c ON s.category_id = c.id
     WHERE s.is_active = 1
     ORDER BY c.name ASC, s.name ASC'
);
$servicesStmt->execute();
$services = $servicesStmt->fetchAll();

$patientsStmt = $pdo->prepare(
    "SELECT id, last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS full_name, phone
     FROM patients
     ORDER BY last_name ASC, first_name ASC"
);
$patientsStmt->execute();
$patients = $patientsStmt->fetchAll();

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;

$selectedServiceId = isset($source['service_id']) && ctype_digit((string)$source['service_id'])
    ? (int)$source['service_id']
    : (isset($services[0]['id']) ? (int)$services[0]['id'] : 0);

$selectedService = null;
foreach ($services as $sv) {
    if ((int)$sv['id'] === $selectedServiceId) {
        $selectedService = $sv;
        break;
    }
}
if ($selectedService === null && count($services) > 0) {
    $selectedService = $services[0];
    $selectedServiceId = (int)$selectedService['id'];
}

$doctorsStmt = $pdo->prepare(
    'SELECT d.id, d.last_name, d.first_name, d.middle_name, sp.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations sp ON d.specialization_id = sp.id
     INNER JOIN specialization_services ss ON sp.id = ss.specialization_id
     WHERE ss.service_id = :service_id AND d.is_active = 1
     ORDER BY d.last_name ASC, d.first_name ASC'
);
$doctorsStmt->execute([':service_id' => $selectedServiceId]);
$availableDoctors = $doctorsStmt->fetchAll();

$availableDoctorIds = array_map('intval', array_column($availableDoctors, 'id'));
$selectedDoctorId = isset($source['doctor_id']) && ctype_digit((string)$source['doctor_id'])
    ? (int)$source['doctor_id']
    : ($availableDoctorIds[0] ?? 0);

if (!in_array($selectedDoctorId, $availableDoctorIds, true)) {
    $selectedDoctorId = $availableDoctorIds[0] ?? 0;
}

$selectedDate = trim((string)($source['date'] ?? date('Y-m-d', strtotime('+1 day'))));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d', strtotime('+1 day'));
}

$availableSlots = [];
if ($selectedDoctorId > 0 && $selectedService !== null) {
    $availableSlots = getAvailableSlots($pdo, $selectedDoctorId, $selectedDate, (int)$selectedService['duration_minutes']);
}

$selectedTime = trim((string)($source['start_time'] ?? ''));
$patientMode = (string)($source['patient_mode'] ?? 'existing');
$selectedPatientId = isset($source['patient_id']) && ctype_digit((string)$source['patient_id'])
    ? (int)$source['patient_id']
    : (isset($patients[0]['id']) ? (int)$patients[0]['id'] : 0);

$newLastName = trim((string)($source['new_last_name'] ?? ''));
$newFirstName = trim((string)($source['new_first_name'] ?? ''));
$newPhone = trim((string)($source['new_phone'] ?? ''));
$notes = trim((string)($source['notes'] ?? ''));

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($selectedService === null) {
        $errors[] = 'Выберите услугу.';
    }
    if ($selectedDoctorId === 0 || !in_array($selectedDoctorId, $availableDoctorIds, true)) {
        $errors[] = 'Выбранный врач не оказывает данную услугу или неактивен.';
    }

    $matchedSlot = null;
    foreach ($availableSlots as $slot) {
        if ($slot['start'] === $selectedTime) {
            $matchedSlot = $slot;
            break;
        }
    }
    if ($matchedSlot === null) {
        $errors[] = 'Выбранное время недоступно для записи к этому врачу.';
    }

    if ($patientMode === 'new') {
        if ($newLastName === '' || $newFirstName === '' || $newPhone === '') {
            $errors[] = 'Заполните фамилию, имя и телефон нового пациента.';
        }
    } else {
        $validPatientIds = array_map('intval', array_column($patients, 'id'));
        if (!in_array($selectedPatientId, $validPatientIds, true)) {
            $errors[] = 'Выберите пациента из списка.';
        }
    }

    if (count($errors) === 0 && $matchedSlot !== null) {
        $pdo->beginTransaction();
        try {
            $patientId = $selectedPatientId;
            if ($patientMode === 'new') {
                $existingByPhone = $pdo->prepare('SELECT id FROM patients WHERE phone = :phone');
                $existingByPhone->execute([':phone' => $newPhone]);
                $foundId = $existingByPhone->fetchColumn();
                if ($foundId !== false) {
                    $patientId = (int)$foundId;
                } else {
                    $insPat = $pdo->prepare(
                        'INSERT INTO patients (first_name, last_name, phone) VALUES (:first_name, :last_name, :phone)'
                    );
                    $insPat->execute([
                        ':first_name' => $newFirstName,
                        ':last_name' => $newLastName,
                        ':phone' => $newPhone,
                    ]);
                    $patientId = (int)$pdo->lastInsertId();
                }
            }

            $startDateTime = $selectedDate . ' ' . $matchedSlot['start'];
            $endDateTime = $selectedDate . ' ' . $matchedSlot['end'];

            $insApp = $pdo->prepare(
                "INSERT INTO appointments (patient_id, doctor_id, service_id, start_time, end_time, status, notes)
                 VALUES (:patient_id, :doctor_id, :service_id, :start_time, :end_time, 'scheduled', :notes)"
            );
            $insApp->execute([
                ':patient_id' => $patientId,
                ':doctor_id' => $selectedDoctorId,
                ':service_id' => $selectedServiceId,
                ':start_time' => $startDateTime,
                ':end_time' => $endDateTime,
                ':notes' => $notes === '' ? null : $notes,
            ]);

            $pdo->commit();
            header('Location: appointments.php?msg=created');
            exit;
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Не удалось создать запись: возможно, выбранное время уже занято.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Предварительная запись к врачу</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Предварительная запись к врачу</h1>
            <nav>
                <a class="btn" href="index.php">К списку врачей</a>
                <a class="btn" href="appointments.php">Журнал записей</a>
            </nav>
        </header>

        <div class="card">
            <?php if (count($errors) > 0): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form id="filter-form" method="get" action="">
                <div class="form-group">
                    <label for="service_id">1. Услуга</label>
                    <select id="service_id" name="service_id" onchange="this.form.submit()">
                        <?php foreach ($services as $sv): ?>
                            <option value="<?= (int)$sv['id'] ?>" <?= $selectedServiceId === (int)$sv['id'] ? 'selected' : '' ?>>
                                <?= e($sv['name']) ?> (<?= (int)$sv['duration_minutes'] ?> мин, <?= e(number_format((float)$sv['price'], 0, '.', ' ')) ?> ₽)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="doctor_id">2. Врач (доступны только специалисты, оказывающие услугу)</label>
                    <select id="doctor_id" name="doctor_id" onchange="this.form.submit()">
                        <?php if (count($availableDoctors) === 0): ?>
                            <option value="">Нет доступных врачей для выбранной услуги</option>
                        <?php else: ?>
                            <?php foreach ($availableDoctors as $doc): ?>
                                <?php $docName = trim($doc['last_name'] . ' ' . $doc['first_name'] . ' ' . ($doc['middle_name'] ?? '')); ?>
                                <option value="<?= (int)$doc['id'] ?>" <?= $selectedDoctorId === (int)$doc['id'] ? 'selected' : '' ?>>
                                    <?= e($docName) ?> — <?= e($doc['specialization_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="date">3. Дата приёма</label>
                    <input type="date" id="date" name="date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()">
                </div>

                <noscript>
                    <div class="form-actions">
                        <button type="submit" class="btn">Показать доступное время</button>
                    </div>
                </noscript>
            </form>

            <form method="post" action="">
                <input type="hidden" name="service_id" value="<?= (int)$selectedServiceId ?>">
                <input type="hidden" name="doctor_id" value="<?= (int)$selectedDoctorId ?>">
                <input type="hidden" name="date" value="<?= e($selectedDate) ?>">

                <div class="form-group">
                    <label for="start_time">4. Доступное время приёма</label>
                    <?php if (count($availableSlots) === 0): ?>
                        <div class="alert alert-error">На выбранную дату у врача нет свободных окон (выходной или всё занято).</div>
                    <?php else: ?>
                        <select id="start_time" name="start_time" required>
                            <?php foreach ($availableSlots as $slot): ?>
                                <option value="<?= e($slot['start']) ?>" <?= $selectedTime === $slot['start'] ? 'selected' : '' ?>>
                                    <?= e($slot['start']) ?> — <?= e($slot['end']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>5. Пациент</label>
                    <select id="patient_mode" name="patient_mode" onchange="togglePatientFields()">
                        <option value="existing" <?= $patientMode === 'existing' ? 'selected' : '' ?>>Выбрать из базы</option>
                        <option value="new" <?= $patientMode === 'new' ? 'selected' : '' ?>>Новый пациент</option>
                    </select>
                </div>

                <div id="existing-patient-block" class="form-group" style="<?= $patientMode === 'new' ? 'display:none;' : '' ?>">
                    <label for="patient_id">Существующий пациент</label>
                    <select id="patient_id" name="patient_id">
                        <?php foreach ($patients as $pat): ?>
                            <option value="<?= (int)$pat['id'] ?>" <?= $selectedPatientId === (int)$pat['id'] ? 'selected' : '' ?>>
                                <?= e($pat['full_name']) ?> (<?= e($pat['phone']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="new-patient-block" style="<?= $patientMode === 'new' ? '' : 'display:none;' ?>">
                    <div class="form-group">
                        <label for="new_last_name">Фамилия пациента</label>
                        <input type="text" id="new_last_name" name="new_last_name" value="<?= e($newLastName) ?>">
                    </div>
                    <div class="form-group">
                        <label for="new_first_name">Имя пациента</label>
                        <input type="text" id="new_first_name" name="new_first_name" value="<?= e($newFirstName) ?>">
                    </div>
                    <div class="form-group">
                        <label for="new_phone">Телефон пациента</label>
                        <input type="text" id="new_phone" name="new_phone" value="<?= e($newPhone) ?>" placeholder="+79110001122">
                    </div>
                </div>

                <div class="form-group">
                    <label for="notes">Примечание</label>
                    <textarea id="notes" name="notes" rows="2"><?= e($notes) ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" <?= count($availableSlots) === 0 ? 'disabled' : '' ?>>Записаться</button>
                    <a class="btn" href="index.php">Отмена</a>
                </div>
            </form>
        </div>
    </div>
    <script>
        function togglePatientFields() {
            var mode = document.getElementById('patient_mode').value;
            document.getElementById('existing-patient-block').style.display = mode === 'existing' ? '' : 'none';
            document.getElementById('new-patient-block').style.display = mode === 'new' ? '' : 'none';
        }
    </script>
</body>
</html>
