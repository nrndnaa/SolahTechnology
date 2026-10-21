<?php
function nav_items() {
    return user()["role"] === "admin"
        ? [["Dashboard","/dashboard.php","layout-dashboard"],["Product Management","/product/index.php","package"],["Inventory & Stock","/inventory-stock/admin/index.php","boxes"],["Suppliers & Purchases","/supplier-purchase/index.php","truck"],["Customer Orders","/customer-order/admin/index.php","shopping-bag"]]
        : [["Dashboard","/dashboard.php","layout-dashboard"],["Inventory & Stock","/inventory-stock/staff/index.php","boxes"],["Customer Orders","/customer-order/staff/index.php","shopping-bag"]];
}

// $addUrl/$addLabel are optional: shows the gold button on the right.
function page_start($kick, $title, $desc, $addUrl = null, $addLabel = "") {
    $u = user(); $admin = $u["role"] === "admin"; $cur = $_SERVER["SCRIPT_NAME"];
    ?><!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?> | SolahTech</title>
<link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="<?= BASE ?>/assets/style.css"></head><body>
<aside class="side" id="side"><div class="brand"><div class="logo"><i data-lucide="cpu"></i></div><div><b>SOLAHTECH</b><small><?= $admin ? "Admin portal" : "Staff portal" ?></small></div></div>
<nav><?php foreach (nav_items() as [$l, $url, $ic]): $on = (BASE . $url === $cur) || (dirname(BASE . $url) !== BASE && strpos($cur, dirname(BASE . $url)) === 0); ?>
<a class="nav <?= $on ? "on" : "" ?>" href="<?= BASE . $url ?>"><i data-lucide="<?= $ic ?>" style="width:18px;height:18px"></i><span><?= e($l) ?></span></a>
<?php endforeach; ?></nav>
<div class="me"><div class="av"><?= e(strtoupper($u["name"][0])) ?></div><div><b style="font-size:12px"><?= e($u["name"]) ?></b><small><?= $admin ? "Inventory administrator" : "Store staff" ?></small></div></div></aside>
<div class="main"><header class="top"><button class="ib menu" onclick="document.getElementById(side).classList.toggle(open)"><i data-lucide="menu"></i></button>
<span style="margin-left:auto" class="uname"><?= e(ucfirst($u["role"])) ?></span>
<a class="btn" href="<?= BASE ?>/auth/logout.php" style="min-height:36px"><i data-lucide="log-out" style="width:15px;height:15px"></i>Logout</a></header>
<main class="content"><section class="ptop"><div><div class="kick"><?= e($kick) ?></div><h1><?= e($title) ?></h1><p class="desc"><?= e($desc) ?></p></div>
<?php if ($addUrl): ?><a class="btn gold" href="<?= BASE . $addUrl ?>"><i data-lucide="plus" style="width:16px;height:16px"></i><?= e($addLabel) ?></a><?php endif; ?></section>
<?php if (!empty($_SESSION["flash"])): [$m, $err] = $_SESSION["flash"]; unset($_SESSION["flash"]); ?><div class="flash <?= $err ? "err" : "" ?>"><?= e($m) ?></div><?php endif;
}
function page_end() { ?></main></div><script>lucide.createIcons()</script></body></html><?php }

// Small helper: icon button (link)
function ib($href, $icon, $cls = "") { return "<a class=\"ib $cls\" href=\"" . BASE . $href . "\"><i data-lucide=\"$icon\" style=\"width:16px;height:16px\"></i></a>"; }
// Small helper: POST icon button with confirm
function ib_post($action, $id, $icon, $confirm, $extra = []) {
    $h = "<form method=\"post\" class=\"inline\" onsubmit=\"return confirm( . e() . )\">" . csrf_field() . "<input type=\"hidden\" name=\"action\" value=\"$action\"><input type=\"hidden\" name=\"id\" value=\"" . (int)$id . "\">";
    foreach ($extra as $k => $v) $h .= "<input type=\"hidden\" name=\"" . e($k) . "\" value=\"" . e($v) . "\">";
    return $h . "<button class=\"ib d\"><i data-lucide=\"$icon\" style=\"width:16px;height:16px\"></i></button></form>";
}
