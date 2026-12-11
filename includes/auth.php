<?php
session_start();
require_once __DIR__ . "/../config/db.php";

const CATS = ["Komputer (Office/Custom)", "Laptop", "Printer", "Ink Printer", "Toner", "Mouse (Wired/Wireless)", "Keyboard (Wired/Wireless)", "Speaker", "Phone Cable", "Laptop Charger", "Processor (CPU)", "RAM (PC/Laptop)", "SSD/HDD/NVMe", "Graphics Card (GPU)", "Motherboard PC", "Network Cable", "Gaming Chair", "Headphones", "PC Case", "Controller"];
const ORDER_STATUS = ["Pending", "Processing", "Packed", "Shipped", "Delivered", "Cancelled"];
const PURCHASE_STATUS = ["Pending", "Processing", "Shipped", "Delivered", "Cancelled"];

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8");
}
function rm($n)
{
    return "RM " . number_format((float)$n, 2);
}
function go($url)
{
    header("Location: " . rtrim(BASE, "/") . $url);
    exit;
}
function flash($m, $err = false)
{
    $_SESSION["flash"] = [$m, $err];
}
function user()
{
    return $_SESSION["user"] ?? null;
}

function require_role($role)
{
    if (!user()) go("/auth/login.php");
    if (user()["role"] !== $role) {
        http_response_code(403);
        flash("Access denied. Only Admin can modify purchase or payment status.", true);
        go("/dashboard.php");
    }
}
function require_login()
{
    if (!user()) go("/auth/login.php");
}

function csrf()
{
    if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));
    return $_SESSION["csrf"];
}
function csrf_field()
{
    return "<input type=\"hidden\" name=\"csrf\" value=\"" . csrf() . "\">";
}
function check_csrf()
{
    if (!hash_equals($_SESSION["csrf"] ?? "", $_POST["csrf"] ?? "")) {
        http_response_code(400);
        die("Invalid request.");
    }
}

function badge($s)
{
    $ok = ["Active", "Paid", "Delivered", "In Stock"];
    $bad = ["Inactive", "Cancelled", "Out of Stock"];
    $k = in_array($s, $ok) ? "ok" : (in_array($s, $bad) ? "bad" : ($s === "Shipped" ? "info" : "warn"));
    return "<span class=\"bdg $k\">" . e($s) . "</span>";
}
function stock_status($avail, $reorder)
{
    return $avail == 0 ? "Out of Stock" : ($avail <= $reorder ? "Low Stock" : "In Stock");
}
function options($list, $sel = "")
{
    $h = "";
    foreach ($list as $v) $h .= "<option" . ($v == $sel ? " selected" : "") . ">" . e($v) . "</option>";
    return $h;
}

// Set a new available quantity and log it in STOCK_ADJUSTMENT.
function set_stock_qty(PDO $pdo, $stockId, $newQty, $reason)
{
    $cur = (int)$pdo->query("SELECT available_quantity FROM inventory WHERE stock_id=" . (int)$stockId)->fetchColumn();
    $diff = $newQty - $cur;
    if ($diff == 0) return;
    $pdo->prepare("UPDATE inventory SET available_quantity=? WHERE stock_id=?")->execute([$newQty, $stockId]);
    $pdo->prepare("INSERT INTO stock_adjustment (stock_id,staff_id,adjustment_type,quantity_changed,adjustment_reason) VALUES (?,?,?,?,?)")
        ->execute([$stockId, user()["id"], $diff > 0 ? "Increase" : "Decrease", abs($diff), $reason]);
}
