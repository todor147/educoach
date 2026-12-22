<?php
/** Calendar (.ics) helpers. Times are stored in APP_TIMEZONE and written in UTC. */
function ics_text(string $s): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $s);
}

/** Fold to 75 bytes per line without splitting a UTF-8 character. */
function ics_fold(string $line): string
{
    $out = '';
    $len = 0;
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if ($len + strlen($ch) > 75) {
            $out .= "\r\n ";
            $len = 1;
        }
        $out .= $ch;
        $len += strlen($ch);
    }
    return $out;
}

function build_session_ics(array $s, string $base): string
{
    $utc   = new DateTimeZone('UTC');
    $start = new DateTimeImmutable($s['scheduled_time']);
    $end   = !empty($s['slot_end']) ? new DateTimeImmutable($s['slot_end']) : null;
    if (!$end || $end <= $start) {
        $minutes = (int) ($s['duration'] ?? 0) ?: 60;
        $end = $start->modify("+{$minutes} minutes");
    }
    $fmt = 'Ymd\THis\Z';
    $id  = (int) $s['session_id'];
    $host = parse_url($base, PHP_URL_HOST) ?: 'educoach';
    $description = $s['description'] ?? 'Session booked on the EduCoach demo site.'
        . ($base !== '' ? "\n{$base}/pages/view-session.php?id={$id}" : '');
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//EduCoach//Sessions//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        "UID:educoach-session-{$id}@{$host}",
        'DTSTAMP:' . gmdate($fmt),
        'DTSTART:' . $start->setTimezone($utc)->format($fmt),
        'DTEND:' . $end->setTimezone($utc)->format($fmt),
        'SUMMARY:' . ics_text("EduCoach: {$s['tier_name']} with {$s['other_name']}"),
        'DESCRIPTION:' . ics_text($description),
        'STATUS:CONFIRMED',
        'END:VEVENT',
        'END:VCALENDAR',
    ];
    return implode("\r\n", array_map('ics_fold', $lines)) . "\r\n";
}

/**
 * The site's address for calendar entries: APP_URL, or else the address being
 * visited. Empty when neither is known.
 */
function ics_base_url(): string
{
    $url = rtrim((string) env('APP_URL', ''), '/');
    if ($url !== '') {
        return preg_match('#^https?://#i', $url) ? $url : 'https://' . $url;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)(:\d+)?$/i', $host)) {
        return '';
    }
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https://' : 'http://') . $host;
}

function send_ics(string $body, string $filename): void
{
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, no-store');
    echo $body;
}
