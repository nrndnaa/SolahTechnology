<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../customer-order/order_rules.php";

/*
 * CF-3 (T10 Change Credential Settings) – Customer Order Management Module
 * After the admin resets a password (auth/reset_password.php),
 * the user must set a new one here before any customer order page opens.
 * Only the hash is ever stored (T7). The shared login page is not changed.
 */
if (!user()) go("/auth/login.php");

$errors = [];
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    order_check_csrf();

    $current = (string)($_POST["current_password"] ?? "");
    $new     = (string)($_POST["new_password"] ?? "");
    $confirm = (string)($_POST["confirm_password"] ?? "");

    $st = $pdo->prepare("SELECT user_password FROM `user` WHERE user_id = ?");
    $st->execute([user()["id"]]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($current, $hash)) {
        $errors["current_password"] = "The current (temporary) password is not correct.";
    }
    if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
        $errors["new_password"] = "Use at least 8 characters with at least one letter and one number.";
    } elseif ($new === $current) {
        $errors["new_password"] = "The new password must be different from the temporary password.";
    }
    if ($confirm !== $new) {
        $errors["confirm_password"] = "The two new passwords do not match.";
    }

    if (!$errors) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE `user` SET user_password = ? WHERE user_id = ?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), user()["id"]]);
        $pdo->prepare("DELETE FROM order_password_reset WHERE user_id = ?")->execute([user()["id"]]);
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION["last_activity"] = time();
        flash("Your password was changed successfully.");
        go(user()["role"] === "admin" ? "/customer-order/admin/index.php" : "/customer-order/staff/index.php");
    }
}

function pw_err($errors, $k) {
    return isset($errors[$k]) ? '<small class="field-err" role="alert">' . e($errors[$k]) . '</small>' : "";
}
$forced = order_must_change_password($pdo, user()["id"]);
?><!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Change Password | SolahTech</title>
<link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="<?= rtrim(BASE, "/") ?>/assets/style.css"><?php order_styles(); ?></head><body>
<div id="login"><div class="lart"><h3>Keep customer data safe</h3><p>Choose a new password that only you know.</p></div>
<div class="lform"><form class="lg" method="post"><?= csrf_field() ?>
<div class="brand"><div class="logo"><i data-lucide="key-round"></i></div><div><b>SOLAHTECH</b><small>Customer orders</small></div></div>
<h2>Change password</h2>
<small><?= $forced ? "Your password was reset by the admin. Set a new password before you open customer orders." : "Set a new password for " . e(user()["name"]) . "." ?></small>
<label for="current_password">Current (temporary) password</label>
<input id="current_password" name="current_password" type="password" required autocomplete="current-password"><?= pw_err($errors, "current_password") ?>
<label for="new_password">New password</label>
<input id="new_password" name="new_password" type="password" required autocomplete="new-password" placeholder="At least 8 characters, letters and numbers"><?= pw_err($errors, "new_password") ?>
<label for="confirm_password">Confirm new password</label>
<input id="confirm_password" name="confirm_password" type="password" required autocomplete="new-password"><?= pw_err($errors, "confirm_password") ?>
<button class="btn gold" style="width:100%;margin-top:18px;justify-content:center">Save new password</button>
<small style="text-align:center;margin-top:14px"><a href="<?= rtrim(BASE, "/") ?>/auth/logout.php">Log out</a></small></form></div></div>
<script>lucide.createIcons()</script></body></html>
