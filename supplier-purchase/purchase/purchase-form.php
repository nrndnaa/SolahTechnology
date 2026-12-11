<?php
// Panggil fail auth dan layout
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// 2. Semakan Keselamatan: Mesti login & Peranan Admin
$u = user();
if (!$u) {
    go("/auth/login.php");
}

if ($u["role"] !== "admin") {
    http_response_code(403);
    $_SESSION["flash"] = ["Access denied. Only Admin can modify purchase or payment status.", true];
    go("/dashboard.php");
}

$err = "";

// 3. Ambil Senarai Supplier (Active sahaja) & Product dari Database untuk Dropdown
try {
    $suppliers = $pdo->query("SELECT supplier_id, supplier_name FROM supplier WHERE supplier_status = 'Active' ORDER BY supplier_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $products  = $pdo->query("SELECT product_id, product_name, selling_price FROM product WHERE product_status = 'Active' ORDER BY product_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $suppliers = [];
    $products  = [];
}

// 4. Proses Simpan Belian (Hanya jalan apabila borang di-submit melalui POST)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (function_exists('check_csrf')) {
        check_csrf();
    }

    if (user()["role"] !== "admin" && isset($_POST["payment_status"])) {
        http_response_code(403);
        $_SESSION["flash"] = ["Unauthorized: Payment status modification is restricted to Admin.", true];
        go("/dashboard.php");
    }

    $supplier_id     = (int)($_POST["supplier_id"] ?? 0);
    $purchase_date   = trim($_POST["purchase_date"] ?? "");
    $product_id      = (int)($_POST["product_id"] ?? 0);
    $quantity        = (int)($_POST["quantity"] ?? 1);
    $unit_cost       = (float)($_POST["unit_cost"] ?? 0.00);
    $payment_status  = trim($_POST["payment_status"] ?? "Unpaid");
    $purchase_status = trim($_POST["purchase_status"] ?? "Pending");

    if (!in_array($payment_status, ['Unpaid', 'Paid'], true)) {
        $payment_status = 'Unpaid';
    }
    if (!in_array($purchase_status, ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'], true)) {
        $purchase_status = 'Pending';
    }

    // Pengesahan input
    if ($supplier_id <= 0) {
        $err = "Please select a valid supplier.";
    } elseif ($purchase_date === "") {
        $err = "Purchase Date is required.";
    } elseif ($product_id <= 0) {
        $err = "Please select a product.";
    } elseif ($quantity <= 0) {
        $err = "Quantity must be at least 1.";
    } elseif ($unit_cost <= 0) {
        $err = "Unit Cost must be greater than 0.";
    } else {
        $subtotal = $unit_cost * $quantity;
        $total_cost = $subtotal;
        $delivery_date = ($purchase_status === 'Delivered') ? date('Y-m-d') : null;

        try {
            $pdo->beginTransaction();

            // 1. Kunci baris pembekal supaya sesi lain tunggu giliran (serialized)
            $lock = $pdo->prepare("SELECT supplier_id FROM supplier WHERE supplier_id = ? FOR UPDATE");
            $lock->execute([$supplier_id]);
            if (!$lock->fetchColumn()) {
                throw new Exception("Selected supplier does not exist.");
            }

            // 2. Masukkan rekod ke dalam jadual `purchase` (termasuk payment_status)
            $stmt_pur = $pdo->prepare("
                INSERT INTO purchase (admin_id, supplier_id, purchase_date, delivery_date, total_cost, payment_status, purchase_status)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt_pur->execute([
                $u["id"],
                $supplier_id,
                $purchase_date,
                $delivery_date,
                $total_cost,
                $payment_status,
                $purchase_status
            ]);
            $purchase_id = $pdo->lastInsertId();

            // 3. Masukkan rekod item ke dalam jadual `purchase_detail`
            $stmt_det = $pdo->prepare("
                INSERT INTO purchase_detail (purchase_id, product_id, quantity, unit_cost, subtotal)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt_det->execute([
                $purchase_id,
                $product_id,
                $quantity,
                $unit_cost,
                $subtotal
            ]);

            // Sekiranya status terus 'Delivered', kunci baris inventori, tambah stok & rekod log
            if ($purchase_status === 'Delivered') {
                $lockInv = $pdo->prepare("SELECT stock_id, available_quantity FROM inventory WHERE product_id = ? FOR UPDATE");
                $lockInv->execute([$product_id]);
                $invRow = $lockInv->fetch(PDO::FETCH_ASSOC);

                if ($invRow) {
                    $stockId = (int)$invRow['stock_id'];
                    $stmt_inv = $pdo->prepare("UPDATE inventory SET available_quantity = available_quantity + ? WHERE stock_id = ?");
                    $stmt_inv->execute([$quantity, $stockId]);
                } else {
                    $stmt_inv = $pdo->prepare("INSERT INTO inventory (product_id, available_quantity) VALUES (?, ?)");
                    $stmt_inv->execute([$product_id, $quantity]);
                    $stockId = (int)$pdo->lastInsertId();
                }

                $poRef = "#PO-" . str_pad($purchase_id, 4, '0', STR_PAD_LEFT);
                $logAdj = $pdo->prepare("
                    INSERT INTO stock_adjustment (stock_id, staff_id, adjustment_type, quantity_changed, adjustment_reason)
                    VALUES (?, ?, 'Increase', ?, ?)
                ");
                $logAdj->execute([$stockId, (int)$u["id"], $quantity, "Purchase Order {$poRef} Delivered"]);
            }

            // 4. Kira semula jumlah PO yang masih 'Unpaid' dan tidak 'Cancelled'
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

            $pdo->commit();

            $_SESSION["flash"] = ["Purchase Order #PO-" . str_pad($purchase_id, 4, '0', STR_PAD_LEFT) . " successfully created.", false];
            go("/supplier-purchase/index.php?tab=purchases");

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = "Database error: " . $e->getMessage();
        }
    }
}

// 5. Mulakan Layout Sidebar & Topbar
page_start("SUPPLY CHAIN", "", "");
?>

<!-- CSS Khusus Mengikut Reka Bentuk UI Add Purchase -->
<style>
    .form-header-wrap {
        display: flex;
        align-items: center;
        gap: 16px;
        margin-bottom: 24px;
    }

    .btn-back {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        background: #ffffff;
        border: 1px solid #e4e4e7;
        border-radius: 10px;
        color: #18181b;
        text-decoration: none;
        transition: all 0.15s ease;
    }

    .btn-back:hover {
        background-color: #f4f4f5;
        border-color: #d4d4d8;
    }

    .form-title-text h2 {
        font-size: 24px;
        font-weight: 700;
        color: #09090b;
        margin: 0 0 2px 0;
    }

    .form-title-text p {
        font-size: 13px;
        color: #71717a;
        margin: 0;
    }

    .form-card {
        background: #ffffff;
        border: 1px solid #e4e4e7;
        border-radius: 16px;
        padding: 32px 36px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        column-gap: 24px;
        row-gap: 22px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .form-group label {
        font-size: 13px;
        font-weight: 600;
        color: #3f3f46;
    }

    .form-control {
        width: 100%;
        padding: 10px 14px;
        border: 1px solid #d4d4d8;
        border-radius: 8px;
        font-size: 13.5px;
        color: #18181b;
        background-color: #ffffff;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
        box-sizing: border-box;
    }

    .form-control:focus {
        border-color: #d8a838;
        box-shadow: 0 0 0 3px rgba(216, 168, 56, 0.15);
    }

    select.form-control {
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2371717a' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
        padding-right: 36px;
        cursor: pointer;
    }

    input[type="date"].form-control {
        cursor: pointer;
    }

    .form-divider {
        height: 1px;
        background-color: #f4f4f5;
        margin: 28px 0 20px 0;
    }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 12px;
    }

    .btn-cancel {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 22px;
        border: 1px solid #e4e4e7;
        border-radius: 8px;
        background-color: #ffffff;
        color: #18181b;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.15s ease;
    }

    .btn-cancel:hover {
        background-color: #f4f4f5;
    }

    .btn-save {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 24px;
        border: none;
        border-radius: 8px;
        background-color: #d8a838;
        color: #111111;
        font-size: 13.5px;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    .btn-save:hover {
        background-color: #c79727;
    }

    .alert-err {
        background-color: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
        padding: 12px 16px;
        border-radius: 8px;
        font-size: 13px;
        margin-bottom: 20px;
    }
</style>

<!-- Header & Back Button -->
<div class="form-header-wrap">
    <a href="<?= e(rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=purchases") ?>" class="btn-back">
        <i data-lucide="arrow-left" style="width:20px;height:20px"></i>
    </a>
    <div class="form-title-text">
        <h2>Add Purchase</h2>
        <p>Fill in the details below.</p>
    </div>
</div>

<?php if ($err): ?>
    <div class="alert-err"><?= e($err) ?></div>
<?php endif; ?>

<!-- Form Card -->
<div class="form-card">
    <form method="post" action="">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

        <div class="form-grid">
            <!-- Row 1: Supplier & Purchase Date -->
            <div class="form-group">
                <label for="supplier_id">Supplier</label>
                <select id="supplier_id" name="supplier_id" class="form-control" required>
                    <option value="">Select Supplier</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['supplier_id'] ?>" <?= ((int)($_POST['supplier_id'] ?? 0) === (int)$s['supplier_id']) ? 'selected' : '' ?>>
                            <?= e($s['supplier_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="purchase_date">Purchase Date</label>
                <input 
                    type="date" 
                    id="purchase_date" 
                    name="purchase_date" 
                    class="form-control" 
                    required 
                    value="<?= e($_POST['purchase_date'] ?? date('Y-m-d')) ?>"
                >
            </div>

            <!-- Row 2: Product & Quantity -->
            <div class="form-group">
                <label for="product_id">Product</label>
                <select id="product_id" name="product_id" class="form-control" required onchange="autoFillCost(this)">
                    <option value="">Select Product</option>
                    <?php foreach ($products as $p): ?>
                        <option 
                            value="<?= $p['product_id'] ?>" 
                            data-price="<?= $p['selling_price'] ?>"
                            <?= ((int)($_POST['product_id'] ?? 0) === (int)$p['product_id']) ? 'selected' : '' ?>
                        >
                            <?= e($p['product_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="quantity">Quantity</label>
                <input 
                    type="number" 
                    id="quantity" 
                    name="quantity" 
                    class="form-control" 
                    min="1" 
                    required 
                    value="<?= e($_POST['quantity'] ?? '1') ?>"
                >
            </div>

            <!-- Row 3: Unit Cost (RM) & Payment Status -->
            <div class="form-group">
                <label for="unit_cost">Unit Cost (RM)</label>
                <input 
                    type="number" 
                    step="0.01" 
                    id="unit_cost" 
                    name="unit_cost" 
                    class="form-control" 
                    placeholder="0.00" 
                    required 
                    value="<?= e($_POST['unit_cost'] ?? '') ?>"
                >
            </div>

            <div class="form-group">
                <label for="payment_status">Payment Status</label>
                <select id="payment_status" name="payment_status" class="form-control">
                    <option value="Unpaid" <?= (($_POST['payment_status'] ?? 'Unpaid') === 'Unpaid') ? 'selected' : '' ?>>Unpaid</option>
                    <option value="Paid" <?= (($_POST['payment_status'] ?? '') === 'Paid') ? 'selected' : '' ?>>Paid</option>
                </select>
            </div>

            <!-- Row 4: Delivery Status -->
            <div class="form-group">
                <label for="purchase_status">Delivery Status</label>
                <select id="purchase_status" name="purchase_status" class="form-control">
                    <option value="Pending" <?= (($_POST['purchase_status'] ?? 'Pending') === 'Pending') ? 'selected' : '' ?>>Pending</option>
                    <option value="Processing" <?= (($_POST['purchase_status'] ?? '') === 'Processing') ? 'selected' : '' ?>>Processing</option>
                    <option value="Shipped" <?= (($_POST['purchase_status'] ?? '') === 'Shipped') ? 'selected' : '' ?>>Shipped</option>
                    <option value="Delivered" <?= (($_POST['purchase_status'] ?? '') === 'Delivered') ? 'selected' : '' ?>>Delivered</option>
                    <option value="Cancelled" <?= (($_POST['purchase_status'] ?? '') === 'Cancelled') ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>

            <!-- Ruang kosong untuk simetri grid 2-kolum -->
            <div></div>
        </div>

        <!-- Garisan pembahagi -->
        <div class="form-divider"></div>

        <!-- Butang Tindakan Bawah -->
        <div class="form-actions">
            <a href="<?= e(rtrim(BASE, "/") . "/supplier-purchase/index.php?tab=purchases") ?>" class="btn-cancel">Cancel</a>
            <button type="submit" class="btn-save">Save Purchase</button>
        </div>
    </form>
</div>

<script>
    function autoFillCost(selectEl) {
        const selected = selectEl.options[selectEl.selectedIndex];
        const costInput = document.getElementById('unit_cost');
        if (selected && selected.dataset.price && costInput.value === '') {
            const estimatedCost = (parseFloat(selected.dataset.price) * 0.75).toFixed(2);
            costInput.value = estimatedCost;
        }
    }
</script>

<?php 
page_end(); 
?>