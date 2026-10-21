<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_role("admin");

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete") {
    check_csrf();
    $pdo->prepare("DELETE FROM inventory WHERE stock_id=?")->execute([(int)$_POST["id"]]);
    flash("Stock record deleted."); go("/inventory-stock/admin/index.php");
}
$q = trim($_GET["q"] ?? "");
$st = $pdo->prepare("SELECT i.*, p.product_name, p.sku FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE CONCAT_WS(' ',p.product_name,p.sku,i.storage_location) LIKE ? ORDER BY i.stock_id");
$st->execute(["%$q%"]); $list = $st->fetchAll();
$tot = $low = $out = 0;
foreach ($list as $i) { $tot += $i["available_quantity"]; $s = stock_status($i["available_quantity"], $i["reorder_level"]); if ($s === "Low Stock") $low++; if ($s === "Out of Stock") $out++; }

page_start("Stock control", "Inventory & Stock", "Monitor levels, locations, reservations and reorder points.", "/inventory-stock/admin/form.php", "Add Stock Record");
?>
<div class="cards"><?php foreach ([["Total Items", $tot, "boxes"], ["Low Stock", $low, "triangle-alert"], ["Out of Stock", $out, "circle-x"]] as $c): ?><div class="card"><div><small><?= $c[0] ?></small><strong><?= $c[1] ?></strong></div><div class="ci"><i data-lucide="<?= $c[2] ?>" style="width:19px;height:19px"></i></div></div><?php endforeach; ?></div>
<section class="panel"><div class="ph"><form class="filters" method="get"><input name="q" placeholder="Search product, SKU, location…" value="<?= e($q) ?>" style="width:260px"><button class="btn">Search</button></form></div>
<div class="wrap"><table><thead><tr><th>Stock ID</th><th>Product</th><th>Available</th><th>Reserved</th><th>Reorder</th><th>Location</th><th>Updated</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td>STK-<?= str_pad($r["stock_id"], 3, "0", STR_PAD_LEFT) ?></td><td><b><?= e($r["product_name"]) ?></b><small><?= e($r["sku"]) ?></small></td><td><b><?= $r["available_quantity"] ?></b></td><td><?= $r["reserved_quantity"] ?></td><td><?= $r["reorder_level"] ?></td><td><?= e($r["storage_location"]) ?></td><td><?= e(date("d M Y", strtotime($r["last_updated"]))) ?></td><td><?= badge(stock_status($r["available_quantity"], $r["reorder_level"])) ?></td>
<td><div class="acts"><?= ib("/inventory-stock/admin/form.php?id=" . $r["stock_id"], "pencil") ?><?= ib_post("delete", $r["stock_id"], "trash-2", "Delete this stock record?") ?></div></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="9" class="empty">No records found.</td></tr><?php endif; ?></tbody></table></div></section>
<?php page_end();
