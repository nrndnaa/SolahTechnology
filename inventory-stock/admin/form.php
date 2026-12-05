<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_once __DIR__ . "/../stock_rules.php";
require_role("admin");

$id = (int)($_GET["id"] ?? 0);
$cur = null;
if ($id) {
    $st = $pdo->prepare("SELECT * FROM inventory WHERE stock_id=?"); $st->execute([$id]);
    $cur = $st->fetch() ?: go("/inventory-stock/admin/index.php");
}
$in = $cur ? array_merge(["reason" => ""], array_map("strval", $cur)) : ["product_id" => "", "available_quantity" => "0", "reserved_quantity" => "0", "reorder_level" => "5", "storage_location" => "", "reason" => ""];
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();
    $in = array_merge($in, stock_pick_fields($_POST));            // FT-2 T2: approved fields only
    [$clean, $errors] = validate_stock($pdo, $in, $cur);          // OP-3 T1: validation returns messages, page only shows them
    if (!$errors) {
        try {
            if ($cur) {
                stock_update($pdo, $id, $clean, $clean["reason"] ?? "Admin edit", user()["id"]);
                flash("Stock record updated.");
            } else {
                $newId = stock_create($pdo, $clean);
                flash("Stock record STK-" . str_pad($newId, 3, "0", STR_PAD_LEFT) . " saved.");
            }
            go("/inventory-stock/admin/index.php");
        } catch (StockRuleException $ex) { flash($ex->getMessage(), true); }   // FT-3 T2: friendly message, page keeps running
    } else {
        flash("Please correct the highlighted fields.", true);
    }
}

// FC-1 T2: only products that have no stock record yet can be chosen (or the current one when editing)
$st = $pdo->prepare("SELECT product_id, CONCAT(product_name,' (',sku,')') label FROM product WHERE product_id NOT IN (SELECT product_id FROM inventory) OR product_id=? ORDER BY product_name");
$st->execute([$cur["product_id"] ?? 0]); $prods = $st->fetchAll();

page_start("Stock control", $cur ? "Edit Stock Record" : "Add Stock Record", "Fill in the details below. Quantities are whole numbers from 0 to " . number_format(STOCK_MAX_QTY) . ".");
stock_styles();
?>
<div class="fcard"><form method="post" novalidate><?= csrf_field() ?><div class="fgrid">
<div class="fg"><label>Product</label><select name="product_id"<?= $cur ? " disabled" : stock_cls($errors, "product_id") ?>>
<?php if (!$cur): ?><option value="">-- Select product --</option><?php endif; ?>
<?php foreach ($prods as $p): ?><option value="<?= $p["product_id"] ?>" <?= $p["product_id"] == ($cur["product_id"] ?? $in["product_id"]) ? "selected" : "" ?>><?= e($p["label"]) ?></option><?php endforeach; ?></select><?= stock_err($errors, "product_id") ?></div>
<div class="fg"><label>Storage Location</label><input name="storage_location" maxlength="<?= STOCK_MAX_LOC_LEN ?>" placeholder="e.g. KL-A1-01" value="<?= e($in["storage_location"]) ?>"<?= stock_cls($errors, "storage_location") ?>><?= stock_err($errors, "storage_location") ?></div>
<div class="fg"><label>Available Quantity</label><input name="available_quantity" type="number" min="0" max="<?= STOCK_MAX_QTY ?>" step="1" autofocus value="<?= e($in["available_quantity"]) ?>"<?= stock_cls($errors, "available_quantity") ?>><?= stock_err($errors, "available_quantity") ?></div>
<div class="fg"><label>Reserved Quantity</label><input name="reserved_quantity" type="number" min="0" max="<?= STOCK_MAX_QTY ?>" step="1" value="<?= e($in["reserved_quantity"]) ?>"<?= stock_cls($errors, "reserved_quantity") ?>><?= stock_err($errors, "reserved_quantity") ?></div>
<div class="fg"><label>Reorder Level</label><input name="reorder_level" type="number" min="0" max="<?= STOCK_MAX_QTY ?>" step="1" value="<?= e($in["reorder_level"]) ?>"<?= stock_cls($errors, "reorder_level") ?>><?= stock_err($errors, "reorder_level") ?></div>
<?php if ($cur): ?>
<div class="fg"><label>Reason for quantity change</label><select name="reason"<?= stock_cls($errors, "reason") ?>><?= stock_reason_options($in["reason"]) ?></select><?= stock_err($errors, "reason") ?><span class="hint">Required when the available quantity changes. It is saved in the adjustment log.</span></div>
<?php endif; ?>
</div><div class="fa"><a class="btn" href="<?= BASE ?>/inventory-stock/admin/index.php">Cancel</a><button class="btn gold">Save Stock Record</button></div></form></div>
<?php page_end();
