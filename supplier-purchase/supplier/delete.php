<?php
// Panggil fail auth dan layout
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// 2. Kawalan Akses: Hanya Admin dibenarkan
require_role("admin");

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
$backUrl = rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=suppliers";

// 3. Proses Padam Pembekal (POST apabila butang 'Delete' merah ditekan)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();

    if ($id > 0) {
        try {
            $pdo->beginTransaction();

            // Kunci baris pembekal supaya tiada sesi lain masukkan PO baru serentak semasa semakan
            $lock = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
            $lock->execute([$id]);

            if ($lock->fetchColumn()) {
                // Semak jika pembekal mempunyai rekod belian sedia ada
                $check = $pdo->prepare("SELECT COUNT(*) FROM purchase WHERE supplier_id = ?");
                $check->execute([$id]);

                if ($check->fetchColumn() > 0) {
                    // Soft delete: nyahaktifkan pembekal tanpa memadam rekod PO lama
                    $stmt = $pdo->prepare("UPDATE supplier SET supplier_status = 'Inactive' WHERE supplier_id = ?");
                    $stmt->execute([$id]);
                    flash("Supplier has existing purchase records and was deactivated (Inactive) to preserve history.");
                } else {
                    // Jika tiada sejarah PO, padam terus
                    $del = $pdo->prepare("DELETE FROM supplier WHERE supplier_id = ?");
                    $del->execute([$id]);
                    flash("Supplier successfully deleted.");
                }
            }

            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash("Database error: " . $e->getMessage(), true);
        }
    }
    go("/supplier-purchase/index.php?tab=suppliers");
}

// 4. Semak sama ada pembekal wujud
$stmt = $pdo->prepare("SELECT * FROM supplier WHERE supplier_id = ?");
$stmt->execute([$id]);
$sup = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sup) {
    flash("Pembekal tidak dijumpai.", true);
    go("/supplier-purchase/index.php?tab=suppliers");
}

// 5. Ambil Senarai Semua Pembekal (Supaya Jadual Index Muncul di Belakang Modal)
$sql_all = "SELECT s.*, COALESCE(SUM(p.total_cost), 0.00) AS total_purchased 
            FROM supplier s
            LEFT JOIN purchase p ON s.supplier_id = p.supplier_id
            GROUP BY s.supplier_id ORDER BY s.supplier_id ASC";
$suppliers = $pdo->query($sql_all)->fetchAll(PDO::FETCH_ASSOC);

// Data mapping static untuk mockup UI jadual
$supplies_map = [
    'Nexa Distribution Sdn Bhd' => 'Computers, Laptops',
    'Synergy Peripherals'       => 'Printers, Toner, Mouse, Keyboard',
    'Core Hardware Supply'      => 'CPU, RAM, SSD, GPU, Motherboard',
    'Pixel Accessories'         => 'Cables, Chairs, Headphones'
];

// 6. Mulakan Layout Asas Sistem
page_start("SUPPLY CHAIN", "Suppliers & Purchases", "Manage suppliers and purchase records.", "/supplier-purchase/supplier/create.php", "Add Supplier");
?>

<style>
    /* Tabs & Table Latar Belakang (Index) */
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
    .badge-active { background-color: #edfcf2; color: #16a34a; }
    .badge-active .badge-dot { background-color: #16a34a; }
    .badge-inactive { background-color: #fef2f2; color: #dc2626; }
    .badge-inactive .badge-dot { background-color: #dc2626; }

    /* =======================================================
       GAYA POP-UP MODAL (DELETE CONFIRMATION PERSIS GAMBAR)
       ======================================================= */
    .delete-modal-backdrop {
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

    .delete-modal-card {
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

    .delete-modal-title {
        font-size: 23px;
        font-weight: 700;
        color: #111827;
        margin: 0 0 10px 0;
    }

    .delete-modal-desc {
        font-size: 14.5px;
        color: #6b7280;
        margin: 0 0 28px 0;
        line-height: 1.4;
    }

    .delete-modal-footer {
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

    /* Butang Delete Merah */
    .btn-delete-red {
        background: #b93838; /* Warna merah seperti dalam gambar */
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

<!-- 1. JADUAL INDEX DI LATAR BELAKANG -->
<div class="tabs-header">
    <a href="<?= e($backUrl) ?>" class="tab-link active">Suppliers</a>
    <a href="<?= rtrim(BASE, "/") ?>/supplier-purchase/index.php?tab=purchases" class="tab-link">Purchase Records</a>
</div>

<div class="table-card">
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
            <?php foreach ($suppliers as $s): ?>
                <?php 
                    $name = $s['supplier_name'];
                    $supplies = $supplies_map[$name] ?? 'General Hardware';
                    $balance = (float)($s['outstanding_balance'] ?? 0.00);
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
                    <td class="font-bold">RM <?= number_format($balance, 2) ?></td>
                    <td>
                        <span class="badge <?= $isActive ? 'badge-active' : 'badge-inactive' ?>">
                            <span class="badge-dot"></span>
                            <?= e($s['supplier_status']) ?>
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


<!-- 2. POP-UP MODAL (DELETE SUPPLIER?) DI HADAPAN -->
<div class="delete-modal-backdrop" id="deleteModalOverlay">
    <div class="delete-modal-card">
        
        <!-- Tajuk & Penerangan -->
        <h2 class="delete-modal-title">Delete Supplier?</h2>
        <p class="delete-modal-desc">Suppliers with existing purchase orders will be marked Inactive to preserve history.</p>

        <!-- Borang Pengesahan Padam -->
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">

            <div class="delete-modal-footer">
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
// Tutup atau kembali ke senarai jika klik kawasan gelap di luar modal
document.getElementById('deleteModalOverlay').addEventListener('click', function(e) {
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
// 7. Tutup Layout
page_end(); 
?>