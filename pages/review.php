<?php
// The review form lives on the session page.
$id = (int) ($_GET['session_id'] ?? 0);
header('Location: ' . ($id > 0 ? 'view-session.php?id=' . $id : 'session.php'));
exit;
