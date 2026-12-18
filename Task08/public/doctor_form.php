<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
    $id = (int)$_POST['id'];
}

$specStmt = $pdo->prepare(
    "SELECT
        sp.id,
        sp.name,
        GROUP_CONCAT(sv.name, ', ') AS services_list
     FROM specializations sp
     LEFT JOIN specialization_services ss ON sp.id = ss.specialization_id
     LEFT JOIN services sv ON ss.service_id = sv.id
     GROUP BY sp.id, sp.name
     ORDER BY sp.name ASC"
);
$specStmt->execute();
$specializations = $specStmt->fetchAll();

$doctor = [
    'last_name' => '',
    'first_name' => '',
    'middle_name' => '',
    'phone' => '',
    'specialization_id' => $specializations[0]['id'] ?? 1,
    'salary_percent' => '35',
    'hire_date' => date('Y-m-d'),
    'dismissal_date' => '',
    'is_active' => 1,
];

if ($id !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if (!$found) {
        http_response_code(404);
        exit('Врач не найден.');
    }
    $doctor = $found;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $doctor['last_name'] = trim((string)($_POST['last_name'] ?? ''));
    $doctor['first_name'] = trim((string)($_POST['first_name'] ?? ''));
    $doctor['middle_name'] = trim((string)($_POST['middle_name'] ?? ''));
    $doctor['phone'] = trim((string)($_POST['phone'] ?? ''));
    $doctor['specialization_id'] = (int)($_POST['specialization_id'] ?? 0);
    $doctor['salary_percent'] = trim((string)($_POST['salary_percent'] ?? ''));
    $doctor['hire_date'] = trim((string)($_POST['hire_date'] ?? date('Y-m-d')));
    $doctor['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $doctor['dismissal_date'] = trim((string)($_POST['dismissal_date'] ?? ''));

    if ($doctor['last_name'] === '') {
        $errors[] = 'Укажите фамилию врача.';
    }
    if ($doctor['first_name'] === '') {
        $errors[] = 'Укажите имя врача.';
    }
    if ($doctor['phone'] === '') {
        $errors[] = 'Укажите телефон врача.';
    }

    $validSpecIds = array_map('intval', array_column($specializations, 'id'));
    if (!in_array($doctor['specialization_id'], $validSpecIds, true)) {
        $errors[] = 'Выберите корректную специализацию.';
    }

    if (!is_numeric($doctor['salary_percent']) || (float)$doctor['salary_percent'] <= 0 || (float)$doctor['salary_percent'] > 100) {
        $errors[] = 'Процент зарплаты должен быть числом от 0 до 100.';
    }

    if ($doctor['hire_date'] === '') {
        $errors[] = 'Укажите дату приёма на работу.';
    }

    if ($doctor['is_active'] === 0 && $doctor['dismissal_date'] === '') {
        $doctor['dismissal_date'] = date('Y-m-d');
    }
    if ($doctor['is_active'] === 1) {
        $doctor['dismissal_date'] = '';
    }
    if ($doctor['dismissal_date'] !== '' && $doctor['dismissal_date'] < $doctor['hire_date']) {
        $errors[] = 'Дата увольнения не может быть раньше даты приёма на работу.';
    }

    if (count($errors) === 0) {
        try {
            if ($id === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO doctors (first_name, last_name, middle_name, phone, specialization_id, salary_percent, hire_date, dismissal_date, is_active)
                     VALUES (:first_name, :last_name, :middle_name, :phone, :specialization_id, :salary_percent, :hire_date, :dismissal_date, :is_active)'
                );
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE doctors
                     SET first_name = :first_name,
                         last_name = :last_name,
                         middle_name = :middle_name,
                         phone = :phone,
                         specialization_id = :specialization_id,
                         salary_percent = :salary_percent,
                         hire_date = :hire_date,
                         dismissal_date = :dismissal_date,
                         is_active = :is_active
                     WHERE id = :id'
                );
                $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            }

            $stmt->bindValue(':first_name', $doctor['first_name']);
            $stmt->bindValue(':last_name', $doctor['last_name']);
            $stmt->bindValue(':middle_name', $doctor['middle_name'] === '' ? null : $doctor['middle_name']);
            $stmt->bindValue(':phone', $doctor['phone']);
            $stmt->bindValue(':specialization_id', $doctor['specialization_id'], PDO::PARAM_INT);
            $stmt->bindValue(':salary_percent', (float)$doctor['salary_percent']);
            $stmt->bindValue(':hire_date', $doctor['hire_date']);
            $stmt->bindValue(':dismissal_date', $doctor['dismissal_date'] === '' ? null : $doctor['dismissal_date']);
            $stmt->bindValue(':is_active', $doctor['is_active'], PDO::PARAM_INT);
            $stmt->execute();

            header('Location: index.php?msg=saved');
            exit;
        } catch (PDOException $ex) {
            $errors[] = 'Не удалось сохранить запись (возможно, такой телефон уже зарегистрирован).';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $id === null ? 'Добавление врача' : 'Редактирование врача' ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1><?= $id === null ? 'Добавление врача' : 'Редактирование данных врача' ?></h1>
            <nav>
                <a class="btn" href="index.php">К списку врачей</a>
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
                <?php if ($id !== null): ?>
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="last_name">Фамилия</label>
                    <input type="text" id="last_name" name="last_name" value="<?= e($doctor['last_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="first_name">Имя</label>
                    <input type="text" id="first_name" name="first_name" value="<?= e($doctor['first_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="middle_name">Отчество</label>
                    <input type="text" id="middle_name" name="middle_name" value="<?= e($doctor['middle_name'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="phone">Телефон</label>
                    <input type="text" id="phone" name="phone" value="<?= e($doctor['phone']) ?>" placeholder="+79001234567" required>
                </div>

                <div class="form-group">
                    <label for="specialization_id">Специализация (и оказываемые услуги)</label>
                    <select id="specialization_id" name="specialization_id" required>
                        <?php foreach ($specializations as $spec): ?>
                            <option value="<?= (int)$spec['id'] ?>" <?= (int)$doctor['specialization_id'] === (int)$spec['id'] ? 'selected' : '' ?>>
                                <?= e($spec['name']) ?><?= $spec['services_list'] ? ' (' . e($spec['services_list']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="salary_percent">Процент от оказанных услуг (%)</label>
                    <input type="number" step="0.1" min="0.1" max="100" id="salary_percent" name="salary_percent" value="<?= e((string)$doctor['salary_percent']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="hire_date">Дата приёма на работу</label>
                    <input type="date" id="hire_date" name="hire_date" value="<?= e($doctor['hire_date']) ?>" required>
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?= (int)$doctor['is_active'] === 1 ? 'checked' : '' ?>>
                        Сотрудник работает в клинике
                    </label>
                </div>

                <?php if ($id !== null): ?>
                    <div class="form-group">
                        <label for="dismissal_date">Дата увольнения (если уволен)</label>
                        <input type="date" id="dismissal_date" name="dismissal_date" value="<?= e($doctor['dismissal_date'] ?? '') ?>">
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                    <a class="btn" href="index.php">Отмена</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
