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

$item = [
    'doctor_id' => $doctorId ?? 0,
    'day_of_week' => 1,
    'start_time' => '09:00',
    'end_time' => '17:00',
];

if ($id !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare('SELECT * FROM doctor_schedules WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if (!$found) {
        http_response_code(404);
        exit('Запись графика не найдена.');
    }
    $item = $found;
    $doctorId = (int)$item['doctor_id'];
}

if ($doctorId === null) {
    header('Location: index.php');
    exit;
}

$docStmt = $pdo->prepare('SELECT id, last_name, first_name, middle_name FROM doctors WHERE id = :id');
$docStmt->execute([':id' => $doctorId]);
$doctor = $docStmt->fetch();
if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item['day_of_week'] = (int)($_POST['day_of_week'] ?? 0);
    $item['start_time'] = trim((string)($_POST['start_time'] ?? ''));
    $item['end_time'] = trim((string)($_POST['end_time'] ?? ''));

    if (!array_key_exists($item['day_of_week'], $weekdays)) {
        $errors[] = 'Выберите корректный день недели.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $item['start_time']) || !preg_match('/^\d{2}:\d{2}$/', $item['end_time'])) {
        $errors[] = 'Укажите время в формате ЧЧ:ММ.';
    } elseif ($item['end_time'] <= $item['start_time']) {
        $errors[] = 'Время окончания работы должно быть позже времени начала.';
    }

    if (count($errors) === 0) {
        $overlapSql = 'SELECT COUNT(*) FROM doctor_schedules
                       WHERE doctor_id = :doctor_id
                         AND day_of_week = :day_of_week
                         AND start_time < :end_time
                         AND end_time > :start_time';
        if ($id !== null) {
            $overlapSql .= ' AND id != :id';
        }
        $overlapStmt = $pdo->prepare($overlapSql);
        $overlapStmt->bindValue(':doctor_id', $doctorId, PDO::PARAM_INT);
        $overlapStmt->bindValue(':day_of_week', $item['day_of_week'], PDO::PARAM_INT);
        $overlapStmt->bindValue(':start_time', $item['start_time']);
        $overlapStmt->bindValue(':end_time', $item['end_time']);
        if ($id !== null) {
            $overlapStmt->bindValue(':id', $id, PDO::PARAM_INT);
        }
        $overlapStmt->execute();
        if ((int)$overlapStmt->fetchColumn() > 0) {
            $errors[] = 'Указанный интервал пересекается с существующим графиком на этот день.';
        }
    }

    if (count($errors) === 0) {
        if ($id === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time)
                 VALUES (:doctor_id, :day_of_week, :start_time, :end_time)'
            );
        } else {
            $stmt = $pdo->prepare(
                'UPDATE doctor_schedules
                 SET day_of_week = :day_of_week, start_time = :start_time, end_time = :end_time
                 WHERE id = :id AND doctor_id = :doctor_id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        }
        $stmt->bindValue(':doctor_id', $doctorId, PDO::PARAM_INT);
        $stmt->bindValue(':day_of_week', $item['day_of_week'], PDO::PARAM_INT);
        $stmt->bindValue(':start_time', $item['start_time']);
        $stmt->bindValue(':end_time', $item['end_time']);
        $stmt->execute();

        header('Location: schedule.php?doctor_id=' . $doctorId . '&msg=saved');
        exit;
    }
}

$fullName = trim($doctor['last_name'] . ' ' . $doctor['first_name'] . ' ' . ($doctor['middle_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $id === null ? 'Добавление интервала графика' : 'Редактирование графика' ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1><?= $id === null ? 'Добавление графика: ' : 'Редактирование графика: ' ?><?= e($fullName) ?></h1>
            <nav>
                <a class="btn" href="schedule.php?doctor_id=<?= (int)$doctorId ?>">К графику врача</a>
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

            <form method="post" action="">
                <input type="hidden" name="doctor_id" value="<?= (int)$doctorId ?>">
                <?php if ($id !== null): ?>
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="day_of_week">День недели</label>
                    <select id="day_of_week" name="day_of_week" required>
                        <?php foreach ($weekdays as $num => $label): ?>
                            <option value="<?= (int)$num ?>" <?= (int)$item['day_of_week'] === (int)$num ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="start_time">Время начала</label>
                    <input type="time" id="start_time" name="start_time" value="<?= e($item['start_time']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="end_time">Время окончания</label>
                    <input type="time" id="end_time" name="end_time" value="<?= e($item['end_time']) ?>" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                    <a class="btn" href="schedule.php?doctor_id=<?= (int)$doctorId ?>">Отмена</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
