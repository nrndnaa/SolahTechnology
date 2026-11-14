<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";

// QAS-2: only admin can use this action
order_require_role("admin");

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

// Verify CSRF token
order_check_csrf();

$orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
$back = filter_input(INPUT_POST, "back") === "view"
    ? "/customer-order/admin/view_order.php?id=" . (int)$orderId
    : "/customer-order/admin/index.php";

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/admin/index.php");
}

try {
    // R2: only Pending, Processing and Packed orders can be cancelled
    // R4: the products of the cancelled order are returned to stock
    order_cancel($pdo, $orderId, user()["id"]);
    flash("Customer order " . order_code($orderId) . " cancelled. Its products were returned to stock.");
} catch (OrderRuleException $e) {
    flash($e->getMessage(), true);
} catch (Throwable $e) {
    error_log($e->getMessage());
    flash("Order could not be cancelled. Please try again.", true);
}

go($back);
