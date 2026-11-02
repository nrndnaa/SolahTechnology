<?php
// Panggil fail auth dan layout
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// 2. Kawalan Akses: Hanya Admin dibenarkan
require_role("admin");

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
$backUrl = rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=suppliers";

// 3. Proses Kemaskini Database (POST apabila Save Changes ditekan)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();

    $name    = trim($_POST["supplier_name"] ?? "");
    $contact = trim($_POST["contact_person"] ?? "");
    $phone   = trim($_POST["supplier_phone"] ?? "");
    $email   = trim($_POST["supplier_email"] ?? "");
    $status  = in_array($_POST["supplier_status"] ?? "", ["Active", "Inactive"]) ? $_POST["supplier_status"] : "Active";
    $address = trim($_POST["supplier_address"] ?? "");

    if ($name === "" || $id <= 0) {
        flash("Nama pembekal tidak boleh dibiarkan kosong.", true);
    } else {
        $update = $pdo->prepare("
            UPDATE supplier 
            SET supplier_name    = ?, 
                contact_person   = ?, 
                supplier_phone   = ?, 
                supplier_email   = ?, 
                supplier_status  = ?, 
                supplier_address = ? 
            WHERE supplier_id    = ?
        ");
        $update->execute([$name, $contact, $phone, $email, $status, $address, $id]);

        flash("Supplier information has been updated successfully..");
        go("/supplier-purchase/index.php?tab=suppliers");
    }
}

// 4. Ambil Maklumat Pembekal yang sedang diedit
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

// Data mapping static untuk mockup UI (sepadan dengan index)
$supplies_map = [
    'Nexa Distribution Sdn Bhd' => 'Computers, Laptops',
    'Synergy Peripherals'       => 'Printers, Toner, Mouse, Keyboard',
    'Core Hardware Supply'      => 'CPU, RAM, SSD, GPU, Motherboard',
    'Pixel Accessories'         => 'Cables, Chairs, Headphones'
];

$balance_map = [
    'Nexa Distribution Sdn Bhd' => 3240,
    'Synergy Peripherals'       => 0,
    'Core Hardware Supply'      => 1580,
    'Pixel Accessories'         => 0
];

$cur_supplies = $supplies_map[$sup["supplier_name"]] ?? "Computers, Laptops";
$cur_balance  = $balance_map[$sup["supplier_name"]] ?? 0;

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
       GAYA POP-UP MODAL (EDIT SUPPLIER PERSIS GAMBAR)
       ======================================================= */
    .edit-modal-backdrop {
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

    .edit-modal-card {
        background: #ffffff;
        width: 100%;
        max-width: 680px;
        border-radius: 20px;
        padding: 32px;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        animation: popIn 0.18s ease-out;
    }

    @keyframes popIn {
        from { opacity: 0; transform: scale(0.96); }
        to { opacity: 1; transform: scale(1); }
    }

    .edit-modal-title {
        font-size: 22px;
        font-weight: 700;
        color: #111827;
        margin: 0 0 24px 0;
    }

    .edit-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px 20px;
    }

    .edit-form-group {
        display: flex;
        flex-direction: column;
    }

    .edit-form-group.full-width {
        grid-column: span 2;
    }

    .edit-form-label {
        font-size: 13px;
        font-weight: 600;
        color: #4b5563;
        margin-bottom: 6px;
    }

    .edit-form-control {
        width: 100%;
        height: 44px;
        border: 1px solid #d1d5db;
        border-radius: 10px;
        padding: 0 14px;
        font-size: 14px;
        font-family: inherit;
        color: #111827;
        background: #ffffff;
        outline: none;
        box-sizing: border-box;
        transition: border-color 0.15s, box-shadow 0.15s;
    }

    .edit-form-control:focus {
        border-color: #d8a838;
        box-shadow: 0 0 0 3px rgba(216, 168, 56, 0.15);
    }

    textarea.edit-form-control {
        height: auto;
        min-height: 85px;
        padding: 12px 14px;
        resize: vertical;
    }

    .edit-modal-footer {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 12px;
        margin-top: 26px;
    }

    .btn-cancel {
        background: #f4f4f5;
        border: 1px solid #e4e4e7;
        border-radius: 10px;
        padding: 10px 24px;
        font-size: 13.5px;
        font-weight: 600;
        color: #18181b;
        text-decoration: none;
        cursor: pointer;
        transition: background 0.15s;
    }
    .btn-cancel:hover { background: #e4e4e7; }

    .btn-save-gold {
        background: #d8a838;
        border: none;
        border-radius: 10px;
        padding: 10px 24px;
        font-size: 13.5px;
        font-weight: 600;
        color: #18181b;
        cursor: pointer;
        transition: background 0.15s;
    }
    .btn-save-gold:hover { background: #c79626; }
</style>

<!-- 1. JADUAL INDEX DI LATAR BELAKANG (DIPAPARKAN DI BELAKANG MODAL) -->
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


<!-- 2. POP-UP MODAL (EDIT SUPPLIER) DI HADAPAN -->
<div class="edit-modal-backdrop" id="editModalOverlay">
    <div class="edit-modal-card">
        
        <h2 class="edit-modal-title">Edit Supplier</h2>

        <form method="POST" action="">
            <?= csrf_field() ?>

            <div class="edit-form-grid">
                
                <!-- Supplier Name -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Supplier Name</label>
                    <input type="text" 
                           name="supplier_name" 
                           class="edit-form-control" 
                           value="<?= e($sup["supplier_name"]) ?>" 
                           required>
                </div>

                <!-- Contact Person -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Contact Person</label>
                    <input type="text" 
                           name="contact_person" 
                           class="edit-form-control" 
                           value="<?= e($sup["contact_person"]) ?>">
                </div>

                <!-- Phone -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Phone</label>
                    <input type="text" 
                           name="supplier_phone" 
                           class="edit-form-control" 
                           value="<?= e($sup["supplier_phone"]) ?>">
                </div>

                <!-- Email -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Email</label>
                    <input type="email" 
                           name="supplier_email" 
                           class="edit-form-control" 
                           value="<?= e($sup["supplier_email"]) ?>">
                </div>

                <!-- Products Supplied -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Products Supplied</label>
                    <input type="text" 
                           name="products_supplied" 
                           class="edit-form-control" 
                           value="<?= e($cur_supplies) ?>">
                </div>

                <!-- Outstanding Balance (RM) -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Outstanding Balance (RM)</label>
                    <input type="number" 
                           step="0.01" 
                           name="outstanding_balance" 
                           class="edit-form-control" 
                           value="<?= e($cur_balance) ?>">
                </div>

                <!-- Status -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Status</label>
                    <select name="supplier_status" class="edit-form-control">
                        <option value="Active" <?= $sup["supplier_status"] === "Active" ? "selected" : "" ?>>Active</option>
                        <option value="Inactive" <?= $sup["supplier_status"] === "Inactive" ? "selected" : "" ?>>Inactive</option>
                    </select>
                </div>

                <!-- Address -->
                <div class="edit-form-group full-width">
                    <label class="edit-form-label">Address</label>
                    <textarea name="supplier_address" class="edit-form-control" rows="3"><?= e($sup["supplier_address"]) ?></textarea>
                </div>

            </div>

            <!-- Footer Buttons -->
            <div class="edit-modal-footer">
                <a href="<?= e($backUrl) ?>" class="btn-cancel">
                    Cancel
                </a>
                <button type="submit" class="btn-save-gold">
                    Save Changes
                </button>
            </div>

        </form>

    </div>
</div>

<script>
// Jika klik kawasan gelap di luar modal, kembali ke index
document.getElementById('editModalOverlay').addEventListener('click', function(e) {
    if (e.target === this) {
        window.location.href = "<?= e($backUrl) ?>";
    }
});

// Jika tekan kekunci ESC, kembali ke index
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