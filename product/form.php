<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/layout.php";

// PENGAWAL: HANYA ADMIN BOLEH MASUK SINI
require_login();
if (user()["role"] !== "admin") {
    $_SESSION["flash"] = ["Access Denied. You do not have permission to access this page.", true];
    go("/dashboard.php");
    exit();
}

$id = $_GET['id'] ?? null;
$isEdit = $id !== null;

$product = [
    'product_name' => '',
    'sku' => '',
    'category' => '',
    'brand' => '',
    'specification' => '',
    'selling_price' => '',
    'available_quantity' => 0,
    'reorder_level' => 5,
    'supplier_id' => '',
    'product_status' => 'Active',
    'description' => ''
];

if ($isEdit) {
    $stmt = $pdo->prepare("SELECT p.*, i.available_quantity, i.reorder_level FROM product p LEFT JOIN inventory i ON p.product_id = i.product_id WHERE p.product_id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $product = $row;
    } else {
        go("/product/index.php");
    }
}

$suppliers = $pdo->query("SELECT * FROM supplier WHERE supplier_status = 'Active'")->fetchAll();
$err = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (function_exists('verify_csrf')) verify_csrf();

    $name = trim($_POST['product_name']);
    $sku = trim($_POST['sku']);
    $category = trim($_POST['category']);
    $brand = trim($_POST['brand']);
    $spec = trim($_POST['specification']);
    $price = (float)$_POST['selling_price'];
    $stock = (int)$_POST['stock_qty'];
    $reorder = (int)$_POST['reorder_level'];
    $supplier_id = $_POST['supplier_id'] ? (int)$_POST['supplier_id'] : null;
    $status = $_POST['status'];
    $desc = trim($_POST['description']);
    $admin_id = user()['id'];

    if ($price < 0 || $stock < 0) {
        $err = "Price and Stock cannot be negative.";
    } else {
        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $stmt = $pdo->prepare("UPDATE product SET product_name=?, sku=?, category=?, brand=?, specification=?, selling_price=?, supplier_id=?, product_status=?, description=? WHERE product_id=?");
                $stmt->execute([$name, $sku, $category, $brand, $spec, $price, $supplier_id, $status, $desc, $id]);

                $stmt2 = $pdo->prepare("UPDATE inventory SET available_quantity=?, reorder_level=? WHERE product_id=?");
                $stmt2->execute([$stock, $reorder, $id]);
                $_SESSION["flash"] = ["Product updated successfully.", false];
            } else {
                $stmt = $pdo->prepare("INSERT INTO product (admin_id, supplier_id, product_name, sku, category, brand, specification, selling_price, product_status, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$admin_id, $supplier_id, $name, $sku, $category, $brand, $spec, $price, $status, $desc]);
                $product_id = $pdo->lastInsertId();

                $stmt2 = $pdo->prepare("INSERT INTO inventory (product_id, available_quantity, reorder_level) VALUES (?, ?, ?)");
                $stmt2->execute([$product_id, $stock, $reorder]);
                $_SESSION["flash"] = ["Product created successfully.", false];
            }
            $pdo->commit();
            go("/product/index.php");
        } catch (PDOException $e) {
            $pdo->rollBack();
            $err = ($e->getCode() == 23000) ? "Data Integrity Error: SKU '$sku' already exists!" : "Error: " . $e->getMessage();
        }
    }
}

page_start("Catalogue Operations", $isEdit ? "Edit Product" : "Add Product", "Fill in the details below.");
?>

<div class="fcard">
    <?php if ($err): ?>
        <div class="flash err" style="margin-bottom:20px;"><?= e($err) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

        <div class="fgrid">
            <div class="fg"><label>Product Name</label><input type="text" name="product_name" value="<?= e($product['product_name']) ?>" required></div>
            <div class="fg"><label>Category</label><input type="text" name="category" value="<?= e($product['category']) ?>" required></div>

            <div class="fg"><label>Brand</label><input type="text" name="brand" value="<?= e($product['brand']) ?>"></div>
            <div class="fg"><label>Specification</label><input type="text" name="specification" value="<?= e($product['specification']) ?>"></div>

            <div class="fg"><label>Price (RM)</label><input type="number" name="selling_price" step="0.01" min="0" value="<?= e($product['selling_price']) ?>" required></div>
            <div class="fg"><label>Stock Quantity</label><input type="number" name="stock_qty" min="0" value="<?= e($product['available_quantity']) ?>" required></div>

            <div class="fg"><label>Reorder Level</label><input type="number" name="reorder_level" min="0" value="<?= e($product['reorder_level']) ?>" required></div>
            <div class="fg">
                <label>Supplier</label>
                <select name="supplier_id">
                    <option value="">-- No Supplier --</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['supplier_id'] ?>" <?= $product['supplier_id'] == $s['supplier_id'] ? 'selected' : '' ?>>
                            <?= e($s['supplier_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="fg">
                <label>Status</label>
                <select name="status">
                    <option value="Active" <?= $product['product_status'] == 'Active' ? 'selected' : '' ?>>Active</option>
                    <option value="Inactive" <?= $product['product_status'] == 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="fg"><label>SKU (Unique)</label><input type="text" name="sku" value="<?= e($product['sku']) ?>" required></div>

            <div class="fg full"><label>Description</label><textarea name="description"><?= e($product['description']) ?></textarea></div>
        </div>

        <div class="fa">
            <a href="<?= BASE ?>product/index.php" class="btn">Cancel</a>
            <button type="submit" class="btn gold"><?= $isEdit ? 'Save Changes' : 'Save Product' ?></button>
        </div>
    </form>
</div>

<?php page_end(); ?>