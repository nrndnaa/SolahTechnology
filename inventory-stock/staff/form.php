<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_role("staff");
$id = (int)($_GET["id"] ?? 0);
$st = $pdo->prepare("SELECT i.*, p.product_name, p.sku FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE i.stock_id=?");
$st->execute([$id]); $r = $st->fetch() ?: go("/inventory-stock/staff/index.php");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();
    set_stock_qty($pdo, $id, max(0, (int)$_POST["available_quantity"]), trim($_POST["reason"]) ?: "Staff update");
    flash("Stock quantity updated."); go("/inventory-stock/staff/index.php");
}
page_start("Stock control", "Update Stock Quantity", $r["product_name"] . " · " . $r["sku"]);
?>
<div class="fcard"><form method="post"><?= csrf_field() ?><div class="fgrid">
<div class="fg"><label>Available Quantity</label><input name="available_quantity" type="number" min="0" required value="<?= e($r["available_quantity"]) ?>"></div>
<div class="fg"><label>Reason for adjustment</label><input name="reason" placeholder="e.g. Stock count, damaged item"></div>
</div><div class="fa"><a class="btn" href="<?= BASE ?>/inventory-stock/staff/index.php">Cancel</a><button class="btn gold">Update Quantity</button></div></form></div>
<?php page_end();
