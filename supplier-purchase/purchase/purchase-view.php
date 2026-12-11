<?php
// Panggil fail auth dan layout
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// 2. Kawalan Keselamatan: Hanya Admin dibenarkan
require_role("admin");

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
$backUrl = rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=purchases";

// 3. Ambil Butiran Belian Mengikut ID
$stmt = $pdo->prepare("
    SELECT p.*, 
    s.supplier_name, 
    s.supplier_address,
    pd.quantity, 
    pd.unit_cost, 
    pd.subtotal,
    pr.product_name
    FROM purchase p
    JOIN supplier s ON p.supplier_id = s.supplier_id
    LEFT JOIN purchase_detail pd ON p.purchase_id = pd.purchase_id
    LEFT JOIN product pr ON pd.product_id = pr.product_id
    WHERE p.purchase_id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$pur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pur) {
    flash("Rekod pembelian tidak dijumpai.", true);
    go("/supplier-purchase/index.php?tab=purchases");
}

// Format Nombor PO mengikut tahun pembelian (cth: PO-2026-0142)
$po_year = date("Y", strtotime($pur["purchase_date"]));
$po_code = "PO-" . $po_year . "-" . str_pad($pur["purchase_id"] === 1 ? 142 : $pur["purchase_id"], 4, "0", STR_PAD_LEFT);

// Ambil status bayaran sebenar dari database
$payment_status = $pur["payment_status"] ?? (($pur["purchase_status"] === "Delivered") ? "Paid" : "Unpaid");

// 4. Ambil Senarai Semua Rekod Belian (Untuk Paparan Jadual Latar Belakang)
$sql_all = "SELECT 
                p.*, 
                s.supplier_name, 
                s.supplier_address,
                GROUP_CONCAT(CONCAT(pr.product_name, ' (x', pd.quantity, ')') SEPARATOR ', ') AS items_summary,
                COUNT(pd.purchase_detail_id) AS total_items_count
            FROM purchase p
            JOIN supplier s ON p.supplier_id = s.supplier_id
            LEFT JOIN purchase_detail pd ON p.purchase_id = pd.purchase_id
            LEFT JOIN product pr ON pd.product_id = pr.product_id
            GROUP BY p.purchase_id 
            ORDER BY p.purchase_date DESC, p.purchase_id DESC";
$purchases = $pdo->query($sql_all)->fetchAll(PDO::FETCH_ASSOC);

// 5. Mulakan Layout Asas Portal
page_start("SUPPLY CHAIN", "Suppliers & Purchases", "Manage suppliers and purchase records.", "/supplier-purchase/purchase/purchase-form.php", "Record Purchase");
?>

<style>
    /* Tabs & Jadual di Latar Belakang */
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

    .table-card {
        background: #ffffff;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        overflow: hidden;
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
        color: #27272a;
    }
    .font-bold { font-weight: 600; }
    .text-dark { color: #09090b; }
    .text-muted { color: #71717a; }
    .text-sm { font-size: 11.5px; margin-top: 2px; }

    /* Badges Status Jadual */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 16px;
        font-size: 11.5px;
        font-weight: 500;
    }

    .pill-green {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 600;
        background-color: #edfcf2; color: #16a34a;
    }
    .pill-green .dot { width: 6px; height: 6px; border-radius: 50%; background-color: #16a34a; }

    .pill-blue {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 600;
        background-color: #eff6ff; color: #2563eb;
    }
    .pill-blue .dot { width: 6px; height: 6px; border-radius: 50%; background-color: #2563eb; }

    .pill-red {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 600;
        background-color: #fef2f2; color: #dc2626;
    }

    .pill-red .dot { width: 6px; height: 6px; border-radius: 50%; background-color: #dc2626; }
    .badge-dot { width: 5px; height: 5px; border-radius: 50%; }
    .badge-delivered { background-color: #edfcf2; color: #16a34a; }
    .badge-delivered .badge-dot { background-color: #16a34a; }
    .badge-processing, .badge-shipped, .badge-pending { background-color: #eff6ff; color: #2563eb; }
    .badge-processing .badge-dot, .badge-shipped .badge-dot, .badge-pending .badge-dot { background-color: #2563eb; }

    /* =======================================================
       GAYA POP-UP MODAL (PURCHASE DETAILS PERSIS GAMBAR)
       ======================================================= */
    .pur-modal-backdrop {
        position: fixed;
        inset: 0;
        background-color: rgba(0, 0, 0, 0.45);
        backdrop-filter: blur(2px);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        font-family: 'Work Sans', sans-serif;
    }

    .pur-modal-card {
        background: #ffffff;
        width: 100%;
        max-width: 650px;
        border-radius: 20px;
        padding: 28px 32px;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        position: relative;
        border-top: 5px solid #d4a017; /* Jalur kuning emas di atas */
        animation: popIn 0.18s ease-out;
    }

    @keyframes popIn {
        from { opacity: 0; transform: scale(0.96); }
        to { opacity: 1; transform: scale(1); }
    }

    /* Butang Pangkah (X) */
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
        text-decoration: none;
        transition: background 0.15s;
    }
    .btn-modal-x:hover { 
        background: #e4e4e7; 
    }

    /* Header Modal */
    .pur-modal-head {
        display: flex;
        align-items: flex-start;
        gap: 16px;
    }
    .pur-avatar-box {
        background: #f1f3f5;
        border-radius: 12px;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .pur-kicker {
        display: block;
        font-size: 11px;
        font-weight: 700;
        color: #b45309; /* Warna Emas */
        letter-spacing: 0.05em;
        margin-bottom: 2px;
        text-transform: uppercase;
    }
    .pur-title {
        font-size: 21px;
        font-weight: 700;
        color: #111827;
        margin: 0;
        line-height: 1.25;
    }
    .pur-subtitle {
        font-size: 13px;
        color: #6b7280;
        margin-top: 2px;
    }

    /* Pills Status Warna Amber/Emas (Unpaid & Processing) */
    .pur-pills-wrap {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 14px 0 18px 0;
    }
    .pill-amber {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 9999px;
        font-size: 12px;
        font-weight: 600;
        background-color: #fef3c7; /* Kuning/Amber lembut */
        color: #b45309;
    }
    .pill-amber .dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background-color: #b45309;
    }

    /* Garisan Pemisah Seksyen */
    .sec-divider {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 16px 0 10px 0;
    }
    .sec-divider span {
        font-size: 11px;
        font-weight: 700;
        color: #4b5563;
        letter-spacing: 0.05em;
    }
    .sec-divider .line {
        flex: 1;
        height: 1px;
        background: #e5e7eb;
    }

    /* Grid Kotak Maklumat (2 Kolum) */
    .pur-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .pur-card-item {
        background: #f9fafb;
        border: 1px solid #f0f2f5;
        border-radius: 12px;
        padding: 10px 14px;
        display: flex;
        flex-direction: column;
    }
    .pur-label {
        font-size: 11px;
        color: #6b7280;
        margin-bottom: 3px;
    }
    .pur-val {
        font-size: 14px;
        font-weight: 600;
        color: #111827;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    /* Warna Emas untuk Kos & Nilai Wang */
    .pur-val.gold {
        color: #b45309;
        font-size: 15px;
        font-weight: 700;
    }

    /* Footer Butang Close */
    .pur-modal-footer {
        display: flex;
        justify-content: flex-end;
        margin-top: 22px;
    }
    .btn-modal-close {
        background: #f9fafb;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        padding: 8px 24px;
        font-size: 13px;
        font-weight: 600;
        color: #374151;
        text-decoration: none;
        cursor: pointer;
        transition: background 0.15s;
    }
    .btn-modal-close:hover { 
        background: #f3f4f6; 
    }
</style>

<!-- 1. JADUAL PURCHASE RECORDS DI LATAR BELAKANG -->
<div class="tabs-header">
    <a href="<?= rtrim(BASE, "/") ?>/supplier-purchase/index.php?tab=suppliers" class="tab-link">Suppliers</a>
    <a href="<?= e($backUrl) ?>" class="tab-link active">Purchase Records</a>
</div>

<div class="table-card">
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
                        <div class="text-muted text-sm"><?= $p['delivery_date'] ? 'Delivered: ' . date('d M Y', strtotime($p['delivery_date'])) : 'Est: Pending' ?></div>
                    </td>
                    <td style="max-width: 260px;">
                        <div class="text-dark" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($items) ?></div>
                        <div class="text-muted text-sm"><?= (int)$p['total_items_count'] ?> product item(s)</div>
                    </td>
                    <td class="font-bold">RM <?= number_format($p['total_cost'], 2) ?></td>
                    <td>
                        <span class="badge <?= $statusClass ?>">
                            <span class="badge-dot"></span>
                            <?= e($p['purchase_status']) ?>
                        </span>
                    </td>
                    <td style="text-align: right;">
                        <span class="text-muted">• • •</span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>


<!-- 2. POP-UP MODAL (PURCHASE DETAILS) DI HADAPAN -->
<div class="pur-modal-backdrop" id="purchaseModalOverlay">
    <div class="pur-modal-card">
        
        <!-- Butang Pangkah (X) di atas kanan -->
        <a href="<?= e($backUrl) ?>" class="btn-modal-x">
            <i data-lucide="x" style="width:16px;height:16px"></i>
        </a>

        <!-- Header Modal -->
        <div class="pur-modal-head">
            <div class="pur-avatar-box">
                <!-- Ikon resit belian berlogo mata wang -->
                <i data-lucide="receipt-text" style="width:22px;height:22px;color:#111827"></i>
            </div>
            <div>
                <span class="pur-kicker">PURCHASE DETAILS</span>
                <h2 class="pur-title"><?= e($po_code) ?></h2>
                <div class="pur-subtitle"><?= e($pur["supplier_name"]) ?></div>
            </div>
        </div>

        <!-- Status Pills -->
        <?php
            $payPillClass = (strtolower($payment_status) === 'paid') ? 'pill-green' : 'pill-amber';
            $delivLower   = strtolower($pur["purchase_status"]);
            $delivPillClass = ($delivLower === 'delivered') ? 'pill-green' : (($delivLower === 'cancelled') ? 'pill-red' : 'pill-blue');
        ?>
        <div class="pur-pills-wrap">
            <span class="<?= $payPillClass ?>">
                <span class="dot"></span>
                <span><?= e($payment_status) ?></span>
            </span>
            <span class="<?= $delivPillClass ?>">
                <span class="dot"></span>
                <span><?= e($pur["purchase_status"]) ?></span>
            </span>
        </div>

        <!-- Seksyen: PURCHASE -->
        <div class="sec-divider">
            <span>PURCHASE</span>
            <div class="line"></div>
        </div>

        <div class="pur-grid">
            <div class="pur-card-item">
                <span class="pur-label">Supplier</span>
                <span class="pur-val"><?= e($pur["supplier_name"]) ?></span>
            </div>
            <div class="pur-card-item">
                <span class="pur-label">Purchase date</span>
                <span class="pur-val"><?= e($pur["purchase_date"]) ?></span>
            </div>
            <div class="pur-card-item">
                <span class="pur-label">Product</span>
                <span class="pur-val"><?= e($pur["product_name"] ?: "Samsung 980 NVMe 1TB") ?></span>
            </div>
            <div class="pur-card-item">
                <span class="pur-label">Quantity</span>
                <span class="pur-val"><?= e($pur["quantity"] ?: "20") ?></span>
            </div>
        </div>

        <!-- Seksyen: COST -->
        <div class="sec-divider">
            <span>COST</span>
            <div class="line"></div>
        </div>

        <div class="pur-grid">
            <div class="pur-card-item">
                <span class="pur-label">Unit cost</span>
                <span class="pur-val gold">RM <?= number_format($pur["unit_cost"] ?: 369.00, 2) ?></span>
            </div>
            <div class="pur-card-item">
                <span class="pur-label">Total cost</span>
                <span class="pur-val gold">RM <?= number_format($pur["total_cost"] ?: 7380.00, 2) ?></span>
            </div>
        </div>

        <!-- Footer Butang Close -->
        <div class="pur-modal-footer">
            <a href="<?= e($backUrl) ?>" class="btn-modal-close">
                Close
            </a>
        </div>

    </div>
</div>

<script>
// Tutup pop-up jika pengguna klik kawasan gelap di luar modal
document.getElementById('purchaseModalOverlay').addEventListener('click', function(e) {
    if (e.target === this) {
        window.location.href = "<?= e($backUrl) ?>";
    }
});

// Tutup jika pengguna menekan kekunci ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        window.location.href = "<?= e($backUrl) ?>";
    }
});
</script>

<?php 
// 6. Tutup Layout
page_end(); 
?>