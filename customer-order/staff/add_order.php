<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only staff can access this page
require_role("staff");

// Retrieve active products
$stmt = $pdo->query("
    SELECT
        product_id,
        product_name,
        sku,
        selling_price
    FROM product
    WHERE product_status = 'Active'
    ORDER BY product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare product information for JavaScript
$productData = [];

foreach ($products as $product) {
    $productData[] = [
        "id" => (int)$product["product_id"],
        "name" => $product["product_name"],
        "price" => (float)$product["selling_price"]
    ];
}

$errors = [];

$customerName = "";
$customerPhone = "";
$orderDate = date("Y-m-d");
$paymentStatus = "Unpaid";
$orderStatus = "Pending";

$selectedProducts = [
    ["product_id" => "", "quantity" => 1]
];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    check_csrf();

    $customerName = trim($_POST["customer_name"] ?? "");
    $customerPhone = trim($_POST["customer_phone"] ?? "");
    $orderDate = trim($_POST["order_date"] ?? "");
    $paymentStatus = $_POST["payment_status"] ?? "";
    $orderStatus = $_POST["order_status"] ?? "";

    $productIds = $_POST["product_id"] ?? [];
    $quantities = $_POST["quantity"] ?? [];

    $selectedProducts = [];
    $validItems = [];
    $totalAmount = 0;

    // Validate customer information
    if ($customerName === "") {
        $errors[] = "Customer name is required.";
    }

    if (strlen($customerName) > 100) {
        $errors[] = "Customer name must not exceed 100 characters.";
    }

    if (strlen($customerPhone) > 20) {
        $errors[] = "Contact number must not exceed 20 characters.";
    }

    $date = DateTime::createFromFormat("!Y-m-d", $orderDate);

    if (!$date || $date->format("Y-m-d") !== $orderDate) {
        $errors[] = "Please enter a valid order date.";
    }

    if (!in_array($paymentStatus, ["Unpaid", "Paid"], true)) {
        $errors[] = "Invalid payment status.";
    }

    if (!in_array($orderStatus, ["Pending", "Processing"], true)) {
        $errors[] = "Invalid fulfilment status.";
    }

    if (
        !is_array($productIds) ||
        !is_array($quantities) ||
        count($productIds) === 0 ||
        count($productIds) !== count($quantities)
    ) {
        $errors[] = "Please add at least one valid product.";
    } else {

        $seenProducts = [];

        foreach ($productIds as $index => $productId) {

            $quantity = $quantities[$index] ?? "";

            $selectedProducts[] = [
                "product_id" => $productId,
                "quantity" => $quantity
            ];

            $validProductId = filter_var(
                $productId,
                FILTER_VALIDATE_INT
            );

            $validQuantity = filter_var(
                $quantity,
                FILTER_VALIDATE_INT
            );

            if (!$validProductId || $validProductId < 1) {
                $errors[] = "Please select a product for every row.";
                continue;
            }

            if (!$validQuantity || $validQuantity < 1) {
                $errors[] = "Product quantity must be at least 1.";
                continue;
            }

            if (isset($seenProducts[$validProductId])) {
                $errors[] = "The same product cannot be selected twice.";
                continue;
            }

            $seenProducts[$validProductId] = true;

            // Retrieve product price from database
            $productStmt = $pdo->prepare("
                SELECT
                    product_id,
                    product_name,
                    selling_price
                FROM product
                WHERE product_id = ?
                  AND product_status = 'Active'
            ");

            $productStmt->execute([$validProductId]);

            $product = $productStmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $errors[] = "One of the selected products is unavailable.";
                continue;
            }

            $unitPrice = (float)$product["selling_price"];
            $subtotal = round($unitPrice * $validQuantity, 2);

            $validItems[] = [
                "product_id" => $validProductId,
                "quantity" => $validQuantity,
                "unit_price" => $unitPrice,
                "subtotal" => $subtotal
            ];

            $totalAmount += $subtotal;
        }
    }

    if (!$validItems) {
        $errors[] = "At least one product is required.";
    }

    // Save order to database
    if (!$errors) {

        try {

            $pdo->beginTransaction();

            // Insert customer order
            $stmt = $pdo->prepare("
                INSERT INTO customer_order (
                    staff_id,
                    customer_name,
                    customer_phone,
                    order_date,
                    total_amount,
                    payment_status,
                    order_status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                user()["id"],
                $customerName,
                $customerPhone !== "" ? $customerPhone : null,
                $orderDate,
                $totalAmount,
                $paymentStatus,
                $orderStatus
            ]);

            // Get newly created order ID
            $orderId = $pdo->lastInsertId();

            // Insert purchased products
            $detailStmt = $pdo->prepare("
                INSERT INTO order_detail (
                    order_id,
                    product_id,
                    quantity,
                    unit_price,
                    subtotal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($validItems as $item) {

                $detailStmt->execute([
                    $orderId,
                    $item["product_id"],
                    $item["quantity"],
                    $item["unit_price"],
                    $item["subtotal"]
                ]);
            }

            $pdo->commit();

            flash("Customer order added successfully.");

            go("/customer-order/staff/index.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $errors[] = "Unable to save the order. Please try again.";
        }
    }
}

page_start(
    "Order fulfilment",
    "Add Customer Order",
    "Create a new customer order with multiple products."
);
?>

<!-- Back Button -->
<div style="margin-bottom:20px;">

    <a
        href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>"
        class="btn"
    >
        <i data-lucide="arrow-left"></i>
        Back to Customer Orders
    </a>

</div>

<div class="fcard">

    <h2 style="margin-top:0;">
        New Customer Order
    </h2>

    <?php if ($errors): ?>

        <div style="
            padding:14px;
            margin-bottom:20px;
            background:#fde8e8;
            color:#b42318;
            border-radius:10px;
        ">

            <?php foreach ($errors as $error): ?>

                <p style="margin:4px 0;">
                    <?= e($error) ?>
                </p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form method="POST" id="orderForm">

        <?= csrf_field() ?>

        <!-- Customer Information -->
        <h3>Customer Information</h3>

        <div class="fgrid">

            <div class="fg">
                <label>Customer Name *</label>

                <input
                    type="text"
                    name="customer_name"
                    value="<?= e($customerName) ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="fg">
                <label>Contact Number</label>

                <input
                    type="text"
                    name="customer_phone"
                    value="<?= e($customerPhone) ?>"
                    maxlength="20"
                >
            </div>

            <div class="fg">
                <label>Order Date *</label>

                <input
                    type="date"
                    name="order_date"
                    value="<?= e($orderDate) ?>"
                    required
                >
            </div>

            <div class="fg">
                <label>Payment Status</label>

                <select name="payment_status">
                    <?= options(
                        ["Unpaid", "Paid"],
                        $paymentStatus
                    ) ?>
                </select>
            </div>

            <div class="fg">
                <label>Fulfilment Status</label>

                <select name="order_status">
                    <?= options(
                        ["Pending", "Processing"],
                        $orderStatus
                    ) ?>
                </select>
            </div>

        </div>

        <!-- Product Selection -->
        <h3 style="margin-top:30px;">
            Purchased Products
        </h3>

        <p style="font-size:13px;color:#888;">
            Select products and enter quantities.
            The total amount will be calculated automatically.
        </p>

        <div class="wrap">

            <table>

                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Unit Price</th>
                        <th>Subtotal</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody id="productRows"></tbody>

            </table>

        </div>

        <div style="margin-top:15px;">

            <button
                type="button"
                class="btn"
                onclick="addProductRow()"
            >
                <i data-lucide="plus"></i>
                Add Another Product
            </button>

        </div>

        <!-- Total Amount -->
        <div style="
            margin-top:25px;
            padding:20px;
            text-align:right;
            border-top:1px solid #ddd;
        ">

            <small>Total Amount</small>

            <h2
                id="grandTotal"
                style="color:var(--gold);margin:5px 0;"
            >
                RM 0.00
            </h2>

        </div>

        <!-- Form Actions -->
        <div class="fa">

            <a
                href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>"
                class="btn"
            >
                Cancel
            </a>

            <button type="submit" class="btn gold">
                <i data-lucide="save"></i>
                Save Order
            </button>

        </div>

    </form>

</div>

<script>

// Product data from PHP/MySQL
const products = <?= json_encode(
    $productData,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

// Previously selected products
const initialRows = <?= json_encode(
    $selectedProducts,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

// Format currency
function formatRM(amount) {
    return "RM " + Number(amount).toFixed(2);
}

// Add product row
function addProductRow(selectedId = "", selectedQty = 1) {

    const tbody = document.getElementById("productRows");

    const row = document.createElement("tr");

    // Product dropdown
    const productCell = document.createElement("td");
    const select = document.createElement("select");

    select.name = "product_id[]";
    select.required = true;

    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Select Product";
    select.appendChild(placeholder);

    products.forEach(product => {

        const option = document.createElement("option");

        option.value = product.id;
        option.textContent = product.name;

        if (String(product.id) === String(selectedId)) {
            option.selected = true;
        }

        select.appendChild(option);
    });

    productCell.appendChild(select);

    // Quantity input
    const quantityCell = document.createElement("td");
    const quantity = document.createElement("input");

    quantity.type = "number";
    quantity.name = "quantity[]";
    quantity.min = "1";
    quantity.step = "1";
    quantity.value = selectedQty;
    quantity.required = true;
    quantity.style.width = "85px";

    quantityCell.appendChild(quantity);

    // Price
    const priceCell = document.createElement("td");
    priceCell.textContent = "RM 0.00";

    // Subtotal
    const subtotalCell = document.createElement("td");
    subtotalCell.textContent = "RM 0.00";

    // Remove button
    const actionCell = document.createElement("td");
    const removeButton = document.createElement("button");

    removeButton.type = "button";
    removeButton.className = "btn";
    removeButton.textContent = "Remove";

    removeButton.addEventListener("click", function () {

        row.remove();

        calculateTotal();

        if (!tbody.children.length) {
            addProductRow();
        }
    });

    actionCell.appendChild(removeButton);

    row.appendChild(productCell);
    row.appendChild(quantityCell);
    row.appendChild(priceCell);
    row.appendChild(subtotalCell);
    row.appendChild(actionCell);

    tbody.appendChild(row);

    function updateRow() {

        const product = products.find(
            p => String(p.id) === select.value
        );

        const unitPrice = product ? Number(product.price) : 0;

        const qty = Number(quantity.value);

        const subtotal = unitPrice * (qty > 0 ? qty : 0);

        priceCell.textContent = formatRM(unitPrice);
        subtotalCell.textContent = formatRM(subtotal);

        calculateTotal();
    }

    select.addEventListener("change", updateRow);
    quantity.addEventListener("input", updateRow);

    updateRow();
}

// Calculate grand total
function calculateTotal() {

    let total = 0;

    const rows = document.querySelectorAll("#productRows tr");

    rows.forEach(row => {

        const productId = row.querySelector(
            'select[name="product_id[]"]'
        ).value;

        const quantity = Number(
            row.querySelector('input[name="quantity[]"]').value
        );

        const product = products.find(
            p => String(p.id) === productId
        );

        if (product && quantity > 0) {
            total += Number(product.price) * quantity;
        }
    });

    document.getElementById("grandTotal").textContent =
        formatRM(total);
}

// Prevent duplicate products
document.getElementById("orderForm").addEventListener(
    "submit",
    function(event) {

        const selectedIds = Array.from(
            document.querySelectorAll(
                'select[name="product_id[]"]'
            )
        ).map(select => select.value);

        const uniqueIds = new Set(selectedIds);

        if (uniqueIds.size !== selectedIds.length) {

            event.preventDefault();

            alert(
                "The same product cannot be selected twice. " +
                "Please update its quantity instead."
            );
        }
    }
);

// Load initial rows
initialRows.forEach(item => {
    addProductRow(item.product_id, item.quantity);
});

if (!initialRows.length) {
    addProductRow();
}

</script>

<?php page_end(); ?>