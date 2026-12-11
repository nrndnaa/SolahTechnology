<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";

// QAS-2: only staff can use this action
order_require_role("staff");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}
order_check_csrf();

$orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
$to = (string)($_POST["to"] ?? "");

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/staff/index.php");
}

try {
    // R2: only the next allowed status is accepted (QAS-3: one click, under 30 seconds)
    $from = order_change_status($pdo, $orderId, $to, user()["id"]);
    flash("Order " . order_code($orderId) . " status changed: $from → $to.");
} catch (OrderRuleException $e) {
    flash($e->getMessage(), true);
} catch (Throwable $e) {
    error_log($e->getMessage());
    flash("Status could not be changed. Please try again.", true);
}

go("/customer-order/staff/view_order.php?id=" . $orderId);
