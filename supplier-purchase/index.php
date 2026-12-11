<?php
// Panggil fail auth dan layout sedia ada
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/layout.php";

// Kawalan Keselamatan: Pastikan pengguna sudah login & berjawatan Admin
$u = user();
if (!$u) {
    go("/auth/login.php");
}
if ($u["role"] !== "admin") {
    http_response_code(403);
    $_SESSION["flash"] = ["Access denied. Only Admin can modify purchase or payment status.", true];
    go("/dashboard.php");
}

// 2. Hanya Admin dibenarkan masuk ke modul Supplier & Purchases
if ($u["role"] !== "admin") {
    $_SESSION["flash"] = ["Akses dinafikan. Hanya Admin dibenarkan.", true];
    go("/dashboard.php");
}

// Tab yang dipilih: 'suppliers' atau 'purchases'
$tab    = $_GET['tab'] ?? 'suppliers';
$search = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
$payment = trim($_GET['payment'] ?? '');

// 3. Proses Delete Supplier atau Purchase Record (fallback jika ada submit POST)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    check_csrf();
    $del_id = (int)($_POST["id"] ?? 0);

    if ($_POST["action"] === "delete_supplier" && $del_id > 0) {
        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
            $lock->execute([$del_id]);

            if ($lock->fetchColumn()) {
                $check = $pdo->prepare("SELECT COUNT(*) FROM purchase WHERE supplier_id = ?");
                $check->execute([$del_id]);

                if ($check->fetchColumn() > 0) {
                    $stmt = $pdo->prepare("UPDATE supplier SET supplier_status = 'Inactive' WHERE supplier_id = ?");
                    $stmt->execute([$del_id]);
                    $_SESSION["flash"] = ["Supplier has existing purchase records and was deactivated (Inactive) to preserve history.", false];
                } else {
                    $del = $pdo->prepare("DELETE FROM supplier WHERE supplier_id = ?");
                    $del->execute([$del_id]);
                    $_SESSION["flash"] = ["Supplier successfully deleted.", false];
                }
            }

            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION["flash"] = ["Database error: " . $e->getMessage(), true];
        }
        go(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH) . "?tab=suppliers");
    }

    if ($_POST["action"] === "delete_purchase" && $del_id > 0) {
        try {
            $pdo->beginTransaction();

            $stmtPur = $pdo->prepare("SELECT supplier_id FROM purchase WHERE purchase_id = ? FOR UPDATE");
            $stmtPur->execute([$del_id]);
            $supplier_id = (int)$stmtPur->fetchColumn();

            if ($supplier_id > 0) {
                $lock = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
                $lock->execute([$supplier_id]);

                $del = $pdo->prepare("DELETE FROM purchase WHERE purchase_id = ?");
                $del->execute([$del_id]);

                $calc = $pdo->prepare("
                    SELECT COALESCE(SUM(total_cost), 0.00)
                    FROM purchase
                    WHERE supplier_id = ? AND payment_status = 'Unpaid' AND purchase_status <> 'Cancelled'
                ");
                $calc->execute([$supplier_id]);
                $newBalance = $calc->fetchColumn();

                $updSup = $pdo->prepare("UPDATE supplier SET outstanding_balance = ? WHERE supplier_id = ?");
                $updSup->execute([$newBalance, $supplier_id]);
            }

            $pdo->commit();
            $_SESSION["flash"] = ["Purchase record successfully deleted.", false];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION["flash"] = ["Database error: " . $e->getMessage(), true];
        }
        go(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH) . "?tab=purchases");
    }
}

// 4. Ambil Data dari Database mengikut Tab & Filter

// --- DATA SUPPLIER ---
$supp_where  = [];
$supp_params = [];

if ($tab === 'suppliers') {
    if ($search !== '') {
        $supp_where[] = "(s.supplier_name LIKE ? OR s.contact_person LIKE ? OR s.supplier_email LIKE ? OR s.supplier_phone LIKE ? OR s.supplier_address LIKE ?)";
        $like = "%$search%";
        array_push($supp_params, $like, $like, $like, $like, $like);
    }
    if ($status !== '') {
        $supp_where[] = "LOWER(s.supplier_status) = LOWER(?)";
        $supp_params[] = $status;
    }
}

$sql_supp = "SELECT s.*, COALESCE(SUM(p.total_cost), 0.00) AS total_purchased 
             FROM supplier s
             LEFT JOIN purchase p ON s.supplier_id = p.supplier_id";

if (!empty($supp_where)) {
    $sql_supp .= " WHERE " . implode(" AND ", $supp_where);
}
$sql_supp .= " GROUP BY s.supplier_id ORDER BY s.supplier_id ASC";

$stmt_supp = $pdo->prepare($sql_supp);
$stmt_supp->execute($supp_params);
$suppliers = $stmt_supp->fetchAll(PDO::FETCH_ASSOC);

// --- DATA PURCHASE RECORDS ---
$pur_where  = [];
$pur_params = [];

if ($tab === 'purchases') {
    if ($search !== '') {
        $pur_where[] = "(s.supplier_name LIKE ? OR p.purchase_id LIKE ? OR CONCAT('#PO-', LPAD(p.purchase_id, 4, '0')) LIKE ? OR EXISTS (SELECT 1 FROM purchase_detail pd2 JOIN product pr2 ON pd2.product_id = pr2.product_id WHERE pd2.purchase_id = p.purchase_id AND pr2.product_name LIKE ?))";
        $like = "%$search%";
        array_push($pur_params, $like, $like, $like, $like);
    }
    if ($status !== '') {
        $pur_where[] = "LOWER(p.purchase_status) = LOWER(?)";
        $pur_params[] = $status;
    }

    if ($payment !== '') {
        $pur_where[] = "LOWER(p.payment_status) = LOWER(?)";
        $pur_params[] = $payment;
    }
}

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

if (!empty($pur_where)) {
    $sql_pur .= " WHERE " . implode(" AND ", $pur_where);
}
$sql_pur .= " GROUP BY p.purchase_id ORDER BY p.purchase_date DESC, p.purchase_id DESC";

$stmt_pur = $pdo->prepare($sql_pur);
$stmt_pur->execute($pur_params);
$purchases = $stmt_pur->fetchAll(PDO::FETCH_ASSOC);

// Data mapping static pembekal untuk mockup UI
$supplies_map = [
    'Nexa Distribution Sdn Bhd' => 'Computers, Laptops',
    'Synergy Peripherals'       => 'Printers, Toner, Mouse, Keyboard',
    'Core Hardware Supply'      => 'CPU, RAM, SSD, GPU, Motherboard',
    'Pixel Accessories'         => 'Cables, Chairs, Headphones'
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
        margin-bottom: 20px;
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

    /* Search & Filter Bar */
    .filter-bar {
        display: flex;
        flex-direction: row;
        align-items: center;
        flex-wrap: nowrap;
        gap: 10px;
        margin-bottom: 18px;
    }
    .filter-bar .search-input-wrap {
        position: relative;
        flex: 0 1 340px;
        width: 100%;
        min-width: 180px;
    }
    .filter-bar .search-input-wrap svg,
    .filter-bar .search-input-wrap i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 15px;
        height: 15px;
        color: #71717a;
        pointer-events: none;
    }
    .filter-bar .search-input {
        width: 100% !important;
        height: 38px;
        padding: 0 12px 0 36px;
        margin: 0;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        font-size: 13px;
        color: #09090b;
        background: #ffffff;
        outline: none;
        box-sizing: border-box;
        transition: border-color 0.15s;
    }
    .filter-bar .search-input:focus {
        border-color: #d8a838;
    }
    .filter-bar .filter-select {
        width: auto !important;
        min-width: 145px;
        flex: 0 0 auto;
        height: 38px;
        padding: 0 12px;
        margin: 0;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        font-size: 13px;
        color: #27272a;
        background: #ffffff;
        outline: none;
        cursor: pointer;
        box-sizing: border-box;
    }
    .filter-bar .filter-select:focus {
        border-color: #d8a838;
    }
    .filter-bar .btn-filter {
        width: auto !important;
        flex: 0 0 auto;
        height: 38px;
        padding: 0 18px;
        margin: 0;
        background: #18181b;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
        transition: background 0.15s;
    }
    .filter-bar .btn-filter:hover {
        background: #27272a;
    }
    .filter-bar .btn-reset {
        width: auto !important;
        flex: 0 0 auto;
        height: 38px;
        padding: 0 14px;
        margin: 0;
        display: inline-flex;
        align-items: center;
        background: #f4f4f5;
        color: #52525b;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        text-decoration: none;
        white-space: nowrap;
        box-sizing: border-box;
        transition: background 0.15s;
    }
    .filter-bar .btn-reset:hover {
        background: #e4e4e7;
    }

    @media (max-width: 640px) {
        .filter-bar {
            flex-wrap: wrap;
        }
        .filter-bar .search-input-wrap {
            flex: 1 1 100%;
        }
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

    /* Hijau: Paid */
    .badge-paid {
        background-color: #edfcf2;
        color: #16a34a;
    }
    .badge-paid .badge-dot {
        background-color: #16a34a;
    }
    /* Amber / Kuning: Unpaid */
    .badge-unpaid {
        background-color: #fef3c7;
        color: #b45309;
    }
    .badge-unpaid .badge-dot {
        background-color: #b45309;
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

<!-- Search & Filter Bar -->
<form method="GET" class="filter-bar">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">

    <div class="search-input-wrap">
        <i data-lucide="search"></i>
        <input type="text"
               name="q"
               class="search-input"
               value="<?= e($search) ?>"
               placeholder="<?= $tab === 'suppliers' ? 'Search supplier, contact, email, phone...' : 'Search PO number, supplier, product...' ?>">
    </div>

    <select name="status" class="filter-select" onchange="this.form.submit()">
        <option value="">All Status</option>
        <?php if ($tab === 'suppliers'): ?>
            <option value="Active" <?= strcasecmp($status, 'Active') === 0 ? 'selected' : '' ?>>Active</option>
            <option value="Inactive" <?= strcasecmp($status, 'Inactive') === 0 ? 'selected' : '' ?>>Inactive</option>
        <?php else: ?>
            <option value="Pending" <?= strcasecmp($status, 'Pending') === 0 ? 'selected' : '' ?>>Pending</option>
            <option value="Processing" <?= strcasecmp($status, 'Processing') === 0 ? 'selected' : '' ?>>Processing</option>
            <option value="Shipped" <?= strcasecmp($status, 'Shipped') === 0 ? 'selected' : '' ?>>Shipped</option>
            <option value="Delivered" <?= strcasecmp($status, 'Delivered') === 0 ? 'selected' : '' ?>>Delivered</option>
            <option value="Cancelled" <?= strcasecmp($status, 'Cancelled') === 0 ? 'selected' : '' ?>>Cancelled</option>
        <?php endif; ?>
    </select>

    <?php if ($tab === 'purchases'): ?>
        <select name="payment" class="filter-select" onchange="this.form.submit()">
            <option value="">All Payment</option>
            <option value="Paid" <?= strcasecmp($payment, 'Paid') === 0 ? 'selected' : '' ?>>Paid</option>
            <option value="Unpaid" <?= strcasecmp($payment, 'Unpaid') === 0 ? 'selected' : '' ?>>Unpaid</option>
        </select>
    <?php endif; ?>

    <button type="submit" class="btn-filter">Search</button>

    <?php if ($search !== '' || $status !== '' || ($tab === 'purchases' && $payment !== '')): ?>
        <a href="?tab=<?= e($tab) ?>" class="btn-reset">Reset</a>
    <?php endif; ?>
</form>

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
                                $balance  = (float)($s['outstanding_balance'] ?? 0.00);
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
                        <th>PAYMENT</th>
                        <th>DELIVERY</th>
                        <th style="text-align: right;">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchases)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: #888; padding: 24px;">No purchase records found.</td>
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

                                <!-- Payment Status Badge -->
                                <td>
                                    <?php 
                                        $payStatus = $p['payment_status'] ?? 'Unpaid';
                                        $isPaid = (strtolower($payStatus) === 'paid'); 
                                    ?>
                                    <span class="badge <?= $isPaid ? 'badge-paid' : 'badge-unpaid' ?>">
                                        <span class="badge-dot"></span>
                                        <?= e($payStatus) ?>
                                    </span>
                                </td>

                                <!-- Delivery Status Badge -->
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