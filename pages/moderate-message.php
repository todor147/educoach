<?php
session_start();
require __DIR__ . '/../includes/db_connection.php';
require __DIR__ . '/../includes/auth_functions.php';
require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $message_id = $_POST['message_id'];
    $action = $_POST['action'];

    try {
        if ($action === 'approve' || $action === 'reject') {
            $stmt = $pdo->prepare("UPDATE Messages SET status = ? WHERE message_id = ?");
            $stmt->execute([$action === 'approve' ? 'approved' : 'rejected', $message_id]);
            
            // Set success message
            $_SESSION['success'] = "Message has been " . ($action === 'approve' ? 'approved' : 'rejected') . " successfully.";
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = public_error($e);
    }
}

header('Location: message-moderation.php');
exit();
