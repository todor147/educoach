<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'Privacy: EduCoach';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h1 class="mb-2">Privacy policy</h1>
            <p class="lead text-muted mb-4">What the demo keeps and why.</p>
            <p class="text-muted">Last updated: 22 December 2026</p>
            <h2 class="h4 mt-4">What this is</h2>
            <p>EduCoach is a demo project, first built for the CS4116 module at the University of Limerick. Please do not enter anything sensitive, and do not use a password you use elsewhere.</p>
            <h2 class="h4 mt-4">What the demo stores</h2>
            <ul>
                <li>Your username and email address</li>
                <li>Your password, only as a hash</li>
                <li>Messages you send</li>
                <li>Sessions you book, and reviews and replies you write</li>
                <li>Anything you add to your profile, including a photo</li>
            </ul>
            <p>A cookie keeps you signed in. Pages also load fonts, styles and placeholder pictures from other services (Google Fonts, jsDelivr, ui-avatars.com and, on some coach profiles, YouTube), which see your IP address when they do.</p>
            <h2 class="h4 mt-4">Payments</h2>
            <p>There are none. The site never asks for card or bank details.</p>
            <h2 class="h4 mt-4">Removing your data</h2>
            <p>Ask through the project page on <a href="https://github.com/todor147/educoach" target="_blank" rel="noopener">GitHub</a>. Do not post personal details there. Demo data may be reset at any time.</p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
