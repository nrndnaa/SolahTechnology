<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// Admin-only page
order_require_role("admin");

// Checks every saved order: subtotal = quantity × unit price, total = sum of
// its subtotals, no quantity below 1, no negative stock.
[$orderCount, $problems] = order_integrity_check($pdo);

$byStatus = $pdo->query("SELECT order_status, COUNT(*) n FROM customer_order GROUP BY order_status")->fetchAll(PDO::FETCH_KEY_PAIR);

page_start(
    "Order fulfilment",
    "Order Records Check",
    "Make sure order totals, quantities and stock levels are correct."
);
order_styles();
?>

<div class="cards">
    <div class="card"><div><small>Orders checked</small><strong><?= (int)$orderCount ?></strong></div><div class="ci"><i data-lucide="list-checks"></i></div></div>
    <div class="card"><div><small>Problems found</small><strong><?= count($problems) ?></strong></div><div class="ci"><i data-lucide="<?= $problems ? "triangle-alert" : "check-circle" ?>"></i></div></div>
    <div class="card"><div><small>Correct totals</small><strong><?= $orderCount ? round(100 * ($orderCount - count(array_filter($problems, fn($p) => str_contains($p, "total")))) / $orderCount) : 100 ?>%</strong></div><div class="ci"><i data-lucide="calculator"></i></div></div>
</div>

<?php if ($problems): ?>
<!-- Only shown when an order record is wrong -->
<section class="panel">
    <div class="ph"><strong>Problems</strong></div>
    <?php foreach ($problems as $p): ?>
        <div class="row"><p><?= e($p) ?></p></div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="panel">
    <div class="ph"><strong>Orders by status</strong></div>
    <?php foreach (ORDER_STATUS as $s): ?>
        <div class="row"><p><?= badge($s) ?></p><b><?= (int)($byStatus[$s] ?? 0) ?></b></div>
    <?php endforeach; ?>
</section>

<?php page_end(); ?>
