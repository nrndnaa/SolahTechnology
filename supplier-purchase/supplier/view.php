<?php
// Panggil fail auth dan layout
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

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

// 3. Proses Delete Supplier atau Purchase Record
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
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

// 5. Muat Sidebar & Header daripada layout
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

    /* Badges Status */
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
    .badge-active, .badge-delivered {
        background-color: #edfcf2;
        color: #16a34a;
    }
    .badge-active .badge-dot, .badge-delivered .badge-dot {
        background-color: #16a34a;
    }
    .badge-inactive, .badge-cancelled {
        background-color: #fef2f2;
        color: #dc2626;
    }
    .badge-inactive .badge-dot, .badge-cancelled .badge-dot {
        background-color: #dc2626;
    }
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

    /* =========================================
       GAYA MODAL POP-UP (SUPPLIER DETAILS)
       ========================================= */
    .modal-overlay {
        position: fixed;
        inset: 0;
        background-color: rgba(0, 0, 0, 0.45);
        backdrop-filter: blur(2px);
        z-index: 9999;
        display: none; /* Asal tersembunyi */
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .modal-box {
        background: #ffffff;
        width: 100%;
        max-width: 650px;
        border-radius: 20px;
        padding: 28px 32px;
        position: relative;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        border-top: 5px solid #d4a017; /* Jalur kuning emas di atas */
        animation: modalScaleIn 0.18s ease-out;
    }
    @keyframes modalScaleIn {
        from { opacity: 0; transform: scale(0.96); }
        to { opacity: 1; transform: scale(1); }
    }
    .btn-modal-x {
        position: absolute;
        top: 24px;
        right: 24px;
        background: #f4f4f5;
        border: none;
        border-radius: 8px;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: #52525b;
        transition: background 0.15s;
    }
    .btn-modal-x:hover {
        background: #e4e4e7;
    }
    .modal-head {
        display: flex;
        align-items: flex-start;
        gap: 16px;
    }
    .modal-avatar-box {
        background: #f4f4f5;
        border-radius: 12px;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .modal-kicker {
        display: block;
        font-size: 11px;
        font-weight: 700;
        color: #b45309; /* Emas / Amber */
        letter-spacing: 0.05em;
        margin-bottom: 2px;
    }
    .modal-title {
        font-size: 20px;
        font-weight: 700;
        color: #09090b;
        margin: 0;
        line-height: 1.25;
    }
    .modal-subtitle {
        font-size: 13px;
        color: #71717a;
        margin-top: 2px;
    }
    .modal-status-wrap {
        margin: 14px 0 16px 0;
    }
    .sec-divider {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 16px 0 10px 0;
    }
    .sec-divider span {
        font-size: 11px;
        font-weight: 700;
        color: #52525b;
        letter-spacing: 0.05em;
    }
    .sec-divider .line {
        flex: 1;
        height: 1px;
        background: #e4e4e7;
    }
    .modal-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .modal-card-item {
        background: #fafafa;
        border: 1px solid #f4f4f5;
        border-radius: 12px;
        padding: 10px 14px;
        display: flex;
        flex-direction: column;
    }
    .modal-label {
        font-size: 11px;
        color: #71717a;
        margin-bottom: 3px;
    }
    .modal-val {
        font-size: 13.5px;
        font-weight: 600;
        color: #09090b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .modal-val.gold {
        color: #b45309;
        font-size: 15px;
        font-weight: 700;
    }
    .modal-footer {
        display: flex;
        justify-content: flex-end;
        margin-top: 22px;
    }
    .btn-modal-close {
        background: #fafafa;
        border: 1px solid #d4d4d8;
        border-radius: 8px;
        padding: 8px 24px;
        font-size: 13px;
        font-weight: 600;
        color: #27272a;
        cursor: pointer;
        transition: background 0.15s;
    }
    .btn-modal-close:hover {
        background: #f4f4f5;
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
                                
                                // Sediakan data JSON untuk dipaparkan dalam Modal
                                $supplierData = [
                                    'name'     => $s['supplier_name'],
                                    'contact'  => $s['contact_person'] ?: '-',
                                    'phone'    => $s['supplier_phone'] ?: '-',
                                    'email'    => $s['supplier_email'] ?: '-',
                                    'address'  => $s['supplier_address'] ?: '-',
                                    'status'   => $s['supplier_status'],
                                    'supplies' => $supplies,
                                    'balance'  => 'RM ' . number_format($balance, 2)
                                ];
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
                                        <!-- BUTANG VIEW: Membuka Pop-up Modal secara terus -->
                                        <button type="button" 
                                                class="ib" 
                                                title="View Details"
                                                onclick='openSupplierModal(<?= json_encode($supplierData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                            <i data-lucide="eye" style="width:16px;height:16px"></i>
                                        </button>
                                        
                                        <?= ib("/supplier-purchase/supplier/edit.php?id=" . $s['supplier_id'], "pencil") ?>
                                        <?= ib_post("delete_supplier", $s['supplier_id'], "trash-2", "Are you sure you want to delete this supplier?") ?>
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
                                <td>
                                    <div class="font-bold text-dark">#PO-<?= str_pad($p['purchase_id'], 4, '0', STR_PAD_LEFT) ?></div>
                                    <div class="text-muted text-sm">Purchase Record</div>
                                </td>

                                <td>
                                    <div class="font-bold text-dark"><?= e($p['supplier_name']) ?></div>
                                    <div class="text-muted text-sm"><?= e($p['supplier_address'] ?? 'HQ Supplier') ?></div>
                                </td>

                                <td>
                                    <div class="font-bold text-dark"><?= date('d M Y', strtotime($p['purchase_date'])) ?></div>
                                    <div class="text-muted text-sm">
                                        <?= $p['delivery_date'] ? 'Delivered: ' . date('d M Y', strtotime($p['delivery_date'])) : 'Est: Pending' ?>
                                    </div>
                                </td>

                                <td style="max-width: 260px;">
                                    <div class="text-dark" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e($items) ?>">
                                        <?= e($items) ?>
                                    </div>
                                    <div class="text-muted text-sm"><?= (int)$p['total_items_count'] ?> product item(s)</div>
                                </td>

                                <td class="font-bold">
                                    RM <?= number_format($p['total_cost'], 2) ?>
                                </td>

                                <td>
                                    <span class="badge <?= $statusClass ?>">
                                        <span class="badge-dot"></span>
                                        <?= e($p['purchase_status']) ?>
                                    </span>
                                </td>

                                <td style="text-align: right;">
                                    <div class="action-buttons">
                                        <?= ib("/supplier-purchase/purchase/purchase-view.php?id=" . $p['purchase_id'], "eye") ?>
                                        <?= ib("/supplier-purchase/purchase/purchase-form.php?id=" . $p['purchase_id'], "pencil") ?>
                                        <?= ib_post("delete_purchase", $p['purchase_id'], "trash-2", "Are you sure you want to delete this purchase order?") ?>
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


<!-- =========================================
     MODAL POP-UP HTML (SEPERTI DALAM GAMBAR)
     ========================================= -->
<div class="modal-overlay" id="supplierModal">
    <div class="modal-box">
        
        <!-- Butang Pangkah (X) -->
        <button type="button" class="btn-modal-x" onclick="closeSupplierModal()">
            <i data-lucide="x" style="width:16px;height:16px"></i>
        </button>

        <!-- Header -->
        <div class="modal-head">
            <div class="modal-avatar-box">
                <i data-lucide="truck" style="width:22px;height:22px;color:#18181b"></i>
            </div>
            <div>
                <span class="modal-kicker">SUPPLIER DETAILS</span>
                <h2 class="modal-title" id="mSupplierName">Nexa Distribution Sdn Bhd</h2>
                <div class="modal-subtitle" id="mContactSub">Aiman Hakim</div>
            </div>
        </div>

        <!-- Status Badge -->
        <div class="modal-status-wrap">
            <span class="badge badge-active" id="mStatusBadge">
                <span class="badge-dot"></span>
                <span id="mStatusText">Active</span>
            </span>
        </div>

        <!-- Seksyen CONTACT -->
        <div class="sec-divider">
            <span>CONTACT</span>
            <div class="line"></div>
        </div>

        <div class="modal-grid">
            <div class="modal-card-item">
                <span class="modal-label">Contact person</span>
                <span class="modal-val" id="mContactPerson">Aiman Hakim</span>
            </div>
            <div class="modal-card-item">
                <span class="modal-label">Phone</span>
                <span class="modal-val" id="mPhone">+60 12 480 9921</span>
            </div>
            <div class="modal-card-item">
                <span class="modal-label">Email</span>
                <span class="modal-val" id="mEmail">sales@nexadist.my</span>
            </div>
            <div class="modal-card-item">
                <span class="modal-label">Address</span>
                <span class="modal-val" id="mAddress">Shah Alam, Selangor</span>
            </div>
        </div>

        <!-- Seksyen BUSINESS -->
        <div class="sec-divider">
            <span>BUSINESS</span>
            <div class="line"></div>
        </div>

        <div class="modal-grid">
            <div class="modal-card-item">
                <span class="modal-label">Products supplied</span>
                <span class="modal-val" id="mSupplies">Computers, Laptops</span>
            </div>
            <div class="modal-card-item">
                <span class="modal-label">Outstanding balance</span>
                <span class="modal-val gold" id="mBalance">RM 3,240.00</span>
            </div>
        </div>

        <!-- Footer Close Button -->
        <div class="modal-footer">
            <button type="button" class="btn-modal-close" onclick="closeSupplierModal()">Close</button>
        </div>

    </div>
</div>

<!-- JAVASCRIPT KAWALAN MODAL -->
<script>
function openSupplierModal(data) {
    // Isi data ke dalam modal
    document.getElementById('mSupplierName').textContent = data.name || '-';
    document.getElementById('mContactSub').textContent    = data.contact || '-';
    document.getElementById('mContactPerson').textContent = data.contact || '-';
    document.getElementById('mPhone').textContent         = data.phone || '-';
    document.getElementById('mEmail').textContent         = data.email || '-';
    document.getElementById('mAddress').textContent       = data.address || '-';
    document.getElementById('mSupplies').textContent      = data.supplies || '-';
    document.getElementById('mBalance').textContent       = data.balance || 'RM 0.00';

    // Kemaskini status badge
    const badge = document.getElementById('mStatusBadge');
    const text  = document.getElementById('mStatusText');
    if ((data.status || '').toLowerCase() === 'active') {
        badge.className = 'badge badge-active';
        text.textContent = 'Active';
    } else {
        badge.className = 'badge badge-inactive';
        text.textContent = 'Inactive';
    }

    // Buka Modal & refresh Lucide Icons
    document.getElementById('supplierModal').style.display = 'flex';
    if (window.lucide) {
        lucide.createIcons();
    }
}

function closeSupplierModal() {
    document.getElementById('supplierModal').style.display = 'none';
}

// Tutup modal jika klik pada latar belakang gelap
document.getElementById('supplierModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeSupplierModal();
    }
});

// Tutup modal jika menekan butang ESC pada papan kekunci
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeSupplierModal();
    }
});
</script>

<?php 
// 6. Tutup Layout Menggunakan page_end()
page_end(); 
?>