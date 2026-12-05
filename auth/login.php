<?php
require_once __DIR__ . "/../includes/auth.php";
if (user()) go("/dashboard.php");


const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 15 * 60;
const LOGIN_GENERAL_ERROR = "Invalid username or password.";

$err = "";
$role = in_array($_POST["role"] ?? "", ["admin", "staff"], true) ? $_POST["role"] : "admin";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Strict CSRF check: the token must exist in the session and match
    $sent = $_POST["csrf"] ?? "";
    if (!is_string($sent) || empty($_SESSION["csrf"]) || !hash_equals($_SESSION["csrf"], $sent)) {
        http_response_code(400);
        die("Invalid request. Please go back, refresh the page and try again.");
    }

    $st = $pdo->prepare("SELECT u.*, COALESCE(l.failed_attempts, 0) AS failed_attempts, COALESCE(l.locked_until, 0) AS locked_until
        FROM `user` u LEFT JOIN login_lock l ON l.user_id = u.user_id WHERE u.user_name = ?");
    $st->execute([trim((string)($_POST["username"] ?? ""))]);
    $u = $st->fetch();
    $now = time();

    if ($u && (int)$u["locked_until"] > $now) {
        // Account is locked: the password is not even checked
        $mins = (int)ceil(((int)$u["locked_until"] - $now) / 60);
        $err = "Too many failed attempts. This account is locked. Try again in $mins minute(s).";
    } elseif ($u && $u["user_role"] === $role && password_verify((string)($_POST["password"] ?? ""), $u["user_password"])) {
        $pdo->prepare("DELETE FROM login_lock WHERE user_id = ?")->execute([$u["user_id"]]);

        session_regenerate_id(true);
        $_SESSION["user"] = ["id" => $u["user_id"], "name" => $u["user_name"], "role" => $u["user_role"]];
        $_SESSION["last_activity"] = $now;

        // CF-3: temporary password -> change it first
        $mc = $pdo->prepare("SELECT must_change FROM order_password_reset WHERE user_id = ?");
        $mc->execute([$u["user_id"]]);
        if ((int)$mc->fetchColumn() === 1) go("/auth/change_password.php");

        go("/dashboard.php");
    } else {
        if ($u) {
            $fails = (int)$u["failed_attempts"] + 1;
            $lockedUntil = $fails >= LOGIN_MAX_ATTEMPTS ? $now + LOGIN_LOCK_SECONDS : null;
            $pdo->prepare("DELETE FROM login_lock WHERE user_id = ?")->execute([$u["user_id"]]);
            $pdo->prepare("INSERT INTO login_lock (user_id, failed_attempts, locked_until) VALUES (?, ?, ?)")
                ->execute([$u["user_id"], $lockedUntil ? 0 : $fails, $lockedUntil]);
            if ($lockedUntil) {
                $err = "Too many failed attempts. This account is locked. Try again in " . (LOGIN_LOCK_SECONDS / 60) . " minute(s).";
            }
        }
        // Same message whether the username or the password is wrong
        $err = $err ?: LOGIN_GENERAL_ERROR;
    }
}

// Message from other pages, for example "session ended after 15 minutes"
$notice = "";
if (!$err && !empty($_SESSION["flash"])) {
    $notice = $_SESSION["flash"][0];
    unset($_SESSION["flash"]);
}
?><!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login | SolahTech</title>
<link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="<?= BASE ?>/assets/style.css"></head><body>
<div id="login"><div class="lart"><h3>Computers, parts &amp; accessories</h3><p>Manage stock, suppliers and customer orders for SolahTech in one place.</p></div>
<div class="lform"><form class="lg" method="post"><?= csrf_field() ?><div class="brand"><div class="logo"><i data-lucide="cpu"></i></div><div><b>SOLAHTECH</b><small>Computer shop inventory</small></div></div>
<h2>Welcome back</h2><small>Choose your role and sign in.</small>
<div class="roles"><?php foreach (["admin", "staff"] as $r): ?><label style="margin:0"><input type="radio" name="role" value="<?= $r ?>" <?= $role === $r ? "checked" : "" ?> hidden onchange="this.form.querySelectorAll('.role').forEach(x=>x.classList.remove('on'));this.nextElementSibling.classList.add('on')"><span class="role <?= $role === $r ? "on" : "" ?>" style="display:block;text-align:center;cursor:pointer"><?= ucfirst($r) ?></span></label><?php endforeach; ?></div>
<label>Username</label><input name="username" placeholder="Enter username" required value="<?= e($_POST["username"] ?? "") ?>">
<label>Password</label><input name="password" type="password" placeholder="Enter password" required>
<?php if ($err): ?><div id="lerr" style="display:block"><?= e($err) ?></div><?php endif; ?>
<?php if ($notice): ?><div id="lerr" style="display:block"><?= e($notice) ?></div><?php endif; ?>
<button class="btn gold" style="width:100%;margin-top:18px;justify-content:center">Sign in</button>
<small style="text-align:center;margin-top:14px">Demo: admin / admin123 · staff / staff123</small></form></div></div>
<script>lucide.createIcons()</script></body></html>
