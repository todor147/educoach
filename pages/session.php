<?php
session_start();
require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../includes/auth_functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';  // Add notification functions

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // Redirect to login with return URL
    $returnUrl = urlencode($_SERVER['REQUEST_URI']);
    header('Location: login.php?redirect=' . $returnUrl);
    exit;
}

// Get user type and ID
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT user_type FROM Users WHERE user_id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$is_coach = ($user['user_type'] === 'business');

// Get coach_id if user is a coach
$coach_id = null;
if ($is_coach) {
    $stmt = $pdo->prepare("SELECT coach_id FROM Coaches WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $coach = $stmt->fetch();
    if ($coach) {
        $coach_id = $coach['coach_id'];
    }
}

// Get coach_id and tier_id from URL parameters
$selected_coach_id = isset($_GET['coach_id']) ? (int)$_GET['coach_id'] : null;
$selected_tier_id = isset($_GET['tier_id']) ? (int)$_GET['tier_id'] : null;

// Handle session status updates via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        echo json_encode(['success' => false, 'message' => 'This page has expired. Reload it and try again.']);
        exit;
    }
    $response = ['success' => false, 'message' => ''];
    
    try {
        switch ($_POST['action']) {
            case 'update_status':
                if (!isset($_POST['session_id'], $_POST['status'])) {
                    throw new Exception('Missing required parameters');
                }

                try {
                    // First verify the session exists and get its details
                    $stmt = $pdo->prepare("
                        SELECT s.*, c.user_id as coach_user_id, u.username as learner_name, u2.username as coach_name
                        FROM Sessions s 
                        JOIN Coaches c ON s.coach_id = c.coach_id
                        JOIN Users u ON s.learner_id = u.user_id
                        JOIN Users u2 ON c.user_id = u2.user_id
                        WHERE s.session_id = ?
                    ");
                    if (!$stmt->execute([$_POST['session_id']])) {
                        throw new Exception('Failed to fetch session details');
                    }
                    $session = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$session) {
                        throw new Exception('Session not found');
                    }
                    
                    // Convert IDs to integers for comparison
                    $learner_id = (int)$session['learner_id'];
                    $coach_user_id = (int)$session['coach_user_id'];
                    $current_user_id = (int)$user_id;
                    
                    // Check if user has permission (either learner or coach)
                    if ($learner_id !== $current_user_id && $coach_user_id !== $current_user_id) {
                        throw new Exception(
                            'Permission denied. You must be either the learner or coach for this session.'
                        );
                    }

                    if (!in_array($_POST['status'], ['completed', 'cancelled'], true)) {
                        throw new Exception('A session can only be marked as completed or cancelled');
                    }
                    // Only a scheduled session can change. A learner may still add one review to a completed one.
                    $isLateReview = false;
                    if ($session['status'] === 'completed' && $_POST['status'] === 'completed' && isset($_POST['rating'])) {
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM Reviews WHERE session_id = ?");
                        $stmt->execute([$session['session_id']]);
                        $isLateReview = (int) $stmt->fetchColumn() === 0;
                    }
                    if ($session['status'] !== 'scheduled' && !$isLateReview) {
                        throw new Exception('This session can no longer be changed');
                    }

                    // A review comes from the learner, never from the coach being reviewed
                    if ($_POST['status'] === 'completed' && isset($_POST['rating'])) {
                        if ($learner_id !== $current_user_id || $coach_user_id === $current_user_id) {
                            throw new Exception('Only the learner can review this session');
                        }
                        if (filter_var($_POST['rating'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) === false) {
                            throw new Exception('Rating must be between 1 and 5');
                        }
                    }

                    // For completion, check if the session time has passed
                    if ($_POST['status'] === 'completed') {
                        $scheduled_time = new DateTime($session['scheduled_time']);
                        $now = new DateTime();
                        
                        if ($scheduled_time > $now) {
                            throw new Exception('Sessions can only be marked as completed after their scheduled time');
                        }
                    }
                    
                    // Update session status
                    $stmt = $pdo->prepare("UPDATE Sessions SET status = ? WHERE session_id = ?");
                    if (!$stmt->execute([$_POST['status'], $_POST['session_id']])) {
                        throw new Exception('Failed to update session status');
                    }

                    // A cancelled session gives its time back to the coach
                    if ($_POST['status'] === 'cancelled') {
                        // Find and update the time slot if it exists
                        $stmt = $pdo->prepare("
                            UPDATE CoachTimeSlots
                            SET status = 'available'
                            WHERE coach_id = ? AND start_time = ? AND status = 'booked'
                        ");
                        $stmt->execute([$session['coach_id'], $session['scheduled_time']]);
                    }
                    
                    // If completing session and rating provided, save the rating
                    if ($_POST['status'] === 'completed' && isset($_POST['rating'])) {
                        // Check if a review already exists for this session
                        $stmt = $pdo->prepare("SELECT review_id FROM Reviews WHERE session_id = ?");
                        if (!$stmt->execute([$_POST['session_id']])) {
                            throw new Exception('Failed to check for existing review');
                        }
                        $existingReview = $stmt->fetch();
                        
                        if ($existingReview) {
                            // Update existing review
                            $stmt = $pdo->prepare("
                                UPDATE Reviews 
                                SET rating = ?, comment = ?, created_at = NOW() 
                                WHERE session_id = ?
                            ");
                            if (!$stmt->execute([
                                $_POST['rating'],
                                $_POST['feedback'] ?? null,
                                $_POST['session_id']
                            ])) {
                                throw new Exception('Failed to update review');
                            }
                        } else {
                            // Insert new review
                            $stmt = $pdo->prepare("
                                INSERT INTO Reviews (session_id, user_id, coach_id, rating, comment, created_at) 
                                VALUES (?, ?, ?, ?, ?, NOW())
                            ");
                            if (!$stmt->execute([
                                $_POST['session_id'],
                                $user_id,
                                $session['coach_id'],
                                $_POST['rating'],
                                $_POST['feedback'] ?? null
                            ])) {
                                throw new Exception('Failed to insert review');
                            }
                        }
                    }
                    
                    $response['success'] = true;
                    $response['message'] = 'Session status updated successfully';
                } catch (Exception $e) {
                    $response['success'] = false;
                    $response['message'] = public_error($e);
                    error_log('Error updating session status: ' . $e->getMessage());
                }
                break;

            case 'request_reschedule':
                if (!isset($_POST['session_id'], $_POST['new_time'], $_POST['reason'])) {
                    throw new Exception('Missing required parameters');
                }

                try {
                    // Verify session exists and get details
                    $stmt = $pdo->prepare("
                        SELECT s.*, c.user_id as coach_user_id, u.username as learner_name, u2.username as coach_name,
                               u.email as learner_email, u2.email as coach_email
                        FROM Sessions s 
                        JOIN Coaches c ON s.coach_id = c.coach_id
                        JOIN Users u ON s.learner_id = u.user_id
                        JOIN Users u2 ON c.user_id = u2.user_id
                        WHERE s.session_id = ?
                    ");
                    if (!$stmt->execute([$_POST['session_id']])) {
                        throw new Exception('Failed to fetch session details');
                    }
                    $session = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$session) {
                        throw new Exception('Session not found');
                    }

                    // Check if session is already completed or cancelled
                    if ($session['status'] === 'completed' || $session['status'] === 'cancelled') {
                        throw new Exception('Cannot reschedule a completed or cancelled session');
                    }
                    
                    // Convert IDs to integers for comparison
                    $learner_id = (int)$session['learner_id'];
                    $coach_user_id = (int)$session['coach_user_id'];
                    $current_user_id = (int)$user_id;
                    
                    // Check if user has permission (either learner or coach)
                    if ($learner_id !== $current_user_id && $coach_user_id !== $current_user_id) {
                        throw new Exception(
                            'Permission denied. You must be either the learner or coach for this session.'
                        );
                    }

                    // Determine requester role and recipient
                    $is_learner_request = ($current_user_id === $learner_id);
                    $recipient_id = $is_learner_request ? $coach_user_id : $learner_id;
                    
                    // Check if the requested time is valid
                    $new_time = new DateTime($_POST['new_time']);
                    $now = new DateTime();
                    if ($new_time <= $now) {
                        throw new Exception('The requested time must be in the future');
                    }
                    
                    // Check if a reschedule request already exists for this session
                    $stmt = $pdo->prepare("
                        SELECT * FROM RescheduleRequests
                        WHERE session_id = ? AND status = 'pending'
                    ");
                    $stmt->execute([$_POST['session_id']]);
                    $existing_request = $stmt->fetch();
                    
                    if ($existing_request) {
                        throw new Exception('A rescheduling request is already pending for this session');
                    }
                    
                    // Check if time slot is available
                    $new_time_formatted = $new_time->format('Y-m-d H:i:s');
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) as slot_count
                        FROM CoachTimeSlots
                        WHERE coach_id = ? 
                        AND start_time = ?
                        AND status = 'available'
                    ");
                    $stmt->execute([$session['coach_id'], $new_time_formatted]);
                    $slot_available = ($stmt->fetch()['slot_count'] > 0);
                    
                    // Insert the reschedule request
                    $pdo->beginTransaction();
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO RescheduleRequests
                        (session_id, requester_id, new_time, reason, status, created_at)
                        VALUES (?, ?, ?, ?, 'pending', NOW())
                    ");
                    $stmt->execute([
                        $_POST['session_id'],
                        $current_user_id,
                        $new_time_formatted,
                        $_POST['reason']
                    ]);
                    
                    $request_id = $pdo->lastInsertId();
                    
                    // Create a notification for the other party
                    $notification_text = sprintf(
                        "%s has requested to reschedule your session on %s to %s.",
                        $is_learner_request ? $session['learner_name'] : $session['coach_name'],
                        date('M j, Y g:i A', strtotime($session['scheduled_time'])),
                        date('M j, Y g:i A', strtotime($new_time_formatted))
                    );
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO Notifications
                        (user_id, title, message, link, is_read, created_at)
                        VALUES (?, 'Session Reschedule Request', ?, ?, 0, NOW())
                    ");
                    $stmt->execute([
                        $recipient_id,
                        $notification_text,
                        "/pages/view-session.php?id={$_POST['session_id']}"
                    ]);
                    
                    $pdo->commit();
                    
                    $response['success'] = true;
                    $response['message'] = 'Reschedule request submitted successfully';
                    $response['slot_available'] = $slot_available;
                    
                    if (!$slot_available) {
                        $response['message'] .= ' Note: The requested time is not currently available in the coach\'s schedule. The coach will need to create this time slot if they approve.';
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $response['success'] = false;
                    $response['message'] = public_error($e);
                    error_log('Error requesting reschedule: ' . $e->getMessage());
                }
                break;
                
            case 'respond_reschedule':
                if (!isset($_POST['request_id'], $_POST['response'])) {
                    throw new Exception('Missing required parameters');
                }

                try {
                    require_once __DIR__ . '/../includes/slot_functions.php';
                    $stmt = $pdo->prepare("SELECT s.coach_id FROM RescheduleRequests r JOIN Sessions s ON r.session_id = s.session_id WHERE r.request_id = ?");
                    $stmt->execute([$_POST['request_id']]);
                    $locked_coach = (int) $stmt->fetchColumn();

                    // Start transaction
                    $pdo->beginTransaction();
                    lock_coach($pdo, $locked_coach);

                    // Get the reschedule request
                    $stmt = $pdo->prepare("
                        SELECT r.*, s.coach_id, s.learner_id, s.scheduled_time as original_time,
                               c.user_id as coach_user_id,
                               u1.username as requester_name,
                               u2.username as recipient_name
                        FROM RescheduleRequests r
                        JOIN Sessions s ON r.session_id = s.session_id
                        JOIN Coaches c ON s.coach_id = c.coach_id
                        JOIN Users u1 ON r.requester_id = u1.user_id
                        JOIN Users u2 ON (
                            CASE WHEN r.requester_id = s.learner_id THEN c.user_id
                                 ELSE s.learner_id
                            END
                        ) = u2.user_id
                        WHERE r.request_id = ? FOR UPDATE
                    ");
                    $stmt->execute([$_POST['request_id']]);
                    $request = $stmt->fetch();
                    
                    if (!$request) {
                        throw new Exception('Reschedule request not found');
                    }
                    
                    // Check if the request is still pending
                    if ($request['status'] !== 'pending') {
                        throw new Exception('This request has already been processed');
                    }
                    
                    // Check if current user is authorized to respond
                    $recipient_id = ($request['requester_id'] == $request['learner_id'])
                        ? $request['coach_user_id']
                        : $request['learner_id'];
                        
                    if ($user_id != $recipient_id) {
                        throw new Exception('You are not authorized to respond to this request');
                    }
                    
                    // Update the request status
                    $new_status = ($_POST['response'] === 'approve') ? 'approved' : 'rejected';
                    $stmt = $pdo->prepare("
                        UPDATE RescheduleRequests
                        SET status = ?, responded_at = NOW()
                        WHERE request_id = ?
                    ");
                    $stmt->execute([$new_status, $_POST['request_id']]);
                    
                    // If approved, update the session
                    if ($new_status === 'approved') {
                        // Throws if the new time is taken or past; the rollback leaves the request pending
                        assert_can_move_session($pdo, (int) $request['session_id'], $request['new_time']);

                        // Handle the time slot - free up the old slot
                        $stmt = $pdo->prepare("
                            UPDATE CoachTimeSlots
                            SET status = 'available'
                            WHERE coach_id = ? AND start_time = ? AND status = 'booked'
                        ");
                        $stmt->execute([$request['coach_id'], $request['original_time']]);
                        
                        // Check if the new slot exists and is available
                        $stmt = $pdo->prepare("
                            SELECT slot_id FROM CoachTimeSlots
                            WHERE coach_id = ? AND start_time = ? AND status = 'available'
                            LIMIT 1
                        ");
                        $stmt->execute([$request['coach_id'], $request['new_time']]);
                        $new_slot = $stmt->fetch();
                        
                        // If a slot exists, mark it as booked
                        if ($new_slot) {
                            $stmt = $pdo->prepare("
                                UPDATE CoachTimeSlots
                                SET status = 'booked'
                                WHERE slot_id = ?
                            ");
                            $stmt->execute([$new_slot['slot_id']]);
                        }
                        
                        // Update the session scheduled time
                        $stmt = $pdo->prepare("
                            UPDATE Sessions
                            SET scheduled_time = ?
                            WHERE session_id = ?
                        ");
                        $stmt->execute([$request['new_time'], $request['session_id']]);
                    }
                    
                    // Create notification for the requester
                    $notification_text = sprintf(
                        "%s has %s your request to reschedule the session to %s.",
                        $request['recipient_name'],
                        ($new_status === 'approved') ? 'approved' : 'declined',
                        date('M j, Y g:i A', strtotime($request['new_time']))
                    );
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO Notifications
                        (user_id, title, message, link, is_read, created_at)
                        VALUES (?, ?, ?, ?, 0, NOW())
                    ");
                    $stmt->execute([
                        $request['requester_id'],
                        'Reschedule Request ' . ucfirst($new_status),
                        $notification_text,
                        "/pages/view-session.php?id={$request['session_id']}"
                    ]);
                    
                    $pdo->commit();
                    
                    $response['success'] = true;
                    $response['message'] = 'Reschedule request ' . ($new_status === 'approved' ? 'approved' : 'rejected') . ' successfully';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $response['success'] = false;
                    $response['message'] = public_error($e);
                    error_log('Error responding to reschedule request: ' . $e->getMessage());
                }
                break;
                
            case 'submit_inquiry':
                try {
                    // Validate input
                    if (empty($_POST['coach_id']) || empty($_POST['message'])) {
                        throw new Exception('All fields are required');
                    }
                    
                    // Insert inquiry
                    $stmt = $pdo->prepare("
                        INSERT INTO ServiceInquiries 
                        (user_id, coach_id, message, status) 
                        VALUES (?, ?, ?, 'pending')
                    ");
                    if (!$stmt->execute([$user_id, $_POST['coach_id'], $_POST['message']])) {
                        throw new Exception('Failed to submit inquiry');
                    }
                    
                    $response['success'] = true;
                    $response['message'] = 'Inquiry submitted successfully';
                } catch (Exception $e) {
                    $response['message'] = public_error($e);
                }
                break;
                
            case 'convert_inquiry':
                try {
                    // Validate input
                    if (empty($_POST['inquiry_id']) || empty($_POST['scheduled_time'])) {
                        throw new Exception('All fields are required');
                    }
                    
                    $when = strtotime((string) $_POST['scheduled_time']);
                    if ($when === false || $when <= time()) {
                        throw new Exception('Pick a date and time in the future');
                    }

                    require_once __DIR__ . '/../includes/slot_functions.php';
                    $stmt = $pdo->prepare('SELECT coach_id FROM Coaches WHERE user_id = ?');
                    $stmt->execute([$user_id]);
                    $pdo->beginTransaction();
                    lock_coach($pdo, (int) $stmt->fetchColumn());

                    // Get inquiry details
                    // Only the coach the inquiry was sent to may convert it
                    $stmt = $pdo->prepare("
                        SELECT si.* FROM ServiceInquiries si
                        JOIN Coaches c ON c.coach_id = si.coach_id
                        WHERE si.inquiry_id = ? AND c.user_id = ? FOR UPDATE
                    ");
                    $stmt->execute([$_POST['inquiry_id'], $user_id]);
                    $inquiry = $stmt->fetch();
                    
                    if (!$inquiry) {
                        throw new Exception('Inquiry not found');
                    }
                    if (!in_array($inquiry['status'], ['pending', 'accepted'], true)) {
                        throw new Exception('This inquiry is already closed');
                    }
                    $start = new DateTimeImmutable(date('Y-m-d H:i:s', $when));
                    if (overlaps_busy($start, $start->modify('+60 minutes'), coach_busy_times($pdo, (int) $inquiry['coach_id'], true))) {
                        throw new Exception('You already have a booking at that time. Pick another time.');
                    }
                    
                    // Create session
                    $stmt = $pdo->prepare("
                        INSERT INTO Sessions 
                        (inquiry_id, learner_id, coach_id, tier_id, scheduled_time, duration, status) 
                        VALUES (?, ?, ?, ?, ?, 60, 'scheduled')
                    ");
                    if (!$stmt->execute([
                        $_POST['inquiry_id'],
                        $inquiry['user_id'],
                        $inquiry['coach_id'],
                        $inquiry['tier_id'],
                        date('Y-m-d H:i:s', $when)
                    ])) {
                        throw new Exception('Failed to create session');
                    }
                    // Read the new id now: the UPDATE below would reset it
                    $session_id = $pdo->lastInsertId();
                    
                    // Update inquiry status
                    $stmt = $pdo->prepare("
                        UPDATE ServiceInquiries 
                        SET status = 'completed' 
                        WHERE inquiry_id = ?
                    ");
                    if (!$stmt->execute([$_POST['inquiry_id']])) {
                        throw new Exception('Failed to update inquiry status');
                    }
                    $pdo->commit();
                    
                    // Create notifications
                    $stmt = $pdo->prepare("
                        SELECT s.scheduled_time, s.learner_id, c.user_id as coach_user_id,
                               learner.username as learner_name, coach.username as coach_name,
                               t.name as tier_name
                        FROM Sessions s
                        JOIN Users learner ON s.learner_id = learner.user_id
                        JOIN Coaches c ON s.coach_id = c.coach_id
                        JOIN Users coach ON c.user_id = coach.user_id
                        LEFT JOIN ServiceTiers t ON s.tier_id = t.tier_id
                        WHERE s.session_id = ?
                    ");
                    $stmt->execute([$session_id]);
                    $session_info = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($session_info) {
                        // Create formatted date/time for notifications
                        $session_date = date('l, F j, Y', strtotime($session_info['scheduled_time']));
                        $session_time = date('g:i A', strtotime($session_info['scheduled_time']));
                        $service_info = !empty($session_info['tier_name']) ? " ({$session_info['tier_name']})" : "";
                        
                        // Notify the learner
                        $title = "Session Scheduled from Inquiry";
                        $message = "Your inquiry has been converted to a session with {$session_info['coach_name']}{$service_info} scheduled for {$session_date} at {$session_time}";
                        $link = "view-session.php?id={$session_id}";
                        createNotification($pdo, $session_info['learner_id'], $title, $message, $link, 'session');
                    }
                    
                    $response['success'] = true;
                    $response['message'] = 'Session created successfully';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $response['message'] = public_error($e);
                }
                break;
                
            default:
                throw new Exception('Invalid action');
        }
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $response['success'] = false;
        $response['message'] = public_error($e);
        error_log('Error in sessions.php: ' . $e->getMessage());
    }
    
    echo json_encode($response);
    exit;
}

// Get user's sessions
$query = $is_coach 
    ? "SELECT s.*, u.username as learner_name, st.name as tier_name, st.price 
       FROM Sessions s 
       JOIN Users u ON s.learner_id = u.user_id 
       LEFT JOIN ServiceTiers st ON s.tier_id = st.tier_id 
       WHERE s.coach_id = ?"
    : "SELECT s.*, u.username as coach_name, st.name as tier_name, st.price 
       FROM Sessions s 
       JOIN Coaches c ON s.coach_id = c.coach_id 
       JOIN Users u ON c.user_id = u.user_id 
       LEFT JOIN ServiceTiers st ON s.tier_id = st.tier_id 
       WHERE s.learner_id = ?";

$stmt = $pdo->prepare($query);
$stmt->execute([$is_coach ? $coach_id : $user_id]);
$sessions = $stmt->fetchAll();

// Get user's inquiries
try {
    if ($is_coach) {
        // Get inquiries for coach
        $stmt = $pdo->prepare("
            SELECT i.*, u.username 
            FROM ServiceInquiries i
            JOIN Users u ON i.user_id = u.user_id
            WHERE i.coach_id = (
                SELECT coach_id FROM Coaches WHERE user_id = ?
            )
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([$user_id]);
    } else {
        // Get inquiries for learner
        $stmt = $pdo->prepare("
            SELECT i.*, u.username 
            FROM ServiceInquiries i
            JOIN Coaches c ON i.coach_id = c.coach_id
            JOIN Users u ON c.user_id = u.user_id
            WHERE i.user_id = ?
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([$user_id]);
    }
    $inquiries = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Error fetching inquiries: ' . $e->getMessage());
    $inquiries = [];
}

// Include the header
include __DIR__ . '/../includes/header.php';
?>

<!-- Main Content -->
<div class="container mt-4">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?= htmlspecialchars($_SESSION['success_message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <?= htmlspecialchars($_SESSION['error_message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h1 class="fs-2 fw-bold mb-0"><?= $is_coach ? 'My Teaching Sessions' : 'My Learning Sessions' ?></h1>
    <?php if (!$is_coach): ?>
        <a href="coach-search.php" class="btn btn-primary d-flex align-items-center">
            <i class="bi bi-calendar-plus me-2"></i> Schedule New Session
        </a>
        <?php endif; ?>
        </div>
    
    <!-- Quick Actions Dashboard -->
    <div class="row g-4 mb-4">
        <!-- Upcoming Sessions Card -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
        <div class="card-body">
                    <div class="d-flex align-items-center mb-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3">
                            <i class="bi bi-calendar-event text-primary fs-4"></i>
                        </div>
                        <div>
                            <h5 class="card-title mb-0">Upcoming Sessions</h5>
                            <?php
                            $upcoming_count = 0;
                            foreach ($sessions as $session) {
                                if ($session['status'] === 'scheduled' && strtotime($session['scheduled_time']) > time()) {
                                    $upcoming_count++;
                                }
                            }
                            ?>
                            <span class="text-muted"><?= $upcoming_count ?> scheduled</span>
                        </div>
                    </div>
                    <?php
                    // Get next upcoming session
                    $next_session = null;
                    $current_time = time();
                    foreach ($sessions as $session) {
                        if ($session['status'] === 'scheduled' && strtotime($session['scheduled_time']) > $current_time) {
                            if (!$next_session || strtotime($session['scheduled_time']) < strtotime($next_session['scheduled_time'])) {
                                $next_session = $session;
                            }
                        }
                    }
                    
                    if ($next_session):
                    ?>
                    <div class="border-start border-4 border-primary ps-3">
                        <div class="small text-muted">Next Session</div>
                        <div class="fw-bold"><?= htmlspecialchars(display_name($is_coach ? $next_session['learner_name'] : $next_session['coach_name'])) ?></div>
                        <div><?= date('l, M j', strtotime($next_session['scheduled_time'])) ?></div>
                        <div><?= date('g:i A', strtotime($next_session['scheduled_time'])) ?></div>
                    </div>
                                <?php else: ?>
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-2"></i> No upcoming sessions scheduled.
                        <?php if (!$is_coach): ?>
                        <a href="coach-search.php" class="alert-link d-block mt-2">Find a coach to schedule one</a>
                                <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    </div>
                        </div>
                    </div>
        
        <!-- Completed Sessions Card -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-3">
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3">
                            <i class="bi bi-check-circle text-success fs-4"></i>
                        </div>
                        <div>
                            <h5 class="card-title mb-0">Completed</h5>
                            <?php
                            $completed_count = 0;
                            foreach ($sessions as $session) {
                                if ($session['status'] === 'completed') {
                                    $completed_count++;
                                }
                            }
                            ?>
                            <span class="text-muted"><?= $completed_count ?> sessions</span>
                        </div>
                    </div>
                    <div class="progress" style="height: 10px;">
                        <?php
                        $total_sessions = count($sessions);
                        $completion_percentage = $total_sessions > 0 ? ($completed_count / $total_sessions) * 100 : 0;
                        ?>
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?= $completion_percentage ?>%"></div>
                    </div>
                    <div class="small text-muted mt-2">
                        <?= $completion_percentage > 0 ? number_format($completion_percentage) . '% completion rate' : 'No sessions completed yet' ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Links Card -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-3">
                        <div class="rounded-circle bg-info bg-opacity-10 p-3 me-3">
                            <i class="bi bi-lightning-charge text-info fs-4"></i>
                        </div>
                        <div>
                            <h5 class="card-title mb-0">Quick Actions</h5>
                        </div>
                    </div>
                    <div class="d-grid gap-2">
                        <?php if (!$is_coach): ?>
                        <a href="coach-search.php" class="btn btn-outline-primary">
                            <i class="bi bi-search me-2"></i> Find a Coach
                        </a>
                        <a href="book.php" class="btn btn-outline-success">
                            <i class="bi bi-calendar-plus me-2"></i> Book a Session
                        </a>
                                <?php else: ?>
                        <a href="edit-coach-availability.php" class="btn btn-outline-primary">
                            <i class="bi bi-clock me-2"></i> Update Availability
                        </a>
                        <a href="edit-coach-profile.php" class="btn btn-outline-success">
                            <i class="bi bi-person-gear me-2"></i> Edit Profile
                        </a>
                                <?php endif; ?>
                        </div>
                    </div>
                </div>
        </div>
    </div>

    <!-- Sessions List -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-primary text-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="card-title mb-0"><i class="bi bi-clock-history me-2"></i>Session History</h5>
            <div class="btn-group flex-wrap">
                <button type="button" class="btn btn-light filter-btn active" data-filter="all" onclick="filterSessions('all'); return false;">All</button>
                <button type="button" class="btn btn-light filter-btn" data-filter="scheduled" onclick="filterSessions('scheduled'); return false;">Scheduled</button>
                <button type="button" class="btn btn-light filter-btn" data-filter="completed" onclick="filterSessions('completed'); return false;">Completed</button>
                <button type="button" class="btn btn-light filter-btn" data-filter="cancelled" onclick="filterSessions('cancelled'); return false;">Cancelled</button>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th><?= $is_coach ? 'Learner' : 'Coach' ?></th>
                            <th>Service Tier</th>
                            <th>Date & Time</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sessions)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4">
                                <div class="text-muted">
                                    <i class="bi bi-calendar-x fs-1 d-block mb-3"></i>
                                    <p>No sessions found.</p>
                                    <?php if (!$is_coach): ?>
                                    <a href="coach-search.php" class="btn btn-primary mt-2">
                                        <i class="bi bi-search me-2"></i> Find a Coach
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        
                        <?php 
                        // Get pending reschedule requests for these sessions
                        $session_ids = array_column($sessions, 'session_id');
                        $pending_requests = [];
                        
                        if (!empty($session_ids)) {
                            $placeholders = implode(',', array_fill(0, count($session_ids), '?'));
                            $stmt = $pdo->prepare("
                                SELECT r.*, u.username as requester_name
                                FROM RescheduleRequests r
                                JOIN Users u ON r.requester_id = u.user_id
                                WHERE r.session_id IN ($placeholders)
                                AND r.status = 'pending'
                            ");
                            $stmt->execute($session_ids);
                            
                            while ($request = $stmt->fetch()) {
                                $pending_requests[$request['session_id']] = $request;
                            }
                        }
                        ?>
                        
                        <?php foreach ($sessions as $session): 
                            $has_pending_request = isset($pending_requests[$session['session_id']]);
                            $is_requester = $has_pending_request && $pending_requests[$session['session_id']]['requester_id'] == $user_id;
                        ?>
                        <tr data-status="<?= strtolower($session['status']) ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <?php
                                    $name = display_name($is_coach ? $session['learner_name'] : $session['coach_name']);
                                    $initial = strtoupper(substr($name, 0, 1));
                                    ?>
                                    <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 40px; height: 40px;">
                                        <?= htmlspecialchars($initial) ?>
                                    </div>
                                    <div>
                                        <?= htmlspecialchars($name) ?>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($session['tier_name'] ?? 'Session') ?></td>
                            <td>
                                <div class="d-flex flex-column">
                                    <span><?= date('M j, Y', strtotime($session['scheduled_time'])) ?></span>
                                    <small class="text-muted"><?= date('g:i A', strtotime($session['scheduled_time'])) ?></small>
                                    
                                    <?php if ($has_pending_request): ?>
                                    <div class="mt-1">
                                        <?php if ($is_requester): ?>
                                        <span class="badge bg-warning text-dark">
                                            <i class="bi bi-clock-history me-1"></i> Reschedule Pending
                                        </span>
                                        <?php else: ?>
                                        <a class="btn btn-sm btn-warning" href="view-session.php?id=<?= (int) $session['session_id'] ?>">
                                            <i class="bi bi-clock-history me-1"></i> Reschedule Request
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><strong><?= $session['price'] !== null ? '€' . number_format($session['price'], 2) : '' ?></strong></td>
                            <td>
                                <span class="badge bg-<?= 
                                    $session['status'] === 'completed' ? 'success' : 
                                    ($session['status'] === 'cancelled' ? 'danger' : 'primary') 
                                ?>">
                                    <?= ucfirst($session['status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <?php 
                                    // Get session time and current time for comparison
                                    $session_time = new DateTime($session['scheduled_time']);
                                    $current_time = new DateTime();
                                    $session_passed = $current_time > $session_time;
                                    
                                    if (strtolower($session['status']) === 'scheduled'): 
                                    ?>
                                        
                                        <?php if ($session_passed): // Only show complete button if session time has passed ?>
                                        <button class="btn btn-sm btn-outline-success complete-session" data-session-id="<?= $session['session_id'] ?>" onclick="handleCompleteSession(<?= $session['session_id'] ?>); return false;">
                                            <i class="bi bi-check-circle me-1"></i> Complete
                                </button>
                                        <?php endif; ?>
                                        
                                        <?php if (!$has_pending_request): // Only show reschedule if no pending request ?>
                                        <button class="btn btn-sm btn-outline-primary reschedule-session" data-session-id="<?= $session['session_id'] ?>" onclick="handleRescheduleSession(<?= $session['session_id'] ?>); return false;">
                                            <i class="bi bi-calendar-week me-1"></i> Reschedule
                                </button>
                                <?php endif; ?>
                                        
                                        <button class="btn btn-sm btn-outline-danger cancel-session" data-session-id="<?= $session['session_id'] ?>" onclick="handleCancelSession(<?= $session['session_id'] ?>); return false;">
                                            <i class="bi bi-x-circle me-1"></i> Cancel
                                        </button>
                                        
                                    <?php elseif (strtolower($session['status']) === 'completed' && !$is_coach): ?>
                                        <a href="view-session.php?id=<?= (int) $session['session_id'] ?>#review" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-star me-1"></i> Review
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="view-session.php?id=<?= $session['session_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye me-1"></i> Details
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Service Inquiries -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-primary text-white py-3">
            <h5 class="card-title mb-0"><i class="bi bi-chat-left-dots me-2"></i>Service Inquiries</h5>
        </div>
        <div class="card-body">
            <?php if (!$is_coach): ?>
            <p class="text-muted">To ask a coach something, open their profile and send a message.</p>
            <?php endif; ?>
            
            <!-- Inquiry List -->
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th><?= $is_coach ? 'Learner' : 'Coach' ?></th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($inquiries)): ?>
                        <tr>
                            <td colspan="4" class="text-center py-4">
                                <div class="text-muted">
                                    <i class="bi bi-chat-square-text fs-1 d-block mb-3"></i>
                                    <p>No inquiries found.</p>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($inquiries as $inquiry): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <?php
                                    $initial = strtoupper(substr(display_name($inquiry['username']), 0, 1));
                                    ?>
                                    <div class="bg-secondary text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 40px; height: 40px;">
                                        <?= htmlspecialchars($initial) ?>
                                    </div>
                                    <div>
                                        <?= htmlspecialchars(display_name($inquiry['username'])) ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="text-truncate" style="max-width: 250px;">
                                    <?= htmlspecialchars($inquiry['message']) ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-<?= 
                                    $inquiry['status'] === 'pending' ? 'warning' : 
                                    ($inquiry['status'] === 'accepted' ? 'success' : 
                                    ($inquiry['status'] === 'rejected' ? 'danger' : 'primary')) 
                                ?>">
                                    <?= ucfirst($inquiry['status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-column">
                                    <span><?= date('M j, Y', strtotime($inquiry['created_at'])) ?></span>
                                    <small class="text-muted"><?= date('g:i A', strtotime($inquiry['created_at'])) ?></small>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!$is_coach): ?>
<!-- Rating Modal -->
<div class="modal fade" id="ratingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Rate Your Session</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="ratingForm">
                    <input type="hidden" id="session_id_rating" name="session_id">
                    <div class="mb-3">
                        <label class="form-label">Rating</label>
                        <div class="rating-stars mb-3">
                            <i class="bi bi-star-fill fs-3 text-warning" data-rating="1"></i>
                            <i class="bi bi-star-fill fs-3 text-warning" data-rating="2"></i>
                            <i class="bi bi-star-fill fs-3 text-warning" data-rating="3"></i>
                            <i class="bi bi-star-fill fs-3 text-warning" data-rating="4"></i>
                            <i class="bi bi-star-fill fs-3 text-warning" data-rating="5"></i>
                        </div>
                        <input type="hidden" id="rating_value" name="rating" required>
                    </div>
                    <div class="mb-3">
                        <label for="feedback" class="form-label">Feedback (Optional)</label>
                        <textarea class="form-control" id="feedback" name="feedback" rows="3"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="submitRating">Submit Rating</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Add this right before the closing body tag -->
<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
</script>

<!-- Reschedule Modal -->
<div class="modal fade" id="rescheduleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Request Reschedule</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="rescheduleForm">
                    <input type="hidden" id="reschedule_session_id" name="session_id">
                    
                    <div class="mb-3">
                        <label for="new_date" class="form-label">New Date</label>
                        <input type="date" class="form-control" id="new_date" min="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="new_time" class="form-label">New Time</label>
                        <input type="time" class="form-control" id="new_time" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="reschedule_reason" class="form-label">Reason for Rescheduling</label>
                        <textarea class="form-control" id="reschedule_reason" rows="3" required 
                                  placeholder="Please provide a reason for rescheduling this session"></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle-fill me-2"></i>
                        Your request will be sent to the other party for approval. 
                        The session will only be rescheduled if they accept your request.
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="submitRescheduleBtn">Submit Request</button>
            </div>
        </div>
    </div>
</div>

<!-- Add reschedule JavaScript functionality -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Session page initialized');
});

// Direct function implementations for the onclick handlers
function filterSessions(filter) {
    console.log('Filtering sessions by:', filter);
    
    // Remove active class from all filter buttons
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Add active class to clicked button
    document.querySelector(`.filter-btn[data-filter="${filter}"]`).classList.add('active');
    
    // Get all session rows
    const rows = document.querySelectorAll('tr[data-status]');
    console.log('Found ' + rows.length + ' rows to filter');
    
    let visibleCount = 0;
    
    // Show/hide rows based on filter
    rows.forEach(row => {
        const status = row.getAttribute('data-status');
        if (filter === 'all' || status === filter) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });
    
    console.log(visibleCount + ' rows displayed after filtering');
}

function handleCompleteSession(sessionId) {
    console.log('Complete button clicked for session ID:', sessionId);
    
    // Check if the session time has passed (should already be validated by PHP)
    
    // Show the rating modal if it exists
    const ratingModal = document.getElementById('ratingModal');
    if (ratingModal) {
        // Set the session ID in the form
        document.getElementById('session_id_rating').value = sessionId;
                        
        // Show the modal using Bootstrap
        const modal = new bootstrap.Modal(ratingModal);
        modal.show();
            } else {
        if (confirm('Are you sure you want to mark this session as completed?')) {
            submitUpdateStatus(sessionId, 'completed');
                    }
    }
}

function handleRescheduleSession(sessionId) {
    console.log('Reschedule button clicked for session ID:', sessionId);
    
    // Set the session ID in the reschedule form
    const sessionIdInput = document.getElementById('reschedule_session_id');
    if (sessionIdInput) {
        sessionIdInput.value = sessionId;
    }
    
    // Reset the form fields
    const newDateInput = document.getElementById('new_date');
    const newTimeInput = document.getElementById('new_time');
    const reasonInput = document.getElementById('reschedule_reason');
    
    if (newDateInput) newDateInput.value = '';
    if (newTimeInput) newTimeInput.value = '';
    if (reasonInput) reasonInput.value = '';
    
    // Get the reschedule modal element
    const rescheduleModal = document.getElementById('rescheduleModal');
    if (rescheduleModal) {
        // Show the modal using Bootstrap
        const modal = new bootstrap.Modal(rescheduleModal);
        modal.show();
    } else {
        alert('Error: Reschedule modal not found!');
    }
}

function handleCancelSession(sessionId) {
    console.log('Cancel button clicked for session ID:', sessionId);
    
    if (confirm('Are you sure you want to cancel this session?')) {
        submitUpdateStatus(sessionId, 'cancelled');
    }
    }
    
function submitUpdateStatus(sessionId, status, rating, feedback) {
    // Create form data for the AJAX request
    const formData = new FormData();
    formData.append('action', 'update_status');
    formData.append('csrf_token', CSRF_TOKEN);
    formData.append('session_id', sessionId);
    formData.append('status', status);
    
    if (rating) {
        formData.append('rating', rating);
    }
    
    if (feedback) {
        formData.append('feedback', feedback);
    }
    
    // Add a loading indicator
    const loadingDiv = document.createElement('div');
    loadingDiv.style.position = 'fixed';
    loadingDiv.style.top = '0';
    loadingDiv.style.left = '0';
    loadingDiv.style.width = '100%';
    loadingDiv.style.height = '100%';
    loadingDiv.style.backgroundColor = 'rgba(0,0,0,0.5)';
    loadingDiv.style.display = 'flex';
    loadingDiv.style.justifyContent = 'center';
    loadingDiv.style.alignItems = 'center';
    loadingDiv.style.zIndex = '9999';
    loadingDiv.innerHTML = '<div class="spinner-border text-light" role="status"><span class="visually-hidden">Loading...</span></div>';
    document.body.appendChild(loadingDiv);
                    
    // Send the AJAX request
    fetch(window.location.pathname, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.json();
    })
    .then(result => {
        // Remove loading indicator
        document.body.removeChild(loadingDiv);
        
        if (result.success) {
            alert(result.message || 'Session status updated successfully!');
            location.reload();
            } else {
            alert(result.message || 'Error updating session status');
                }
    })
    .catch(error => {
        // Remove loading indicator
        if (document.body.contains(loadingDiv)) {
            document.body.removeChild(loadingDiv);
        }
        
        console.error('Error:', error);
        alert('Error updating session: ' + error.message);
        });
    }
    
// Setup event listeners when the DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Handle rating submission from the modal
    const submitRatingBtn = document.getElementById('submitRating');
    if (submitRatingBtn) {
        submitRatingBtn.addEventListener('click', function() {
            const sessionId = document.getElementById('session_id_rating').value;
            const rating = document.getElementById('rating_value').value;
            const feedback = document.getElementById('feedback')?.value || '';
            
            if (!rating) {
                alert('Please select a rating');
                return;
            }
            
            // Hide the modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('ratingModal'));
            if (modal) {
                modal.hide();
            }
            
            // Submit the completion request with rating
            submitUpdateStatus(sessionId, 'completed', rating, feedback);
        });
    }
    
    // Setup star rating in the modal
    const ratingStars = document.querySelectorAll('.rating-stars i');
    if (ratingStars.length > 0) {
        ratingStars.forEach(star => {
            star.addEventListener('click', function() {
                const rating = this.dataset.rating;
                document.getElementById('rating_value').value = rating;
                
                // Update visual state of stars
                ratingStars.forEach(s => {
                    if (s.dataset.rating <= rating) {
                        s.classList.add('text-warning');
                    } else {
                        s.classList.remove('text-warning');
                    }
                });
            });
        });
    }
    
    // Handle reschedule form submission
    const submitRescheduleBtn = document.getElementById('submitRescheduleBtn');
    if (submitRescheduleBtn) {
        submitRescheduleBtn.addEventListener('click', function() {
            const form = document.getElementById('rescheduleForm');
            if (!form) {
                alert('Error: Form not found!');
                return;
            }
            
            const sessionId = document.getElementById('reschedule_session_id').value;
            const newDate = document.getElementById('new_date').value;
            const newTime = document.getElementById('new_time').value;
            const reason = document.getElementById('reschedule_reason').value;
            
            // Validate inputs
            if (!newDate) {
                alert('Please select a date');
                return;
            }
            
            if (!newTime) {
                alert('Please select a time');
                return;
            }
            
            if (!reason) {
                alert('Please provide a reason for rescheduling');
                return;
            }
            
            // Combine date and time
            const newDateTime = `${newDate}T${newTime}:00`;
            
            // Create form data for the AJAX request
            const formData = new FormData();
            formData.append('action', 'request_reschedule');
            formData.append('csrf_token', CSRF_TOKEN);
            formData.append('session_id', sessionId);
            formData.append('new_time', newDateTime);
            formData.append('reason', reason);
            
            // Add a loading indicator
            const submitButton = submitRescheduleBtn;
            const originalText = submitButton.innerHTML;
            submitButton.disabled = true;
            submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Submitting...';
                
            // Send the AJAX request
            fetch(window.location.pathname, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(result => {
                // Reset button state
                submitButton.disabled = false;
                submitButton.innerHTML = originalText;
                
                if (result.success) {
                    // Hide the modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('rescheduleModal'));
                    if (modal) {
                        modal.hide();
                    }
                    
                    alert(result.message || 'Reschedule request submitted successfully!');
        
                    // Reload the page
        setTimeout(function() {
                        location.reload();
                    }, 1000);
                } else {
                    alert(result.message || 'Error submitting reschedule request');
                }
            })
            .catch(error => {
                // Reset button state
                submitButton.disabled = false;
                submitButton.innerHTML = originalText;
                
                console.error('Error:', error);
                alert('Error submitting reschedule request: ' + error.message);
            });
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?> 