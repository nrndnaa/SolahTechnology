<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_role("admin");

$id = (int)($_GET["id"] ?? 0);
$r = ["product_id"=>"","available_quantity"=>0,"reserved_quantity"=>0,"reorder_level"=>5,"storage_location"=>""];
if ($id) { $st = $pdo->prepare("SELECT * FROM inventory WHERE stock_id=?"); $st->execute([$id]); $r = $st->fetch() ?: go("/inventory-stock/admin/index.php"); }
// products that have no stock record yet (or the current one when editing)
$st = $pdo->prepare("SELECT product_id, CONCAT(product_name,' (',sku,')') label FROM product WHERE product_id NOT IN (SELECT product_id FROM inventory) OR product_id=? ORDER BY product_name");
$st->execute([$r["product_id"] ?: 0]); $prods = $st->fetchAll();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();
    $avail = max(0, (int)$_POST["available_quantity"]); $res = max(0, (int)$_POST["reserved_quantity"]); $ro = max(0, (int)$_POST["reorder_level"]); $loc = trim($_POST["storage_location"]);
    if ($id) {
        set_stock_qty($pdo, $id, $avail, "Admin edit");
        $pdo->prepare("UPDATE inventory SET reserved_quantity=?,reorder_level=?,storage_location=? WHERE stock_id=?")->execute([$res, $ro, $loc, $id]);
    } else {
        try { $pdo->prepare("INSERT INTO inventory (product_id,available_quantity,reserved_quantity,reorder_level,storage_location) VALUES (?,?,?,?,?)")->execute([(int)$_POST["product_id"], $avail, $res, $ro, $loc]); }
        catch (PDOException $ex) { flash("That product already has a stock record.", true); go("/inventory-stock/admin/form.php"); }
    }
    flash("Stock record saved."); go("/inventory-stock/admin/index.php");
}
page_start("Stock control", $id ? "Edit Stock Record" : "Add Stock Record", "Fill in the details below.");
?>
<div class="fcard"><form method="post"><?= csrf_field() ?><div class="fgrid">
<div class="fg"><label>Product</label><select name="product_id" <?= $id ? "disabled" : "required" ?>><?php foreach ($prods as $p): ?><option value="<?= $p["product_id"] ?>" <?= $p["product_id"] == $r["product_id"] ? "selected" : "" ?>><?= e($p["label"]) ?></option><?php endforeach; ?></select></div>
<div class="fg"><label>Storage Location</label><input name="storage_location" value="<?= e($r["storage_location"]) ?>"></div>
<div class="fg"><label>Available Quantity</label><input name="available_quantity" type="number" min="0" required value="<?= e($r["available_quantity"]) ?>"></div>
<div class="fg"><label>Reserved Quantity</label><input name="reserved_quantity" type="number" min="0" required value="<?= e($r["reserved_quantity"]) ?>"></div>
<div class="fg"><label>Reorder Level</label><input name="reorder_level" type="number" min="0" required value="<?= e($r["reorder_level"]) ?>"></div>
</div><div class="fa"><a class="btn" href="<?= BASE ?>/inventory-stock/admin/index.php">Cancel</a><button class="btn gold">Save Stock Record</button></div></form></div>
<?php page_end();
