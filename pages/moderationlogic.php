<?php
session_start();

require __DIR__ . '/../includes/db_connection.php';
require __DIR__ . '/../includes/auth_functions.php';
require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf();
    $review_id = $_POST['review_id'];
    $action = $_POST['action'];

    if ($action === 'approve' || $action === 'reject') {
        $new_status = $action === 'approve' ? 'approved' : 'rejected';

        try {
            $stmt = $pdo->prepare("UPDATE Reviews SET status = ? WHERE review_id = ?");
            $stmt->execute([$new_status, $review_id]);
        } catch (PDOException $e) {
            // Databases made from schema.sql have no status column yet.
            error_log('Review moderation failed: ' . $e->getMessage());
        }
    }
}

header("Location: review-moderation.php");
exit();
?>
