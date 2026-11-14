<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only staff can access
order_require_role("staff");

// Get Order ID
$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/staff/index.php");
}

// Retrieve customer order
$stmt = $pdo->prepare("
    SELECT
        co.order_id,
        co.customer_name,
        co.customer_phone,
        co.order_date,
        co.total_amount,
        co.payment_status,
        co.order_status
    FROM customer_order co
    WHERE co.order_id = ?
");

$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    flash("Customer order not found.", true);
    go("/customer-order/staff/index.php");
}

// Retrieve purchased products
$stmt = $pdo->prepare("
    SELECT
        p.product_name,
        p.sku,
        od.quantity,
        od.unit_price,
        od.subtotal
    FROM order_detail od
    JOIN product p
        ON od.product_id = p.product_id
    WHERE od.order_id = ?
    ORDER BY od.order_detail_id
");

$stmt->execute([$orderId]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format Order ID
$orderCode = "ORD-" . str_pad(
    $order["order_id"],
    3,
    "0",
    STR_PAD_LEFT
);

// Page layout
page_start(
    "Order fulfilment",
    "Order Details",
    "View customer information and purchased products."
);
order_styles();
?>

<!-- Back Button -->
<div style="margin-bottom:20px;">

    <a
        href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>"
        class="btn"
    >
        <i data-lucide="arrow-left" style="width:16px;height:16px"></i>
        Back to Customer Orders
    </a>

</div>

<!-- Order Information -->
<section class="panel">

    <div class="ph">

        <div>
            <strong><?= e($orderCode) ?></strong>
            <small>Customer order information</small>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?= badge($order["payment_status"]) ?>
            <?= badge($order["order_status"]) ?>
        </div>

    </div>

    <div class="fcard" style="max-width:none;border:0;">

        <div class="fgrid">

            <div class="fg">
                <label>Customer Name</label>
                <p><?= e($order["customer_name"]) ?></p>
            </div>

            <div class="fg">
                <label>Contact Number</label>
                <p><?= e($order["customer_phone"] ?: "—") ?></p>
            </div>

            <div class="fg">
                <label>Order Date</label>
                <p>
                    <?= e(date("d M Y", strtotime($order["order_date"]))) ?>
                </p>
            </div>

            <div class="fg">
                <label>Order ID</label>
                <p><?= e($orderCode) ?></p>
            </div>

            <div class="fg">
                <label>Payment Status</label>
                <p><?= badge($order["payment_status"]) ?></p>
            </div>

            <div class="fg">
                <label>Fulfilment Status</label>
                <p><?= badge($order["order_status"]) ?></p>
            </div>

        </div>

    </div>

</section>

<!-- Purchased Products -->
<section class="panel">

    <div class="ph">

        <strong>Purchased Products</strong>

        <small><?= count($items) ?> product(s)</small>

    </div>

    <div class="wrap">

        <table>

            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Quantity</th>
                    <th>Unit Price</th>
                    <th>Subtotal</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($items as $item): ?>

                    <tr>

                        <td>
                            <b><?= e($item["product_name"]) ?></b>
                        </td>

                        <td>
                            <?= e($item["sku"]) ?>
                        </td>

                        <td>
                            <?= (int)$item["quantity"] ?>
                        </td>

                        <td>
                            <?= rm($item["unit_price"]) ?>
                        </td>

                        <td>
                            <b><?= rm($item["subtotal"]) ?></b>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$items): ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No products found for this order.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <!-- Total Amount -->
    <div style="
        padding:20px;
        text-align:right;
        border-top:1px solid #ddd;
    ">

        <small>Total Amount</small>

        <h2 style="margin:6px 0;color:var(--gold);">
            <?= rm($order["total_amount"]) ?>
        </h2>

    </div>

</section>

<!-- Action Buttons -->
<?php
$status = $order["order_status"];
$base = rtrim(BASE, "/") . "/customer-order/staff/";
// R2: only the next allowed statuses are offered (Cancelled has its own button)
$nextSteps = array_values(array_diff(ORDER_FLOW[$status] ?? [], ["Cancelled"]));
?>
<div style="
    display:flex;
    flex-wrap:wrap;
    justify-content:flex-end;
    align-items:center;
    gap:10px;
    margin-bottom:20px;
">

    <a href="<?= e($base . "index.php") ?>" class="btn">Back</a>

    <?php foreach ($nextSteps as $next): ?>
        <!-- One-click status update -->
        <form method="POST" action="<?= e($base . "change_status.php") ?>" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int)$orderId ?>">
            <input type="hidden" name="to" value="<?= e($next) ?>">
            <button type="submit" class="btn gold">
                <i data-lucide="arrow-right-circle" style="width:16px;height:16px"></i>
                Mark as <?= e($next) ?>
            </button>
        </form>
    <?php endforeach; ?>

    <?php if (!in_array($status, ORDER_LOCKED, true)): ?>
        <a href="<?= e($base . "update_order.php?id=" . $orderId) ?>" class="btn">
            <i data-lucide="pencil" style="width:16px;height:16px"></i>
            Edit Order
        </a>
    <?php endif; ?>

    <?php if (in_array("Cancelled", ORDER_FLOW[$status] ?? [], true)): ?>
        <form method="POST" action="<?= e($base . "cancel_order.php") ?>" class="inline"
              onsubmit="return confirm('Cancel order <?= e(order_code($orderId)) ?>? Its products will be returned to stock.');">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int)$orderId ?>">
            <input type="hidden" name="back" value="view">
            <button type="submit" class="btn">
                <i data-lucide="ban" style="width:16px;height:16px"></i>
                Cancel Order
            </button>
        </form>
    <?php endif; ?>

</div>

<?php page_end(); ?>
