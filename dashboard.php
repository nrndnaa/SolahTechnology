<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/layout.php";

/** @var PDO $pdo  (created inside includes/auth.php) */

require_login();
$admin = user()["role"] === "admin";
$base  = rtrim(BASE, "/"); // elak double slash dalam link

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

// Quick actions: [label, url, icon]
$actions = $admin
  ? [
    ["Add product",         "/product/form.php",                                   "package-plus"],
    ["Add supplier",        "/supplier-purchase/supplier/create.php",              "building-2"],
    ["Record purchase",     "/supplier-purchase/purchase/purchase-form.php",       "truck"],
    ["Add stock record",    "/inventory-stock/admin/form.php",                     "boxes"],
    ["Reset staff password", "/auth/reset_password.php",                           "key-round"],
  ]
  : [
    ["Record customer order", "/customer-order/staff/form.php",                    "shopping-cart"],
    ["Update stock quantity", "/inventory-stock/staff/index.php",                  "boxes"],
    ["Review open orders",    "/customer-order/staff/index.php",                   "clipboard-list"],
  ];

$restock = $pdo->query("SELECT p.product_name, p.sku, i.available_quantity a, i.reorder_level r FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE i.available_quantity <= i.reorder_level ORDER BY i.available_quantity")->fetchAll();
$recent  = $pdo->query("SELECT o.*, GROUP_CONCAT(CONCAT(p.product_name,' × ',d.quantity) SEPARATOR ', ') items FROM customer_order o LEFT JOIN order_detail d ON d.order_id=o.order_id LEFT JOIN product p ON p.product_id=d.product_id GROUP BY o.order_id ORDER BY o.order_date DESC, o.order_id DESC LIMIT 5")->fetchAll();

page_start("Overview", "Dashboard", "Stock, orders and what needs attention today.");
?>
<style>
  /* Panel header dengan bilangan */
  .ph-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
  }

  .ph-count {
    font-size: 12px;
    font-weight: 700;
    color: #b78a23;
    background: #fdf6e3;
    padding: 3px 10px;
    border-radius: 999px;
  }

  /* Quick actions: grid tile cantik */
  .qa {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    padding: 16px 18px 18px;
  }

  .qa-tile {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    background: #ffffff;
    border: 1px solid #e4e4e7;
    border-radius: 12px;
    color: #09090b;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    transition: border-color .15s, box-shadow .15s, transform .15s, background .15s;
  }

  .qa-tile:hover {
    border-color: #d8a838;
    background: #fffdf7;
    box-shadow: 0 4px 14px rgba(216, 168, 56, .15);
    transform: translateY(-1px);
  }

  .qa-ico {
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #fdf6e3;
    color: #b78a23;
  }

  .qa-arrow {
    margin-left: auto;
    color: #a1a1aa;
  }

  @media (max-width: 640px) {
    .qa {
      grid-template-columns: 1fr;
    }
  }

  /* Senarai baris (restock & recent orders) */
  .panel .row {
    transition: background .15s;
    border-radius: 10px;
  }

  .panel .row:hover {
    background: #fafafa;
  }

  .row-sub {
    color: #71717a;
  }

  .empty-ok {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 28px 16px;
    color: #16a34a;
    font-weight: 600;
  }

  .empty-ok .ico {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #edfcf2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
</style>

<div class="cards"><?php foreach ($cards as $c): ?><div class="card">
      <div><small><?= e($c[0]) ?></small><strong><?= e($c[1]) ?></strong><?php if ($c[2]): ?><em><?= e($c[2]) ?></em><?php endif; ?></div>
      <div class="ci"><i data-lucide="<?= $c[3] ?>" style="width:19px;height:19px"></i></div>
    </div><?php endforeach; ?></div>

<div class="two">
  <section class="panel">
    <div class="ph">
      <div class="ph-title">
        <span>Needs restocking</span>
        <?php if ($restock): ?><span class="ph-count"><?= count($restock) ?> items</span><?php endif; ?>
      </div>
    </div>
    <?php foreach ($restock as $r): ?><div class="row">
        <div>
          <p><b><?= e($r["product_name"]) ?></b></p>
          <small class="row-sub"><?= e($r["sku"]) ?> · <?= $r["a"] ?> left, reorder at <?= $r["r"] ?></small>
        </div><?= badge(stock_status($r["a"], $r["r"])) ?>
      </div>
    <?php endforeach;
    if (!$restock): ?>
      <div class="empty-ok">
        <span class="ico"><i data-lucide="check" style="width:22px;height:22px"></i></span>
        All items are above reorder level.
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="ph">Quick actions</div>
    <div class="qa">
      <?php foreach ($actions as $a): ?>
        <a class="qa-tile" href="<?= e($base . $a[1]) ?>">
          <span class="qa-ico"><i data-lucide="<?= e($a[2]) ?>" style="width:19px;height:19px"></i></span>
          <?= e($a[0]) ?>
          <i data-lucide="arrow-right" class="qa-arrow" style="width:16px;height:16px"></i>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<section class="panel">
  <div class="ph">Recent orders</div>
  <?php foreach ($recent as $o): ?><div class="row">
      <div>
        <p><b>ORD-<?= $o["order_id"] ?> · <?= e($o["customer_name"]) ?></b></p>
        <small class="row-sub"><?= e($o["items"]) ?> · <?= rm($o["total_amount"]) ?></small>
      </div>
      <div style="display:flex;gap:6px"><?= badge($o["payment_status"]) ?><?= badge($o["order_status"]) ?></div>
    </div><?php endforeach; ?>
  <?php if (!$recent): ?><div class="empty">No orders yet.</div><?php endif; ?>
</section>
<?php page_end();
