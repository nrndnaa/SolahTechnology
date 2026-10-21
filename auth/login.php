<?php
require_once __DIR__ . "/../includes/auth.php";
if (user()) go("/dashboard.php");

$err = "";
$role = $_POST["role"] ?? "admin";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $st = $pdo->prepare("SELECT * FROM `user` WHERE user_name = ? AND user_role = ?");
    $st->execute([trim($_POST["username"] ?? ""), $role]);
    $u = $st->fetch();
    if ($u && password_verify($_POST["password"] ?? "", $u["user_password"])) {
        session_regenerate_id(true);
        $_SESSION["user"] = ["id" => $u["user_id"], "name" => $u["user_name"], "role" => $u["user_role"]];
        go("/dashboard.php");
    }
    $err = "Incorrect username or password for the $role role.";
}
?><!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login | SolahTech</title>
<link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="<?= BASE ?>/assets/style.css"></head><body>
<div id="login"><div class="lart"><h3>Computers, parts &amp; accessories</h3><p>Manage stock, suppliers and customer orders for SolahTech in one place.</p></div>
<div class="lform"><form class="lg" method="post"><div class="brand"><div class="logo"><i data-lucide="cpu"></i></div><div><b>SOLAHTECH</b><small>Computer shop inventory</small></div></div>
<h2>Welcome back</h2><small>Choose your role and sign in.</small>
<div class="roles"><?php foreach (["admin", "staff"] as $r): ?><label style="margin:0"><input type="radio" name="role" value="<?= $r ?>" <?= $role === $r ? "checked" : "" ?> hidden onchange="this.form.querySelectorAll('.role').forEach(x=>x.classList.remove('on'));this.nextElementSibling.classList.add('on')"><span class="role <?= $role === $r ? "on" : "" ?>" style="display:block;text-align:center;cursor:pointer"><?= ucfirst($r) ?></span></label><?php endforeach; ?></div>
<label>Username</label><input name="username" placeholder="Enter username" required value="<?= e($_POST["username"] ?? "") ?>">
<label>Password</label><input name="password" type="password" placeholder="Enter password" required>
<?php if ($err): ?><div id="lerr" style="display:block"><?= e($err) ?></div><?php endif; ?>
<button class="btn gold" style="width:100%;margin-top:18px;justify-content:center">Sign in</button>
<small style="text-align:center;margin-top:14px">Demo: admin / admin123 · staff / staff123</small></form></div></div>
<script>lucide.createIcons()</script></body></html>
