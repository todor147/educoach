<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'Contact: EduCoach';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h1 class="mb-2">Contact</h1>
            <p class="lead text-muted mb-4">This site is a demonstration.</p>
            <div class="card border-0 shadow-sm"><div class="card-body p-4">
                <p>EduCoach is a demo project, so there is no support team, phone line or office.</p>
                <p class="mb-3">To read the code or report a problem, use the project page on GitHub.</p>
                <a href="https://github.com/todor147/educoach" target="_blank" rel="noopener" class="btn btn-primary"><i class="bi bi-github me-1"></i> github.com/todor147/educoach</a>
            </div></div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
