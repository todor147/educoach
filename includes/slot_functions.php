<?php
/** Bookable times. Times are Irish time, as stored. */

/** Hourly slots from a coach's weekly hours, minus anything that overlaps $busy. */
function weekly_slots(array $hours, string $ymd, array $busy, DateTimeImmutable $now, int $minutes = 60): array
{
    $out = [];
    $day = (new DateTimeImmutable($ymd))->format('l');
    foreach ($hours as $h) {
        if ($h['day_of_week'] !== $day) {
            continue;
        }
        $start = new DateTimeImmutable("$ymd {$h['start_time']}");
        $close = new DateTimeImmutable("$ymd {$h['end_time']}");
        while (($end = $start->modify("+$minutes minutes")) <= $close) {
            if ($start > $now && !overlaps_busy($start, $end, $busy)) {
                $out[] = ['start_time' => $start->format('Y-m-d H:i:s'), 'end_time' => $end->format('Y-m-d H:i:s')];
            }
            $start = $end;
        }
    }
    return $out;
}

function overlaps_busy(DateTimeImmutable $start, DateTimeImmutable $end, array $busy): bool
{
    foreach ($busy as $b) {
        if ($start < new DateTimeImmutable($b['end_time']) && $end > new DateTimeImmutable($b['start_time'])) {
            return true;
        }
    }
    return false;
}

/**
 * Times already taken for a coach: booked or blocked slots, and scheduled sessions.
 * Pass $lock inside a transaction so a booking made a moment earlier is seen.
 * $except_session leaves out a session that is being moved, and the slot it holds.
 */
function coach_busy_times(PDO $pdo, int $coach_id, bool $lock = false, int $except_session = 0): array
{
    $for_update = $lock ? ' FOR UPDATE' : '';
    $since = date('Y-m-d 00:00:00', strtotime('-1 day'));

    $own_start = null;
    if ($except_session) {
        $stmt = $pdo->prepare('SELECT scheduled_time FROM Sessions WHERE session_id = ?');
        $stmt->execute([$except_session]);
        $own_start = $stmt->fetchColumn() ?: null;
    }

    $stmt = $pdo->prepare("SELECT start_time, end_time, status FROM CoachTimeSlots
        WHERE coach_id = ? AND status IN ('booked', 'unavailable') AND end_time > ?" . $for_update);
    $stmt->execute([$coach_id, $since]);
    $busy = [];
    foreach ($stmt->fetchAll() as $slot) {
        if ($slot['status'] !== 'booked' || $slot['start_time'] !== $own_start) {
            $busy[] = $slot;
        }
    }

    $stmt = $pdo->prepare("SELECT scheduled_time, duration FROM Sessions
        WHERE coach_id = ? AND status = 'scheduled' AND scheduled_time > ? AND session_id <> ?" . $for_update);
    $stmt->execute([$coach_id, $since, $except_session]);
    foreach ($stmt->fetchAll() as $s) {
        $start = new DateTimeImmutable($s['scheduled_time']);
        $minutes = (int) ($s['duration'] ?? 0) ?: 60;
        $busy[] = [
            'start_time' => $start->format('Y-m-d H:i:s'),
            'end_time' => $start->modify("+$minutes minutes")->format('Y-m-d H:i:s'),
        ];
    }
    return $busy;
}

/**
 * Everything a learner can book, keyed by the value the form posts.
 * The coach's own free slots come first. With none left, hourly times from
 * the weekly hours on their profile are offered for the next 28 days.
 */
function offered_slots(PDO $pdo, int $coach_id, bool $lock = false, int $except_session = 0): array
{
    $now = new DateTimeImmutable();
    $busy = coach_busy_times($pdo, $coach_id, $lock, $except_session);
    $offered = [];

    $stmt = $pdo->prepare("SELECT slot_id, start_time, end_time FROM CoachTimeSlots
        WHERE coach_id = ? AND status = 'available' AND start_time > ? ORDER BY start_time"
        . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$coach_id, $now->format('Y-m-d H:i:s')]);
    foreach ($stmt->fetchAll() as $slot) {
        $start = new DateTimeImmutable($slot['start_time']);
        if (!overlaps_busy($start, new DateTimeImmutable($slot['end_time']), $busy)) {
            $offered['slot:' . $slot['slot_id']] = $slot;
        }
    }
    if ($offered) {
        return $offered;
    }

    $stmt = $pdo->prepare('SELECT day_of_week, start_time, end_time FROM Coach_Availability
        WHERE coach_id = ? AND is_available = 1 ORDER BY start_time');
    $stmt->execute([$coach_id]);
    $hours = $stmt->fetchAll();
    for ($i = 0; $i < 28; $i++) {
        $ymd = $now->modify("+$i days")->format('Y-m-d');
        foreach (weekly_slots($hours, $ymd, $busy, $now) as $slot) {
            $offered['time:' . $slot['start_time']] = $slot;
        }
    }
    return $offered;
}

/**
 * Whether a session can move to $new_time: 'taken', 'free' (one of the times
 * booking would offer) or 'unlisted' (not taken, but not offered either).
 */
function reschedule_time_state(PDO $pdo, int $coach_id, int $session_id, string $new_time, int $minutes): string
{
    $start = new DateTimeImmutable($new_time);
    if (overlaps_busy($start, $start->modify("+$minutes minutes"), coach_busy_times($pdo, $coach_id, false, $session_id))) {
        return 'taken';
    }
    foreach (offered_slots($pdo, $coach_id, false, $session_id) as $slot) {
        if ($slot['start_time'] === $start->format('Y-m-d H:i:s')) {
            return 'free';
        }
    }
    return 'unlisted';
}

/**
 * Call inside a transaction, before reading the reschedule request. It locks the
 * coach as booking does, so two changes to one diary happen one after the other.
 */
function lock_coach(PDO $pdo, int $coach_id): void
{
    $stmt = $pdo->prepare('SELECT coach_id FROM Coaches WHERE coach_id = ? FOR UPDATE');
    $stmt->execute([$coach_id]);
    $stmt->fetchAll();
}

/** Throws if an approved reschedule would move the session to a past or taken time. */
function assert_can_move_session(PDO $pdo, int $session_id, string $new_time): void
{
    $stmt = $pdo->prepare('SELECT coach_id, duration, status FROM Sessions WHERE session_id = ? FOR UPDATE');
    $stmt->execute([$session_id]);
    $session = $stmt->fetch();
    if (!$session || $session['status'] !== 'scheduled') {
        throw new Exception('This session can no longer be changed. Decline the request.');
    }
    $start = new DateTimeImmutable($new_time);
    if ($start <= new DateTimeImmutable()) {
        throw new Exception('That time has already passed. Decline the request and ask for a new one.');
    }
    $minutes = (int) ($session['duration'] ?? 0) ?: 60;
    $busy = coach_busy_times($pdo, (int) $session['coach_id'], true, $session_id);
    if (overlaps_busy($start, $start->modify("+$minutes minutes"), $busy)) {
        throw new Exception('The coach already has a booking at that time. Decline the request and pick another time.');
    }
}
