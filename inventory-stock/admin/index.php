<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_once __DIR__ . "/../stock_rules.php";
require_role("admin");                                           // FC-3 T1: only the admin can delete

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete") {
    check_csrf();
    try { stock_delete($pdo, (int)($_POST["id"] ?? 0)); flash("Stock record deleted."); }
    catch (StockRuleException $ex) { flash($ex->getMessage(), true); }   // FC-3 T2: linked records are protected
    go("/inventory-stock/admin/index.php");
}
$q = trim($_GET["q"] ?? ""); $status = $_GET["status"] ?? "";
if (!in_array($status, STOCK_STATUSES, true)) $status = "";
$list = get_stock_list($pdo, $q, $status);                       // OP-1 T1: the same routine as the dashboard
$tot = $low = $out = 0;
foreach (get_stock_list($pdo) as $i) { $tot += $i["available_quantity"]; if ($i["status"] === "Low Stock") $low++; if ($i["status"] === "Out of Stock") $out++; }

page_start("Stock control", "Inventory & Stock", "Monitor levels, locations, reservations and reorder points.", "/inventory-stock/admin/form.php", "Add Stock Record");
?>
<div class="cards"><?php foreach ([["Total Items", $tot, "boxes"], ["Low Stock", $low, "triangle-alert"], ["Out of Stock", $out, "circle-x"]] as $c): ?><div class="card"><div><small><?= $c[0] ?></small><strong><?= $c[1] ?></strong></div><div class="ci"><i data-lucide="<?= $c[2] ?>" style="width:19px;height:19px"></i></div></div><?php endforeach; ?></div>
<section class="panel"><div class="ph"><form class="filters" method="get"><input name="q" placeholder="Search product, SKU, category, location…" value="<?= e($q) ?>" style="width:260px"><select name="status" onchange="this.form.submit()"><option value="">All statuses</option><?= options(STOCK_STATUSES, $status) ?></select><button class="btn">Search</button><?php if ($q !== "" || $status !== ""): ?><a class="btn" href="<?= BASE ?>/inventory-stock/admin/index.php">Clear</a><?php endif; ?></form></div>
<div class="wrap"><table><thead><tr><th>Stock ID</th><th>Product</th><th>Available</th><th>Reserved</th><th>Reorder</th><th>Location</th><th>Updated</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td>STK-<?= str_pad($r["stock_id"], 3, "0", STR_PAD_LEFT) ?></td><td><b><?= e($r["product_name"]) ?></b><small><?= e($r["sku"]) ?></small></td><td><b><?= $r["available_quantity"] ?></b></td><td><?= $r["reserved_quantity"] ?></td><td><?= $r["reorder_level"] ?></td><td><?= e($r["storage_location"]) ?></td><td><?= e(date("d M Y", strtotime($r["last_updated"]))) ?></td><td><?= badge($r["status"]) ?></td>
<td><div class="acts"><?= ib("/inventory-stock/admin/form.php?id=" . $r["stock_id"], "pencil") ?><?= ib_post("delete", $r["stock_id"], "trash-2", "Delete stock record STK-" . str_pad($r["stock_id"], 3, "0", STR_PAD_LEFT) . " (" . $r["product_name"] . ")? This cannot be undone.") ?></div></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="9" class="empty"><?= ($q !== "" || $status !== "") ? "No stock records match your search." : "No records found." ?></td></tr><?php endif; ?></tbody></table></div></section>
<?php page_end();
