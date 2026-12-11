<?php
// 1. Panggil fail auth & layout
if (file_exists(__DIR__ . "/../../includes/auth.php")) {
    require_once __DIR__ . "/../../includes/auth.php";
    require_once __DIR__ . "/../../includes/layout.php";
} elseif (file_exists(__DIR__ . "/../includes/auth.php")) {
    require_once __DIR__ . "/../includes/auth.php";
    require_once __DIR__ . "/../includes/layout.php";
} else {
    require_once __DIR__ . "/../../auth.php";
    require_once __DIR__ . "/../../layout.php";
}

// 2. Kawalan Keselamatan: Hanya Admin dibenarkan
require_role("admin");

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
$backUrl = rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=purchases";

// 3. Proses Padam Pembelian (POST apabila butang 'Delete' merah ditekan)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();

    if ($id > 0) {
        try {
            $pdo->beginTransaction();

            // 1. Dapatkan supplier_id bagi rekod yang hendak dipadam
            $stmtPur = $pdo->prepare("SELECT supplier_id FROM purchase WHERE purchase_id = ? FOR UPDATE");
            $stmtPur->execute([$id]);
            $supplier_id = (int)$stmtPur->fetchColumn();

            if ($supplier_id > 0) {
                // 2. Kunci baris pembekal supaya sesi lain tunggu giliran (serialized)
                $lock = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
                $lock->execute([$supplier_id]);

                // 3. Padam rekod purchase (purchase_detail akan dipadam automatik oleh ON DELETE CASCADE)
                $del = $pdo->prepare("DELETE FROM purchase WHERE purchase_id = ?");
                $del->execute([$id]);

                // 4. Kira semula baki PO yang masih 'Unpaid' dan tidak 'Cancelled'
                $calc = $pdo->prepare("
                    SELECT COALESCE(SUM(total_cost), 0.00)
                    FROM purchase
                    WHERE supplier_id = ? AND payment_status = 'Unpaid' AND purchase_status <> 'Cancelled'
                ");
                $calc->execute([$supplier_id]);
                $newBalance = $calc->fetchColumn();

                // 5. Kemaskini baki sebenar ke dalam table supplier
                $updSup = $pdo->prepare("UPDATE supplier SET outstanding_balance = ? WHERE supplier_id = ?");
                $updSup->execute([$newBalance, $supplier_id]);
            }

            $pdo->commit();
            flash("Purchase record successfully deleted.");
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash("Database error: " . $e->getMessage(), true);
        }
    }
    go("/supplier-purchase/index.php?tab=purchases");
}

// 4. Semak sama ada rekod pembelian wujud
$stmt = $pdo->prepare("SELECT * FROM purchase WHERE purchase_id = ?");
$stmt->execute([$id]);
$pur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pur) {
    flash("Rekod pembelian tidak dijumpai.", true);
    go("/supplier-purchase/index.php?tab=purchases");
}

// 5. Ambil Senarai Semua Rekod Belian (Untuk Paparan Jadual di Latar Belakang)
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

// 6. Mulakan Layout Asas Portal
page_start("SUPPLY CHAIN", "Suppliers & Purchases", "Manage suppliers and purchase records.", "/supplier-purchase/purchase/purchase-form.php", "Record Purchase");
?>

<style>
    /* Tabs & Jadual Latar Belakang */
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
    .badge-dot { width: 5px; height: 5px; border-radius: 50%; }
    .badge-paid, .badge-delivered { background-color: #edfcf2; color: #16a34a; }
    .badge-paid .badge-dot, .badge-delivered .badge-dot { background-color: #16a34a; }
    .badge-unpaid, .badge-processing { background-color: #fef9c3; color: #b45309; }
    .badge-unpaid .badge-dot, .badge-processing .badge-dot { background-color: #b45309; }
    .badge-shipped { background-color: #eff6ff; color: #2563eb; }
    .badge-shipped .badge-dot { background-color: #2563eb; }

    /* =======================================================
       GAYA POP-UP MODAL (DELETE PURCHASE PERSIS GAMBAR)
       ======================================================= */
    .del-modal-backdrop {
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

    .del-modal-card {
        background: #ffffff;
        width: 100%;
        max-width: 520px;
        border-radius: 20px;
        padding: 32px 36px;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        animation: popInDelete 0.18s ease-out;
    }

    @keyframes popInDelete {
        from { opacity: 0; transform: scale(0.96); }
        to { opacity: 1; transform: scale(1); }
    }

    .del-modal-title {
        font-size: 23px;
        font-weight: 700;
        color: #111827;
        margin: 0 0 10px 0;
    }

    .del-modal-desc {
        font-size: 14.5px;
        color: #6b7280;
        margin: 0 0 28px 0;
        line-height: 1.4;
    }

    .del-modal-footer {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 12px;
    }

    /* Butang Keep */
    .btn-keep {
        background: #f4f4f5;
        border: 1px solid #e4e4e7;
        border-radius: 10px;
        padding: 10px 24px;
        font-size: 14px;
        font-weight: 600;
        color: #18181b;
        text-decoration: none;
        cursor: pointer;
        transition: background 0.15s;
        display: inline-block;
    }
    .btn-keep:hover { 
        background: #e4e4e7; 
    }

    /* Butang Delete (Merah) */
    .btn-delete-red {
        background: #b93838; /* Warna merah tepat seperti gambar */
        border: none;
        border-radius: 10px;
        padding: 10px 26px;
        font-size: 14px;
        font-weight: 600;
        color: #ffffff;
        cursor: pointer;
        transition: background 0.15s, transform 0.05s;
    }
    .btn-delete-red:hover { 
        background: #a32e2e; 
    }
    .btn-delete-red:active { 
        transform: translateY(1px); 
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
                <th>PO ID</th>
                <th>SUPPLIER</th>
                <th>DATE</th>
                <th>ITEMS</th>
                <th>TOTAL</th>
                <th>PAYMENT</th>
                <th>DELIVERY</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($purchases as $p): ?>
                <?php 
                    $po_year = date("Y", strtotime($p["purchase_date"]));
                    $po_code = "PO-" . $po_year . "-" . str_pad($p["purchase_id"] === 1 ? 142 : $p["purchase_id"], 4, "0", STR_PAD_LEFT);
                    $payment = $p['payment_status'] ?? (($p['purchase_status'] === 'Delivered') ? 'Paid' : 'Unpaid');
                    $items   = !empty($p['items_summary']) ? $p['items_summary'] : 'No items';
                ?>
                <tr>
                    <td>
                        <div class="font-bold text-dark"><?= e($po_code) ?></div>
                    </td>
                    <td>
                        <div class="font-bold text-dark"><?= e($p['supplier_name']) ?></div>
                    </td>
                    <td>
                        <div class="font-bold text-dark"><?= date('d/m/Y', strtotime($p['purchase_date'])) ?></div>
                    </td>
                    <td style="max-width: 220px;">
                        <div class="text-dark" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($items) ?></div>
                    </td>
                    <td class="font-bold">
                        RM <?= number_format($p['total_cost'], 2) ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= strtolower($payment) ?>">
                            <span class="badge-dot"></span>
                            <?= e($payment) ?>
                        </span>
                    </td>
                    <td>
                        <span class="badge badge-<?= strtolower($p['purchase_status']) ?>">
                            <span class="badge-dot"></span>
                            <?= e($p['purchase_status']) ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>


<!-- 2. POP-UP MODAL (DELETE PURCHASE?) DI HADAPAN -->
<div class="del-modal-backdrop" id="deletePurchaseOverlay">
    <div class="del-modal-card">
        
        <h2 class="del-modal-title">Delete Purchase?</h2>
        <p class="del-modal-desc">This will permanently remove the record.</p>

        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">

            <div class="del-modal-footer">
                <!-- Butang Keep -->
                <a href="<?= e($backUrl) ?>" class="btn-keep">
                    Keep
                </a>
                
                <!-- Butang Delete Merah -->
                <button type="submit" class="btn-delete-red">
                    Delete
                </button>
            </div>
        </form>

    </div>
</div>

<script>
// Kembali ke senarai pembelian jika pengguna klik di luar kawasan modal
document.getElementById('deletePurchaseOverlay').addEventListener('click', function(e) {
    if (e.target === this) {
        window.location.href = "<?= e($backUrl) ?>";
    }
});

// Kembali jika pengguna menekan kekunci ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        window.location.href = "<?= e($backUrl) ?>";
    }
});
</script>

<?php 
// 7. Tutup Layout
page_end(); 
?>