<?php

declare(strict_types=1);

function padCell(string $text, int $width, bool $alignRight = false): string
{
    $textWidth = mb_strwidth($text, 'UTF-8');
    $pad = max(0, $width - $textWidth);
    if ($alignRight) {
        return str_repeat(' ', $pad) . $text;
    }
    return $text . str_repeat(' ', $pad);
}

function drawBorder(array $widths, string $left, string $mid, string $right): string
{
    $segments = [];
    foreach ($widths as $w) {
        $segments[] = str_repeat('─', $w + 2);
    }
    return $left . implode($mid, $segments) . $right . PHP_EOL;
}

function drawRow(array $cells, array $widths, array $rightAlign = []): string
{
    $formatted = [];
    foreach ($cells as $idx => $cell) {
        $formatted[] = ' ' . padCell((string)$cell, $widths[$idx], $rightAlign[$idx] ?? false) . ' ';
    }
    return '│' . implode('│', $formatted) . '│' . PHP_EOL;
}

$dbPath = __DIR__ . DIRECTORY_SEPARATOR . 'dental_clinic.db';
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$doctorsStmt = $pdo->prepare(
    "SELECT id, last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS full_name
     FROM doctors
     ORDER BY id ASC"
);
$doctorsStmt->execute();
$doctors = $doctorsStmt->fetchAll();

$validDoctorIds = array_column($doctors, 'id');

fwrite(STDOUT, "Список врачей клиники:" . PHP_EOL);
foreach ($doctors as $doctor) {
    fwrite(STDOUT, sprintf("  %d — %s%s", $doctor['id'], $doctor['full_name'], PHP_EOL));
}

$selectedDoctorId = null;
while (true) {
    fwrite(STDOUT, "Введите номер врача (или нажмите Enter для вывода всех записей): ");
    $rawInput = fgets(STDIN);
    if ($rawInput === false) {
        break;
    }
    $input = trim($rawInput);
    if ($input === '') {
        $selectedDoctorId = null;
        break;
    }
    if (ctype_digit($input) && in_array((int)$input, $validDoctorIds, true)) {
        $selectedDoctorId = (int)$input;
        break;
    }
    fwrite(STDOUT, "Ошибка: некорректный номер врача. Повторите ввод." . PHP_EOL);
}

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

if (count($procedures) === 0) {
    fwrite(STDOUT, "Оказанные услуги не найдены." . PHP_EOL);
    exit(0);
}

$headers = ['Номер врача', 'ФИО врача', 'Дата работы', 'Услуга', 'Стоимость'];
$widths = array_map(fn(string $h): int => mb_strwidth($h, 'UTF-8'), $headers);

foreach ($procedures as $row) {
    $values = [
        (string)$row['doctor_id'],
        (string)$row['doctor_name'],
        (string)$row['work_date'],
        (string)$row['service_name'],
        (string)$row['cost'],
    ];
    foreach ($values as $idx => $val) {
        $widths[$idx] = max($widths[$idx], mb_strwidth($val, 'UTF-8'));
    }
}

$rightAlign = [true, false, false, false, true];

fwrite(STDOUT, drawBorder($widths, '┌', '┬', '┐'));
fwrite(STDOUT, drawRow($headers, $widths));
fwrite(STDOUT, drawBorder($widths, '├', '┼', '┤'));
foreach ($procedures as $row) {
    fwrite(STDOUT, drawRow([
        $row['doctor_id'],
        $row['doctor_name'],
        $row['work_date'],
        $row['service_name'],
        $row['cost'],
    ], $widths, $rightAlign));
}
fwrite(STDOUT, drawBorder($widths, '└', '┴', '┘'));
