<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// QAS-2: admin-only page
order_require_role("admin");

// QAS-1 database check: every subtotal = quantity × unit price, every total = sum of
// its subtotals, no quantity below 1, no negative stock.
[$orderCount, $problems] = order_integrity_check($pdo);

$byStatus = $pdo->query("SELECT order_status, COUNT(*) n FROM customer_order GROUP BY order_status")->fetchAll(PDO::FETCH_KEY_PAIR);

page_start(
    "Quality assurance",
    "Order Data Check",
    "QAS-1 check: totals, quantities and stock in the saved order records."
);
order_styles();
?>

<div class="cards">
    <div class="card"><div><small>Orders checked</small><strong><?= (int)$orderCount ?></strong></div><div class="ci"><i data-lucide="list-checks"></i></div></div>
    <div class="card"><div><small>Problems found</small><strong><?= count($problems) ?></strong></div><div class="ci"><i data-lucide="<?= $problems ? "triangle-alert" : "check-circle" ?>"></i></div></div>
    <div class="card"><div><small>Correct totals</small><strong><?= $orderCount ? round(100 * ($orderCount - count(array_filter($problems, fn($p) => str_contains($p, "total")))) / $orderCount) : 100 ?>%</strong><em>Target 100%</em></div><div class="ci"><i data-lucide="calculator"></i></div></div>
</div>

<section class="panel">
    <div class="ph"><strong>Result</strong><small>Run at <?= e(date("d M Y, H:i")) ?></small></div>
    <?php if (!$problems): ?>
        <div class="flash" style="margin:16px">
            PASS: all <?= (int)$orderCount ?> orders meet the QAS-1 response measure (100% of totals = quantity × unit price, no invalid quantities, no negative stock).
        </div>
    <?php else: ?>
        <div class="flash err" style="margin:16px">FAIL: <?= count($problems) ?> problem(s) found. Record each one in the defect log (SQAP 6.7).</div>
        <?php foreach ($problems as $p): ?>
            <div class="row"><p><?= e($p) ?></p></div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="ph"><strong>Orders by status</strong></div>
    <?php foreach (ORDER_STATUS as $s): ?>
        <div class="row"><p><?= badge($s) ?></p><b><?= (int)($byStatus[$s] ?? 0) ?></b></div>
    <?php endforeach; ?>
</section>

<?php page_end(); ?>
