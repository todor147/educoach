<?php
// The guided tour. It loads no database code, so it works when the database is down.
require_once __DIR__ . '/../includes/config.php';

$data = require __DIR__ . '/../includes/demo_data.php';

if (isset($_GET['ics'])) {
    require_once __DIR__ . '/../includes/ics_functions.php';
    $next = $data['learner']['next'];
    send_ics(build_session_ics([
        'session_id' => 0,
        'scheduled_time' => $next['start']->format('Y-m-d H:i:s'),
        'duration' => $next['minutes'],
        'tier_name' => $next['tier'],
        'other_name' => $data['learner']['coach'],
        'description' => 'Sample session from the EduCoach tour. Nothing was booked.',
    ], ics_base_url()), 'educoach-sample.ics');
    exit;
}

$role = in_array($_GET['role'] ?? '', ['learner', 'coach', 'admin'], true) ? $_GET['role'] : 'learner';
$no_database = true;
$page_title = 'Tour: EduCoach';
include __DIR__ . '/../includes/header.php';

$stars = function (int $n): string {
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<i class="bi bi-star' . ($i <= $n ? '-fill' : '') . ' text-warning"></i>';
    }
    return '<span aria-label="' . $n . ' out of 5">' . $out . '</span>';
};
$block = function (string $title, string $about): void {
    echo '<div class="card border-0 shadow-sm mb-4"><div class="card-body p-4">';
    echo '<h2 class="h5 mb-1">' . e($title) . '</h2>';
    echo '<p class="small text-muted mb-3">' . e($about) . '</p>';
};
$end = '</div></div>';
?>

<div class="container py-4">
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>This is a tour with sample data. Nothing here is saved, and no account is needed.
    </div>
    <h1 class="h3 mb-3">Take the tour</h1>

    <ul class="nav nav-pills flex-column flex-sm-row gap-2 mb-4">
        <?php foreach (['learner' => 'Learner', 'coach' => 'Coach', 'admin' => 'Admin'] as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link text-center <?= $role === $key ? 'active' : 'border' ?>" href="demo.php?role=<?= $key ?>"<?= $role === $key ? ' aria-current="page"' : '' ?>><?= $label ?> view</a>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="row">
        <div class="col-lg-9 col-xl-8">
        <?php if ($role === 'learner'): $l = $data['learner']; ?>

            <?php $block('Next session', 'On the real site this comes from the time you picked, and you can reschedule or cancel it.'); ?>
                <p class="mb-1 fw-semibold"><?= e($l['next']['tier']) ?> with <?= e($l['coach']) ?></p>
                <p class="mb-3 text-muted"><?= e($l['next']['start']->format('l j F, H:i')) ?> Irish time, <?= (int) $l['next']['minutes'] ?> minutes, €<?= (int) $l['next']['price'] ?> (sample price)</p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="demo.php?ics=1" class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i> Add to calendar</a>
                    <button type="button" class="btn btn-outline-secondary" disabled>Reschedule</button>
                    <button type="button" class="btn btn-outline-danger" disabled>Cancel session</button>
                </div>
            <?= $end ?>

            <?php $block('Messages', 'On the real site learners and coaches message each other before and after booking.'); ?>
                <?php foreach ($l['messages'] as $m): $mine = $m['from'] === $l['name']; ?>
                    <div class="d-flex <?= $mine ? 'justify-content-end' : '' ?> mb-2">
                        <div class="rounded-3 px-3 py-2 <?= $mine ? 'bg-primary text-white' : 'bg-light' ?>" style="max-width:85%">
                            <div class="small fw-semibold"><?= e($m['from']) ?></div><?= e($m['text']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?= $end ?>

            <?php $block('Finished session and review', 'On the real site you can review a session once it is completed, and the coach can reply once.'); ?>
                <p class="mb-2 text-muted"><?= e($l['finished']['tier']) ?>, <?= e($l['finished']['start']->format('j F')) ?></p>
                <div class="mb-1"><?= $stars($l['finished']['rating']) ?></div>
                <p class="mb-2"><?= e($l['finished']['review']) ?></p>
                <div class="ms-3 ps-3 border-start">
                    <p class="small fw-semibold mb-1">Reply from <?= e($l['coach']) ?></p>
                    <p class="small mb-0"><?= e($l['finished']['reply']) ?></p>
                </div>
            <?= $end ?>

        <?php elseif ($role === 'coach'): $c = $data['coach']; ?>

            <?php $block("Today's sessions", 'On the real site a coach sees every booking on the My sessions page.'); ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($c['today'] as $s): ?>
                        <li class="list-group-item px-0 d-flex gap-3">
                            <strong><?= e($s['time']) ?></strong>
                            <span><?= e($s['learner']) ?><span class="d-block small text-muted"><?= e($s['tier']) ?></span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?= $end ?>

            <?php $block('Weekly hours', 'On the real site learners are offered times from these hours.'); ?>
                <dl class="row mb-3">
                    <?php foreach ($c['hours'] as $day => $hours): ?>
                        <dt class="col-5 col-sm-3"><?= e($day) ?></dt><dd class="col-7 col-sm-9"><?= e($hours) ?></dd>
                    <?php endforeach; ?>
                </dl>
                <button type="button" class="btn btn-outline-primary" disabled>Edit hours</button>
            <?= $end ?>

            <?php $block('Service tiers', 'On the real site a coach writes these and learners pick one when booking. Prices are sample prices.'); ?>
                <div class="row g-3">
                    <?php foreach ($c['tiers'] as $t): ?>
                        <div class="col-md-4">
                            <div class="border rounded-3 p-3 h-100">
                                <p class="fw-semibold mb-1"><?= e($t['name']) ?></p>
                                <p class="h5 mb-2">€<?= (int) $t['price'] ?></p>
                                <p class="small text-muted mb-0"><?= e($t['text']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?= $end ?>

            <?php $block('Bookings so far', 'On the real site these are counted from your own sessions.'); ?>
                <div class="row text-center">
                    <?php foreach ($c['bookings'] as $label => $n): ?>
                        <div class="col-4"><div class="h3 mb-0"><?= (int) $n ?></div><div class="small text-muted"><?= e($label) ?></div></div>
                    <?php endforeach; ?>
                </div>
            <?= $end ?>

        <?php else: $a = $data['admin']; ?>

            <?php $block('Users', 'On the real site an admin can ban an account that breaks the rules.'); ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($a['users'] as $u): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                            <span class="text-break"><?= e($u['name']) ?> <span class="badge bg-light text-dark"><?= e($u['type']) ?></span><span class="d-block small text-muted"><?= e($u['email']) ?></span></span>
                            <button type="button" class="btn btn-sm btn-outline-danger" disabled>Ban</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?= $end ?>

            <?php $block('Review waiting for approval', 'On the real site an admin can approve or reject reviews.'); ?>
                <div class="mb-1"><?= $stars($a['review']['rating']) ?></div>
                <p class="mb-1"><?= e($a['review']['text']) ?></p>
                <p class="small text-muted"><?= e($a['review']['from']) ?> about <?= e($a['review']['coach']) ?></p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-success" disabled>Approve</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" disabled>Reject</button>
                </div>
            <?= $end ?>

            <?php $block('Banned words', 'On the real site messages containing these words are held for a moderator.'); ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($a['banned_words'] as $w): ?>
                        <span class="badge bg-light text-dark border"><?= e($w) ?></span>
                    <?php endforeach; ?>
                </div>
            <?= $end ?>

        <?php endif; ?>

            <p class="mb-0"><a href="coach-search.php">Browse the coaches</a> or <a href="register.php">create a demo account</a>.</p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
