<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$pdo = getDb();
$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
    $id = (int)$_POST['id'];
}

if ($id === null) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT d.*, s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON d.specialization_id = s.id
     WHERE d.id = :id'
);
$stmt->execute([':id' => $id]);
$doctor = $stmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

$depsStmt = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM appointments WHERE doctor_id = :id1) AS app_count,
        (SELECT COUNT(*) FROM performed_procedures WHERE doctor_id = :id2) AS proc_count'
);
$depsStmt->execute([':id1' => $id, ':id2' => $id]);
$deps = $depsStmt->fetch();
$hasHistory = ((int)$deps['app_count'] > 0 || (int)$deps['proc_count'] > 0);

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'delete';
    if ($action === 'dismiss') {
        $upd = $pdo->prepare(
            "UPDATE doctors
             SET is_active = 0, dismissal_date = COALESCE(dismissal_date, date('now'))
             WHERE id = :id"
        );
        $upd->execute([':id' => $id]);
        header('Location: index.php?msg=dismissed');
        exit;
    }

    if ($hasHistory) {
        $error = 'Нельзя полностью удалить врача, у которого есть записи на приём или оказанные услуги. Вы можете оформить его увольнение, чтобы сохранить историю работы.';
    } else {
        $del = $pdo->prepare('DELETE FROM doctors WHERE id = :id');
        $del->execute([':id' => $id]);
        header('Location: index.php?msg=deleted');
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
    <title>Удаление врача</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Удаление записи врача</h1>
            <nav>
                <a class="btn" href="index.php">К списку врачей</a>
            </nav>
        </header>

        <div class="card">
            <?php if ($error !== null): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <p>Вы действительно хотите удалить запись врача:</p>
            <p><strong><?= e($fullName) ?></strong> (<?= e($doctor['specialization_name']) ?>)</p>

            <?php if ($hasHistory): ?>
                <div class="alert alert-error">
                    У данного врача есть связанные записи (приёмов: <?= (int)$deps['app_count'] ?>, оказанных услуг: <?= (int)$deps['proc_count'] ?>).
                    Для сохранения истории работы рекомендуется перевести сотрудника в статус уволенного.
                </div>
            <?php endif; ?>

            <form method="post" action="">
                <input type="hidden" name="id" value="<?= (int)$doctor['id'] ?>">
                <div class="form-actions">
                    <?php if (!$hasHistory): ?>
                        <button type="submit" name="action" value="delete" class="btn btn-danger">Удалить</button>
                    <?php endif; ?>
                    <?php if ((int)$doctor['is_active'] === 1): ?>
                        <button type="submit" name="action" value="dismiss" class="btn btn-primary">Оформить увольнение</button>
                    <?php endif; ?>
                    <a class="btn" href="index.php">Отмена</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
