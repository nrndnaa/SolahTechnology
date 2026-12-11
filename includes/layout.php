<?php

function nav_items()
{
    return user()["role"] === "admin"
        ? [
            ["Dashboard", "/dashboard.php", "layout-dashboard"],
            ["Product Management", "/product/index.php", "package"],
            ["Inventory & Stock", "/inventory-stock/admin/index.php", "boxes"],
            ["Suppliers & Purchases", "/supplier-purchase/index.php", "truck"],
            ["Customer Orders", "/customer-order/admin/index.php", "shopping-bag"]
        ]
        : [
            ["Dashboard", "/dashboard.php", "layout-dashboard"],
            ["Product Management", "/product/index.php", "package"],
            ["Inventory & Stock", "/inventory-stock/staff/index.php", "boxes"],
            ["Customer Orders", "/customer-order/staff/index.php", "shopping-bag"]
        ];
}

// Start page layout
function page_start($kick, $title, $desc, $addUrl = null, $addLabel = "")
{
    $u = user();
    $admin = $u["role"] === "admin";
    $base = rtrim(BASE, "/");

    // Current page URL (extra slashes removed so the active menu always matches)
    $cur = preg_replace('#/+#', '/', parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));

?>
    <!doctype html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title><?= e($title) ?> | SolahTech</title>

        <link
            href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap"
            rel="stylesheet">

        <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>

        <link rel="stylesheet" href="<?= $base ?>/assets/style.css">

        <style>
            /* ---------- Sidebar: menu scrolls, user + logout stay at the bottom ---------- */
            .side {
                display: flex;
                flex-direction: column;
            }

            .side nav {
                flex: 1;
                min-height: 0;
                overflow-y: auto;
            }

            .side-foot {
                margin-top: 14px;
                padding-top: 14px;
                border-top: 1px solid #2C2C31;
                display: grid;
                gap: 10px;
            }

            .side-foot .me {
                position: static;
            }

            .me .who {
                min-width: 0;
            }

            .me .who b,
            .me .who small {
                display: block;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .logout {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 9px;
                padding: 11px;
                border-radius: 10px;
                border: 1px solid #2C2C31;
                color: #C0C0C8;
                font-weight: 600;
                font-size: 13px;
                text-decoration: none;
                transition: background .15s, border-color .15s, color .15s;
            }

            .logout:hover {
                background: #C0443C;
                border-color: #C0443C;
                color: #fff;
            }

            /* ---------- Header ---------- */
            .top {
                position: sticky;
                top: 0;
                z-index: 20;
                min-height: 60px;
            }

            .top .menu {
                display: inline-grid;
                cursor: pointer;
            }

            .crumb {
                display: flex;
                align-items: center;
                gap: 8px;
                min-width: 0;
                font-size: 13px;
                color: var(--muted);
            }

            .crumb b {
                color: var(--ink);
                font-weight: 600;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .role-chip {
                margin-left: auto;
                display: inline-flex;
                align-items: center;
                gap: 7px;
                padding: 6px 12px;
                border: 1px solid var(--gold2);
                border-radius: 999px;
                color: var(--gold);
                font-size: 11px;
                font-weight: 700;
                letter-spacing: .1em;
                text-transform: uppercase;
                white-space: nowrap;
            }

            /* ---------- Sidebar open / close ---------- */
            .main {
                transition: margin-left .25s;
            }

            .scrim {
                display: none;
            }

            @media (min-width: 861px) {
                html.side-closed .side {
                    transform: translateX(-100%);
                }

                html.side-closed .main {
                    margin-left: 0;
                }
            }

            @media (max-width: 860px) {
                .side.open+.scrim {
                    display: block;
                    position: fixed;
                    inset: 0;
                    background: rgba(0, 0, 0, .45);
                    z-index: 25;
                }
            }
        </style>

        <script>
            // Restore the sidebar state before the page is painted (desktop only)
            try {
                if (localStorage.getItem("sideClosed") === "1") {
                    document.documentElement.classList.add("side-closed");
                }
            } catch (e) {}

            // Open / close the sidebar (desktop and mobile)
            function toggleSide() {
                var side = document.getElementById("side");
                if (window.matchMedia("(max-width: 860px)").matches) {
                    side.classList.toggle("open");
                } else {
                    var closed = document.documentElement.classList.toggle("side-closed");
                    try {
                        localStorage.setItem("sideClosed", closed ? "1" : "0");
                    } catch (e) {}
                }
            }
        </script>

    </head>

    <body>

        <!-- Sidebar -->
        <aside class="side" id="side">

            <div class="brand">

                <div class="logo">
                    <i data-lucide="cpu"></i>
                </div>

                <div>
                    <b>SOLAHTECH</b>
                    <small><?= $admin ? "Admin portal" : "Staff portal" ?></small>
                </div>

            </div>

            <!-- Navigation -->
            <nav>

                <?php foreach (nav_items() as [$label, $url, $icon]):

                    $menuPath = $base . $url;
                    $menuFolder = dirname($menuPath);

                    // Active menu
                    $on = ($cur === $menuPath);

                    // Highlight sub pages too (not for Dashboard, which sits in the root folder)
                    if (!$on && $menuFolder !== $base) {
                        $on = str_starts_with($cur, $menuFolder . "/");
                    }

                ?>

                    <a class="nav <?= $on ? "on" : "" ?>" href="<?= e($menuPath) ?>">
                        <i data-lucide="<?= e($icon) ?>" style="width:18px;height:18px"></i>
                        <span><?= e($label) ?></span>
                    </a>

                <?php endforeach; ?>

            </nav>

            <!-- Bottom of sidebar: user + logout -->
            <div class="side-foot">

                <div class="me">

                    <div class="av">
                        <?= e(strtoupper(substr($u["name"], 0, 1))) ?>
                    </div>

                    <div class="who">
                        <b style="font-size:12px"><?= e($u["name"]) ?></b>
                        <small><?= $admin ? "Inventory administrator" : "Store staff" ?></small>
                    </div>

                </div>

                <a class="logout" href="<?= e($base . "/auth/logout.php") ?>">
                    <i data-lucide="log-out" style="width:16px;height:16px"></i>
                    Logout
                </a>

            </div>

        </aside>

        <!-- Dark backdrop on mobile: tap to close the sidebar -->
        <div class="scrim" onclick="document.getElementById('side').classList.remove('open')"></div>

        <!-- Main Content -->
        <div class="main">

            <!-- Header -->
            <header class="top">

                <button
                    class="ib menu"
                    type="button"
                    onclick="toggleSide()"
                    aria-label="Toggle sidebar"
                    title="Open / close sidebar">
                    <i data-lucide="menu" style="width:16px;height:16px"></i>
                </button>

                <div class="crumb">
                    <span>SolahTech</span>
                    <span>/</span>
                    <b><?= e($title) ?></b>
                </div>

                <span class="role-chip">
                    <i data-lucide="<?= $admin ? "shield-check" : "user" ?>" style="width:13px;height:13px"></i>
                    <?= e(ucfirst($u["role"])) ?>
                </span>

            </header>

            <!-- Page Content -->
            <main class="content">

                <section class="ptop">

                    <div>
                        <div class="kick"><?= e($kick) ?></div>
                        <h1><?= e($title) ?></h1>
                        <p class="desc"><?= e($desc) ?></p>
                    </div>

                    <?php if ($addUrl): ?>

                        <a class="btn gold" href="<?= e($base . $addUrl) ?>">
                            <i data-lucide="plus" style="width:16px;height:16px"></i>
                            <?= e($addLabel) ?>
                        </a>

                    <?php endif; ?>

                </section>

                <!-- Flash Message -->
                <?php if (!empty($_SESSION["flash"])):

                    [$message, $error] = $_SESSION["flash"];
                    unset($_SESSION["flash"]);

                ?>

                    <div class="flash <?= $error ? "err" : "" ?>">
                        <?= e($message) ?>
                    </div>

                <?php endif; ?>

            <?php
        }

        // End page layout
        function page_end()
        {
            ?>

            </main>

        </div>

        <script>
            lucide.createIcons();

            // Hilangkan flash banner selepas 5 saat (5000 ms)
            const flash = document.querySelector(".flash");
            if (flash) {
                setTimeout(() => {
                    flash.style.transition = "opacity 0.5s ease, transform 0.5s ease";
                    flash.style.opacity = "0";
                    flash.style.transform = "translateY(-6px)";

                    setTimeout(() => flash.remove(), 500);
                }, 3000); // <-- Tukar nombor ini jika mahu ubah masa (3000 = 3 saat)
            }
        </script>

    </body>

    </html>

<?php
        }

        // Icon button link
        function ib($href, $icon, $cls = "")
        {

            $url = rtrim(BASE, "/") . $href;

            return '<a class="ib ' . e($cls) . '"
                href="' . e($url) . '">
                <i data-lucide="' . e($icon) . '"
                   style="width:16px;height:16px"></i>
            </a>';
        }

        // Icon button for POST actions
        function ib_post($action, $id, $icon, $confirm, $extra = [])
        {

            $h = '<form method="post" class="inline"
            onsubmit="return confirm(' . e(json_encode($confirm)) . ')">';

            $h .= csrf_field();

            $h .= '<input type="hidden" name="action"
                   value="' . e($action) . '">';

            $h .= '<input type="hidden" name="id"
                   value="' . (int)$id . '">';

            foreach ($extra as $key => $value) {

                $h .= '<input type="hidden"
                      name="' . e($key) . '"
                      value="' . e($value) . '">';
            }

            $h .= '<button type="submit" class="ib d">
                <i data-lucide="' . e($icon) . '"
                   style="width:16px;height:16px"></i>
           </button>';

            $h .= '</form>';

            return $h;
        }
