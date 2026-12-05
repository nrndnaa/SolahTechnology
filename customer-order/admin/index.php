<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only admin can access
order_require_role("admin");

// Get search keyword
$q = trim((string)($_GET["q"] ?? ""));
$statusFilter = in_array($_GET["status"] ?? "", ORDER_STATUS, true) ? $_GET["status"] : "";

// QAS-3: "ORD-007" or "7" both find order 7
$idQ = preg_replace('/^ORD-?0*/i', '', $q);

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
        " . sql_items_list($pdo) . " AS items
    FROM customer_order co
    LEFT JOIN order_detail od ON co.order_id = od.order_id
    LEFT JOIN product p ON od.product_id = p.product_id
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
    "Track customer purchases, payments and deliveries.",
    "/customer-order/admin/order_check.php",
    "Check Order Records"
);
order_styles();
?>

<!-- CF-3: admin resets a forgotten staff password -->
<p style="margin:0 0 14px">
    <a class="btn" href="<?= e(rtrim(BASE, "/") . "/auth/reset_password.php") ?>">
        <i data-lucide="key-round" style="width:16px;height:16px"></i> Reset Staff Password
    </a>
</p>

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

            <button class="btn" type="submit">
                Search
            </button>

            <?php if ($q !== "" || $statusFilter !== ""): ?>
                <a class="btn" href="<?= e(rtrim(BASE, "/") . "/customer-order/admin/index.php") ?>">Clear</a>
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

                        <td>
                            ORD-<?= str_pad($order["order_id"], 3, "0", STR_PAD_LEFT) ?>
                        </td>

                        <td>
                            <b><?= e($order["customer_name"]) ?></b>
                            <!-- Phone partly hidden in the list -->
                            <small><?= e(mask_phone($order["customer_phone"] ?? "")) ?></small>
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

                                <!-- Edit Order (closed orders cannot be edited) -->
                                <?php if (!in_array($order["order_status"], ORDER_LOCKED, true)): ?>
                                    <?= ib(
                                        "/customer-order/admin/edit_order.php?id=" . $order["order_id"],
                                        "pencil"
                                    ) ?>
                                <?php endif; ?>

                                <!-- Delete Order (Pending / Cancelled only) -->
                                <?php if (in_array($order["order_status"], ORDER_DELETABLE, true)): ?>
                                    <?= ib(
                                        "/customer-order/admin/delete_order.php?id=" . $order["order_id"],
                                        "trash-2",
                                        "d"
                                    ) ?>
                                <?php endif; ?>

                                <!-- Cancel Order -->
                                <?php if (in_array("Cancelled", ORDER_FLOW[$order["order_status"]] ?? [], true)): ?>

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