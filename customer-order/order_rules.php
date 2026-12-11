<?php
/**
 * ORDER RULES – Customer Order Management Module
 * ------------------------------------------------------------------
 * All quality rules from the SQAP (Noora Haidah, CB23095) live here, so
 * the admin pages and the staff pages follow exactly the same rules.
 *
 *  R1 Order Data Accuracy  – required fields, number checks, total calculated by the system
 *  R2 Status Change        – only the status changes in ORDER_FLOW are allowed
 *  R3 Data Loss            – Delivered orders can never be deleted; delete needs confirmation
 *  R4 Stock Mismatch       – stock checked when an order is created / changed, and updated
 *                            in the same transaction (deducted on create, returned on cancel)
 *  QAS-1 response measure  – 100% of saved totals = quantity × unit price, 0 invalid orders saved
 */

/* ------------------------------------------------------------------ */
/*  QAS-2 (Confidentiality) – access guard for this module only        */
/* ------------------------------------------------------------------ */

// "no-store": after logout, the browser Back button cannot show cached customer data
if (!headers_sent()) {
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("X-Frame-Options: DENY");
    header("X-Content-Type-Options: nosniff");
}

/** CF-4 (T11 Revoke Access): an order session ends after 15 minutes without activity. */
if (!defined("ORDER_IDLE_LIMIT")) define("ORDER_IDLE_LIMIT", 15 * 60);

/**
 * Not logged in -> login page. Wrong role -> HTTP 403 "Access denied" with no customer data.
 * (The shared require_role() only redirects to the dashboard without a message.)
 */
function order_require_role($role) {
    if (!user()) {
        flash("Please log in to continue.", true);
        go("/auth/login.php");
    }

    // CF-4 (T11): idle for more than 15 minutes -> end the session and ask for a new login
    $last = (int)($_SESSION["last_activity"] ?? time());
    if (time() - $last > ORDER_IDLE_LIMIT) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash("Your session ended after 15 minutes without activity. Please log in again.", true);
        go("/auth/login.php");
    }
    $_SESSION["last_activity"] = time();

    // CF-3 (T10): a temporary password set by the admin must be changed before any order page opens
    global $pdo;
    if (order_must_change_password($pdo, user()["id"])) {
        go("/auth/change_password.php");
    }

    if (user()["role"] !== $role) {
        order_deny_access();
    }
}

/*
 * CF-3: the "must change password" flag is kept in this module's own table (order_password_reset),
 * so the shared user table and the shared login page are not changed.
 * Create the table once with customer-order/order_security.sql.
 */
function order_must_change_password(PDO $pdo, $userId) {
    try {
        $st = $pdo->prepare("SELECT must_change FROM order_password_reset WHERE user_id = ?");
        $st->execute([$userId]);
        return (int)$st->fetchColumn() === 1;
    } catch (PDOException $e) {
        error_log("order_password_reset table missing: run customer-order/order_security.sql");
        return false;
    }
}

function order_deny_access() {
    http_response_code(403);
    $home = e(rtrim(BASE, "/") . "/dashboard.php");
    echo "<!doctype html><html lang=\"en\"><head><meta charset=\"UTF-8\"><title>Access denied | SolahTech</title>"
       . "<link rel=\"stylesheet\" href=\"" . e(rtrim(BASE, "/")) . "/assets/style.css\"></head><body>"
       . "<div style=\"max-width:480px;margin:12vh auto;padding:32px;background:#fff;border:1px solid #e1e1e8;border-radius:16px;text-align:center;font-family:sans-serif\">"
       . "<h1 style=\"margin-top:0\">Access denied</h1>"
       . "<p>You do not have permission to open this page.</p>"
       . "<a class=\"btn gold\" href=\"$home\">Back to dashboard</a></div></body></html>";
    exit;
}

/** Stricter CSRF check: the token must exist in the session AND match (empty tokens never pass). */
function order_check_csrf() {
    $sent = $_POST["csrf"] ?? "";
    if (!is_string($sent) || empty($_SESSION["csrf"]) || !hash_equals($_SESSION["csrf"], $sent)) {
        http_response_code(400);
        die("Invalid request. Please go back, refresh the page and try again.");
    }
}

/** QAS-3: styles for the error messages beside each field (printed once per page). */
function order_styles() {
    echo '<style>
.field-err{display:block;color:var(--bad,#C0443C);font-size:12px;font-weight:600;margin-top:5px}
.field-err::before{content:"\26A0  "}
input.has-err,select.has-err,textarea.has-err{border-color:var(--bad,#C0443C)!important;background:#FFF6F5!important}
</style>';
}

/* ------------------------------------------------------------------ */
/*  Order rules                                                        */
/* ------------------------------------------------------------------ */

/** R2: the only status changes the system allows (current status => next statuses). */
const ORDER_FLOW = [
    "Pending"    => ["Processing", "Cancelled"],
    "Processing" => ["Packed", "Cancelled"],
    "Packed"     => ["Shipped", "Cancelled"],
    "Shipped"    => ["Delivered"],
    "Delivered"  => [],          // completed – final
    "Cancelled"  => [],          // final
];

/** Products and quantities can only be changed before the order is processed. */
const ORDER_ITEMS_EDITABLE = ["Pending"];
/** These orders are closed: no edit at all. */
const ORDER_LOCKED = ["Delivered", "Cancelled"];
/** R3: only these may be deleted (admin only). Delivered history is never deleted. */
const ORDER_DELETABLE = ["Pending", "Cancelled"];

const ORDER_MAX_QTY  = 999;
const ORDER_MAX_ROWS = 20;

/* ------------------------------------------------------------------ */
/*  Small helpers                                                      */
/* ------------------------------------------------------------------ */

function order_code($id) {
    return "ORD-" . str_pad((string)(int)$id, 3, "0", STR_PAD_LEFT);
}

/** Money in integer sen, so totals are always exact (no floating point error). */
function to_cents($amount) {
    $s = trim((string)$amount);
    if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $s, $m)) {
        return (int)round(((float)$s) * 100);
    }
    $cents = ((int)$m[2]) * 100 + (int)str_pad(substr($m[3] ?? "", 0, 2), 2, "0");
    return $m[1] === "-" ? -$cents : $cents;
}

function cents_to_decimal($cents) {
    $cents = (int)$cents;
    $sign = $cents < 0 ? "-" : "";
    $cents = abs($cents);
    return sprintf("%s%d.%02d", $sign, intdiv($cents, 100), $cents % 100);
}

/** Statuses that may be chosen in the edit form: the current one + allowed next ones. */
function allowed_statuses($current) {
    return array_merge([$current], ORDER_FLOW[$current] ?? []);
}

function can_change_status($from, $to) {
    return $from === $to || in_array($to, ORDER_FLOW[$from] ?? [], true);
}

/** " FOR UPDATE" row lock on MySQL (ignored on other databases used for testing). */
function sql_lock(PDO $pdo) {
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === "mysql" ? " FOR UPDATE" : "";
}

/** "Mouse x2, Printer x1" list for the order table (MySQL syntax, or SQLite in the automated tests). */
function sql_items_list(PDO $pdo) {
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === "mysql"
        ? "GROUP_CONCAT(CONCAT(p.product_name, ' x', od.quantity) SEPARATOR ', ')"
        : "GROUP_CONCAT(p.product_name || ' x' || od.quantity, ', ')";
}

/** QAS-3: show an error message beside the field. */
function field_err($errors, $key) {
    if (empty($errors[$key])) return "";
    return '<small class="field-err" role="alert">' . e($errors[$key]) . "</small>";
}

/** QAS-2: phone is partly hidden in the order list, full number only on the detail page. */
function mask_phone($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if ($d === "") return "—";
    if (strlen($d) < 7) return str_repeat("*", strlen($d));
    return substr($d, 0, 3) . "-" . str_repeat("*", strlen($d) - 7) . substr($d, -4);
}

/* ------------------------------------------------------------------ */
/*  Validation (R1)                                                    */
/* ------------------------------------------------------------------ */

/**
 * Validates customer details. Returns errors keyed by field name.
 */
function validate_order_header($name, $phone, $date, $payment) {
    $errors = [];

    if ($name === "") {
        $errors["customer_name"] = "Customer name is required.";
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors["customer_name"] = "Customer name must be 2 to 100 characters.";
    } elseif (!preg_match("/^[\\p{L} .'\\/@-]+$/u", $name)) {
        $errors["customer_name"] = "Customer name can only contain letters, spaces and . ' / @ -";
    }

    $digits = preg_replace('/[\s-]/', '', $phone);
    if ($phone === "") {
        $errors["customer_phone"] = "Contact number is required.";
    } elseif (!preg_match('/^(?:\+?60|0)(?:1\d{8,9}|[3-9]\d{7,8})$/', $digits)) {
        $errors["customer_phone"] = "Enter a valid Malaysian number, e.g. 012-3456789.";
    }

    $d = DateTime::createFromFormat("!Y-m-d", $date);
    if (!$d || $d->format("Y-m-d") !== $date) {
        $errors["order_date"] = "Please enter a valid order date.";
    } elseif ($date > date("Y-m-d")) {
        $errors["order_date"] = "Order date cannot be in the future.";
    }

    if (!in_array($payment, ["Unpaid", "Paid"], true)) {
        $errors["payment_status"] = "Choose a valid payment status.";
    }

    return $errors;
}

/**
 * Validates product rows, takes the price from the database (never from the browser),
 * and checks the stock (R1, R4).
 *
 * $reserved      = product_id => quantity this order already holds (when editing), counted as available
 * $allowInactive = product ids that may stay in the order even if the product is now inactive
 *
 * Returns [items, errors]. Row errors use the key "row.<index>".
 */
function validate_order_items(PDO $pdo, $productIds, $quantities, $reserved = [], $allowInactive = []) {
    $errors = [];
    $items = [];

    if (!is_array($productIds) || !is_array($quantities) || count($productIds) === 0) {
        return [[], ["items" => "Add at least one product to the order."]];
    }
    if (count($productIds) !== count($quantities)) {
        return [[], ["items" => "Product rows are incomplete. Please check the form."]];
    }
    if (count($productIds) > ORDER_MAX_ROWS) {
        return [[], ["items" => "An order can have at most " . ORDER_MAX_ROWS . " products."]];
    }

    $stmt = $pdo->prepare("
        SELECT p.product_id, p.product_name, p.selling_price, p.product_status,
               COALESCE(i.available_quantity, 0) AS available
        FROM product p
        LEFT JOIN inventory i ON i.product_id = p.product_id
        WHERE p.product_id = ?
    ");

    $seen = [];
    foreach (array_values($productIds) as $i => $pid) {
        $qtyRaw = trim((string)(array_values($quantities)[$i] ?? ""));
        $pid = filter_var($pid, FILTER_VALIDATE_INT);

        if (!$pid || $pid < 1) {
            $errors["row.$i"] = "Choose a product.";
            continue;
        }
        if ($qtyRaw === "" || !preg_match('/^\d+$/', $qtyRaw)) {
            $errors["row.$i"] = "Quantity must be a whole number.";
            continue;
        }
        $qty = (int)$qtyRaw;
        if ($qty < 1) {
            $errors["row.$i"] = "Quantity must be at least 1.";
            continue;
        }
        if ($qty > ORDER_MAX_QTY) {
            $errors["row.$i"] = "Quantity cannot be more than " . ORDER_MAX_QTY . ".";
            continue;
        }
        if (isset($seen[$pid])) {
            $errors["row.$i"] = "This product is already in the order. Change its quantity instead.";
            continue;
        }
        $seen[$pid] = true;

        $stmt->execute([$pid]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            $errors["row.$i"] = "This product does not exist.";
            continue;
        }
        if ($p["product_status"] !== "Active" && !in_array($pid, $allowInactive, true)) {
            $errors["row.$i"] = "\"{$p["product_name"]}\" is inactive and cannot be ordered.";
            continue;
        }

        // R4: quantity cannot be more than the stock
        $available = (int)$p["available"] + (int)($reserved[$pid] ?? 0);
        if ($qty > $available) {
            $errors["row.$i"] = $available === 0
                ? "\"{$p["product_name"]}\" is out of stock."
                : "Only $available unit(s) of \"{$p["product_name"]}\" in stock.";
            continue;
        }

        $unit = to_cents($p["selling_price"]);
        $items[] = [
            "product_id" => $pid,
            "name"       => $p["product_name"],
            "quantity"   => $qty,
            "unit_cents" => $unit,
            "line_cents" => $unit * $qty,      // R1: subtotal = quantity × unit price
        ];
    }

    if (!$items && !$errors) {
        $errors["items"] = "Add at least one product to the order.";
    }
    return $errors ? [[], $errors] : [$items, []];
}

/* ------------------------------------------------------------------ */
/*  Stock (R4)                                                         */
/* ------------------------------------------------------------------ */

/**
 * Changes stock for one product and records it in stock_adjustment.
 * A decrease only succeeds when enough stock is left, so stock can never go negative,
 * even when two staff save orders at the same time.
 */
function order_stock_change(PDO $pdo, $productId, $delta, $reason, $userId) {
    if ($delta == 0) return;

    if ($delta < 0) {
        $st = $pdo->prepare("UPDATE inventory SET available_quantity = available_quantity - ?
                             WHERE product_id = ? AND available_quantity >= ?");
        $st->execute([-$delta, $productId, -$delta]);
    } else {
        $st = $pdo->prepare("UPDATE inventory SET available_quantity = available_quantity + ? WHERE product_id = ?");
        $st->execute([$delta, $productId]);
    }
    if ($st->rowCount() !== 1) {
        throw new OrderRuleException("Not enough stock for one of the products. Another order may have just used it. Please check the quantities.");
    }

    $sid = $pdo->prepare("SELECT stock_id FROM inventory WHERE product_id = ?");
    $sid->execute([$productId]);
    $pdo->prepare("INSERT INTO stock_adjustment (stock_id, staff_id, adjustment_type, quantity_changed, adjustment_reason)
                   VALUES (?, ?, ?, ?, ?)")
        ->execute([$sid->fetchColumn(), $userId, $delta > 0 ? "Increase" : "Decrease", abs($delta), $reason]);
}

function order_items_of(PDO $pdo, $orderId) {
    $st = $pdo->prepare("SELECT product_id, quantity FROM order_detail WHERE order_id = ? ORDER BY order_detail_id");
    $st->execute([$orderId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function order_return_stock(PDO $pdo, $orderId, $reason, $userId) {
    foreach (order_items_of($pdo, $orderId) as $it) {
        order_stock_change($pdo, (int)$it["product_id"], (int)$it["quantity"], $reason, $userId);
    }
}

/* ------------------------------------------------------------------ */
/*  Create / update / cancel / delete                                  */
/* ------------------------------------------------------------------ */

/** Creates an order and deducts stock in one transaction. Returns the new order id. */
function order_create(PDO $pdo, array $h, array $items, $userId) {
    $pdo->beginTransaction();
    try {
        $total = array_sum(array_column($items, "line_cents"));
        $pdo->prepare("
            INSERT INTO customer_order (staff_id, customer_name, customer_phone, order_date, total_amount, payment_status, order_status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$userId, $h["customer_name"], $h["customer_phone"], $h["order_date"],
                     cents_to_decimal($total), $h["payment_status"], $h["order_status"]]);
        $orderId = (int)$pdo->lastInsertId();

        order_insert_items($pdo, $orderId, $items);
        foreach ($items as $it) {
            order_stock_change($pdo, $it["product_id"], -$it["quantity"], "Customer order " . order_code($orderId), $userId);
        }
        $pdo->commit();
        return $orderId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Updates an order.
 * $items = null when products must not change (order already processed).
 * R2: the status change must be allowed. R4: stock is returned/deducted for item changes and cancellation.
 */
function order_update(PDO $pdo, $orderId, $expectedStatus, array $h, $items, $userId) {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT order_status FROM customer_order WHERE order_id = ?" . sql_lock($pdo));
        $st->execute([$orderId]);
        $current = $st->fetchColumn();

        if ($current === false) throw new OrderRuleException("Customer order not found.");
        if ($current !== $expectedStatus) throw new OrderRuleException("This order was changed by someone else. Please reload the page.");
        if (in_array($current, ORDER_LOCKED, true)) throw new OrderRuleException("A $current order can no longer be edited.");
        if (!can_change_status($current, $h["order_status"])) {
            throw new OrderRuleException("Status cannot change from $current to {$h["order_status"]}.");
        }

        $code = order_code($orderId);
        $cancelling = $h["order_status"] === "Cancelled";

        if ($items !== null && !$cancelling) {
            if (!in_array($current, ORDER_ITEMS_EDITABLE, true)) {
                throw new OrderRuleException("Products and quantities cannot be changed after the order is processed.");
            }
            order_return_stock($pdo, $orderId, "Order $code edited (old items returned)", $userId);
            $pdo->prepare("DELETE FROM order_detail WHERE order_id = ?")->execute([$orderId]);
            order_insert_items($pdo, $orderId, $items);
            foreach ($items as $it) {
                order_stock_change($pdo, $it["product_id"], -$it["quantity"], "Order $code edited", $userId);
            }
        }
        if ($cancelling) {
            order_return_stock($pdo, $orderId, "Order $code cancelled", $userId);
        }

        // R1: the total is always recalculated from the saved rows
        $total = order_recalculate_total($pdo, $orderId);

        $pdo->prepare("
            UPDATE customer_order
            SET customer_name = ?, customer_phone = ?, order_date = ?, total_amount = ?, payment_status = ?, order_status = ?
            WHERE order_id = ?
        ")->execute([$h["customer_name"], $h["customer_phone"], $h["order_date"], cents_to_decimal($total),
                     $h["payment_status"], $h["order_status"], $orderId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Quick status change (used by the buttons on the order details page). */
function order_change_status(PDO $pdo, $orderId, $to, $userId) {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT order_status FROM customer_order WHERE order_id = ?" . sql_lock($pdo));
        $st->execute([$orderId]);
        $from = $st->fetchColumn();
        if ($from === false) throw new OrderRuleException("Customer order not found.");
        if ($from === $to || !in_array($to, ORDER_FLOW[$from] ?? [], true)) {
            throw new OrderRuleException("Status cannot change from $from to $to.");
        }
        if ($to === "Cancelled") {
            order_return_stock($pdo, $orderId, "Order " . order_code($orderId) . " cancelled", $userId);
        }
        $pdo->prepare("UPDATE customer_order SET order_status = ? WHERE order_id = ? AND order_status = ?")
            ->execute([$to, $orderId, $from]);
        $pdo->commit();
        return $from;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function order_cancel(PDO $pdo, $orderId, $userId) {
    return order_change_status($pdo, $orderId, "Cancelled", $userId);
}

/** R3: admin only; Delivered (completed) orders are never deleted. */
function order_delete(PDO $pdo, $orderId, $userId, $role) {
    if ($role !== "admin") throw new OrderRuleException("Only admin can delete orders.");

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT order_status FROM customer_order WHERE order_id = ?" . sql_lock($pdo));
        $st->execute([$orderId]);
        $status = $st->fetchColumn();
        if ($status === false) throw new OrderRuleException("Customer order not found.");
        if (!in_array($status, ORDER_DELETABLE, true)) {
            throw new OrderRuleException($status === "Delivered"
                ? "Delivered orders cannot be deleted. The order history must be kept."
                : "A $status order cannot be deleted. Cancel it first.");
        }
        if ($status === "Pending") {   // cancelled orders already returned their stock
            order_return_stock($pdo, $orderId, "Order " . order_code($orderId) . " deleted", $userId);
        }
        $pdo->prepare("DELETE FROM order_detail WHERE order_id = ?")->execute([$orderId]);
        $pdo->prepare("DELETE FROM customer_order WHERE order_id = ?")->execute([$orderId]);
        $pdo->commit();
        return $status;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function order_insert_items(PDO $pdo, $orderId, array $items) {
    $st = $pdo->prepare("INSERT INTO order_detail (order_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
    foreach ($items as $it) {
        $st->execute([$orderId, $it["product_id"], $it["quantity"],
                      cents_to_decimal($it["unit_cents"]), cents_to_decimal($it["line_cents"])]);
    }
}

function order_recalculate_total(PDO $pdo, $orderId) {
    $st = $pdo->prepare("SELECT subtotal FROM order_detail WHERE order_id = ?");
    $st->execute([$orderId]);
    $total = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $s) $total += to_cents($s);
    return $total;
}

/* ------------------------------------------------------------------ */
/*  QAS-1 database check                                               */
/* ------------------------------------------------------------------ */

/**
 * Checks every saved order: subtotal = quantity × unit price, total = sum of subtotals,
 * quantity >= 1, no negative stock. Returns a list of problems (empty = 100% correct).
 */
function order_integrity_check(PDO $pdo) {
    $problems = [];
    $orders = $pdo->query("SELECT order_id, total_amount FROM customer_order ORDER BY order_id")->fetchAll(PDO::FETCH_ASSOC);
    $det = $pdo->prepare("SELECT quantity, unit_price, subtotal FROM order_detail WHERE order_id = ?");
    foreach ($orders as $o) {
        $code = order_code($o["order_id"]);
        $det->execute([$o["order_id"]]);
        $rows = $det->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) $problems[] = "$code has no products.";
        $sum = 0;
        foreach ($rows as $r) {
            if ((int)$r["quantity"] < 1) $problems[] = "$code has a quantity below 1.";
            if ((int)$r["quantity"] * to_cents($r["unit_price"]) !== to_cents($r["subtotal"])) {
                $problems[] = "$code: subtotal " . rm($r["subtotal"]) . " is not {$r["quantity"]} × " . rm($r["unit_price"]) . ".";
            }
            $sum += to_cents($r["subtotal"]);
        }
        if ($sum !== to_cents($o["total_amount"])) {
            $problems[] = "$code: total " . rm($o["total_amount"]) . " is not the sum of its products (" . rm($sum / 100) . ").";
        }
    }
    foreach ($pdo->query("SELECT p.product_name, i.available_quantity FROM inventory i JOIN product p ON p.product_id = i.product_id WHERE i.available_quantity < 0") as $r) {
        $problems[] = "Negative stock for \"{$r["product_name"]}\" ({$r["available_quantity"]}).";
    }
    return [count($orders), $problems];
}

class OrderRuleException extends RuntimeException {}
