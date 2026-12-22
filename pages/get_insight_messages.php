<?php
session_start();
require __DIR__ . '/../includes/db_connection.php';

// Set the content type to JSON
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

$user_id = $_SESSION['user_id'];
$response = ['success' => false, 'messages' => []];

// Handle GET request for new messages
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $request_id = isset($_GET['request_id']) ? intval($_GET['request_id']) : 0;
    $last_id = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;

    if ($request_id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid request ID']);
        exit;
    }

    try {
        // Check if user is part of this conversation
        $stmt = $pdo->prepare("
            SELECT request_id FROM CustomerInsightRequests
            WHERE request_id = ? AND (requester_id = ? OR verified_customer_id = ?) AND status = 'accepted'
        ");
        $stmt->execute([$request_id, $user_id, $user_id]);

        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'You are not authorized to view these messages or the request is not active']);
            exit;
        }

        // The other person's messages since last_id. The page adds its own when it sends them.
        $stmt = $pdo->prepare("
            SELECT message_id, content, created_at
            FROM CustomerInsightMessages
            WHERE request_id = ? AND sender_id <> ? AND message_id > ?
            ORDER BY message_id ASC
        ");
        $stmt->execute([$request_id, $user_id, $last_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Mark received messages as read
        $stmt = $pdo->prepare("
            UPDATE CustomerInsightMessages
            SET is_read = 1
            WHERE request_id = ? AND receiver_id = ? AND is_read = 0
        ");
        $stmt->execute([$request_id, $user_id]);

        $response = ['success' => true, 'messages' => $messages];
    } catch (PDOException $e) {
        $response = ['success' => false, 'error' => public_error($e)];
    }
}

echo json_encode($response);
