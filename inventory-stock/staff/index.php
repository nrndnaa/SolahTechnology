<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_once __DIR__ . "/../stock_rules.php";
require_role("staff");
$q = trim($_GET["q"] ?? ""); $status = $_GET["status"] ?? "";
if (!in_array($status, STOCK_STATUSES, true)) $status = "";
$list = get_stock_list($pdo, $q, $status);                       // OP-1 T1: same routine as admin page and dashboard
page_start("Stock control", "Inventory & Stock", "Check stock levels and update available quantity.");
?>
<section class="panel"><div class="ph"><form class="filters" method="get"><input name="q" placeholder="Search product, SKU, category, location…" value="<?= e($q) ?>" style="width:260px" autofocus><select name="status" onchange="this.form.submit()"><option value="">All statuses</option><?= options(STOCK_STATUSES, $status) ?></select><button class="btn">Search</button><?php if ($q !== "" || $status !== ""): ?><a class="btn" href="<?= BASE ?>/inventory-stock/staff/index.php">Clear</a><?php endif; ?></form></div>
<div class="wrap"><table><thead><tr><th>Stock ID</th><th>Product</th><th>Available</th><th>Reserved</th><th>Reorder</th><th>Location</th><th>Status</th><th style="text-align:right">Update</th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td>STK-<?= str_pad($r["stock_id"], 3, "0", STR_PAD_LEFT) ?></td><td><b><?= e($r["product_name"]) ?></b><small><?= e($r["sku"]) ?></small></td><td><b><?= $r["available_quantity"] ?></b></td><td><?= $r["reserved_quantity"] ?></td><td><?= $r["reorder_level"] ?></td><td><?= e($r["storage_location"]) ?></td><td><?= badge($r["status"]) ?></td>
<td><div class="acts"><a class="btn" style="min-height:32px" href="<?= e(rtrim(BASE, "/") . "/inventory-stock/staff/form.php?id=" . $r["stock_id"]) ?>">Update</a></div></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="8" class="empty"><?= ($q !== "" || $status !== "") ? "No stock records match your search." : "No records found." ?></td></tr><?php endif; ?></tbody></table></div></section>
<?php page_end();
