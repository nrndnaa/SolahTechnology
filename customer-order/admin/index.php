<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only admin can access
require_role("admin");

// Get search keyword
$q = trim($_GET["q"] ?? "");

// Retrieve customer orders and purchased products
$stmt = $pdo->prepare("
    SELECT
        co.order_id,
        co.customer_name,
        co.customer_phone,
        co.order_date,
        co.total_amount,
        co.payment_status,
        co.order_status,
        GROUP_CONCAT(
            CONCAT(p.product_name, ' x', od.quantity)
            SEPARATOR ', '
        ) AS items
    FROM customer_order co
    LEFT JOIN order_detail od ON co.order_id = od.order_id
    LEFT JOIN product p ON od.product_id = p.product_id
    WHERE co.customer_name LIKE ?
       OR CAST(co.order_id AS CHAR) LIKE ?
    GROUP BY
        co.order_id,
        co.customer_name,
        co.customer_phone,
        co.order_date,
        co.total_amount,
        co.payment_status,
        co.order_status
    ORDER BY co.order_id DESC
");

$stmt->execute(["%$q%", "%$q%"]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary cards
$totalOrders = count($orders);
$pendingOrders = 0;
$paidOrders = 0;

foreach ($orders as $order) {
    if ($order["order_status"] === "Pending") {
        $pendingOrders++;
    }

    if ($order["payment_status"] === "Paid") {
        $paidOrders++;
    }
}

// Page layout
page_start(
    "Order fulfilment",
    "Customer Orders",
    "Track customer purchases, payments and deliveries."
);
?>

<!-- Summary Cards -->
<div class="cards">

    <div class="card">
        <div>
            <small>Total Orders</small>
            <strong><?= $totalOrders ?></strong>
        </div>
        <div class="ci">
            <i data-lucide="shopping-bag"></i>
        </div>
    </div>

    <div class="card">
        <div>
            <small>Pending Orders</small>
            <strong><?= $pendingOrders ?></strong>
        </div>
        <div class="ci">
            <i data-lucide="clock"></i>
        </div>
    </div>

    <div class="card">
        <div>
            <small>Paid Orders</small>
            <strong><?= $paidOrders ?></strong>
        </div>
        <div class="ci">
            <i data-lucide="check-circle"></i>
        </div>
    </div>

</div>

<!-- Customer Orders Table -->
<section class="panel">

    <div class="ph">

        <form class="filters" method="GET">

            <input
                type="text"
                name="q"
                placeholder="Search order ID or customer..."
                value="<?= e($q) ?>"
                style="width:260px"
            >

            <button class="btn" type="submit">
                Search
            </button>

        </form>

        <small><?= count($orders) ?> orders</small>

    </div>

    <div class="wrap">

        <table>

            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Fulfilment</th>
                    <th style="text-align:right">Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($orders as $order): ?>

                    <tr>

                        <td>
                            ORD-<?= str_pad($order["order_id"], 3, "0", STR_PAD_LEFT) ?>
                        </td>

                        <td>
                            <b><?= e($order["customer_name"]) ?></b>
                            <small><?= e($order["customer_phone"] ?? "") ?></small>
                        </td>

                        <td>
                            <?= e(date("d M Y", strtotime($order["order_date"]))) ?>
                        </td>

                        <td>
                            <?= e($order["items"] ?? "No items") ?>
                        </td>

                        <td>
                            <b><?= rm($order["total_amount"]) ?></b>
                        </td>

                        <td>
                            <?= badge($order["payment_status"]) ?>
                        </td>

                        <td>
                            <?= badge($order["order_status"]) ?>
                        </td>

                        <td>
                            <div class="acts">

                                <!-- View Order -->
                                <?= ib(
                                    "/customer-order/admin/view_order.php?id=" . $order["order_id"],
                                    "eye"
                                ) ?>

                                <!-- Edit Order -->
                                <?= ib(
                                    "/customer-order/admin/edit_order.php?id=" . $order["order_id"],
                                    "pencil"
                                ) ?>

                                <!-- Cancel Order -->
                                <?php if (!in_array($order["order_status"], ["Cancelled", "Delivered"], true)): ?>

                                    <form
                                        method="POST"
                                        action="<?= e(rtrim(BASE, "/") . "/customer-order/admin/cancel_order.php") ?>"
                                        class="inline"
                                        onsubmit="return confirm('Are you sure you want to cancel this order?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="order_id"
                                            value="<?= (int)$order["order_id"] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="ib d"
                                            title="Cancel Order"
                                        >
                                            <i
                                                data-lucide="ban"
                                                style="width:16px;height:16px"
                                            ></i>
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$orders): ?>

                    <tr>
                        <td colspan="8" class="empty">
                            No customer orders found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_end(); ?>