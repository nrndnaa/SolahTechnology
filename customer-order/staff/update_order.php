<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role("staff");

$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go("/customer-order/staff/index.php");
}

$stmt = $pdo->prepare("
    SELECT *
    FROM customer_order
    WHERE order_id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    flash("Customer order not found.", true);
    go("/customer-order/staff/index.php");
}

if (in_array($order["order_status"], ["Delivered", "Cancelled"], true)) {
    flash("This order can no longer be edited.", true);
    go("/customer-order/staff/index.php");
}

$stmt = $pdo->prepare("
    SELECT
        od.product_id,
        od.quantity
    FROM order_detail od
    WHERE od.order_id = ?
    ORDER BY od.order_detail_id
");
$stmt->execute([$orderId]);
$orderItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT
        product_id,
        product_name,
        sku,
        selling_price,
        product_status
    FROM product
    ORDER BY product_name ASC
");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$productData = [];

foreach ($products as $product) {
    $productData[] = [
        "id" => (int)$product["product_id"],
        "name" => $product["product_name"],
        "price" => (float)$product["selling_price"],
        "status" => $product["product_status"]
    ];
}

$customerName = $order["customer_name"];
$customerPhone = $order["customer_phone"] ?? "";
$orderDate = $order["order_date"];
$paymentStatus = $order["payment_status"];
$orderStatus = $order["order_status"];

$selectedProducts = [];

foreach ($orderItems as $item) {
    $selectedProducts[] = [
        "product_id" => (int)$item["product_id"],
        "quantity" => (int)$item["quantity"]
    ];
}

if (!$selectedProducts) {
    $selectedProducts[] = [
        "product_id" => "",
        "quantity" => 1
    ];
}

$errors = [];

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

    if ($customerName === "") {
        $errors[] = "Customer name is required.";
    }

    if (mb_strlen($customerName) > 100) {
        $errors[] = "Customer name must not exceed 100 characters.";
    }

    if (mb_strlen($customerPhone) > 20) {
        $errors[] = "Contact number must not exceed 20 characters.";
    }

    $date = DateTime::createFromFormat("!Y-m-d", $orderDate);

    if (!$date || $date->format("Y-m-d") !== $orderDate) {
        $errors[] = "Please enter a valid order date.";
    }

    if (!in_array($paymentStatus, ["Unpaid", "Paid"], true)) {
        $errors[] = "Invalid payment status.";
    }

    if (!in_array($orderStatus, ORDER_STATUS, true)) {
        $errors[] = "Invalid fulfilment status.";
    }

    if (
        !is_array($productIds) ||
        !is_array($quantities) ||
        count($productIds) === 0 ||
        count($productIds) !== count($quantities) ||
        count($productIds) > 100
    ) {
        $errors[] = "Please provide between 1 and 100 valid product rows.";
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

            if ($validQuantity > 100000) {
                $errors[] = "Product quantity is too large.";
                continue;
            }

            if (isset($seenProducts[$validProductId])) {
                $errors[] = "The same product cannot be selected twice.";
                continue;
            }

            $seenProducts[$validProductId] = true;

            $validItems[] = [
                "product_id" => $validProductId,
                "quantity" => $validQuantity
            ];
        }
    }

    if (!$validItems) {
        $errors[] = "At least one product is required.";
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare("
                SELECT order_status
                FROM customer_order
                WHERE order_id = ?
                FOR UPDATE
            ");
            $lockStmt->execute([$orderId]);
            $latestStatus = $lockStmt->fetchColumn();

            if ($latestStatus === false) {
                throw new RuntimeException("Order not found.");
            }

            if ($latestStatus !== $order["order_status"]) {
                throw new RuntimeException("Order status has changed.");
            }

            if (in_array($latestStatus, ["Delivered", "Cancelled"], true)) {
                throw new RuntimeException("Order cannot be edited.");
            }

            $productStmt = $pdo->prepare("
                SELECT
                    product_id,
                    selling_price,
                    product_status
                FROM product
                WHERE product_id = ?
            ");

            $existingProductIds = array_map(
                "intval",
                array_column($orderItems, "product_id")
            );

            $calculatedItems = [];
            $totalCents = 0;

            foreach ($validItems as $item) {
                $productStmt->execute([$item["product_id"]]);
                $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    throw new RuntimeException("Selected product not found.");
                }

                $isExisting = in_array(
                    $item["product_id"],
                    $existingProductIds,
                    true
                );

                if ($product["product_status"] !== "Active" && !$isExisting) {
                    throw new RuntimeException("Selected product is inactive.");
                }

                $unitCents = (int)round(
                    (float)$product["selling_price"] * 100
                );

                $subtotalCents = $unitCents * $item["quantity"];
                $totalCents += $subtotalCents;

                $calculatedItems[] = [
                    "product_id" => $item["product_id"],
                    "quantity" => $item["quantity"],
                    "unit_price" => number_format($unitCents / 100, 2, ".", ""),
                    "subtotal" => number_format($subtotalCents / 100, 2, ".", "")
                ];
            }

            if ($totalCents > 99999999999999) {
                throw new RuntimeException("Order total exceeds the allowed amount.");
            }

            $totalAmount = number_format(
                $totalCents / 100,
                2,
                ".",
                ""
            );

            $updateStmt = $pdo->prepare("
                UPDATE customer_order
                SET
                    customer_name = ?,
                    customer_phone = ?,
                    order_date = ?,
                    total_amount = ?,
                    payment_status = ?,
                    order_status = ?
                WHERE order_id = ?
            ");

            $updateStmt->execute([
                $customerName,
                $customerPhone !== "" ? $customerPhone : null,
                $orderDate,
                $totalAmount,
                $paymentStatus,
                $orderStatus,
                $orderId
            ]);

            $deleteStmt = $pdo->prepare("
                DELETE FROM order_detail
                WHERE order_id = ?
            ");
            $deleteStmt->execute([$orderId]);

            $insertStmt = $pdo->prepare("
                INSERT INTO order_detail (
                    order_id,
                    product_id,
                    quantity,
                    unit_price,
                    subtotal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($calculatedItems as $item) {
                $insertStmt->execute([
                    $orderId,
                    $item["product_id"],
                    $item["quantity"],
                    $item["unit_price"],
                    $item["subtotal"]
                ]);
            }

            $pdo->commit();

            flash("Customer order updated successfully.");
            go("/customer-order/staff/index.php");

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $errors[] = "Unable to update the order. Please try again.";
        }
    }
}

$orderCode = "ORD-" . str_pad(
    (string)$orderId,
    3,
    "0",
    STR_PAD_LEFT
);

page_start(
    "Order fulfilment",
    "Edit Customer Order",
    "Update customer information, products and order status."
);
?>

<style>
.order-form-container {
    max-width: 1120px;
    margin: 0 auto 30px;
    padding: 35px;
    background: #fff;
    border: 1px solid #e1e1e8;
    border-radius: 20px;
}

.order-form-header {
    margin-bottom: 28px;
}

.order-form-header h2 {
    margin: 0 0 8px;
    font-size: 25px;
    color: #171717;
}

.order-form-header p {
    margin: 0;
    color: #777;
    font-size: 14px;
}

.order-section-title {
    margin: 30px 0 18px;
    font-size: 18px;
    font-weight: 700;
}

.order-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.order-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.order-field label {
    font-size: 13px;
    font-weight: 600;
    color: #555;
}

.order-field input,
.order-field select {
    width: 100%;
    min-height: 46px;
    padding: 11px 14px;
    border: 1px solid #d5d5df;
    border-radius: 11px;
    font-size: 14px;
    font-family: inherit;
    background: #fff;
    color: #222;
    box-sizing: border-box;
}

.order-field input:focus,
.order-field select:focus {
    outline: none;
    border-color: #b8860b;
    box-shadow: 0 0 0 3px rgba(184, 134, 11, 0.1);
}

.order-products {
    overflow-x: auto;
    border: 1px solid #e5e5ea;
    border-radius: 12px;
}

.order-products table {
    width: 100%;
    border-collapse: collapse;
    min-width: 680px;
}

.order-products th,
.order-products td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #ededf1;
}

.order-products th {
    font-size: 12px;
    color: #666;
    background: #fafafa;
}

.order-products td select,
.order-products td input {
    width: 100%;
    min-height: 42px;
    padding: 9px 11px;
    border: 1px solid #d5d5df;
    border-radius: 9px;
    font-family: inherit;
    box-sizing: border-box;
}

.order-products td input[type="number"] {
    min-width: 80px;
}

.order-products tr:last-child td {
    border-bottom: none;
}

.order-add-btn {
    margin-top: 18px;
}

.order-total {
    margin-top: 28px;
    padding: 22px;
    background: #faf8f2;
    border: 1px solid #f0e6cb;
    border-radius: 12px;
    text-align: right;
}

.order-total small {
    display: block;
    margin-bottom: 6px;
    color: #777;
}

.order-total strong {
    font-size: 27px;
    color: #b8860b;
}

.order-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 28px;
}

.order-error {
    padding: 15px;
    margin-bottom: 20px;
    background: #fde8e8;
    color: #b42318;
    border-radius: 10px;
}

.order-error p {
    margin: 5px 0;
}

.order-hint {
    font-size: 13px;
    color: #888;
    margin-bottom: 18px;
}

.order-remove {
    border: 1px solid #f0caca;
    background: #fff1f1;
    color: #c0392b;
    border-radius: 9px;
    padding: 10px 13px;
    cursor: pointer;
}

.order-remove:hover {
    background: #ffe2e2;
}

@media (max-width: 700px) {
    .order-form-container {
        padding: 20px;
    }

    .order-grid {
        grid-template-columns: 1fr;
    }

    .order-actions {
        flex-direction: column;
    }

    .order-actions .btn {
        justify-content: center;
    }
}
</style>

<div style="margin-bottom:20px;">
    <a
        href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>"
        class="btn"
    >
        <i data-lucide="arrow-left" style="width:16px;height:16px"></i>
        Back to Customer Orders
    </a>
</div>

<div class="order-form-container">

    <div class="order-form-header">
        <h2>Edit Order — <?= e($orderCode) ?></h2>
        <p>Update customer details and purchased products.</p>
    </div>

    <?php if ($errors): ?>
        <div class="order-error">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="orderForm">

        <?= csrf_field() ?>

        <h3 class="order-section-title">Customer Information</h3>

        <div class="order-grid">

            <div class="order-field">
                <label>Customer Name *</label>
                <input
                    type="text"
                    name="customer_name"
                    value="<?= e($customerName) ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="order-field">
                <label>Contact Number</label>
                <input
                    type="text"
                    name="customer_phone"
                    value="<?= e($customerPhone) ?>"
                    maxlength="20"
                >
            </div>

            <div class="order-field">
                <label>Order Date *</label>
                <input
                    type="date"
                    name="order_date"
                    value="<?= e($orderDate) ?>"
                    required
                >
            </div>

            <div class="order-field">
                <label>Payment Status</label>
                <select name="payment_status" required>
                    <?= options(["Unpaid", "Paid"], $paymentStatus) ?>
                </select>
            </div>

            <div class="order-field">
                <label>Fulfilment Status</label>
                <select name="order_status" required>
                    <?= options(ORDER_STATUS, $orderStatus) ?>
                </select>
            </div>

        </div>

        <h3 class="order-section-title">Purchased Products</h3>

        <p class="order-hint">
            Edit the selected products or quantities. You can also add or remove products.
            The total amount will be calculated automatically.
        </p>

        <div class="order-products">
            <table>
                <thead>
                    <tr>
                        <th style="width:42%">Product</th>
                        <th style="width:15%">Quantity</th>
                        <th style="width:16%">Unit Price</th>
                        <th style="width:17%">Subtotal</th>
                        <th style="width:10%">Action</th>
                    </tr>
                </thead>

                <tbody id="productRows"></tbody>
            </table>
        </div>

        <div class="order-add-btn">
            <button
                type="button"
                class="btn"
                id="addProductButton"
            >
                <i data-lucide="plus" style="width:16px;height:16px"></i>
                Add Another Product
            </button>
        </div>

        <div class="order-total">
            <small>Total Amount</small>
            <strong id="grandTotal">RM 0.00</strong>
        </div>

        <div class="order-actions">
            <a
                href="<?= e(rtrim(BASE, "/") . "/customer-order/staff/index.php") ?>"
                class="btn"
            >
                Cancel
            </a>

            <button type="submit" class="btn gold">
                <i data-lucide="save" style="width:16px;height:16px"></i>
                Save Changes
            </button>
        </div>

    </form>

</div>

<script>
const products = <?= json_encode(
    $productData,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

const initialRows = <?= json_encode(
    $selectedProducts,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

const originalProductIds = new Set(
    <?= json_encode(
        array_map("intval", array_column($orderItems, "product_id"))
    ) ?>
);

function formatRM(amount) {
    return "RM " + Number(amount).toLocaleString("en-MY", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function getProduct(productId) {
    return products.find(
        product => String(product.id) === String(productId)
    );
}

function addProductRow(selectedId = "", selectedQty = 1) {
    const tbody = document.getElementById("productRows");
    const row = document.createElement("tr");

    const productCell = document.createElement("td");
    const select = document.createElement("select");

    select.name = "product_id[]";
    select.required = true;

    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Select Product";
    select.appendChild(placeholder);

    products.forEach(product => {
        if (
            product.status !== "Active" &&
            !originalProductIds.has(Number(product.id))
        ) {
            return;
        }

        const option = document.createElement("option");
        option.value = product.id;
        option.textContent = product.name;

        if (product.status !== "Active") {
            option.textContent += " (Inactive)";
        }

        if (String(product.id) === String(selectedId)) {
            option.selected = true;
        }

        select.appendChild(option);
    });

    productCell.appendChild(select);

    const quantityCell = document.createElement("td");
    const quantity = document.createElement("input");

    quantity.type = "number";
    quantity.name = "quantity[]";
    quantity.min = "1";
    quantity.max = "100000";
    quantity.step = "1";
    quantity.value = selectedQty;
    quantity.required = true;

    quantityCell.appendChild(quantity);

    const priceCell = document.createElement("td");
    priceCell.textContent = "RM 0.00";

    const subtotalCell = document.createElement("td");
    subtotalCell.textContent = "RM 0.00";

    const actionCell = document.createElement("td");
    const removeButton = document.createElement("button");

    removeButton.type = "button";
    removeButton.className = "order-remove";
    removeButton.textContent = "Remove";

    removeButton.addEventListener("click", function () {
        row.remove();

        if (!tbody.children.length) {
            addProductRow();
        }

        calculateTotal();
    });

    actionCell.appendChild(removeButton);

    row.appendChild(productCell);
    row.appendChild(quantityCell);
    row.appendChild(priceCell);
    row.appendChild(subtotalCell);
    row.appendChild(actionCell);

    tbody.appendChild(row);

    function updateRow() {
        const product = getProduct(select.value);
        const unitPrice = product ? Number(product.price) : 0;
        const qty = Number(quantity.value);

        const subtotal = unitPrice * (
            Number.isInteger(qty) && qty > 0 ? qty : 0
        );

        priceCell.textContent = formatRM(unitPrice);
        subtotalCell.textContent = formatRM(subtotal);

        calculateTotal();
    }

    select.addEventListener("change", updateRow);
    quantity.addEventListener("input", updateRow);

    updateRow();
}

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

        const product = getProduct(productId);

        if (
            product &&
            Number.isInteger(quantity) &&
            quantity > 0
        ) {
            total += Number(product.price) * quantity;
        }
    });

    document.getElementById("grandTotal").textContent = formatRM(total);
}

document.getElementById("addProductButton").addEventListener(
    "click",
    function () {
        addProductRow();
    }
);

document.getElementById("orderForm").addEventListener(
    "submit",
    function (event) {
        const selectedIds = Array.from(
            document.querySelectorAll(
                'select[name="product_id[]"]'
            )
        ).map(select => select.value);

        if (selectedIds.some(id => id === "")) {
            event.preventDefault();
            alert("Please select a product for every row.");
            return;
        }

        const uniqueIds = new Set(selectedIds);

        if (uniqueIds.size !== selectedIds.length) {
            event.preventDefault();
            alert(
                "The same product cannot be selected twice. Please update its quantity instead."
            );
        }
    }
);

initialRows.forEach(item => {
    addProductRow(item.product_id, item.quantity);
});

if (!initialRows.length) {
    addProductRow();
}
</script>

<?php page_end(); ?>