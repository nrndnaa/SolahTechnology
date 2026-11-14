<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only Staff can access
order_require_role("staff");

// Get search keyword
$q = trim((string)($_GET["q"] ?? ""));
$statusFilter = in_array($_GET["status"] ?? "", ORDER_STATUS, true) ? $_GET["status"] : "";

// QAS-3: "ORD-007" or "7" both find order 7
$idQ = preg_replace('/^ORD-?0*/i', '', $q);

// Retrieve customer orders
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
    LEFT JOIN order_detail od
        ON co.order_id = od.order_id
    LEFT JOIN product p
        ON od.product_id = p.product_id
    WHERE (co.customer_name LIKE ?
       OR CAST(co.order_id AS CHAR) LIKE ?
       OR co.customer_phone LIKE ?)
      AND (? = '' OR co.order_status = ?)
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

$stmt->execute(["%$q%", "%$idQ%", "%$q%", $statusFilter, $statusFilter]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate summary cards
$totalOrders = count($orders);
$pendingOrders = 0;
$completedOrders = 0;

foreach ($orders as $order) {

    if ($order["order_status"] === "Pending") {
        $pendingOrders++;
    }

    if ($order["order_status"] === "Delivered") {
        $completedOrders++;
    }
}

// Page Layout
page_start(
    "Order fulfilment",
    "Customer Orders",
    "Manage customer purchases and update order fulfilment.",
    "/customer-order/staff/add_order.php",
    "Add Order"
);
order_styles();
?>

<!-- Summary Cards -->
<div class="cards">

    <!-- Total Orders -->
    <div class="card">
        <div>
            <small>Total Orders</small>
            <strong><?= $totalOrders ?></strong>
        </div>

        <div class="ci">
            <i data-lucide="shopping-bag"></i>
        </div>
    </div>

    <!-- Pending Orders -->
    <div class="card">
        <div>
            <small>Pending Orders</small>
            <strong><?= $pendingOrders ?></strong>
        </div>

        <div class="ci">
            <i data-lucide="clock"></i>
        </div>
    </div>

    <!-- Completed Orders -->
    <div class="card">
        <div>
            <small>Completed Orders</small>
            <strong><?= $completedOrders ?></strong>
        </div>

        <div class="ci">
            <i data-lucide="check-circle"></i>
        </div>
    </div>

</div>

<!-- Customer Orders Table -->
<section class="panel">

    <div class="ph">

        <!-- Search -->
        <form class="filters" method="GET">

            <input
                type="text"
                name="q"
                placeholder="Search order ID, customer or phone..."
                value="<?= e($q) ?>"
                aria-label="Search orders"
                style="width:260px"
            >

            <select name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                <?php foreach (ORDER_STATUS as $s): ?>
                    <option <?= $statusFilter === $s ? "selected" : "" ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn">
                Search
            </button>

            <?php if ($q !== "" || $statusFilter !== ""): ?>
                <a class="btn" href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>">Clear</a>
            <?php endif; ?>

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

                        <!-- Order ID -->
                        <td>
                            ORD-<?= str_pad(
                                $order["order_id"],
                                3,
                                "0",
                                STR_PAD_LEFT
                            ) ?>
                        </td>

                        <!-- Customer -->
                        <td>
                            <b><?= e($order["customer_name"]) ?></b>

                            <!-- Phone partly hidden in the list -->
                            <small><?= e(mask_phone($order["customer_phone"] ?? "")) ?></small>
                        </td>

                        <!-- Date -->
                        <td>
                            <?= e(date(
                                "d M Y",
                                strtotime($order["order_date"])
                            )) ?>
                        </td>

                        <!-- Items -->
                        <td>
                            <?= e($order["items"] ?? "No items") ?>
                        </td>

                        <!-- Total -->
                        <td>
                            <b><?= rm($order["total_amount"]) ?></b>
                        </td>

                        <!-- Payment -->
                        <td>
                            <?= badge($order["payment_status"]) ?>
                        </td>

                        <!-- Fulfilment -->
                        <td>
                            <?= badge($order["order_status"]) ?>
                        </td>

                        <!-- Actions -->
                        <td>

                            <div class="acts">

                                <!-- View Order -->
                                <?= ib(
                                    "/customer-order/staff/view_order.php?id=" .
                                    $order["order_id"],
                                    "eye"
                                ) ?>

                                <!-- Update Order Status -->
                                <?php if (!in_array(
                                    $order["order_status"],
                                    ["Delivered", "Cancelled"],
                                    true
                                )): ?>

                                    <?= ib(
                                        "/customer-order/staff/update_order.php?id=" .
                                        $order["order_id"],
                                        "pencil"
                                    ) ?>

                                    <?php if (in_array("Cancelled", ORDER_FLOW[$order["order_status"]] ?? [], true)): ?>
                                    <!-- Cancel Order (not allowed once Shipped) -->
                                    <form
                                        method="POST"
                                        action="<?= e(
                                            rtrim(BASE, "/") .
                                            "/customer-order/staff/cancel_order.php"
                                        ) ?>"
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

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <!-- No Orders -->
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