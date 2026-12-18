<?php

declare(strict_types=1);

function getDb(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dbPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'dental_clinic.db';
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON;');
    }
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getWeekdays(): array
{
    return [
        1 => 'Понедельник',
        2 => 'Вторник',
        3 => 'Среда',
        4 => 'Четверг',
        5 => 'Пятница',
        6 => 'Суббота',
        7 => 'Воскресенье',
    ];
}

function timeToMinutes(string $timeStr): int
{
    [$h, $m] = explode(':', $timeStr);
    return (int)$h * 60 + (int)$m;
}

function minutesToTime(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function getAvailableSlots(PDO $pdo, int $doctorId, string $date, int $durationMinutes): array
{
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return [];
    }
    $dayOfWeek = (int)date('N', $timestamp);

    $schedStmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM doctor_schedules
         WHERE doctor_id = :doctor_id AND day_of_week = :day_of_week
         ORDER BY start_time ASC"
    );
    $schedStmt->execute([
        ':doctor_id' => $doctorId,
        ':day_of_week' => $dayOfWeek,
    ]);
    $schedules = $schedStmt->fetchAll();

    if (count($schedules) === 0) {
        return [];
    }

    $appStmt = $pdo->prepare(
        "SELECT substr(start_time, 12, 5) AS start_hm, substr(end_time, 12, 5) AS end_hm
         FROM appointments
         WHERE doctor_id = :doctor_id
           AND substr(start_time, 1, 10) = :app_date
           AND status != 'cancelled'"
    );
    $appStmt->execute([
        ':doctor_id' => $doctorId,
        ':app_date' => $date,
    ]);
    $booked = $appStmt->fetchAll();

    $bookedIntervals = [];
    foreach ($booked as $b) {
        $bookedIntervals[] = [
            timeToMinutes($b['start_hm']),
            timeToMinutes($b['end_hm']),
        ];
    }

    $slots = [];
    $step = 30;
    foreach ($schedules as $sched) {
        $winStart = timeToMinutes($sched['start_time']);
        $winEnd = timeToMinutes($sched['end_time']);
        for ($t = $winStart; $t + $durationMinutes <= $winEnd; $t += $step) {
            $slotEnd = $t + $durationMinutes;
            $overlaps = false;
            foreach ($bookedIntervals as [$bStart, $bEnd]) {
                if ($t < $bEnd && $slotEnd > $bStart) {
                    $overlaps = true;
                    break;
                }
            }
            if (!$overlaps) {
                $slots[] = [
                    'start' => minutesToTime($t),
                    'end' => minutesToTime($slotEnd),
                ];
            }
        }
    }

    return $slots;
}
