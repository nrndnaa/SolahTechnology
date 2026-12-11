<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";

// Only staff can access this page (QAS-2)
order_require_role("staff");

// Retrieve active products with their available stock (R4)
$stmt = $pdo->query("
    SELECT
        p.product_id,
        p.product_name,
        p.sku,
        p.selling_price,
        COALESCE(i.available_quantity, 0) AS available
    FROM product p
    LEFT JOIN inventory i ON i.product_id = p.product_id
    WHERE p.product_status = 'Active'
    ORDER BY p.product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare product information for JavaScript
$productData = [];

foreach ($products as $product) {
    $productData[] = [
        "id" => (int)$product["product_id"],
        "name" => $product["product_name"],
        "price" => (float)$product["selling_price"],
        "stock" => (int)$product["available"]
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

    order_check_csrf();

    $customerName = trim(preg_replace('/\s+/u', ' ', (string)($_POST["customer_name"] ?? "")));
    $customerPhone = trim((string)($_POST["customer_phone"] ?? ""));
    $orderDate = trim((string)($_POST["order_date"] ?? ""));
    $paymentStatus = (string)($_POST["payment_status"] ?? "");
    $orderStatus = (string)($_POST["order_status"] ?? "");

    $productIds = $_POST["product_id"] ?? [];
    $quantities = $_POST["quantity"] ?? [];

    // Keep what the user typed, so nothing is lost when there is an error (QAS-3)
    $selectedProducts = [];
    if (is_array($productIds) && is_array($quantities)) {
        foreach (array_values($productIds) as $i => $pid) {
            $selectedProducts[] = [
                "product_id" => (string)$pid,
                "quantity" => (string)(array_values($quantities)[$i] ?? "")
            ];
        }
    }

    // R1: validate customer details (errors are keyed by field and shown beside the field)
    $errors = validate_order_header($customerName, $customerPhone, $orderDate, $paymentStatus);

    // R2: a new order can only start as Pending or Processing
    if (!in_array($orderStatus, ["Pending", "Processing"], true)) {
        $errors["order_status"] = "A new order must start as Pending or Processing.";
    }

    // R1 + R4: validate products, quantities and stock; price is taken from the database
    [$validItems, $itemErrors] = validate_order_items($pdo, $productIds, $quantities);
    $errors += $itemErrors;

    // Save order to database (nothing is saved if there is any error)
    if (!$errors) {
        try {
            $orderId = order_create($pdo, [
                "customer_name" => $customerName,
                "customer_phone" => $customerPhone,
                "order_date" => $orderDate,
                "payment_status" => $paymentStatus,
                "order_status" => $orderStatus
            ], $validItems, user()["id"]);

            // QAS-3: success message shows the new Order ID
            flash("Customer order " . order_code($orderId) . " added successfully. Total: "
                . rm(cents_to_decimal(array_sum(array_column($validItems, "line_cents")))) . ".");

            go("/customer-order/staff/index.php");

        } catch (OrderRuleException $e) {
            $errors["items"] = $e->getMessage();
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $errors["form"] = "Unable to save the order. Please try again.";
        }
    }

    // Attach row errors so they show under the right product row
    foreach ($selectedProducts as $i => $row) {
        $selectedProducts[$i]["error"] = $errors["row.$i"] ?? "";
    }
}

page_start(
    "Order fulfilment",
    "Add Customer Order",
    "Create a new customer order with multiple products."
);
order_styles();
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

            <p style="margin:4px 0;"><b>Please fix the <?= count($errors) ?> problem(s) marked below.</b></p>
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
                <label for="customer_name">Customer Name *</label>
                <input
                    type="text"
                    id="customer_name"
                    name="customer_name"
                    value="<?= e($customerName) ?>"
                    placeholder="e.g. Ahmad bin Ali"
                    maxlength="100"
                    required
                    <?= !empty($errors["customer_name"]) ? 'class="has-err" aria-invalid="true"' : '' ?>
                >
                <?= field_err($errors, "customer_name") ?>
            </div>

            <div class="fg">
                <label for="customer_phone">Contact Number *</label>
                <input
                    type="tel"
                    id="customer_phone"
                    name="customer_phone"
                    value="<?= e($customerPhone) ?>"
                    placeholder="e.g. 012-3456789"
                    maxlength="20"
                    required
                    <?= !empty($errors["customer_phone"]) ? 'class="has-err" aria-invalid="true"' : '' ?>
                >
                <?= field_err($errors, "customer_phone") ?>
            </div>

            <div class="fg">
                <label for="order_date">Order Date *</label>
                <input
                    type="date"
                    id="order_date"
                    name="order_date"
                    value="<?= e($orderDate) ?>"
                    max="<?= e(date("Y-m-d")) ?>"
                    required
                    <?= !empty($errors["order_date"]) ? 'class="has-err" aria-invalid="true"' : '' ?>
                >
                <?= field_err($errors, "order_date") ?>
            </div>

            <div class="fg">
                <label for="payment_status">Payment Status</label>
                <select id="payment_status" name="payment_status">
                    <?= options(
                        ["Unpaid", "Paid"],
                        $paymentStatus
                    ) ?>
                </select>
            </div>

            <div class="fg">
                <label for="order_status">Fulfilment Status</label>
                <select id="order_status" name="order_status">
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
        <?= field_err($errors, "items") ?>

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
function addProductRow(selectedId = "", selectedQty = 1, rowError = "") {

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
        // R4: show the stock; out-of-stock products cannot be chosen
        option.textContent = product.name + (product.stock > 0
            ? " (" + product.stock + " in stock)"
            : " (out of stock)");
        option.disabled = product.stock <= 0;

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
    quantity.max = "<?= ORDER_MAX_QTY ?>";
    quantity.step = "1";
    quantity.value = selectedQty;
    quantity.required = true;
    quantity.style.width = "85px";

    quantityCell.appendChild(quantity);

    // QAS-3: error message beside the row that has the problem
    if (rowError) {
        const err = document.createElement("small");
        err.className = "field-err";
        err.setAttribute("role", "alert");
        err.textContent = rowError;
        productCell.appendChild(err);
        select.classList.add("has-err");
        quantity.classList.add("has-err");
    }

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

        // R4: quantity limited to the available stock
        quantity.max = product ? String(Math.min(product.stock, <?= ORDER_MAX_QTY ?>)) : "<?= ORDER_MAX_QTY ?>";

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
    addProductRow(item.product_id, item.quantity, item.error || "");
});

if (!initialRows.length) {
    addProductRow();
}

</script>

<?php page_end(); ?>