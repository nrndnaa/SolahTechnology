<?php
// Panggil fail auth dan layout sedia ada
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/layout.php";

// 1. Kawalan Keselamatan: Pastikan pengguna sudah login
$u = user();
if (!$u) {
    go("/auth/login.php");
}

// 2. Hanya Admin dibenarkan masuk ke modul Supplier & Purchases
if ($u["role"] !== "admin") {
    $_SESSION["flash"] = ["Akses dinafikan. Hanya Admin dibenarkan.", true];
    go("/dashboard.php");
}

// Tab yang dipilih: 'suppliers' atau 'purchases'
$tab = $_GET['tab'] ?? 'suppliers';
$search = trim($_GET['q'] ?? '');

// 3. Proses Delete Supplier atau Purchase Record (fallback jika ada submit POST)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    check_csrf();
    $del_id = (int)($_POST["id"] ?? 0);

    if ($_POST["action"] === "delete_supplier" && $del_id > 0) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM purchase WHERE supplier_id = ?");
        $check->execute([$del_id]);
        if ($check->fetchColumn() > 0) {
            $_SESSION["flash"] = ["Cannot delete supplier because it has existing purchase records.", true];
        } else {
            $del = $pdo->prepare("DELETE FROM supplier WHERE supplier_id = ?");
            $del->execute([$del_id]);
            $_SESSION["flash"] = ["Supplier successfully deleted.", false];
        }
        go(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH) . "?tab=suppliers");
    }

    if ($_POST["action"] === "delete_purchase" && $del_id > 0) {
        $del = $pdo->prepare("DELETE FROM purchase WHERE purchase_id = ?");
        $del->execute([$del_id]);
        $_SESSION["flash"] = ["Purchase record successfully deleted.", false];
        go(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH) . "?tab=purchases");
    }
}

// 4. Ambil Data dari Database mengikut Tab

// --- DATA SUPPLIER ---
$sql_supp = "SELECT s.*, COALESCE(SUM(p.total_cost), 0.00) AS total_purchased 
             FROM supplier s
             LEFT JOIN purchase p ON s.supplier_id = p.supplier_id";

if ($search !== '' && $tab === 'suppliers') {
    $sql_supp .= " WHERE s.supplier_name LIKE :q OR s.contact_person LIKE :q OR s.supplier_email LIKE :q";
}
$sql_supp .= " GROUP BY s.supplier_id ORDER BY s.supplier_id ASC";

$stmt_supp = $pdo->prepare($sql_supp);
if ($search !== '' && $tab === 'suppliers') {
    $stmt_supp->execute([':q' => "%$search%"]);
} else {
    $stmt_supp->execute();
}
$suppliers = $stmt_supp->fetchAll(PDO::FETCH_ASSOC);

// --- DATA PURCHASE RECORDS ---
$sql_pur = "SELECT 
                p.*, 
                s.supplier_name, 
                s.supplier_address,
                GROUP_CONCAT(CONCAT(pr.product_name, ' (x', pd.quantity, ')') SEPARATOR ', ') AS items_summary,
                COUNT(pd.purchase_detail_id) AS total_items_count
            FROM purchase p
            JOIN supplier s ON p.supplier_id = s.supplier_id
            LEFT JOIN purchase_detail pd ON p.purchase_id = pd.purchase_id
            LEFT JOIN product pr ON pd.product_id = pr.product_id";

if ($search !== '' && $tab === 'purchases') {
    $sql_pur .= " WHERE s.supplier_name LIKE :q OR p.purchase_id LIKE :q OR pr.product_name LIKE :q";
}
$sql_pur .= " GROUP BY p.purchase_id ORDER BY p.purchase_date DESC, p.purchase_id DESC";

$stmt_pur = $pdo->prepare($sql_pur);
if ($search !== '' && $tab === 'purchases') {
    $stmt_pur->execute([':q' => "%$search%"]);
} else {
    $stmt_pur->execute();
}
$purchases = $stmt_pur->fetchAll(PDO::FETCH_ASSOC);

// Data mapping static pembekal untuk mockup UI
$supplies_map = [
    'Nexa Distribution Sdn Bhd' => 'Computers, Laptops',
    'Synergy Peripherals'       => 'Printers, Toner, Mouse, Keyboard',
    'Core Hardware Supply'      => 'CPU, RAM, SSD, GPU, Motherboard',
    'Pixel Accessories'         => 'Cables, Chairs, Headphones'
];

$balance_map = [
    'Nexa Distribution Sdn Bhd' => 3240.00,
    'Synergy Peripherals'       => 0.00,
    'Core Hardware Supply'      => 1580.00,
    'Pixel Accessories'         => 0.00
];

// Konfigurasi butang Add berdasarkan tab aktif
$addUrl   = ($tab === 'suppliers') ? "/supplier-purchase/supplier/create.php" : "/supplier-purchase/purchase/purchase-form.php";
$addLabel = ($tab === 'suppliers') ? "Add Supplier" : "Record Purchase";

// 5. Muat Sidebar & Header daripada fungsi page_start() layout
page_start(
    "SUPPLY CHAIN", 
    "Suppliers & Purchases", 
    "Manage suppliers and purchase records.", 
    $addUrl, 
    $addLabel
);
?>

<style>
    /* Tabs Header */
    .tabs-header {
        display: flex;
        gap: 28px;
        border-bottom: 1px solid #e4e4e7;
        margin-bottom: 24px;
    }
    .tab-link {
        text-decoration: none;
        color: #71717a;
        font-weight: 600;
        font-size: 13px;
        padding-bottom: 12px;
        position: relative;
    }
    .tab-link.active {
        color: #b78a23;
    }
    .tab-link.active::after {
        content: '';
        position: absolute;
        bottom: -1px;
        left: 0;
        right: 0;
        height: 2px;
        background-color: #d8a838;
    }

    /* Table Card & General Table Styling */
    .table-card {
        background: #ffffff;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        overflow: hidden;
    }
    .table-responsive {
        width: 100%;
        overflow-x: auto;
    }
    .custom-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        font-size: 12.5px;
    }
    .custom-table th {
        background-color: #f4f4f5;
        color: #09090b;
        font-weight: 700;
        font-size: 11px;
        letter-spacing: 0.5px;
        padding: 12px 20px;
        border-bottom: 1px solid #e4e4e7;
    }
    .custom-table td {
        padding: 14px 20px;
        border-bottom: 1px solid #f4f4f5;
        vertical-align: middle;
        color: #27272a;
    }
    .custom-table tbody tr:hover {
        background-color: #fafafa;
    }

    /* Typography Helpers */
    .font-bold { font-weight: 600; }
    .text-dark { color: #09090b; }
    .text-muted { color: #71717a; }
    .text-sm { font-size: 11.5px; margin-top: 2px; }

    /* Badges Status mengikut tema SolahTech */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 16px;
        font-size: 11.5px;
        font-weight: 500;
    }
    .badge-dot {
        width: 5px;
        height: 5px;
        border-radius: 50%;
    }
    /* Hijau: Active / Delivered */
    .badge-active, .badge-delivered {
        background-color: #edfcf2;
        color: #16a34a;
    }
    .badge-active .badge-dot, .badge-delivered .badge-dot {
        background-color: #16a34a;
    }
    /* Merah: Inactive / Cancelled */
    .badge-inactive, .badge-cancelled {
        background-color: #fef2f2;
        color: #dc2626;
    }
    .badge-inactive .badge-dot, .badge-cancelled .badge-dot {
        background-color: #dc2626;
    }
    /* Biru: Processing / Shipped / Pending */
    .badge-processing, .badge-shipped, .badge-pending {
        background-color: #eff6ff;
        color: #2563eb;
    }
    .badge-processing .badge-dot, .badge-shipped .badge-dot, .badge-pending .badge-dot {
        background-color: #2563eb;
    }

    /* Action Buttons Box */
    .action-buttons {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
</style>

<!-- Tabs Switcher -->
<div class="tabs-header">
    <a href="?tab=suppliers" class="tab-link <?= $tab === 'suppliers' ? 'active' : '' ?>">Suppliers</a>
    <a href="?tab=purchases" class="tab-link <?= $tab === 'purchases' ? 'active' : '' ?>">Purchase Records</a>
</div>

<!-- KANDUNGAN TAB 1: SUPPLIERS -->
<?php if ($tab === 'suppliers'): ?>
    <div class="table-card">
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>SUPPLIER</th>
                        <th>CONTACT</th>
                        <th>PHONE / EMAIL</th>
                        <th>SUPPLIES</th>
                        <th>BALANCE</th>
                        <th>STATUS</th>
                        <th style="text-align: right;">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($suppliers)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #888; padding: 24px;">No suppliers found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($suppliers as $s): ?>
                            <?php 
                                $name = $s['supplier_name'];
                                $supplies = $supplies_map[$name] ?? 'General Hardware';
                                $balance  = $balance_map[$name] ?? $s['total_purchased'];
                                $isActive = (strtolower($s['supplier_status']) === 'active');
                            ?>
                            <tr>
                                <td>
                                    <div class="font-bold text-dark"><?= e($s['supplier_name']) ?></div>
                                    <div class="text-muted text-sm"><?= e($s['supplier_address']) ?></div>
                                </td>

                                <td><?= e($s['contact_person']) ?></td>

                                <td>
                                    <div class="font-bold text-dark"><?= e($s['supplier_phone']) ?></div>
                                    <div class="text-muted text-sm"><?= e($s['supplier_email']) ?></div>
                                </td>

                                <td><?= e($supplies) ?></td>

                                <td class="font-bold">
                                    RM <?= number_format($balance, 2) ?>
                                </td>

                                <td>
                                    <span class="badge <?= $isActive ? 'badge-active' : 'badge-inactive' ?>">
                                        <span class="badge-dot"></span>
                                        <?= e($s['supplier_status']) ?>
                                    </span>
                                </td>

                                <td style="text-align: right;">
                                    <div class="action-buttons">
                                        <!-- VIEW POPUP (supplier/view.php) -->
                                        <?= ib("/supplier-purchase/supplier/view.php?id=" . $s['supplier_id'], "eye") ?>
                                        
                                        <!-- EDIT POPUP (supplier/edit.php) -->
                                        <?= ib("/supplier-purchase/supplier/edit.php?id=" . $s['supplier_id'], "pencil") ?>
                                        
                                        <!-- DELETE POPUP (supplier/delete.php) -->
                                        <?= ib("/supplier-purchase/supplier/delete.php?id=" . $s['supplier_id'], "trash-2") ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<!-- KANDUNGAN TAB 2: PURCHASE RECORDS -->
<?php else: ?>
    <div class="table-card">
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>PURCHASE ORDER</th>
                        <th>SUPPLIER</th>
                        <th>ORDER / DELIVERY DATE</th>
                        <th>ITEMS PURCHASED</th>
                        <th>TOTAL COST</th>
                        <th>STATUS</th>
                        <th style="text-align: right;">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchases)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #888; padding: 24px;">No purchase records found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($purchases as $p): ?>
                            <?php 
                                $statusClass = 'badge-' . strtolower($p['purchase_status']);
                                $items = !empty($p['items_summary']) ? $p['items_summary'] : 'No items recorded';
                            ?>
                            <tr>
                                <!-- PO ID & Reference -->
                                <td>
                                    <div class="font-bold text-dark">#PO-<?= str_pad($p['purchase_id'], 4, '0', STR_PAD_LEFT) ?></div>
                                    <div class="text-muted text-sm">Purchase Record</div>
                                </td>

                                <!-- Supplier Details -->
                                <td>
                                    <div class="font-bold text-dark"><?= e($p['supplier_name']) ?></div>
                                    <div class="text-muted text-sm"><?= e($p['supplier_address'] ?? 'HQ Supplier') ?></div>
                                </td>

                                <!-- Dates -->
                                <td>
                                    <div class="font-bold text-dark"><?= date('d M Y', strtotime($p['purchase_date'])) ?></div>
                                    <div class="text-muted text-sm">
                                        <?= $p['delivery_date'] ? 'Delivered: ' . date('d M Y', strtotime($p['delivery_date'])) : 'Est: Pending' ?>
                                    </div>
                                </td>

                                <!-- Items -->
                                <td style="max-width: 260px;">
                                    <div class="text-dark" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e($items) ?>">
                                        <?= e($items) ?>
                                    </div>
                                    <div class="text-muted text-sm"><?= (int)$p['total_items_count'] ?> product item(s)</div>
                                </td>

                                <!-- Total Cost -->
                                <td class="font-bold">
                                    RM <?= number_format($p['total_cost'], 2) ?>
                                </td>

                                <!-- Status Badge -->
                                <td>
                                    <span class="badge <?= $statusClass ?>">
                                        <span class="badge-dot"></span>
                                        <?= e($p['purchase_status']) ?>
                                    </span>
                                </td>

                                <!-- Action Buttons (View, Edit, Delete) -->
                                <td style="text-align: right;">
                                    <div class="action-buttons">
                                        <?= ib("/supplier-purchase/purchase/purchase-view.php?id=" . $p['purchase_id'], "eye") ?>
                                        <?= ib("/supplier-purchase/purchase/purchase-edit.php?id=" . $p['purchase_id'], "pencil") ?>
                                        <a class="ib" href="<?= rtrim(BASE, "/") ?>/supplier-purchase/purchase/purchase-delete.php?id=<?= $p['purchase_id'] ?>" title="Delete Purchase">
                                            <i data-lucide="trash-2" style="width:16px;height:16px"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php 
// 6. Tutup Layout Menggunakan page_end()
page_end(); 
?>