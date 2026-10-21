<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_role("staff");
$q = trim($_GET["q"] ?? "");
$st = $pdo->prepare("SELECT i.*, p.product_name, p.sku FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE CONCAT_WS(' ',p.product_name,p.sku,i.storage_location) LIKE ? ORDER BY i.stock_id");
$st->execute(["%$q%"]); $list = $st->fetchAll();
page_start("Stock control", "Inventory & Stock", "Check stock levels and update available quantity.");
?>
<section class="panel"><div class="ph"><form class="filters" method="get"><input name="q" placeholder="Search product, SKU, location…" value="<?= e($q) ?>" style="width:260px"><button class="btn">Search</button></form></div>
<div class="wrap"><table><thead><tr><th>Stock ID</th><th>Product</th><th>Available</th><th>Reserved</th><th>Reorder</th><th>Location</th><th>Status</th><th style="text-align:right">Update</th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td>STK-<?= str_pad($r["stock_id"], 3, "0", STR_PAD_LEFT) ?></td><td><b><?= e($r["product_name"]) ?></b><small><?= e($r["sku"]) ?></small></td><td><b><?= $r["available_quantity"] ?></b></td><td><?= $r["reserved_quantity"] ?></td><td><?= $r["reorder_level"] ?></td><td><?= e($r["storage_location"]) ?></td><td><?= badge(stock_status($r["available_quantity"], $r["reorder_level"])) ?></td>
<td><div class="acts"><?= ib("/inventory-stock/staff/form.php?id=" . $r["stock_id"], "pencil") ?></div></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="8" class="empty">No records found.</td></tr><?php endif; ?></tbody></table></div></section>
<?php page_end();
