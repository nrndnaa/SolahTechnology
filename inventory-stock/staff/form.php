<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";
require_once __DIR__ . "/../stock_rules.php";
require_role("staff");

$id = (int)($_GET["id"] ?? 0);
$st = $pdo->prepare("SELECT i.*, p.product_name, p.sku FROM inventory i JOIN product p ON p.product_id=i.product_id WHERE i.stock_id=?");
$st->execute([$id]); $r = $st->fetch() ?: go("/inventory-stock/staff/index.php");

// OP-2 T1: the form opens with the current value already filled in
$in = ["available_quantity" => (string)$r["available_quantity"], "reason" => ""];
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();
    $in = array_merge($in, array_intersect_key(stock_pick_fields($_POST), $in));         // FT-2 T2: staff can only send quantity + reason
    [$clean, $errors] = validate_stock($pdo, $in + stock_pick_fields([]), $r, ["available_quantity", "reason"]);
    if (!$errors) {
        try {
            $changed = stock_update($pdo, $id, ["available_quantity" => $clean["available_quantity"]], $clean["reason"] ?? "", user()["id"]);
            flash($changed ? "Stock quantity updated to " . $clean["available_quantity"] . "." : "No change: the quantity is already " . $clean["available_quantity"] . ".");
            go("/inventory-stock/staff/index.php");
        } catch (StockRuleException $ex) { flash($ex->getMessage(), true); }
    } else {
        flash("Please correct the highlighted fields.", true);
    }
}
page_start("Stock control", "Update Stock Quantity", $r["product_name"] . " · " . $r["sku"]);
stock_styles();
?>
<div class="fcard"><p class="cur">Current quantity: <b><?= (int)$r["available_quantity"] ?></b> · Reserved: <?= (int)$r["reserved_quantity"] ?> · Reorder level: <?= (int)$r["reorder_level"] ?> · <?= badge(stock_status_of($r)) ?></p>
<form method="post" novalidate><?= csrf_field() ?><div class="fgrid">
<div class="fg"><label>Available Quantity</label><input name="available_quantity" type="number" min="0" max="<?= STOCK_MAX_QTY ?>" step="1" autofocus onfocus="this.select()" value="<?= e($in["available_quantity"]) ?>"<?= stock_cls($errors, "available_quantity") ?>><?= stock_err($errors, "available_quantity") ?></div>
<div class="fg"><label>Reason for adjustment</label><select name="reason"<?= stock_cls($errors, "reason") ?>><?= stock_reason_options($in["reason"]) ?></select><?= stock_err($errors, "reason") ?></div>
</div><div class="fa"><a class="btn" href="<?= BASE ?>/inventory-stock/staff/index.php">Cancel</a><button class="btn gold">Update Quantity</button></div></form></div>
<?php page_end();
