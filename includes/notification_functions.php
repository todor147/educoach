<?php
/**
 * Notification utility functions for EduCoach
 */

/**
 * Get the count of unread notifications for a user
 * 
 * @param PDO $pdo Database connection
 * @param int $user_id User ID
 * @return int Count of unread notifications
 */
function getUnreadNotificationCount($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count 
            FROM Notifications 
            WHERE user_id = ? AND is_read = 0
        ");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return isset($result['count']) ? (int)$result['count'] : 0;
    } catch (PDOException $e) {
        // Log the error but don't disrupt the page
        error_log("Error getting notification count: " . $e->getMessage());
        return 0;
    }
}

/**
 * Create a new notification for a user
 * 
 * @param PDO $pdo Database connection
 * @param int $user_id User ID
 * @param string $title Notification title
 * @param string $message Notification message
 * @param string $link Optional link for more details
 * @param string $notification_type Optional notification type (not stored in DB, but kept for backward compatibility)
 * @return bool Success status
 */
function createNotification($pdo, $user_id, $title, $message, $link = '', $notification_type = 'general') {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO Notifications
            (user_id, title, message, link, created_at, is_read)
            VALUES (?, ?, ?, ?, NOW(), 0)
        ");
        return $stmt->execute([$user_id, $title, $message, $link]);
    } catch (PDOException $e) {
        error_log("Error creating notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark a notification as read
 * 
 * @param PDO $pdo Database connection
 * @param int $notification_id Notification ID
 * @param int $user_id User ID for security check
 * @return bool Success status
 */
function markNotificationAsRead($pdo, $notification_id, $user_id) {
    try {
        $stmt = $pdo->prepare("
            UPDATE Notifications 
            SET is_read = 1 
            WHERE notification_id = ? AND user_id = ?
        ");
        return $stmt->execute([$notification_id, $user_id]);
    } catch (PDOException $e) {
        error_log("Error marking notification as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Notify a user about an inquiry status change
 * 
 * @param PDO $pdo Database connection
 * @param int $inquiry_id Inquiry ID
 * @param string $status New status
 * @return bool Success status
 */
function notifyInquiryStatusChange($pdo, $inquiry_id, $status) {
    try {
        // Get inquiry details
        $stmt = $pdo->prepare("
            SELECT si.*, 
                   u.username as student_name,
                   cu.username as coach_name,
                   c.user_id as coach_user_id
            FROM ServiceInquiries si
            JOIN Users u ON si.user_id = u.user_id
            JOIN Coaches c ON si.coach_id = c.coach_id
            JOIN Users cu ON c.user_id = cu.user_id
            WHERE si.inquiry_id = ?
        ");
        $stmt->execute([$inquiry_id]);
        $inquiry = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$inquiry) {
            return false;
        }
        
        $inquiry['coach_name'] = display_name($inquiry['coach_name']);
        $inquiry['student_name'] = display_name($inquiry['student_name']);

        // Format notification details based on status
        switch ($status) {
            case 'accepted':
                // Notify student
                $title = "Your inquiry has been accepted";
                $message = "Coach {$inquiry['coach_name']} has accepted your inquiry";
                $link = "inquiry-details.php?id={$inquiry_id}";
                createNotification($pdo, $inquiry['user_id'], $title, $message, $link, 'inquiry');
                break;
                
            case 'rejected':
                // Notify student
                $title = "Your inquiry has been declined";
                $message = "Coach {$inquiry['coach_name']} is unable to accept your inquiry at this time";
                $link = "inquiry-details.php?id={$inquiry_id}";
                createNotification($pdo, $inquiry['user_id'], $title, $message, $link, 'inquiry');
                break;
                
            case 'cancelled':
                // Notify coach
                $title = "Inquiry cancelled";
                $message = "{$inquiry['student_name']} has cancelled their inquiry";
                $link = "inquiry-details.php?id={$inquiry_id}";
                createNotification($pdo, $inquiry['coach_user_id'], $title, $message, $link, 'inquiry');
                break;
                
            case 'completed':
                // Notify student
                $title = "Inquiry marked as completed";
                $message = "Your inquiry with {$inquiry['coach_name']} has been marked as completed";
                $link = "inquiry-details.php?id={$inquiry_id}";
                createNotification($pdo, $inquiry['user_id'], $title, $message, $link, 'inquiry');
                break;
        }
        
        return true;
    } catch (PDOException $e) {
        error_log("Error creating inquiry notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Notify a user about a new message
 * 
 * @param PDO $pdo Database connection
 * @param int $user_id User ID to notify
 * @param int $from_user_id User ID who sent the message
 * @param string $from_username Username who sent the message
 * @param int $conversation_id Conversation ID
 * @return bool Success status
 */
function notifyNewMessage($pdo, $user_id, $from_user_id, $from_username, $conversation_id) {
    $title = "New message";
    $message = "You have received a new message from {$from_username}";
    $link = "messages.php?user=" . (int) $from_user_id;
    
    return createNotification($pdo, $user_id, $title, $message, $link, 'message');
}
