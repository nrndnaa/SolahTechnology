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
$err = "";

// 3. Proses Kemaskini Borang Pembelian (POST)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();

    if (user()["role"] !== "admin" && isset($_POST["payment_status"])) {
        http_response_code(403);
        $_SESSION["flash"] = ["Unauthorized: Payment status modification is restricted to Admin.", true];
        go("/dashboard.php");
    }

    $supplier_id     = (int)($_POST["supplier_id"] ?? 0);
    $purchase_date   = trim($_POST["purchase_date"] ?? date("Y-m-d"));
    $product_id      = (int)($_POST["product_id"] ?? 0);
    $quantity        = max(1, (int)($_POST["quantity"] ?? 1));
    $unit_cost       = (float)($_POST["unit_cost"] ?? 0.00);
    $payment_status  = trim($_POST["payment_status"] ?? "Unpaid");
    $delivery_status = trim($_POST["delivery_status"] ?? "Processing");

    if (!in_array($payment_status, ['Unpaid', 'Paid'], true)) {
        $payment_status = 'Unpaid';
    }
    if (!in_array($delivery_status, ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'], true)) {
        $delivery_status = 'Processing';
    }

    $total_cost = $quantity * $unit_cost;

    if ($supplier_id <= 0 || $product_id <= 0) {
        $err = "Sila pilih pembekal dan produk yang sah.";
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Kunci baris purchase sedia ada & dapatkan status serta tarikh asal
            $stmtOldPur = $pdo->prepare("
                SELECT supplier_id, purchase_status, delivery_date
                FROM purchase
                WHERE purchase_id = ?
                FOR UPDATE
            ");
            $stmtOldPur->execute([$id]);
            $oldPur = $stmtOldPur->fetch(PDO::FETCH_ASSOC);

            if (!$oldPur) {
                throw new Exception("Rekod pembelian tidak dijumpai.");
            }

            $old_supplier_id   = (int)$oldPur["supplier_id"];
            $old_status        = $oldPur["purchase_status"];
            $old_delivery_date = $oldPur["delivery_date"];

            // Semak peralihan status (status transition verification)
            if ($old_status === "Cancelled" && $delivery_status === "Delivered") {
                throw new Exception("Invalid status transition: Cancelled PO cannot be changed directly to Delivered.");
            }

            // Kunci & ambil butiran item asal sebelum dikemaskini
            $stmtOldDet = $pdo->prepare("
                SELECT purchase_detail_id, product_id, quantity
                FROM purchase_detail
                WHERE purchase_id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmtOldDet->execute([$id]);
            $oldDet = $stmtOldDet->fetch(PDO::FETCH_ASSOC);

            $detailId       = $oldDet ? (int)$oldDet["purchase_detail_id"] : 0;
            $old_product_id = $oldDet ? (int)$oldDet["product_id"] : $product_id;
            $old_quantity   = $oldDet ? (int)$oldDet["quantity"] : 0;

            // 2. Kunci baris pembekal terlibat (susun ID menaik untuk elak deadlock)
            $affected_suppliers = array_values(array_unique([$old_supplier_id, $supplier_id]));
            sort($affected_suppliers);

            $lockSup = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
            foreach ($affected_suppliers as $sid) {
                $lockSup->execute([$sid]);
                if ($sid === $supplier_id && !$lockSup->fetchColumn()) {
                    throw new Exception("Pembekal yang dipilih tidak sah.");
                }
            }

            // Tetapkan tarikh penghantaran (delivery_date) mengikut peralihan status
            $wasDelivered = ($old_status === "Delivered");
            $isDelivered  = ($delivery_status === "Delivered");

            if (!$wasDelivered && $isDelivered) {
                $new_delivery_date = $old_delivery_date ?: date("Y-m-d");
            } elseif ($wasDelivered && !$isDelivered) {
                $new_delivery_date = null;
            } else {
                $new_delivery_date = $old_delivery_date;
            }

            // 3. Kemaskini rekod pembelian utama
            $stmtUpdatePur = $pdo->prepare("
                UPDATE purchase 
                SET supplier_id     = ?, 
                    purchase_date   = ?, 
                    delivery_date   = ?,
                    total_cost      = ?, 
                    payment_status  = ?,
                    purchase_status = ? 
                WHERE purchase_id   = ?
            ");
            $stmtUpdatePur->execute([
                $supplier_id,
                $purchase_date,
                $new_delivery_date,
                $total_cost,
                $payment_status,
                $delivery_status,
                $id
            ]);

            // 4. Kemaskini butiran produk yang dibeli
            if ($detailId > 0) {
                $stmtUpdateDetail = $pdo->prepare("
                    UPDATE purchase_detail 
                    SET product_id = ?, 
                        quantity   = ?, 
                        unit_cost  = ?, 
                        subtotal   = ? 
                    WHERE purchase_detail_id = ?
                ");
                $stmtUpdateDetail->execute([$product_id, $quantity, $unit_cost, $total_cost, $detailId]);
            } else {
                $stmtInsertDetail = $pdo->prepare("
                    INSERT INTO purchase_detail (purchase_id, product_id, quantity, unit_cost, subtotal) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmtInsertDetail->execute([$id, $product_id, $quantity, $unit_cost, $total_cost]);
            }

            // 5. Penyegerakan Stok Inventori (Stock Synchronization) secara atomik
            $poRef = "#PO-" . str_pad($id, 4, "0", STR_PAD_LEFT);
            $adminId = (int)user()["id"];

            $adjustStock = function (int $prodId, int $delta, string $reason) use ($pdo, $adminId) {
                if ($delta === 0) return;

                $lockInv = $pdo->prepare("SELECT stock_id, available_quantity FROM inventory WHERE product_id = ? FOR UPDATE");
                $lockInv->execute([$prodId]);
                $inv = $lockInv->fetch(PDO::FETCH_ASSOC);

                if (!$inv) {
                    if ($delta < 0) {
                        throw new Exception("Inventory record not found for stock reversal.");
                    }
                    $insInv = $pdo->prepare("INSERT INTO inventory (product_id, available_quantity) VALUES (?, ?)");
                    $insInv->execute([$prodId, $delta]);
                    $stockId = (int)$pdo->lastInsertId();
                } else {
                    $stockId = (int)$inv["stock_id"];
                    $newQty  = (int)$inv["available_quantity"] + $delta;
                    if ($newQty < 0) {
                        throw new Exception("Insufficient available stock to reverse this delivered purchase.");
                    }
                    $updInv = $pdo->prepare("UPDATE inventory SET available_quantity = ? WHERE stock_id = ?");
                    $updInv->execute([$newQty, $stockId]);
                }

                // Log perubahan ke dalam stock_adjustment
                $logAdj = $pdo->prepare("
                    INSERT INTO stock_adjustment (stock_id, staff_id, adjustment_type, quantity_changed, adjustment_reason)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $logAdj->execute([
                    $stockId,
                    $adminId,
                    $delta > 0 ? "Increase" : "Decrease",
                    abs($delta),
                    $reason
                ]);
            };

            if (!$wasDelivered && $isDelivered) {
                // Processing/Pending/Shipped -> Delivered: Tambah stok masuk
                $adjustStock($product_id, $quantity, "Purchase Order {$poRef} Delivered");
            } elseif ($wasDelivered && !$isDelivered) {
                // Delivered -> Cancelled/Processing: Tolak semula stok yang pernah ditambah
                if ($old_quantity > 0) {
                    $adjustStock($old_product_id, -$old_quantity, "Purchase Order {$poRef} reverted from Delivered to {$delivery_status}");
                }
            } elseif ($wasDelivered && $isDelivered) {
                // Kekal Delivered tetapi produk atau kuantiti diubah
                if ($old_product_id === $product_id) {
                    $diff = $quantity - $old_quantity;
                    if ($diff !== 0) {
                        $adjustStock($product_id, $diff, "Purchase Order {$poRef} quantity adjusted");
                    }
                } else {
                    if ($old_quantity > 0) {
                        $adjustStock($old_product_id, -$old_quantity, "Purchase Order {$poRef} product changed");
                    }
                    $adjustStock($product_id, $quantity, "Purchase Order {$poRef} product changed");
                }
            }

            // 6. Kira semula dan kemaskini baki setiap pembekal terlibat
            $calc = $pdo->prepare("
                SELECT COALESCE(SUM(total_cost), 0.00)
                FROM purchase
                WHERE supplier_id = ? AND payment_status = 'Unpaid' AND purchase_status <> 'Cancelled'
            ");
            $updSup = $pdo->prepare("UPDATE supplier SET outstanding_balance = ? WHERE supplier_id = ?");

            foreach ($affected_suppliers as $sid) {
                $calc->execute([$sid]);
                $newBalance = $calc->fetchColumn();
                $updSup->execute([$newBalance, $sid]);
            }

            $pdo->commit();

            if (!$wasDelivered && $isDelivered) {
                flash("Purchase Order {$poRef} updated to Delivered and inventory stock (+{$quantity}) synchronized.");
            } else {
                flash("Purchase information updated successfully.");
            }
            go("/supplier-purchase/index.php?tab=purchases");
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = $e->getMessage();
        }
    }
}

// 4. Dapatkan Data Pembelian yang Sedang Diedit
$stmt = $pdo->prepare("
    SELECT p.*, 
           pd.product_id, 
           pd.quantity, 
           pd.unit_cost
    FROM purchase p
    LEFT JOIN purchase_detail pd ON p.purchase_id = pd.purchase_id
    WHERE p.purchase_id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$pur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pur) {
    flash("Rekod pembelian tidak dijumpai.", true);
    go("/supplier-purchase/index.php?tab=purchases");
}

// 5. Senarai Pilihan untuk Dropdown (Suppliers & Products)
$stmt_sups = $pdo->prepare("SELECT supplier_id, supplier_name FROM supplier WHERE supplier_status = 'Active' OR supplier_id = ? ORDER BY supplier_name ASC");
$stmt_sups->execute([$pur['supplier_id']]);
$suppliers_list = $stmt_sups->fetchAll(PDO::FETCH_ASSOC);
$products_list  = $pdo->query("SELECT product_id, product_name, selling_price FROM product ORDER BY product_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Status pembayaran (lalai 'Unpaid' atau 'Paid')
$payment_status_val = $pur["payment_status"] ?? (($pur["purchase_status"] === "Delivered") ? "Paid" : "Unpaid");

// 6. Ambil Senarai Pembelian untuk Paparan Latar Belakang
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

// 7. Mulakan Layout Asas Portal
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
    .badge-delivered { background-color: #edfcf2; color: #16a34a; }
    .badge-delivered .badge-dot { background-color: #16a34a; }
    .badge-processing, .badge-shipped, .badge-pending { background-color: #eff6ff; color: #2563eb; }
    .badge-processing .badge-dot, .badge-shipped .badge-dot, .badge-pending .badge-dot { background-color: #2563eb; }

    /* =======================================================
       GAYA POP-UP MODAL (EDIT PURCHASE PERSIS GAMBAR)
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
        position: relative;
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

    .edit-modal-footer {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 12px;
        margin-top: 28px;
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
        background: #d8a838; /* Warna kuning emas */
        border: none;
        border-radius: 10px;
        padding: 10px 24px;
        font-size: 13.5px;
        font-weight: 600;
        color: #18181b;
        cursor: pointer;
        transition: background 0.15s, transform 0.05s;
    }
    .btn-save-gold:hover { background: #c79626; }
    .btn-save-gold:active { transform: translateY(1px); }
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


<!-- 2. POP-UP MODAL (EDIT PURCHASE) DI HADAPAN -->
<div class="edit-modal-backdrop" id="editPurchaseOverlay">
    <div class="edit-modal-card">
        
        <h2 class="edit-modal-title">Edit Purchase</h2>

        <?php if (!empty($err)): ?>
            <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:10px 14px;border-radius:10px;font-size:13px;margin-bottom:16px;">
                <?= e($err) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrf_field() ?>

            <div class="edit-form-grid">
                
                <!-- Supplier Dropdown -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Supplier</label>
                    <select name="supplier_id" class="edit-form-control" required>
                        <?php foreach ($suppliers_list as $sup_item): ?>
                            <option value="<?= $sup_item['supplier_id'] ?>" <?= $pur['supplier_id'] == $sup_item['supplier_id'] ? 'selected' : '' ?>>
                                <?= e($sup_item['supplier_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Purchase Date -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Purchase Date</label>
                    <input type="date" 
                           name="purchase_date" 
                           class="edit-form-control" 
                           value="<?= e($pur['purchase_date']) ?>" 
                           required>
                </div>

                <!-- Product Dropdown -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Product</label>
                    <select name="product_id" class="edit-form-control" required>
                        <?php foreach ($products_list as $prod_item): ?>
                            <option value="<?= $prod_item['product_id'] ?>" <?= $pur['product_id'] == $prod_item['product_id'] ? 'selected' : '' ?>>
                                <?= e($prod_item['product_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Quantity -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Quantity</label>
                    <input type="number" 
                           name="quantity" 
                           min="1" 
                           class="edit-form-control" 
                           value="<?= (int)($pur['quantity'] ?? 20) ?>" 
                           required>
                </div>

                <!-- Unit Cost (RM) -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Unit Cost (RM)</label>
                    <input type="number" 
                           step="0.01" 
                           name="unit_cost" 
                           class="edit-form-control" 
                           value="<?= (float)($pur['unit_cost'] ?? 369.00) ?>" 
                           required>
                </div>

                <!-- Payment Status -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Payment Status</label>
                    <select name="payment_status" class="edit-form-control">
                        <option value="Unpaid" <?= $payment_status_val === "Unpaid" ? "selected" : "" ?>>Unpaid</option>
                        <option value="Paid" <?= $payment_status_val === "Paid" ? "selected" : "" ?>>Paid</option>
                    </select>
                </div>

                <!-- Delivery Status -->
                <div class="edit-form-group">
                    <label class="edit-form-label">Delivery Status</label>
                    <select name="delivery_status" class="edit-form-control">
                        <?php 
                        $statuses = ["Pending", "Processing", "Shipped", "Delivered", "Cancelled"];
                        foreach ($statuses as $st): 
                        ?>
                            <option value="<?= $st ?>" <?= $pur["purchase_status"] === $st ? "selected" : "" ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <!-- Footer Butang -->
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
// Kembali ke senarai pembelian jika pengguna klik di luar kawasan modal
document.getElementById('editPurchaseOverlay').addEventListener('click', function(e) {
    if (e.target === this) {
        window.location.href = "<?= e($backUrl) ?>";
    }
});

// Kembali ke senarai jika pengguna menekan kekunci ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        window.location.href = "<?= e($backUrl) ?>";
    }
});
</script>

<?php 
// 8. Tutup Layout
page_end(); 
?>