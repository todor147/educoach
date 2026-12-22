<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'About: EduCoach';
include __DIR__ . '/../includes/header.php';

$team = [
    ['Todor Aleksandrov', 'System architecture & backend'],
    ['Rian Quinn', 'Frontend design & UX'],
    ['Fionn Clancy Molloy', 'Database design & APIs'],
    ['Darragh Kennedy', 'Testing & documentation'],
];

$mission = [
    ['bi-mortarboard', 'Personalised learning', 'Each coach lists their subjects, skills and service tiers.'],
    ['bi-globe2', 'Connecting people', 'One place for learners to find a coach and get in touch.'],
    ['bi-patch-check', 'Honest feedback', 'Reviews come from learners after a completed session.'],
];

$tech = [
    ['bi-code-slash', 'Technology stack', 'PHP & MySQL on the back end; HTML5, CSS3, Bootstrap 5 and vanilla JS on the front.'],
    ['bi-search', 'Advanced search', 'SQL search with filters for subject, skill, price and rating.'],
    ['bi-shield-check', 'Security focus', 'Prepared statements, input validation, CSRF protection and hashed passwords.'],
    ['bi-people', 'Built for both sides', 'Separate views for learners, coaches and an admin, on phones and desktops.'],
];
?>

<section class="hero section">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <p class="eyebrow mb-2">About the project</p>
                <h1 class="hero-title mb-3">Making coaching <span class="text-gradient">easy to find</span></h1>
                <p class="lead text-muted mb-4">
                    EduCoach is a demo tutoring marketplace. It began as a team project for the CS4116 module
                    at the University of Limerick, covering software design, database design and web development.
                </p>
                <a href="coach-search.php" class="btn btn-primary me-2">Explore coaches</a>
                <a href="https://github.com/todor147/educoach" target="_blank" rel="noopener" class="btn btn-outline-primary">
                    <i class="bi bi-github me-1"></i> View on GitHub
                </a>
            </div>
            <div class="col-lg-6">
                <div class="rounded-4 p-5 text-white text-center" style="background:linear-gradient(135deg,var(--ec-primary),var(--ec-accent))">
                    <i class="bi bi-mortarboard-fill" style="font-size:4rem"></i>
                    <p class="mt-3 mb-0">Search coaches, send a message, book a time and leave a review.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="text-center mb-5">
            <p class="eyebrow mb-2">What drives us</p>
            <h2>Our mission</h2>
        </div>
        <div class="row g-4">
            <?php foreach ($mission as [$icon, $title, $text]): ?>
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm text-center">
                        <div class="card-body p-4">
                            <span class="icon-circle mb-3 mx-auto"><i class="bi <?= $icon ?>"></i></span>
                            <h3 class="h5"><?= $title ?></h3>
                            <p class="text-muted mb-0"><?= $text ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section bg-white">
    <div class="container">
        <div class="text-center mb-5">
            <p class="eyebrow mb-2">The people</p>
            <h2>Development team</h2>
            <p class="text-muted mb-0">Built under the supervision of Professor Conor Ryan, University of Limerick.</p>
        </div>
        <div class="row g-4 justify-content-center">
            <?php foreach ($team as [$name, $role]): ?>
                <div class="col-sm-6 col-lg-3">
                    <div class="card h-100 border-0 shadow-sm text-center">
                        <div class="card-body p-4">
                            <img src="https://ui-avatars.com/api/?background=eef2ff&color=4f46e5&size=96&name=<?= urlencode($name) ?>"
                                 alt="<?= e($name) ?>" class="rounded-circle mb-3" width="72" height="72">
                            <h3 class="h6 mb-1"><?= e($name) ?></h3>
                            <p class="small text-muted mb-0"><?= e($role) ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="text-center mb-5">
            <p class="eyebrow mb-2">Under the hood</p>
            <h2>Technical implementation</h2>
        </div>
        <div class="row g-4">
            <?php foreach ($tech as [$icon, $title, $text]): ?>
                <div class="col-md-6">
                    <div class="d-flex gap-3">
                        <span class="icon-circle flex-shrink-0"><i class="bi <?= $icon ?>"></i></span>
                        <div>
                            <h3 class="h5 mb-1"><?= $title ?></h3>
                            <p class="text-muted mb-0"><?= $text ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-5">
            <a href="demo.php" class="btn btn-primary btn-lg px-4">Take the tour</a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
