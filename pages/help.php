<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'Help: EduCoach';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h1 class="mb-2">Help centre</h1>
            <p class="lead text-muted mb-4">What you can do on EduCoach and where to find it.</p>
            <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Your account</h2>
                <p class="mb-0">Register with a username, an email address and a password, then edit your details on the <a href="profile.php">Profile</a> page. Password reset by email is switched off in this demo.</p>
            </div></div>
            <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Finding a coach and booking</h2>
                <p class="mb-0"><a href="coach-search.php">Search</a> by name, subject or skill. On a coach's profile you can send a message, or choose a service tier and a time.</p>
            </div></div>
            <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Your sessions</h2>
                <p class="mb-0">Open <a href="session.php">My sessions</a> to reschedule or cancel, add a session to your calendar, mark it as completed after its time and leave a review.</p>
            </div></div>
            <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Coaching</h2>
                <p class="mb-0">Coaches set their skills, service tiers and weekly hours from their <a href="dashboard.php">dashboard</a>.</p>
            </div></div>
            <p class="mt-4">More in the <a href="faq.php">questions and answers</a>, or <a href="demo.php">take the tour</a>.</p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
