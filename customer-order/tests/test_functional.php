<?php
/**
 * QAS-1 (Functional Correctness) automated tests – Customer Order Management Module
 * Runs the real order rules (includes/order_rules.php) against a fresh test database
 * built from database/solahtech.sql. Made-up customer data only (SQAP 6.8).
 *
 * Run:  php customer-order/tests/test_functional.php
 */
require __DIR__ . "/harness.php";

$pdo = fresh_test_db();
// Load only the helper functions used by the rules (no session / no page)
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8"); }
function rm($n) { return "RM " . number_format((float)$n, 2); }
require __DIR__ . "/../order_rules.php";

const ADMIN = 1;
const STAFF = 2;

function stock(PDO $pdo, $pid) {
    return (int)$pdo->query("SELECT available_quantity FROM inventory WHERE product_id = " . (int)$pid)->fetchColumn();
}
function orders(PDO $pdo) {
    return (int)$pdo->query("SELECT COUNT(*) FROM customer_order")->fetchColumn();
}
function status(PDO $pdo, $id) {
    return $pdo->query("SELECT order_status FROM customer_order WHERE order_id = " . (int)$id)->fetchColumn();
}
function header_ok($over = []) {
    return array_merge(["customer_name" => "Ahmad bin Ali", "customer_phone" => "012-3456789",
        "order_date" => date("Y-m-d"), "payment_status" => "Unpaid", "order_status" => "Pending"], $over);
}
/** Same steps as add_order.php: validate header + items, then save. */
function try_create(PDO $pdo, $h, $pids, $qtys) {
    $errors = validate_order_header($h["customer_name"], $h["customer_phone"], $h["order_date"], $h["payment_status"]);
    [$items, $ie] = validate_order_items($pdo, $pids, $qtys);
    $errors += $ie;
    if ($errors) return [null, $errors];
    try {
        return [order_create($pdo, $h, $items, STAFF), []];
    } catch (OrderRuleException $e) {
        return [null, ["items" => $e->getMessage()]];
    }
}
function throws(callable $fn) {
    try { $fn(); return null; } catch (OrderRuleException $e) { return $e->getMessage(); }
}

suite("QAS-1 Functional Correctness");

// ---------------- Create: valid and invalid input (R1, R4) ----------------
$before = stock($pdo, 5);
[$id, $err] = try_create($pdo, header_ok(), [5, 3], [3, 2]);   // mouse 69 × 3 + printer 749 × 2
$total = $id ? $pdo->query("SELECT total_amount FROM customer_order WHERE order_id = $id")->fetchColumn() : null;
check("TC-F01", "R1,R4", "Functional", "Create a valid order with 2 products",
    "Mouse ×3 @ RM69, Printer ×2 @ RM749",
    "Saved; total RM 1,705.00; mouse stock −3",
    $id ? "Saved " . order_code($id) . ", total " . rm($total) . ", mouse stock {$before}→" . stock($pdo, 5) : "Rejected: " . implode(" ", $err),
    $id && to_cents($total) === 170500 && stock($pdo, 5) === $before - 3);

$n = orders($pdo);
[$id, $err] = try_create($pdo, header_ok(), [5], ["0"]);
check("TC-F02", "R1", "Boundary value", "Quantity 0 (below minimum)", "Mouse ×0",
    "Rejected with message; 0 orders saved", $id ? "Saved" : "Rejected: " . implode(" ", $err) . "; orders " . ($n === orders($pdo) ? "unchanged" : "CHANGED"),
    !$id && $n === orders($pdo) && isset($err["row.0"]));

[$id, $err] = try_create($pdo, header_ok(), [5], ["1"]);
check("TC-F03", "R1", "Boundary value", "Quantity 1 (minimum)", "Mouse ×1",
    "Saved", $id ? "Saved " . order_code($id) : "Rejected: " . implode(" ", $err), (bool)$id);

$s = stock($pdo, 4);   // toner, stock 3
[$id, $err] = try_create($pdo, header_ok(), [4], [(string)($s + 1)]);
check("TC-F04", "R4", "Boundary value", "Quantity = stock + 1", "Toner ×" . ($s + 1) . " (stock $s)",
    "Rejected: only $s in stock; stock unchanged", $id ? "Saved" : "Rejected: " . implode(" ", $err) . "; stock " . stock($pdo, 4),
    !$id && stock($pdo, 4) === $s);

[$id, $err] = try_create($pdo, header_ok(), [4], [(string)$s]);
check("TC-F05", "R4", "Boundary value", "Quantity = stock (maximum)", "Toner ×$s (stock $s)",
    "Saved; stock becomes 0", $id ? "Saved " . order_code($id) . "; stock " . stock($pdo, 4) : "Rejected: " . implode(" ", $err),
    $id && stock($pdo, 4) === 0);

[$id, $err] = try_create($pdo, header_ok(), [7], ["1"]);
check("TC-F06", "R4", "Functional", "Order an out-of-stock product", "SSD (stock 0) ×1",
    "Rejected: out of stock", $id ? "Saved" : "Rejected: " . implode(" ", $err), !$id && str_contains(implode(" ", $err), "out of stock"));

$n = orders($pdo);
[$id, $err] = try_create($pdo, header_ok(["customer_name" => ""]), [5], ["1"]);
check("TC-F07", "R1", "Functional", "Empty customer name", "Name = \"\"",
    "Rejected: 'Customer name is required.'; nothing saved", $id ? "Saved" : "Rejected: " . ($err["customer_name"] ?? "-"),
    !$id && isset($err["customer_name"]) && $n === orders($pdo));

$bad = [];
foreach (["12345", "abc-defg", "012345", "+1 555 1234567"] as $ph) {
    [$id, $err] = try_create($pdo, header_ok(["customer_phone" => $ph]), [5], ["1"]);
    if ($id || !isset($err["customer_phone"])) $bad[] = $ph;
}
[$okId] = try_create($pdo, header_ok(["customer_phone" => "+60 13-998 7766"]), [5], ["1"]);
check("TC-F08", "R1", "Functional", "Invalid and valid phone numbers", "12345, abc-defg, 012345, +1 555…; +60 13-998 7766",
    "4 invalid rejected; valid Malaysian number saved", $bad ? "Accepted invalid: " . implode(", ", $bad) : "All invalid rejected" . ($okId ? "; valid saved" : "; VALID REJECTED"),
    !$bad && $okId);

$bad = [];
foreach (["1.5", "-1", "abc", "", "1e2"] as $q) {
    [$id, $err] = try_create($pdo, header_ok(), [5], [$q]);
    if ($id) $bad[] = $q;
}
check("TC-F09", "R1", "Equivalence partitioning", "Non-whole-number quantities", "1.5, -1, abc, (empty), 1e2",
    "All rejected", $bad ? "Accepted: " . implode(", ", $bad) : "All rejected", !$bad);

[$id, $err] = try_create($pdo, header_ok(), [5, 5], ["1", "2"]);
check("TC-F10", "R1", "Functional", "Same product selected twice", "Mouse ×1 and Mouse ×2",
    "Rejected with message", $id ? "Saved" : "Rejected: " . implode(" ", $err), !$id);

[$id, $err] = try_create($pdo, header_ok(["order_date" => date("Y-m-d", strtotime("+3 days"))]), [5], ["1"]);
check("TC-F11", "R1", "Boundary value", "Order date in the future", "Today + 3 days",
    "Rejected", $id ? "Saved" : "Rejected: " . ($err["order_date"] ?? "-"), !$id && isset($err["order_date"]));

$pdo->exec("UPDATE product SET selling_price = 45.90 WHERE product_id = 5");
[$id, $err] = try_create($pdo, header_ok(), [5], ["3"]);
$row = $id ? $pdo->query("SELECT od.subtotal, co.total_amount FROM order_detail od JOIN customer_order co ON co.order_id = od.order_id WHERE od.order_id = $id")->fetch() : null;
check("TC-F12", "R1", "Functional", "Decimal price total is exact", "Mouse ×3 @ RM45.90",
    "Subtotal and total = RM 137.70", $row ? "Subtotal " . rm($row["subtotal"]) . ", total " . rm($row["total_amount"]) : "Rejected",
    $row && to_cents($row["subtotal"]) === 13770 && to_cents($row["total_amount"]) === 13770);

$pdo->exec("UPDATE product SET product_status = 'Inactive' WHERE product_id = 6");
[$id, $err] = try_create($pdo, header_ok(), [6], ["1"]);
check("TC-F13", "R1", "Functional", "Order an inactive product", "Ryzen CPU (Inactive) ×1",
    "Rejected", $id ? "Saved" : "Rejected: " . implode(" ", $err), !$id);
$pdo->exec("UPDATE product SET product_status = 'Active' WHERE product_id = 6");

// Price tampering: price never comes from the form
[$id, $err] = try_create($pdo, header_ok(), [8], ["1"]);
$sub = $id ? $pdo->query("SELECT unit_price FROM order_detail WHERE order_id = $id")->fetchColumn() : null;
check("TC-F14", "R1", "Functional", "Price is taken from the database", "RTX ×1 (form sends no price)",
    "Unit price = product price RM 1,349.00", $sub !== null ? "Unit price " . rm($sub) : "Rejected", $sub !== null && to_cents($sub) === 134900);
$rtxOrder = $id;

// ---------------- Update (R1, R4) ----------------
$s8 = stock($pdo, 8);
[$items] = validate_order_items($pdo, [8], ["2"], [8 => 1], [8]);
order_update($pdo, $rtxOrder, "Pending", header_ok(), $items, STAFF);
$t = $pdo->query("SELECT total_amount FROM customer_order WHERE order_id = $rtxOrder")->fetchColumn();
check("TC-F15", "R1,R4", "Functional", "Change quantity while Pending", order_code($rtxOrder) . ": RTX 1 → 2",
    "Total RM 2,698.00; stock −1", "Total " . rm($t) . "; stock {$s8}→" . stock($pdo, 8),
    to_cents($t) === 269800 && stock($pdo, 8) === $s8 - 1);

order_change_status($pdo, $rtxOrder, "Processing", STAFF);
$msg = throws(fn() => order_update($pdo, $rtxOrder, "Processing", header_ok(["order_status" => "Processing"]), $items, STAFF));
check("TC-F16", "R1", "Functional", "Change quantity after the order is processed", order_code($rtxOrder) . " (Processing)",
    "Rejected", $msg ? "Rejected: $msg" : "Allowed", (bool)$msg);

// ---------------- Status rules (R2) ----------------
check("TC-F17", "R2", "State transition", "Allowed change Processing → Packed", order_code($rtxOrder),
    "Status = Packed", (order_change_status($pdo, $rtxOrder, "Packed", STAFF) ?: "") . " → " . status($pdo, $rtxOrder),
    status($pdo, $rtxOrder) === "Packed");

[$p] = try_create($pdo, header_ok(), [5], ["1"]);
$bad = [];
foreach ([["Pending", "Delivered"], ["Pending", "Shipped"], ["Pending", "Pending"]] as [$f, $to]) {
    if (!throws(fn() => order_change_status($pdo, $p, $to, STAFF))) $bad[] = "$f→$to";
}
check("TC-F18", "R2", "State transition", "Skipping steps is blocked", "Pending → Delivered / Shipped / Pending",
    "All rejected; status stays Pending", ($bad ? "Allowed: " . implode(", ", $bad) : "All rejected") . "; status " . status($pdo, $p),
    !$bad && status($pdo, $p) === "Pending");

$msg = throws(fn() => order_update($pdo, $p, "Pending", header_ok(["order_status" => "Delivered"]), null, STAFF));
check("TC-F19", "R2", "State transition", "Edit form posts a status that is not allowed", "Pending → Delivered via edit form",
    "Rejected", $msg ? "Rejected: $msg" : "Allowed", (bool)$msg && status($pdo, $p) === "Pending");

foreach (["Processing", "Packed", "Shipped", "Delivered"] as $to) order_change_status($pdo, $p, $to, STAFF);
$msg1 = throws(fn() => order_change_status($pdo, $p, "Pending", STAFF));
$msg2 = throws(fn() => order_cancel($pdo, $p, STAFF));
check("TC-F20", "R2", "State transition", "Delivered order is final", order_code($p) . " Delivered → Pending / Cancelled",
    "Both rejected", ($msg1 && $msg2) ? "Both rejected" : "Allowed", $msg1 && $msg2 && status($pdo, $p) === "Delivered");
$deliveredOrder = $p;

// ---------------- Cancel (R2, R4) ----------------
[$c] = try_create($pdo, header_ok(), [2], ["2"]);
$s2 = stock($pdo, 2);
order_cancel($pdo, $c, STAFF);
check("TC-F21", "R4", "Integration", "Cancel returns products to stock", order_code($c) . ": Lenovo ×2",
    "Status Cancelled; stock +2", status($pdo, $c) . "; stock {$s2}→" . stock($pdo, 2),
    status($pdo, $c) === "Cancelled" && stock($pdo, 2) === $s2 + 2);

$msg = throws(fn() => order_cancel($pdo, $c, STAFF));
check("TC-F22", "R2,R4", "State transition", "Cancel an already cancelled order", order_code($c),
    "Rejected; stock not returned twice", ($msg ? "Rejected" : "Allowed") . "; stock " . stock($pdo, 2),
    $msg && stock($pdo, 2) === $s2 + 2);

[$sh] = try_create($pdo, header_ok(), [5], ["1"]);
foreach (["Processing", "Packed", "Shipped"] as $to) order_change_status($pdo, $sh, $to, STAFF);
$msg = throws(fn() => order_cancel($pdo, $sh, STAFF));
check("TC-F23", "R2", "State transition", "Cancel a Shipped order", order_code($sh),
    "Rejected", $msg ? "Rejected: $msg" : "Allowed", (bool)$msg);

// ---------------- Delete (R3) ----------------
$msg = throws(fn() => order_delete($pdo, $deliveredOrder, ADMIN, "admin"));
$exists = (bool)status($pdo, $deliveredOrder);
check("TC-F24", "R3", "Functional", "Admin deletes a Delivered (completed) order", order_code($deliveredOrder),
    "Rejected; record kept", ($msg ? "Rejected: $msg" : "Deleted") . "; record " . ($exists ? "kept" : "LOST"), $msg && $exists);

$msg = throws(fn() => order_delete($pdo, $rtxOrder, ADMIN, "admin"));
check("TC-F25", "R3", "Functional", "Admin deletes a Packed order", order_code($rtxOrder),
    "Rejected: cancel first", $msg ? "Rejected: $msg" : "Deleted", (bool)$msg && status($pdo, $rtxOrder));

[$d] = try_create($pdo, header_ok(), [3], ["2"]);
$msg = throws(fn() => order_delete($pdo, $d, STAFF, "staff"));
check("TC-F26", "R3", "Functional", "Staff deletes an order", order_code($d),
    "Rejected: admin only", $msg ? "Rejected: $msg" : "Deleted", (bool)$msg && status($pdo, $d));

$s3 = stock($pdo, 3);
order_delete($pdo, $d, ADMIN, "admin");
check("TC-F27", "R3,R4", "Functional", "Admin deletes a Pending duplicate order", order_code($d) . ": Printer ×2",
    "Deleted; stock +2", (status($pdo, $d) ? "Still exists" : "Deleted") . "; stock {$s3}→" . stock($pdo, 3),
    !status($pdo, $d) && stock($pdo, 3) === $s3 + 2);

// ---------------- Race condition (R4) ----------------
$s1 = stock($pdo, 1);
[$items] = validate_order_items($pdo, [1], [(string)$s1]);        // passes validation...
$pdo->exec("UPDATE inventory SET available_quantity = 1 WHERE product_id = 1");   // ...another staff sells first
$n = orders($pdo);
$msg = throws(fn() => order_create($pdo, header_ok(), $items, STAFF));
check("TC-F28", "R4", "Integration", "Two staff sell the last stock at the same time", "Custom PC ×$s1, stock drops to 1 before save",
    "Rejected; nothing saved; stock not negative", ($msg ? "Rejected" : "Saved") . "; orders " . ($n === orders($pdo) ? "unchanged" : "CHANGED") . "; stock " . stock($pdo, 1),
    $msg && $n === orders($pdo) && stock($pdo, 1) === 1);


// ---------------- FC-4: every pair of the six statuses (R2) ----------------
// 6 statuses -> 30 changes to a different status: 7 allowed (ORDER_FLOW), 23 must be blocked
$path = ["Pending" => [], "Processing" => ["Processing"], "Packed" => ["Processing", "Packed"],
    "Shipped" => ["Processing", "Packed", "Shipped"], "Delivered" => ["Processing", "Packed", "Shipped", "Delivered"],
    "Cancelled" => ["Cancelled"]];
$pid = (int)$pdo->query("SELECT product_id FROM inventory i JOIN product p USING (product_id) WHERE p.product_status = 'Active' ORDER BY i.available_quantity DESC LIMIT 1")->fetchColumn();
$allowedOk = 0; $blockedOk = 0; $wrong = [];
$all = ["Pending", "Processing", "Packed", "Shipped", "Delivered", "Cancelled"];
foreach ($all as $from) {
    foreach ($all as $to) {
        if ($from === $to) continue;
        [$o] = try_create($pdo, header_ok(), [$pid], ["1"]);
        foreach ($path[$from] as $step) order_change_status($pdo, $o, $step, STAFF);
        $shouldPass = in_array($to, ORDER_FLOW[$from] ?? [], true);
        $msg = throws(fn() => order_change_status($pdo, $o, $to, STAFF));
        $now = status($pdo, $o);
        if ($shouldPass && !$msg && $now === $to) $allowedOk++;
        elseif (!$shouldPass && $msg && $now === $from) $blockedOk++;
        else $wrong[] = "$from→$to";
    }
}
check("TC-F31", "R2", "State transition", "All 30 status changes: 7 allowed are saved, 23 not allowed are blocked",
    "Every pair of Pending, Processing, Packed, Shipped, Delivered, Cancelled",
    "7/7 allowed saved; 23/23 blocked (status unchanged)",
    "$allowedOk/7 allowed saved; $blockedOk/23 blocked" . ($wrong ? "; WRONG: " . implode(", ", $wrong) : ""),
    $allowedOk === 7 && $blockedOk === 23 && !$wrong);

// ---------------- Database check (QAS-1 response measure) ----------------
[$count, $problems] = order_integrity_check($pdo);
check("TC-F29", "R1", "Database check", "All saved totals = quantity × unit price", "$count orders in the test database",
    "0 problems (100% correct)", count($problems) . " problem(s)" . ($problems ? ": " . implode(" | ", $problems) : ""), !$problems);

$pdo->exec("UPDATE customer_order SET total_amount = total_amount + 1 WHERE order_id = 1");
[, $problems] = order_integrity_check($pdo);
check("TC-F30", "R1", "Database check", "Data check detects a wrong total", "ORD-001 total changed by RM1 directly in the database",
    "Problem reported for ORD-001", $problems ? implode(" | ", $problems) : "Not detected", (bool)$problems && str_contains($problems[0], "ORD-001"));

finish("functional");
