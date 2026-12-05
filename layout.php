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
            ["Inventory & Stock", "/inventory-stock/staff/index.php", "boxes"],
            ["Customer Orders", "/customer-order/staff/index.php", "shopping-bag"]
        ];
}

// Start page layout
function page_start($kick, $title, $desc, $addUrl = null, $addLabel = "")
{

    $u = user();
    $admin = $u["role"] === "admin";

    // Current page URL
    $cur = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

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

        <link rel="stylesheet" href="<?= rtrim(BASE, "/") ?>/assets/style.css">

        <script>
            // Restore the sidebar state before the page is painted (desktop only)
            try {
                if (localStorage.getItem("sideClosed") === "1") {
                    document.documentElement.classList.add("side-closed");
                }
            } catch (e) {}

            // Open / close the sidebar (works on desktop and mobile)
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
                    <small>
                        <?= $admin ? "Admin portal" : "Staff portal" ?>
                    </small>
                </div>

            </div>

            <!-- Navigation -->
            <nav>

                <?php foreach (nav_items() as [$label, $url, $icon]):

                    $menuPath = rtrim(BASE, "/") . $url;
                    $menuFolder = dirname($menuPath);

                    // Check active menu
                    $on = ($cur === $menuPath);

                    // Highlight submenu pages too
                    if (!$on && $menuFolder !== rtrim(BASE, "/")) {
                        $on = str_starts_with($cur, $menuFolder . "/");
                    }

                ?>

                    <a
                        class="nav <?= $on ? "on" : "" ?>"
                        href="<?= e($menuPath) ?>">

                        <i
                            data-lucide="<?= e($icon) ?>"
                            style="width:18px;height:18px"></i>

                        <span><?= e($label) ?></span>

                    </a>

                <?php endforeach; ?>

            </nav>

            <!-- User Profile -->
            <div class="me">

                <div class="av">
                    <?= e(strtoupper(substr($u["name"], 0, 1))) ?>
                </div>

                <div>
                    <b style="font-size:12px">
                        <?= e($u["name"]) ?>
                    </b>

                    <small>
                        <?= $admin ? "Inventory administrator" : "Store staff" ?>
                    </small>
                </div>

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
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round">
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>

                <span
                    style="margin-left:auto"
                    class="uname">
                    <?= e(ucfirst($u["role"])) ?>
                </span>

                <a
                    class="btn"
                    href="<?= e(rtrim(BASE, "/") . "/auth/logout.php") ?>"
                    style="min-height:36px">
                    <i
                        data-lucide="log-out"
                        style="width:15px;height:15px"></i>

                    Logout
                </a>

            </header>

            <!-- Page Content -->
            <main class="content">

                <section class="ptop">

                    <div>

                        <div class="kick">
                            <?= e($kick) ?>
                        </div>

                        <h1><?= e($title) ?></h1>

                        <p class="desc">
                            <?= e($desc) ?>
                        </p>

                    </div>

                    <?php if ($addUrl): ?>

                        <a
                            class="btn gold"
                            href="<?= e(rtrim(BASE, "/") . $addUrl) ?>">

                            <i
                                data-lucide="plus"
                                style="width:16px;height:16px"></i>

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

        <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
        <script>
            if (window.lucide) {
                lucide.createIcons();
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
