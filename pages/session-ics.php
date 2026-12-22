<?php
require __DIR__ . '/../includes/db_connection.php';
require __DIR__ . '/../includes/ics_functions.php';

if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$me = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare("
    SELECT s.session_id, s.scheduled_time, s.duration, st.name AS tier_name,
           s.learner_id, l.username AS learner_name, cu.username AS coach_name,
           (SELECT MAX(ts.end_time) FROM CoachTimeSlots ts
             WHERE ts.coach_id = s.coach_id AND ts.start_time = s.scheduled_time AND ts.status = 'booked') AS slot_end
    FROM Sessions s
    JOIN Coaches c ON s.coach_id = c.coach_id
    JOIN Users cu ON c.user_id = cu.user_id
    JOIN Users l ON s.learner_id = l.user_id
    LEFT JOIN ServiceTiers st ON s.tier_id = st.tier_id
    WHERE s.session_id = ? AND s.status = 'scheduled' AND (s.learner_id = ? OR c.user_id = ?)");
$stmt->execute([(int) ($_GET['id'] ?? 0), $me, $me]);
$s = $stmt->fetch();
if (!$s) {
    http_response_code(404);
    exit('Session not found.');
}
$s['tier_name']  = $s['tier_name'] ?: 'Session';
$s['other_name'] = display_name((int) $s['learner_id'] === $me ? $s['coach_name'] : $s['learner_name']);

send_ics(build_session_ics($s, ics_base_url()), 'educoach-session-' . (int) $s['session_id'] . '.ics');
