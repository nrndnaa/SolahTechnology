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
    $_SESSION["flash"] = ["Access denied. Only Admin can modify supplier or purchase records.", true];
    go("/dashboard.php");
}

$err = "";

// 3. Proses Borang Tambah Supplier
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (function_exists('check_csrf')) check_csrf();
    $supplier_name    = trim($_POST["supplier_name"] ?? "");
    $contact_person   = trim($_POST["contact_person"] ?? "");
    $supplier_phone   = trim($_POST["supplier_phone"] ?? "");
    $supplier_email   = trim($_POST["supplier_email"] ?? "");
    $supplier_address = trim($_POST["supplier_address"] ?? "");
    $supplier_status  = in_array($_POST["supplier_status"] ?? "", ["Active", "Inactive"]) ? $_POST["supplier_status"] : "Active";
    
    // Medan tambahan dari form UI (jika mahu disimpan atau digunakan)
    $products_supplied   = trim($_POST["products_supplied"] ?? "");
    $outstanding_balance = trim($_POST["outstanding_balance"] ?? "0");

    // Pengesahan medan wajib
    if ($supplier_name === "") {
        $err = "Supplier Name is required.";
    } else {
        try {
            // Masukkan data ke dalam jadual `supplier` mengikut database SQL SolahTech
            $stmt = $pdo->prepare("
                INSERT INTO supplier 
                (admin_id, supplier_name, contact_person, supplier_phone, supplier_email, supplier_address, supplier_status) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $u["id"], // ID admin yang sedang login
                $supplier_name,
                $contact_person,
                $supplier_phone,
                $supplier_email,
                $supplier_address,
                $supplier_status
            ]);

            $_SESSION["flash"] = ["Supplier '{$supplier_name}' successfully added.", false];
            go("/supplier-purchase/index.php");
        } catch (PDOException $e) {
            $err = "Failed to save supplier: " . $e->getMessage();
        }
    }
}

// 4. Mulakan Layout (Sidebar & Header atas)
page_start("SUPPLY CHAIN", "", "");
?>

<!-- CSS Khas Halaman Borang Add Supplier -->
<style>
    /* Header Tajuk & Butang Kembali (Back) */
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

    /* Kad Putih Kontainer Borang */
    .form-card {
        background: #ffffff;
        border: 1px solid #e4e4e7;
        border-radius: 16px;
        padding: 32px 36px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    /* Grid 2 Ruangan Form */
    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        column-gap: 24px;
        row-gap: 20px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .form-group.full-width {
        grid-column: span 2;
    }

    .form-group label {
        font-size: 13px;
        font-weight: 600;
        color: #3f3f46;
    }

    /* Input, Select & Textarea mengikut gaya SolahTech */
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

    textarea.form-control {
        resize: vertical;
        min-height: 110px;
    }

    /* Divider & Butang Aksi Bawah */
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

    /* Ralat (Error box) */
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
    <a href="<?= e(rtrim(BASE, "/") . "/supplier-purchase/index.php") ?>" class="btn-back">
        <i data-lucide="arrow-left" style="width:20px;height:20px"></i>
    </a>
    <div class="form-title-text">
        <h2>Add Supplier</h2>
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
            <!-- Row 1: Supplier Name & Contact Person -->
            <div class="form-group">
                <label for="supplier_name">Supplier Name</label>
                <input 
                    type="text" 
                    id="supplier_name" 
                    name="supplier_name" 
                    class="form-control" 
                    required 
                    value="<?= e($_POST['supplier_name'] ?? '') ?>"
                >
            </div>

            <div class="form-group">
                <label for="contact_person">Contact Person</label>
                <input 
                    type="text" 
                    id="contact_person" 
                    name="contact_person" 
                    class="form-control" 
                    value="<?= e($_POST['contact_person'] ?? '') ?>"
                >
            </div>

            <!-- Row 2: Phone & Email -->
            <div class="form-group">
                <label for="supplier_phone">Phone</label>
                <input 
                    type="text" 
                    id="supplier_phone" 
                    name="supplier_phone" 
                    class="form-control" 
                    value="<?= e($_POST['supplier_phone'] ?? '') ?>"
                >
            </div>

            <div class="form-group">
                <label for="supplier_email">Email</label>
                <input 
                    type="email" 
                    id="supplier_email" 
                    name="supplier_email" 
                    class="form-control" 
                    value="<?= e($_POST['supplier_email'] ?? '') ?>"
                >
            </div>

            <!-- Row 3: Products Supplied & Outstanding Balance (RM) -->
            <div class="form-group">
                <label for="products_supplied">Products Supplied</label>
                <input 
                    type="text" 
                    id="products_supplied" 
                    name="products_supplied" 
                    class="form-control" 
                    value="<?= e($_POST['products_supplied'] ?? '') ?>"
                >
            </div>

            <div class="form-group">
                <label for="outstanding_balance">Outstanding Balance (RM)</label>
                <input 
                    type="number" 
                    step="0.01" 
                    id="outstanding_balance" 
                    name="outstanding_balance" 
                    class="form-control" 
                    style="background-color: #f4f4f5; cursor: not-allowed;"
                    value="0.00"
                    readonly
                >
            </div>

            <!-- Row 4: Status (Half Width) -->
            <div class="form-group">
                <label for="supplier_status">Status</label>
                <select id="supplier_status" name="supplier_status" class="form-control">
                    <option value="Active" <?= (($_POST['supplier_status'] ?? 'Active') === 'Active') ? 'selected' : '' ?>>Active</option>
                    <option value="Inactive" <?= (($_POST['supplier_status'] ?? '') === 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>

            <!-- Empty space for grid symmetry -->
            <div></div>

            <!-- Row 5: Address (Full Width) -->
            <div class="form-group full-width">
                <label for="supplier_address">Address</label>
                <textarea 
                    id="supplier_address" 
                    name="supplier_address" 
                    class="form-control"
                ><?= e($_POST['supplier_address'] ?? '') ?></textarea>
            </div>
        </div>

        <!-- Garisan pembahagi -->
        <div class="form-divider"></div>

        <!-- Butang Tindakan -->
        <div class="form-actions">
            <a href="<?= e(rtrim(BASE, "/") . "/supplier-purchase/index.php") ?>" class="btn-cancel">Cancel</a>
            <button type="submit" class="btn-save">Save Supplier</button>
        </div>
    </form>
</div>

<?php 
// 5. Tutup Layout
page_end(); 
?>