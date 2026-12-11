<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/layout.php";

// 1. SEMAK LOGIN (Semua role boleh masuk page ini)
require_login();
$admin = user()["role"] === "admin"; // Set variable untuk semak sama ada Admin atau Staff

// 2. PROSES PADAM (Soft Delete)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "delete") {
    // Pengawal: Pastikan hanya Admin yang boleh trigger padam
    if (!$admin) {
        $_SESSION["flash"] = ["Access Denied.", true];
        go("/product/index.php");
        exit();
    }

    if (function_exists('verify_csrf')) verify_csrf();

    $id = (int)$_POST["id"];
    $pdo->prepare("UPDATE product SET product_status = 'Inactive' WHERE product_id = ?")->execute([$id]);
    $_SESSION["flash"] = ["Product archived successfully.", false];
    go("/product/index.php");
}

// 3. LOGIK CARIAN & FILTER
$search = $_GET['search'] ?? '';
$filter_category = $_GET['category'] ?? '';
$filter_status = $_GET['status'] ?? '';

$categories = $pdo->query("SELECT DISTINCT category FROM product")->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT p.*, i.available_quantity, i.reorder_level, s.supplier_name 
        FROM product p 
        LEFT JOIN inventory i ON p.product_id = i.product_id 
        LEFT JOIN supplier s ON p.supplier_id = s.supplier_id";
$conditions = [];
$params = [];

if ($search) {
    $conditions[] = "(p.product_name LIKE :search OR p.sku LIKE :search OR s.supplier_name LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}
if ($filter_category) {
    $conditions[] = "p.category = :category";
    $params[':category'] = $filter_category;
}
if ($filter_status) {
    $conditions[] = "p.product_status = :status";
    $params[':status'] = $filter_status;
}

if (count($conditions) > 0) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}
$sql .= " ORDER BY p.product_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// 4. STATISTIK KAD
$totalProducts = $pdo->query("SELECT COUNT(*) FROM product")->fetchColumn();
$activeProducts = $pdo->query("SELECT COUNT(*) FROM product WHERE product_status = 'Active'")->fetchColumn();
$lowStock = $pdo->query("SELECT COUNT(*) FROM inventory WHERE available_quantity <= reorder_level AND available_quantity > 0")->fetchColumn();
$outOfStock = $pdo->query("SELECT COUNT(*) FROM inventory WHERE available_quantity = 0")->fetchColumn();

// Panggil layout UI (Hantar $admin ? "/product/form.php" : null untuk sembunyikan butang Add)
page_start("Catalogue Operations", "Product Management", "Manage your computer and accessory catalogue.", $admin ? "/product/form.php" : null, "Add Product");
?>

<!-- KAD STATISTIK -->
<div class="cards">
    <div class="card">
        <div><small>Total Products</small><strong><?= $totalProducts ?></strong></div>
        <div class="ci"><i data-lucide="package"></i></div>
    </div>
    <div class="card">
        <div><small>Active Products</small><strong><?= $activeProducts ?></strong></div>
        <div class="ci"><i data-lucide="check-circle"></i></div>
    </div>
    <div class="card">
        <div><small>Low Stock</small><strong><?= $lowStock ?></strong></div>
        <div class="ci"><i data-lucide="alert-triangle"></i></div>
    </div>
    <div class="card">
        <div><small>Out of Stock</small><strong><?= $outOfStock ?></strong></div>
        <div class="ci"><i data-lucide="x-circle"></i></div>
    </div>
</div>

<!-- JADUAL PRODUK -->
<div class="panel">
    <div class="ph">
        <form method="GET" action="<?= BASE ?>product/index.php" class="filters" style="display:flex; gap:8px;">
            <input type="text" name="search" placeholder="Search products..." value="<?= e($search) ?>" style="width:200px;">

            <select name="category" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $filter_category == $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <option value="Active" <?= $filter_status == 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Inactive" <?= $filter_status == 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </form>
        <span><?= count($products) ?> products</span>
    </div>

    <div class="wrap">
        <table>
            <thead>
                <tr>
                    <th>PRODUCT</th>
                    <th>SKU</th>
                    <th>CATEGORY</th>
                    <th>PRICE</th>
                    <th>STOCK</th>
                    <th>STATUS</th>
                    <th style="text-align:right">ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($products) > 0): ?>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td>
                                <b><?= e($p['product_name']) ?></b>
                                <small><?= e($p['brand'] ?? 'SolahTech') ?> · <?= e($p['supplier_name'] ?? 'No Supplier') ?></small>
                            </td>
                            <td><?= e($p['sku']) ?></td>
                            <td><?= e($p['category']) ?></td>
                            <td>RM <?= number_format($p['selling_price'], 2) ?></td>
                            <td><?= (int)($p['available_quantity'] ?? 0) ?></td>
                            <td>
                                <span class="bdg <?= $p['product_status'] == 'Active' ? 'ok' : 'bad' ?>">
                                    <?= e($p['product_status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="acts">
                                    <!-- Butang View (Admin & Staff boleh guna) -->
                                    <button class="ib" onclick='openViewModal(<?= json_encode($p) ?>)'>
                                        <i data-lucide="eye" style="width:16px;height:16px"></i>
                                    </button>

                                    <!-- Butang Edit & Delete (HANYA ADMIN) -->
                                    <?php if ($admin): ?>
                                        <?= ib("/product/form.php?id=" . $p['product_id'], "edit") ?>
                                        <?= ib_post("delete", $p['product_id'], "trash-2", "Are you sure you want to archive this product?") ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty">No products found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL VIEW -->
<div id="viewModal" class="ml">
    <div class="dlg view">
        <div class="vh">
            <div class="vi"><i data-lucide="monitor"></i></div>
            <div class="vt">
                <small>Product Details</small>
                <h2 id="v_name">Product Name</h2>
                <span id="v_sku">SKU</span>
            </div>
        </div>
        <div class="vb"><span class="bdg ok" id="v_status">Active</span></div>
        <div class="vs">
            <h4>Product Info</h4>
            <div class="vg">
                <div class="vc"><small>Brand</small><b id="v_brand"></b></div>
                <div class="vc"><small>Category</small><b id="v_category"></b></div>
                <div class="vc"><small>Specification</small><b id="v_spec"></b></div>
                <div class="vc"><small>Supplier</small><b id="v_supplier"></b></div>
            </div>
        </div>
        <div class="vs">
            <h4>Pricing & Stock</h4>
            <div class="vg">
                <div class="vc"><small>Price</small><b class="m" id="v_price"></b></div>
                <div class="vc"><small>Stock</small><b id="v_stock"></b></div>
                <div class="vc"><small>Reorder Level</small><b id="v_reorder"></b></div>
            </div>
        </div>
        <div class="mf"><button class="btn" onclick="document.getElementById('viewModal').classList.remove('open')">Close</button></div>
    </div>
</div>

<script>
    function openViewModal(data) {
        document.getElementById('v_name').innerText = data.product_name;
        document.getElementById('v_sku').innerText = data.sku;
        document.getElementById('v_brand').innerText = data.brand || '-';
        document.getElementById('v_category').innerText = data.category;
        document.getElementById('v_spec').innerText = data.specification || '-';
        document.getElementById('v_supplier').innerText = data.supplier_name || '-';
        document.getElementById('v_price').innerText = 'RM ' + parseFloat(data.selling_price).toFixed(2);
        document.getElementById('v_stock').innerText = data.available_quantity || 0;
        document.getElementById('v_reorder').innerText = data.reorder_level || 0;
        let statusBadge = document.getElementById('v_status');
        statusBadge.innerText = data.product_status;
        statusBadge.className = 'bdg ' + (data.product_status === 'Active' ? 'ok' : 'bad');
        document.getElementById('viewModal').classList.add('open');
    }
</script>

<?php page_end(); ?>