<?php
require_once __DIR__ . "/../../includes/auth.php";

// Only Admin can cancel orders
require_role("admin");

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

// Verify CSRF token
check_csrf();

// Get Order ID
$orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);

// Validate Order ID
if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/admin/index.php");
}

// Check current order status
$stmt = $pdo->prepare("
    SELECT order_status
    FROM customer_order
    WHERE order_id = ?
");

$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Check whether order exists
if (!$order) {
    flash("Customer order not found.", true);
    go("/customer-order/admin/index.php");
}

// Prevent cancellation of completed or cancelled orders
if (in_array($order["order_status"], ["Delivered", "Cancelled"], true)) {
    flash("This order cannot be cancelled.", true);
    go("/customer-order/admin/index.php");
}

// Update order status
$stmt = $pdo->prepare("
    UPDATE customer_order
    SET order_status = 'Cancelled'
    WHERE order_id = ?
      AND order_status NOT IN ('Delivered', 'Cancelled')
");

$stmt->execute([$orderId]);

if ($stmt->rowCount() > 0) {
    flash("Customer order cancelled successfully.");
} else {
    flash("Order could not be cancelled.", true);
}

// Redirect to Customer Orders
go("/customer-order/admin/index.php");