<?php
require_once __DIR__ . "/../includes/auth.php";
if (user()) go("/dashboard.php");

// Basic hardening headers (sent before any output)
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: same-origin");
header("Cache-Control: no-store");

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 15 * 60;
const LOGIN_GENERAL_ERROR = "Invalid username or password.";
// Valid bcrypt hash of a random string. Verified against when the username does not exist,
// so response time is the same for unknown and known users (prevents user enumeration by timing).
const LOGIN_DUMMY_HASH = '$2y$10$rTUXIW2S8J/teGUJpUz4p.Yw4YdEvuWslmvr9an/m7bY04Jic8xWW';

/** Read a POST field as a plain string (arrays or missing values become ""). */
function post_str(string $key): string
{
    $v = $_POST[$key] ?? "";
    return is_string($v) ? $v : "";
}

$err = "";
$role = in_array(post_str("role"), ["admin", "staff"], true) ? post_str("role") : "admin";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Strict CSRF check: the token must exist in the session and match
    $sent = $_POST["csrf"] ?? "";
    if (!is_string($sent) || empty($_SESSION["csrf"]) || !hash_equals($_SESSION["csrf"], $sent)) {
        http_response_code(400);
        die("Invalid request. Please go back, refresh the page and try again.");
    }

    $st = $pdo->prepare("SELECT u.*, COALESCE(l.failed_attempts, 0) AS failed_attempts, COALESCE(l.locked_until, 0) AS locked_until
        FROM `user` u LEFT JOIN login_lock l ON l.user_id = u.user_id WHERE u.user_name = ?");
    $st->execute([trim(post_str("username"))]);
    $u = $st->fetch();
    $now = time();
    $password = post_str("password");

    if ($u && (int)$u["locked_until"] > $now) {
        // Account is locked: the password is not even checked
        $mins = (int)ceil(((int)$u["locked_until"] - $now) / 60);
        $err = "Too many failed attempts. This account is locked. Try again in $mins minute(s).";
    } else {
        // Always run password_verify so timing does not reveal whether the user exists
        $passOk = password_verify($password, $u ? $u["user_password"] : LOGIN_DUMMY_HASH);

        if ($u && $passOk && $u["user_role"] === $role) {
            $pdo->prepare("DELETE FROM login_lock WHERE user_id = ?")->execute([$u["user_id"]]);

            session_regenerate_id(true);
            $_SESSION["user"] = ["id" => $u["user_id"], "name" => $u["user_name"], "role" => $u["user_role"]];
            $_SESSION["last_activity"] = $now;

            // CF-3: temporary password -> change it first
            $mc = $pdo->prepare("SELECT must_change FROM order_password_reset WHERE user_id = ?");
            $mc->execute([$u["user_id"]]);
            if ((int)$mc->fetchColumn() === 1) go("/auth/change_password.php");

            go("/dashboard.php");
        }

        if ($u) {
            $fails = (int)$u["failed_attempts"] + 1;
            $lockedUntil = $fails >= LOGIN_MAX_ATTEMPTS ? $now + LOGIN_LOCK_SECONDS : null;

            // Delete + insert in one transaction so two parallel attempts cannot corrupt the counter
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM login_lock WHERE user_id = ?")->execute([$u["user_id"]]);
            $pdo->prepare("INSERT INTO login_lock (user_id, failed_attempts, locked_until) VALUES (?, ?, ?)")
                ->execute([$u["user_id"], $lockedUntil ? 0 : $fails, $lockedUntil]);
            $pdo->commit();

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
    $notice = (string)$_SESSION["flash"][0];
    unset($_SESSION["flash"]);
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Login | SolahTech</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js" defer></script>
    <link rel="stylesheet" href="<?= BASE ?>/assets/style.css">
    <style>
        /* ---- Login page (scoped under .auth so it does not clash with style.css) ---- */
        .auth {
            --ink: #0a0a0a;
            --navy: #141414;
            --navy2: #1c1c1c;
            --line: #d9d9d9;
            --muted: #6b6b6b;
            --gold: #f5b301;
            --gold2: #e09f00;
            --cyan: #c0c0c0;
            --danger: #c62f3e;
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.1fr .9fr;
            font-family: "Work Sans", system-ui, sans-serif;
            color: var(--ink);
            background: #fff
        }

        .auth * {
            box-sizing: border-box
        }

        body {
            margin: 0
        }

        /* Left: illustration panel */
        .auth .hero {
            position: relative;
            overflow: hidden;
            color: #fff;
            padding: 48px 56px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            gap: 8px;
            background: radial-gradient(1200px 600px at 10% -10%, #3b3b3b 0%, transparent 60%), radial-gradient(900px 500px at 110% 110%, #5c4608 0%, transparent 55%), linear-gradient(160deg, #141414, #000)
        }

        .auth .hero::before {
            content: "";
            position: absolute;
            inset: 0;
            opacity: .35;
            pointer-events: none;
            background-image: linear-gradient(rgba(255, 255, 255, .05) 1px, transparent 1px), linear-gradient(90deg, rgba(255, 255, 255, .05) 1px, transparent 1px);
            background-size: 36px 36px;
            -webkit-mask-image: radial-gradient(circle at 50% 50%, #000 30%, transparent 80%);
            mask-image: radial-gradient(circle at 50% 50%, #000 30%, transparent 80%)
        }

        .auth .hero>* {
            position: relative
        }

        .auth .hero h3 {
            font-size: clamp(26px, 3vw, 38px);
            line-height: 1.15;
            margin: 0 0 12px;
            font-weight: 700;
            letter-spacing: -.02em
        }

        .auth .hero h3 span {
            color: var(--gold)
        }

        .auth .hero p {
            margin: 0;
            max-width: 440px;
            margin: 0 auto;
            color: #c9c9c9;
            line-height: 1.6;
            font-size: 15px
        }

        .auth .art {
            width: 100%;
            max-width: 680px;
            margin: 12px auto;
            display: block;
            filter: drop-shadow(0 24px 40px rgba(0, 0, 0, .45))
        }

        .auth .chips {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px
        }

        .auth .chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 500;
            background: rgba(255, 255, 255, .08);
            border: 1px solid rgba(255, 255, 255, .14);
            backdrop-filter: blur(6px)
        }

        .auth .chip svg {
            width: 16px;
            height: 16px;
            color: var(--cyan)
        }

        /* Right: form */
        .auth .panel {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px;
            background: linear-gradient(180deg, #fff, #f3f3f3)
        }

        .auth form {
            width: 100%;
            max-width: 400px
        }

        .auth .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px
        }

        .auth .logo {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            color: var(--ink);
            background: linear-gradient(135deg, var(--gold), var(--gold2));
            box-shadow: 0 6px 16px rgba(245, 179, 1, .35)
        }

        .auth .logo svg {
            width: 24px;
            height: 24px
        }

        .auth .brand b {
            display: block;
            letter-spacing: .08em;
            font-size: 16px
        }

        .auth .brand small {
            color: var(--muted);
            font-size: 12px
        }

        .auth h2 {
            margin: 0 0 4px;
            font-size: 28px;
            letter-spacing: -.02em
        }

        .auth .sub {
            color: var(--muted);
            font-size: 14px;
            display: block;
            margin-bottom: 22px
        }

        .auth .roles {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            padding: 5px;
            margin-bottom: 20px;
            background: #ececec;
            border-radius: 12px
        }

        .auth .roles label {
            margin: 0;
            position: relative
        }

        .auth .roles input {
            position: absolute;
            opacity: 0;
            inset: 0;
            cursor: pointer
        }

        .auth .roles span {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px;
            border-radius: 9px;
            font-weight: 600;
            font-size: 14px;
            color: var(--muted);
            transition: .2s
        }

        .auth .roles span svg {
            width: 16px;
            height: 16px
        }

        .auth .roles input:checked+span {
            background: #fff;
            color: var(--ink);
            box-shadow: 0 2px 8px rgba(0, 0, 0, .14)
        }

        .auth .roles input:focus-visible+span {
            outline: 2px solid var(--gold);
            outline-offset: 2px
        }

        .auth .field {
            margin-bottom: 16px
        }

        .auth .field>label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px
        }

        .auth .ctl {
            position: relative
        }

        .auth .ctl>svg.lead {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            color: #8a8a8a;
            pointer-events: none
        }

        .auth .ctl input {
            width: 100%;
            height: 46px;
            padding: 0 44px 0 42px;
            border: 1.5px solid var(--line);
            border-radius: 10px;
            font: inherit;
            font-size: 15px;
            background: #fff;
            color: var(--ink);
            transition: .15s
        }

        .auth .ctl input:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 4px rgba(245, 179, 1, .18)
        }

        .auth .toggle {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #8a8a8a;
            cursor: pointer;
            display: grid;
            place-items: center
        }

        .auth .toggle:hover {
            background: #efefef;
            color: var(--ink)
        }

        .auth .toggle svg {
            width: 18px;
            height: 18px
        }

        .auth .alert {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 14px;
            line-height: 1.45;
            margin: 4px 0 16px
        }

        .auth .alert.error {
            background: #fdecee;
            color: #8f1f2b;
            border: 1px solid #f6c7cc
        }

        .auth .alert.info {
            background: #f2f2f2;
            color: #2b2b2b;
            border: 1px solid #cfcfcf
        }

        .auth .alert svg {
            width: 18px;
            height: 18px;
            flex: none;
            margin-top: 1px
        }

        .auth .submit {
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 10px;
            cursor: pointer;
            font: inherit;
            font-weight: 700;
            font-size: 15px;
            color: var(--ink);
            background: linear-gradient(135deg, var(--gold), var(--gold2));
            box-shadow: 0 8px 20px rgba(245, 179, 1, .35);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: .15s
        }

        .auth .submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(245, 179, 1, .42)
        }

        .auth .submit:disabled {
            opacity: .7;
            cursor: progress;
            transform: none
        }

        .auth .submit svg {
            width: 18px;
            height: 18px
        }

        .auth .demo {
            display: block;
            text-align: center;
            margin-top: 18px;
            color: var(--muted);
            font-size: 12px
        }

        .auth .demo code {
            background: #eee;
            padding: 2px 6px;
            border-radius: 6px;
            font-size: 12px
        }

        /* Animations (disabled for users who prefer reduced motion) */
        @keyframes flow {
            to {
                stroke-dashoffset: -48
            }
        }

        @keyframes float {

            0%,
            100% {
                transform: translateY(0)
            }

            50% {
                transform: translateY(-8px)
            }
        }

        @keyframes blink {

            0%,
            49% {
                opacity: 1
            }

            50%,
            100% {
                opacity: 0
            }
        }

        .auth .trace {
            stroke-dasharray: 6 10;
            animation: flow 2.4s linear infinite
        }

        .auth .float {
            animation: float 5s ease-in-out infinite
        }

        .auth .float.d2 {
            animation-delay: -2s
        }

        .auth .float.d3 {
            animation-delay: -3.5s
        }

        .auth .cursor {
            animation: blink 1s steps(1) infinite
        }

        @media (prefers-reduced-motion:reduce) {

            .auth .trace,
            .auth .float,
            .auth .cursor {
                animation: none
            }
        }

        @media (max-width:900px) {
            .auth {
                grid-template-columns: 1fr
            }

            .auth .hero {
                display: none
            }

            .auth .panel {
                padding: 24px 20px 40px;
                align-items: flex-start
            }
        }
    </style>
</head>

<body>
    <div class="auth">

        <!-- ===== Left: tech illustration ===== -->
        <section class="hero" aria-hidden="false">
            <div>
                <h3>Computers, parts <span>&amp;</span> accessories</h3>
                <p>Manage stock, suppliers and customer orders for SolahTech in one place.</p>
            </div>


            <svg class="art" viewBox="0 0 560 420" role="img" aria-label="Illustration of a laptop, processor chip and memory module connected by circuit lines" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="gScreen" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#161616" />
                        <stop offset="1" stop-color="#000" />
                    </linearGradient>
                    <linearGradient id="gBody" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#ececec" />
                        <stop offset="1" stop-color="#9c9c9c" />
                    </linearGradient>
                    <linearGradient id="gChip" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#454545" />
                        <stop offset="1" stop-color="#151515" />
                    </linearGradient>
                    <linearGradient id="gGold" x1="0" y1="0" x2="1" y2="0">
                        <stop offset="0" stop-color="#ffd24d" />
                        <stop offset="1" stop-color="#e09f00" />
                    </linearGradient>
                    <radialGradient id="gGlow" cx=".5" cy=".5" r=".5">
                        <stop offset="0" stop-color="#f5b301" stop-opacity=".22" />
                        <stop offset="1" stop-color="#f5b301" stop-opacity="0" />
                    </radialGradient>
                </defs>

                <!-- soft glow behind everything -->
                <ellipse cx="280" cy="210" rx="260" ry="190" fill="url(#gGlow)" />

                <!-- circuit traces (animated) -->
                <g fill="none" stroke="#c0c0c0" stroke-width="2" stroke-linecap="round" opacity=".7">
                    <path class="trace" d="M40 120 H110 L140 90 H205" />
                    <path class="trace" d="M20 250 H80 L110 280 H150" />
                    <path class="trace" d="M520 200 H470 L440 230 H410" />
                    <path class="trace" d="M355 95 H330 L300 65 H250 V30" />
                    <path class="trace" d="M470 330 H420 L395 355 H330" />
                </g>
                <g fill="#c0c0c0">
                    <circle cx="40" cy="120" r="4" />
                    <circle cx="205" cy="90" r="4" />
                    <circle cx="20" cy="250" r="4" />
                    <circle cx="150" cy="280" r="4" />
                    <circle cx="520" cy="200" r="4" />
                    <circle cx="250" cy="30" r="4" />
                    <circle cx="470" cy="330" r="4" />
                </g>

                <!-- laptop -->
                <g>
                    <rect x="110" y="110" width="320" height="200" rx="16" fill="url(#gBody)" stroke="#d2d2d2" stroke-width="2" />
                    <rect x="124" y="124" width="292" height="172" rx="8" fill="url(#gScreen)" />
                    <!-- window bar -->
                    <circle cx="140" cy="138" r="4" fill="#f5b301" />
                    <circle cx="154" cy="138" r="4" fill="#c0c0c0" />
                    <circle cx="168" cy="138" r="4" fill="#f5b301" />
                    <rect x="124" y="150" width="292" height="1" fill="#333" />
                    <!-- code lines -->
                    <g>
                        <rect x="140" y="164" width="40" height="7" rx="3.5" fill="#ffffff" />
                        <rect x="186" y="164" width="70" height="7" rx="3.5" fill="#c0c0c0" />
                        <rect x="156" y="182" width="90" height="7" rx="3.5" fill="#f5b301" />
                        <rect x="252" y="182" width="48" height="7" rx="3.5" fill="#f5b301" />
                        <rect x="156" y="200" width="56" height="7" rx="3.5" fill="#c0c0c0" />
                        <rect x="218" y="200" width="104" height="7" rx="3.5" fill="#777" />
                        <rect x="156" y="218" width="120" height="7" rx="3.5" fill="#ffffff" />
                        <rect x="140" y="236" width="30" height="7" rx="3.5" fill="#ffffff" />
                        <rect x="176" y="236" width="64" height="7" rx="3.5" fill="#f5b301" />
                        <rect class="cursor" x="246" y="234" width="6" height="11" fill="#fff" />
                    </g>
                    <!-- mini bar chart on screen -->
                    <g transform="translate(330 196)">
                        <rect x="0" y="40" width="12" height="20" rx="3" fill="#555" />
                        <rect x="18" y="26" width="12" height="34" rx="3" fill="#c0c0c0" />
                        <rect x="36" y="10" width="12" height="50" rx="3" fill="#f5b301" />
                        <rect x="54" y="30" width="12" height="30" rx="3" fill="#c0c0c0" />
                    </g>
                    <!-- base -->
                    <path d="M80 314 H460 L440 336 Q436 342 428 342 H112 Q104 342 100 336 Z" fill="#b4b4b4" stroke="#e6e6e6" stroke-width="2" />
                    <rect x="240" y="314" width="80" height="7" rx="3.5" fill="#6a6a6a" />
                </g>

                <!-- CPU chip (floating) -->
                <g transform="translate(385 28)">
                    <g class="float">
                        <rect x="-6" y="-6" width="112" height="112" rx="14" fill="none" stroke="url(#gGold)" stroke-width="8" stroke-dasharray="5 7" opacity=".95" />
                        <rect x="0" y="0" width="100" height="100" rx="12" fill="url(#gChip)" stroke="#c0c0c0" stroke-width="2" />
                        <rect x="24" y="24" width="52" height="52" rx="8" fill="#0a0a0a" stroke="#c0c0c0" stroke-width="2" />
                        <path d="M38 50 h8 m8 0 h8 M50 38 v8 m0 8 v8" stroke="#c0c0c0" stroke-width="3" stroke-linecap="round" />
                        <circle cx="50" cy="50" r="5" fill="#f5b301" />
                    </g>
                </g>

                <!-- RAM module (floating) -->
                <g transform="translate(40 330)">
                    <g class="float d2">
                        <rect x="0" y="0" width="170" height="44" rx="6" fill="#1a1a1a" stroke="#c0c0c0" stroke-width="1.5" />
                        <rect x="12" y="8" width="26" height="24" rx="3" fill="#0a0a0a" />
                        <rect x="46" y="8" width="26" height="24" rx="3" fill="#0a0a0a" />
                        <rect x="80" y="8" width="26" height="24" rx="3" fill="#0a0a0a" />
                        <rect x="114" y="8" width="26" height="24" rx="3" fill="#0a0a0a" />
                        <rect x="6" y="38" width="158" height="6" fill="none" stroke="url(#gGold)" stroke-width="6" stroke-dasharray="3 3" />
                    </g>
                </g>

                <!-- SSD / drive (floating) -->
                <g transform="translate(440 280)">
                    <g class="float d3">
                        <rect x="0" y="0" width="90" height="60" rx="8" fill="#242424" stroke="#c0c0c0" stroke-width="2" />
                        <rect x="10" y="10" width="46" height="8" rx="4" fill="#c0c0c0" />
                        <rect x="10" y="24" width="30" height="5" rx="2.5" fill="#777" />
                        <circle cx="72" cy="44" r="5" fill="#f5b301" />
                    </g>
                </g>

                <!-- wifi / signal -->
                <g transform="translate(40 40)" fill="none" stroke="#f5b301" stroke-width="3" stroke-linecap="round">
                    <path d="M0 28 a40 40 0 0 1 56 0" />
                    <path d="M10 38 a26 26 0 0 1 36 0" />
                    <path d="M20 48 a12 12 0 0 1 16 0" />
                    <circle cx="28" cy="58" r="3" fill="#f5b301" stroke="none" />
                </g>
            </svg>

            <div class="chips">
                <span class="chip"><i data-lucide="cpu"></i>Parts &amp; components</span>
                <span class="chip"><i data-lucide="truck"></i>Suppliers</span>
                <span class="chip"><i data-lucide="shopping-cart"></i>Customer orders</span>
                <span class="chip"><i data-lucide="bar-chart-3"></i>Live stock</span>
            </div>
        </section>

        <!-- ===== Right: sign-in form ===== -->
        <main class="panel">
            <form method="post" autocomplete="on" novalidate id="loginForm">
                <?= csrf_field() ?>

                <div class="brand">
                    <div class="logo"><i data-lucide="cpu"></i></div>
                    <div><b>SOLAHTECH</b><small>Computer shop inventory</small></div>
                </div>

                <h2>Welcome back</h2>
                <span class="sub">Choose your role and sign in.</span>

                <div class="roles" role="radiogroup" aria-label="Role">
                    <?php foreach (["admin" => "shield-check", "staff" => "users"] as $r => $icon): ?>
                        <label>
                            <input type="radio" name="role" value="<?= $r ?>" <?= $role === $r ? "checked" : "" ?>>
                            <span><i data-lucide="<?= $icon ?>"></i><?= ucfirst($r) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="field">
                    <label for="username">Username</label>
                    <div class="ctl">
                        <i data-lucide="user" class="lead"></i>
                        <input id="username" name="username" placeholder="Enter username" required maxlength="100"
                            autocomplete="username" autocapitalize="none" spellcheck="false" autofocus
                            value="<?= e($_POST["username"] ?? "") ?>">
                    </div>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="ctl">
                        <i data-lucide="lock" class="lead"></i>
                        <input id="password" name="password" type="password" placeholder="Enter password" required maxlength="200"
                            autocomplete="current-password">
                        <button type="button" class="toggle" id="togglePw" aria-label="Show password" aria-pressed="false">
                            <i data-lucide="eye"></i>
                        </button>
                    </div>
                </div>

                <?php if ($err): ?>
                    <div class="alert error" role="alert"><i data-lucide="triangle-alert"></i><span><?= e($err) ?></span></div>
                <?php endif; ?>
                <?php if ($notice): ?>
                    <div class="alert info" role="status"><i data-lucide="info"></i><span><?= e($notice) ?></span></div>
                <?php endif; ?>

                <button class="submit" type="submit" id="submitBtn"><span>Sign in</span><i data-lucide="arrow-right"></i></button>

                <!-- Remove this line before going live -->
                <small class="demo">Demo: <code>admin / admin123</code> · <code>staff / staff123</code></small>
            </form>
        </main>
    </div>

    <script>
        (function() {
            function icons() {
                if (window.lucide) lucide.createIcons();
            }
            window.addEventListener("load", icons);

            var form = document.getElementById("loginForm");
            var pw = document.getElementById("password");
            var tg = document.getElementById("togglePw");
            var btn = document.getElementById("submitBtn");

            // Show / hide password
            tg.addEventListener("click", function() {
                var show = pw.type === "password";
                pw.type = show ? "text" : "password";
                tg.setAttribute("aria-pressed", show);
                tg.setAttribute("aria-label", show ? "Hide password" : "Show password");
                tg.innerHTML = '<i data-lucide="' + (show ? "eye-off" : "eye") + '"></i>';
                icons();
                pw.focus();
            });

            // Prevent double submit
            form.addEventListener("submit", function() {
                if (!form.checkValidity()) return;
                btn.disabled = true;
                btn.querySelector("span").textContent = "Signing in…";
            });
        })();
    </script>
</body>

</html>