<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'How it works: EduCoach';
include __DIR__ . '/../includes/header.php';

$steps = [
    ['bi-person-plus', 'Create an account', 'Register as a learner or a coach. It is a demo, so use a password you do not use anywhere else.'],
    ['bi-search', 'Search for a coach', 'Filter by subject, skill, price and rating, and read reviews.'],
    ['bi-chat-dots', 'Send a message', 'Ask a coach about your goals before you book.'],
    ['bi-calendar2-check', 'Pick a tier and a time', 'Choose a service tier and one of the times offered. You can add the session to your calendar.'],
    ['bi-mortarboard', 'Reschedule, cancel or review', 'Move or cancel a session if you need to. After it is completed, leave a review.'],
];

$features = [
    ['bi-cash-coin', 'Nothing to pay', 'Prices are sample prices and nothing is charged.'],
    ['bi-chat-heart', 'Direct messages', 'Learners and coaches talk to each other on the site.'],
    ['bi-people', 'Customer insights', 'Ask a learner who has had a session with a coach what it was like, if they allow it.'],
];
?>

<section class="hero section-sm">
    <div class="container text-center">
        <p class="eyebrow mb-2">Get started</p>
        <h1 class="hero-title mb-3">How EduCoach works</h1>
        <p class="lead text-muted mx-auto" style="max-width:40rem">From finding a coach to reviewing a session, in five steps.</p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <ol class="ec-timeline list-unstyled mb-0">
                    <?php foreach ($steps as $n => [$icon, $title, $text]): ?>
                        <li class="ec-timeline__item">
                            <span class="ec-timeline__dot"><i class="bi <?= $icon ?>"></i></span>
                            <div class="ec-timeline__body">
                                <h2 class="h5 mb-1"><?= ($n + 1) . '. ' . $title ?></h2>
                                <p class="text-muted mb-0"><?= $text ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </div>
    </div>
</section>

<section class="section bg-white">
    <div class="container">
        <div class="row g-4">
            <?php foreach ($features as [$icon, $title, $text]): ?>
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

        <div class="text-center mt-5">
            <h2 class="h4">Want to look around first?</h2>
            <p class="text-muted">The tour shows the learner, coach and admin views with sample data.</p>
            <a href="demo.php" class="btn btn-outline-primary btn-lg mt-2 px-4 me-2">Take the tour</a>
            <a href="coach-search.php" class="btn btn-primary btn-lg mt-2 px-4">Find a coach</a>
        </div>
    </div>
</section>

<style>
.ec-timeline { position: relative; padding-left: 0; }
.ec-timeline__item { position: relative; display: flex; gap: 1.25rem; padding-bottom: 2rem; }
.ec-timeline__item:last-child { padding-bottom: 0; }
.ec-timeline__dot {
    flex: 0 0 auto; display: inline-grid; place-items: center;
    width: 52px; height: 52px; border-radius: 16px; z-index: 1;
    background: var(--ec-primary-soft); color: var(--ec-primary); font-size: 1.4rem;
}
.ec-timeline__item:not(:last-child) .ec-timeline__dot::after {
    content: ''; position: absolute; left: 25px; top: 52px; bottom: 0; width: 2px;
    background: var(--ec-line);
}
.ec-timeline__body { padding-top: .35rem; }
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
