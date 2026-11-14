<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// QAS-2: delete is an admin-only page. Staff get "Access denied".
order_require_role("admin");

$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/admin/index.php");
}

$stmt = $pdo->prepare("SELECT * FROM customer_order WHERE order_id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    flash("Customer order not found.", true);
    go("/customer-order/admin/index.php");
}

// R3: Delivered orders are never deleted; Processing/Packed/Shipped must be cancelled first
if (!in_array($order["order_status"], ORDER_DELETABLE, true)) {
    flash($order["order_status"] === "Delivered"
        ? "Delivered orders cannot be deleted. The order history must be kept."
        : "A " . $order["order_status"] . " order cannot be deleted. Cancel it first.", true);
    go("/customer-order/admin/view_order.php?id=" . $orderId);
}

$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    order_check_csrf();

    // R3: the admin must type the order ID to confirm (stops accidental deletes)
    if (strtoupper(trim((string)($_POST["confirm_code"] ?? ""))) !== order_code($orderId)) {
        $error = "Type " . order_code($orderId) . " exactly to confirm.";
    } else {
        try {
            order_delete($pdo, $orderId, user()["id"], user()["role"]);
            flash("Customer order " . order_code($orderId) . " was deleted.");
            go("/customer-order/admin/index.php");
        } catch (OrderRuleException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = "The order could not be deleted. Please try again.";
        }
    }
}

$items = $pdo->prepare("
    SELECT p.product_name, od.quantity, od.subtotal
    FROM order_detail od JOIN product p ON p.product_id = od.product_id
    WHERE od.order_id = ?
");
$items->execute([$orderId]);
$items = $items->fetchAll(PDO::FETCH_ASSOC);

$code = order_code($orderId);

page_start("Order fulfilment", "Delete Customer Order", "Permanently remove an incorrect or duplicate order.");
order_styles();
?>

<section class="panel" style="max-width:640px">
    <div class="ph"><strong>Delete <?= e($code) ?>?</strong><?= badge($order["order_status"]) ?></div>
    <div style="padding:20px">
        <p>
            <b><?= e($order["customer_name"]) ?></b> ·
            <?= e(date("d M Y", strtotime($order["order_date"]))) ?> ·
            <?= rm($order["total_amount"]) ?>
        </p>
        <ul>
            <?php foreach ($items as $it): ?>
                <li><?= e($it["product_name"]) ?> × <?= (int)$it["quantity"] ?> (<?= rm($it["subtotal"]) ?>)</li>
            <?php endforeach; ?>
        </ul>

        <div class="flash err">
            This cannot be undone.
            <?php if ($order["order_status"] === "Pending"): ?>
                The products in this order will be returned to stock.
            <?php endif; ?>
            If the customer simply changed their mind, <b>cancel</b> the order instead so the record is kept.
        </div>

        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int)$orderId ?>">
            <label for="confirm_code">Type <b><?= e($code) ?></b> to confirm</label>
            <input
                id="confirm_code"
                name="confirm_code"
                autocomplete="off"
                required
                <?= $error ? 'class="has-err" aria-invalid="true"' : '' ?>
                style="max-width:220px"
            >
            <?php if ($error): ?><small class="field-err" role="alert"><?= e($error) ?></small><?php endif; ?>

            <div style="display:flex;gap:10px;margin-top:18px">
                <a class="btn" href="<?= e(rtrim(BASE, "/") . "/customer-order/admin/view_order.php?id=" . $orderId) ?>">Keep order</a>
                <button type="submit" class="btn" style="background:#c0392b;color:#fff;border-color:#c0392b">
                    <i data-lucide="trash-2" style="width:16px;height:16px"></i>
                    Delete permanently
                </button>
            </div>
        </form>
    </div>
</section>

<?php page_end(); ?>
