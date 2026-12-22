<?php
session_start();

require __DIR__ . '/../includes/db_connection.php';
require __DIR__ . '/../includes/auth_functions.php';
require_admin($pdo);

// Ensure the request is a POST request
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf();
    $user_id = (int) ($_POST['user_id'] ?? 0);

    // Fetch the current banned status
    $stmt = $pdo->prepare("SELECT is_banned FROM Users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && $user_id !== (int) $_SESSION['user_id']) {
        // Toggle the banned status
        $new_status = $user['is_banned'] ? 0 : 1;

        // Update the user's banned status
        $stmt = $pdo->prepare("UPDATE Users SET is_banned = ? WHERE user_id = ?");
        $stmt->execute([$new_status, $user_id]);
    }
}

// Redirect back to the manage users page
header("Location: manage-users.php");
exit();
?>