<?php
session_start();
require __DIR__ . '/../includes/db_connection.php';
require __DIR__ . '/../includes/upload_functions.php';
require_once __DIR__ . '/../includes/validation_functions.php';

// Redirect if not logged in
if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user information
$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? '';
$email = $_SESSION['email'] ?? '';
$user_type = $_SESSION['user_type'] ?? 'regular';
$is_coach = ($user_type === 'business');

// Initialize variables
$success_message = '';
$error_message = '';
$user = null;
$coach = null;
$is_verified_customer = false;

// Fetch user data
try {
    $stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // If the user is a coach, get coach details
    if ($is_coach) {
        $stmt = $pdo->prepare("SELECT * FROM Coaches WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $coach = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Check if user is a verified customer (has completed sessions)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as completed_sessions 
        FROM Sessions 
        WHERE learner_id = ? AND status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $is_verified_customer = ($result['completed_sessions'] > 0);
    
    // Get count of pending insight requests if user is a verified customer
    if ($is_verified_customer) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as pending_count 
            FROM CustomerInsightRequests 
            WHERE verified_customer_id = ? AND status = 'pending'
        ");
        $stmt->execute([$user_id]);
        $pending_request_count = $stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $error_message = public_error($e);
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Basic profile update
    if (isset($_POST['update_profile'])) {
        $new_username = trim($_POST['username']);
        $new_bio = trim($_POST['bio']);
        
        try {
            // A new name must pass the same checks as at registration
            if ($new_username !== $user['username']) {
                if (!isValidUsername($new_username)) {
                    throw new Exception('Username must be 3 to 30 characters: letters, numbers, underscores and hyphens only.');
                }
                $stmt = $pdo->prepare("SELECT user_id FROM Users WHERE username = ? AND user_id != ?");
                $stmt->execute([$new_username, $user_id]);
                if ($stmt->fetch()) {
                    throw new Exception('That username is already taken.');
                }
            }

            // Update user information
            $stmt = $pdo->prepare("UPDATE Users SET username = ?, bio = ? WHERE user_id = ?");
            $stmt->execute([$new_username, $new_bio, $user_id]);
            
            // Update session variables
            $_SESSION['username'] = $new_username;
            
            $success_message = "Profile updated successfully!";
            
            // Refresh user data
            $stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($is_coach) {
                $stmt = $pdo->prepare("SELECT * FROM Coaches WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $coach = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } catch (Exception $e) {
            $error_message = public_error($e);
        }
    }
    
    // Password change
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        if (!password_verify($current_password, $user['password_hash'])) {
            $error_message = "Current password is incorrect.";
        } elseif ($new_password !== $confirm_password) {
            $error_message = "New passwords do not match.";
        } elseif (is_published_password($new_password)) {
            $error_message = 'That password is published with the demo. Please choose a different one.';
        } elseif (strlen($new_password) < 8) {
            $error_message = "Password must be at least 8 characters long.";
        } else {
            try {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE Users SET password_hash = ? WHERE user_id = ?");
                $stmt->execute([$password_hash, $user_id]);
                $success_message = "Password changed successfully!";
            } catch (PDOException $e) {
                $error_message = public_error($e);
            }
        }
    }
    
    // Profile image upload
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $filename = save_profile_image($_FILES['profile_image'], (int) $user_id);
            $stmt = $pdo->prepare("UPDATE Users SET profile_image = ? WHERE user_id = ?");
            $stmt->execute([$filename, $user_id]);
            $_SESSION['profile_image'] = $filename;
            header('Location: profile.php?update=success&t=' . time());
            exit;
        } catch (Exception $e) {
            $error_message = public_error($e);
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="container mt-5">
    <h1 class="mb-4">Profile Management</h1>
    
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $success_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $error_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <div class="row">
        <!-- Profile Image Section -->
        <div class="col-md-4 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="card-title mb-0">Profile Image</h5>
                </div>
                <div class="card-body text-center">
                    <?php 
                    // Improved profile image handling with debug output
                    $profile_image = $user['profile_image'] ?? 'default.jpg';
                    $image_path = "../assets/images/profiles/{$profile_image}";
                    $default_image = "../assets/images/profiles/default.jpg";
                    
                    // Check if file exists and is readable
                    $full_image_path = __DIR__ . "/../assets/images/profiles/{$profile_image}";
                    $full_default_path = __DIR__ . "/../assets/images/profiles/default.jpg";
                    
                    
                    // If user image doesn't exist or fallback doesn't exist, use an external default
                    if (file_exists($full_image_path) && is_readable($full_image_path)) {
                        $display_image = $image_path;
                    } elseif (file_exists($full_default_path) && is_readable($full_default_path)) {
                        $display_image = $default_image;
                    } else {
                        // Fallback to a reliable external default avatar
                        $display_image = "https://ui-avatars.com/api/?name=" . urlencode($user['username']) . "&background=random&size=150";
                    }
                    ?>
                    
                    <img src="<?= htmlspecialchars($display_image) ?>" 
                         alt="Profile" class="img-fluid rounded-circle mb-3" style="width: 150px; height: 150px; object-fit: cover;">
                    
                    <form action="profile.php" method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="profile_image" class="form-label">Upload New Image</label>
                            <input type="file" class="form-control" id="profile_image" name="profile_image" accept="image/*">
                            <div class="form-text">Maximum file size: 5MB. Supported formats: JPG, JPEG, PNG, GIF. On this demo, uploaded pictures are removed when the site is updated.</div>
                        </div>
                        <button type="submit" class="btn btn-primary">Upload Image</button>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Profile Details Section -->
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="card-title mb-0">Profile Details</h5>
                </div>
                <div class="card-body">
                    <form action="profile.php" method="post" name="update_profile">
                        <?= csrf_field() ?>
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" class="form-control" id="username" name="username" value="<?= htmlspecialchars($user['username'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" readonly>
                                <div class="form-text">Email cannot be changed.</div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="bio" class="form-label">Bio</label>
                            <textarea class="form-control" id="bio" name="bio" rows="4"><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                            <div class="form-text">Tell others about yourself.</div>
                        </div>
                        
                        <?php if ($is_coach): ?>
                        <p class="small text-muted">Set your <a href="edit-coach-skills.php">skills</a> and <a href="edit-coach-availability.php">weekly hours</a> on their own pages.</p>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="user_privacy_settings.php" class="btn btn-outline-secondary ms-2">
                            <i class="bi bi-shield-check me-1"></i> Privacy Settings
                        </a>
                    </form>
                </div>
            </div>
            
            <!-- Password Change Section -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="card-title mb-0">Change Password</h5>
                </div>
                <div class="card-body">
                    <form action="profile.php" method="post" name="change_password" id="change_password">
                        <?= csrf_field() ?>
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="mb-3">
                            <label for="current_password" class="form-label">Current Password</label>
                            <input type="password" class="form-control" id="current_password" name="current_password" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="new_password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" required>
                                <div class="form-text">Minimum 8 characters.</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">Change Password</button>
                    </form>
                </div>
            </div>

            <?php if ($is_verified_customer): ?>
            <div class="mt-4">
                <h5>Verified Customer</h5>
                <div class="list-group">
                    <a href="manage_insight_requests.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div>
                            <i class="bi bi-people me-2"></i> Manage Insight Requests
                        </div>
                        <?php if (isset($pending_request_count) && $pending_request_count > 0): ?>
                        <span class="badge bg-primary rounded-pill"><?= $pending_request_count ?></span>
                        <?php endif; ?>
                    </a>
                </div>
                <div class="small text-muted mt-2">
                    <i class="bi bi-info-circle"></i> As a verified customer who has completed coaching sessions, you can help others by sharing your insights about coaches.
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?> 