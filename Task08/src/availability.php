<?php

declare(strict_types=1);

const SLOT_STEP_MINUTES = 30;

/**
 * Free start times (H:i) of the master for the given service and date.
 * A slot is free when the whole service fits into the master's shift,
 * does not overlap planned appointments and is not in the past.
 *
 * @return string[]
 */
function buildFreeSlots(
    PDO $pdo,
    int $masterId,
    int $serviceId,
    string $date,
    ?DateTimeImmutable $now = null
): array {
    $now ??= new DateTimeImmutable('now');
    $today = $now->format('Y-m-d');
    if ($date < $today) {
        return [];
    }

    $service = fetchService($pdo, $serviceId);
    $shift = fetchShift($pdo, $masterId, $date);
    if ($service === null || $shift === null) {
        return [];
    }

    $duration = (int) $service['duration_min'];
    $shiftEnd = minutesFromTime($shift['end_time']);
    $busyIntervals = fetchBusyIntervals($pdo, $masterId, $date);
    $nowMinutes = minutesFromTime($now->format('H:i'));

    $slots = [];
    for ($start = minutesFromTime($shift['start_time']); $start + $duration <= $shiftEnd; $start += SLOT_STEP_MINUTES) {
        if ($date === $today && $start <= $nowMinutes) {
            continue;
        }

        $end = $start + $duration;
        $isFree = true;
        foreach ($busyIntervals as $busy) {
            if ($start < $busy['end'] && $end > $busy['start']) {
                $isFree = false;
                break;
            }
        }

        if ($isFree) {
            $slots[] = timeFromMinutes($start);
        }
    }

    return $slots;
}
