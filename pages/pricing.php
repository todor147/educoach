<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'Pricing: EduCoach';
include __DIR__ . '/../includes/header.php';

// The range of the sample tiers, read from the database
$range = null;
try {
    $row = $pdo->query('SELECT MIN(price) AS low, MAX(price) AS high FROM ServiceTiers')->fetch();
    if ($row && $row['low'] !== null) {
        $range = '€' . number_format($row['low'], 0) . ' to €' . number_format($row['high'], 0);
    }
} catch (PDOException $e) {
    error_log('Pricing range: ' . $e->getMessage());
}
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h1 class="mb-2">Pricing</h1>
            <p class="lead text-muted mb-4">These are sample prices. Nothing is charged.</p>
            <div class="card border-0 shadow-sm"><div class="card-body p-4">
                <p>Each coach lists service tiers with a price for each session.<?php if ($range): ?> The sample tiers run from <?= e($range) ?>.<?php endif; ?></p>
                <p>The site takes no card details and no payments, so there are no fees or refunds.</p>
                <a href="coach-search.php" class="btn btn-primary">See coaches and their tiers</a>
            </div></div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
