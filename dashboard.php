<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/layout.php";
require_login();
$admin = user()["role"] === "admin";

$inv = $pdo->query("SELECT available_quantity a, reorder_level r FROM inventory")->fetchAll();
$low = $out = $units = 0;
foreach ($inv as $i) {
  $units += $i["a"];
  if ($i["a"] == 0) $out++;
  elseif ($i["a"] <= $i["r"]) $low++;
}
$open   = (int)$pdo->query("SELECT COUNT(*) FROM customer_order WHERE order_status NOT IN ('Delivered','Cancelled')")->fetchColumn();
$unpaid = (int)$pdo->query("SELECT COUNT(*) FROM customer_order WHERE payment_status='Unpaid' AND order_status<>'Cancelled'")->fetchColumn();
$rev    = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM customer_order WHERE payment_status='Paid' AND order_status<>'Cancelled'")->fetchColumn();
$prods  = (int)$pdo->query("SELECT COUNT(*) FROM product")->fetchColumn();
$onway  = (int)$pdo->query("SELECT COUNT(*) FROM purchase WHERE purchase_status NOT IN ('Delivered','Cancelled')")->fetchColumn();

$cards = $admin
  ? [["Paid sales", rm($rev), "", "wallet"], ["Open orders", $open, "$unpaid awaiting payment", "shopping-bag"], ["Units in stock", $units, "$prods products", "boxes"], ["Needs restocking", $low + $out, "$out out of stock", "triangle-alert"], ["Purchases on the way", $onway, "", "truck"]]
  : [["Orders to fulfil", $open, "Pending, processing or packed", "shopping-bag"], ["Awaiting payment", $unpaid, "Unpaid orders", "wallet"], ["Low stock", $low, "At or below reorder level", "triangle-alert"], ["Out of stock", $out, "Cannot be sold", "circle-x"]];

$restock = $pdo->query("SELECT p.product_name, p.sku, i.available_quantity a, i.reorder_level r FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE i.available_quantity <= i.reorder_level ORDER BY i.available_quantity")->fetchAll();
$recent  = $pdo->query("SELECT o.*, GROUP_CONCAT(CONCAT(p.product_name,' × ',d.quantity) SEPARATOR ', ') items FROM customer_order o LEFT JOIN order_detail d ON d.order_id=o.order_id LEFT JOIN product p ON p.product_id=d.product_id GROUP BY o.order_id ORDER BY o.order_date DESC, o.order_id DESC LIMIT 5")->fetchAll();

page_start("Overview", "Dashboard", "Stock, orders and what needs attention today.");
?>
<div class="cards"><?php foreach ($cards as $c): ?><div class="card">
      <div><small><?= e($c[0]) ?></small><strong><?= e($c[1]) ?></strong><?php if ($c[2]): ?><em><?= e($c[2]) ?></em><?php endif; ?></div>
      <div class="ci"><i data-lucide="<?= $c[3] ?>" style="width:19px;height:19px"></i></div>
    </div><?php endforeach; ?></div>
<div class="two">
  <section class="panel">
    <div class="ph">Needs restocking</div>
    <?php foreach ($restock as $r): ?><div class="row">
        <div>
          <p><b><?= e($r["product_name"]) ?></b></p><small><?= e($r["sku"]) ?> · <?= $r["a"] ?> left, reorder at <?= $r["r"] ?></small>
        </div><?= badge(stock_status($r["a"], $r["r"])) ?>
      </div>
    <?php endforeach;
    if (!$restock): ?><div class="empty">All items are above reorder level.</div><?php endif; ?>
  </section>
  <section class="panel">
    <div class="ph">Quick actions</div>
    <div class="qa">
      <?php if ($admin): ?>
        <a class="btn" href="<?= BASE ?>/auth/reset_password.php">Reset staff password</a>
        <a class="btn" href="<?= BASE ?>/product/form.php">Add product</a><a class="btn" href="<?= BASE ?>/supplier-purchase/purchase-form.php">Record purchase</a><a class="btn" href="<?= BASE ?>/supplier-purchase/supplier-form.php">Add supplier</a><a class="btn" href="<?= BASE ?>/inventory-stock/admin/form.php">Add stock record</a>
      <?php else: ?>
        <a class="btn" href="<?= BASE ?>/customer-order/staff/form.php">Record customer order</a><a class="btn" href="<?= BASE ?>/inventory-stock/staff/index.php">Update stock quantity</a><a class="btn" href="<?= BASE ?>/customer-order/staff/index.php">Review open orders</a>

      <?php endif; ?>
    </div>
  </section>
</div>
<section class="panel">
  <div class="ph">Recent orders</div>
  <?php foreach ($recent as $o): ?><div class="row">
      <div>
        <p><b>ORD-<?= $o["order_id"] ?> · <?= e($o["customer_name"]) ?></b></p><small><?= e($o["items"]) ?> · <?= rm($o["total_amount"]) ?></small>
      </div>
      <div style="display:flex;gap:6px"><?= badge($o["payment_status"]) ?><?= badge($o["order_status"]) ?></div>
    </div><?php endforeach; ?>
</section>
<?php page_end();
