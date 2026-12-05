<?php
require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../order_rules.php";
require_once __DIR__ . "/../../includes/layout.php";
/** @var PDO $pdo */

// QAS-2: only admin can access this page
order_require_role("admin");

$listUrl = "/customer-order/admin/index.php";

$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    flash("Invalid order ID.", true);
    go($listUrl);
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
    go($listUrl);
}

// R2 / R3: Delivered and Cancelled orders are closed
if (in_array($order["order_status"], ORDER_LOCKED, true)) {
    flash("A " . $order["order_status"] . " order can no longer be edited.", true);
    go($listUrl);
}

// R1: products and quantities can only be changed while the order is Pending
$itemsLocked = !in_array($order["order_status"], ORDER_ITEMS_EDITABLE, true);

$orderItems = order_items_of($pdo, $orderId);

// Quantity already held by this order counts as available stock when editing (R4)
$reserved = [];
foreach ($orderItems as $item) {
    $reserved[(int)$item["product_id"]] = (int)$item["quantity"];
}

$stmt = $pdo->query("
    SELECT
        p.product_id,
        p.product_name,
        p.sku,
        p.selling_price,
        p.product_status,
        COALESCE(i.available_quantity, 0) AS available
    FROM product p
    LEFT JOIN inventory i ON i.product_id = p.product_id
    ORDER BY p.product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$productData = [];

foreach ($products as $product) {
    $pid = (int)$product["product_id"];
    $productData[] = [
        "id" => $pid,
        "name" => $product["product_name"],
        "price" => (float)$product["selling_price"],
        "status" => $product["product_status"],
        "stock" => (int)$product["available"] + ($reserved[$pid] ?? 0)
    ];
}

$customerName = $order["customer_name"];
$customerPhone = $order["customer_phone"] ?? "";
$orderDate = $order["order_date"];
$paymentStatus = $order["payment_status"];
$orderStatus = $order["order_status"];

// R2: only the current status and the allowed next statuses can be chosen
$statusChoices = allowed_statuses($order["order_status"]);

$selectedProducts = [];

foreach ($orderItems as $item) {
    $selectedProducts[] = [
        "product_id" => (int)$item["product_id"],
        "quantity" => (int)$item["quantity"],
        "error" => ""
    ];
}

if (!$selectedProducts) {
    $selectedProducts[] = ["product_id" => "", "quantity" => 1, "error" => ""];
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    order_check_csrf();

    $customerName = trim(preg_replace('/\s+/u', ' ', (string)($_POST["customer_name"] ?? "")));
    $customerPhone = trim((string)($_POST["customer_phone"] ?? ""));
    $orderDate = trim((string)($_POST["order_date"] ?? ""));
    $paymentStatus = (string)($_POST["payment_status"] ?? "");
    $orderStatus = (string)($_POST["order_status"] ?? "");

    // R1: customer details
    $errors = validate_order_header($customerName, $customerPhone, $orderDate, $paymentStatus);

    // R2: status change must follow the allowed flow
    if (!in_array($orderStatus, $statusChoices, true)) {
        $errors["order_status"] = "Status cannot change from " . $order["order_status"] . " to " . $orderStatus . ".";
    }

    // R1 + R4: products are only read from the form while the order is Pending
    $validItems = null;
    if (!$itemsLocked) {
        $productIds = $_POST["product_id"] ?? [];
        $quantities = $_POST["quantity"] ?? [];

        $selectedProducts = [];
        if (is_array($productIds) && is_array($quantities)) {
            foreach (array_values($productIds) as $i => $pid) {
                $selectedProducts[] = [
                    "product_id" => (string)$pid,
                    "quantity" => (string)(array_values($quantities)[$i] ?? ""),
                    "error" => ""
                ];
            }
        }

        [$validItems, $itemErrors] = validate_order_items(
            $pdo,
            $productIds,
            $quantities,
            $reserved,
            array_keys($reserved)
        );
        $errors += $itemErrors;

        foreach ($selectedProducts as $i => $row) {
            $selectedProducts[$i]["error"] = $errors["row.$i"] ?? "";
        }
    }

    if (!$errors) {
        try {
            order_update($pdo, $orderId, $order["order_status"], [
                "customer_name" => $customerName,
                "customer_phone" => $customerPhone,
                "order_date" => $orderDate,
                "payment_status" => $paymentStatus,
                "order_status" => $orderStatus
            ], $validItems, user()["id"]);

            $msg = "Customer order " . order_code($orderId) . " updated successfully.";
            if ($orderStatus !== $order["order_status"]) {
                $msg .= " Status: " . $order["order_status"] . " → " . $orderStatus . ".";
            }
            flash($msg);
            go("/customer-order/admin/view_order.php?id=" . $orderId);

        } catch (OrderRuleException $e) {
            $errors["form"] = $e->getMessage();
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $errors["form"] = "Unable to update the order. Please try again.";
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
order_styles();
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
        href="<?= e(rtrim(BASE, "/") . "/customer-order/admin/index.php") ?>"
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
        <div class="order-error" role="alert">
            <p><b>Please fix the <?= count($errors) ?> problem(s) marked below.</b></p>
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
                <label for="customer_name">Customer Name *</label>
                <input
                    type="text"
                    id="customer_name"
                    name="customer_name"
                    value="<?= e($customerName) ?>"
                    maxlength="100"
                    required
                    <?= !empty($errors["customer_name"]) ? 'class="has-err" aria-invalid="true"' : '' ?>
                >
                <?= field_err($errors, "customer_name") ?>
            </div>

            <div class="order-field">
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

            <div class="order-field">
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

            <div class="order-field">
                <label for="payment_status">Payment Status</label>
                <select id="payment_status" name="payment_status" required>
                    <?= options(["Unpaid", "Paid"], $paymentStatus) ?>
                </select>
            </div>

            <div class="order-field">
                <label for="order_status">Fulfilment Status</label>
                <select id="order_status" name="order_status" required>
                    <?= options($statusChoices, $orderStatus) ?>
                </select>
                <small class="order-hint" style="margin:0">Only the next allowed status can be chosen.</small>
                <?= field_err($errors, "order_status") ?>
            </div>

        </div>

        <h3 class="order-section-title">Purchased Products</h3>

        <p class="order-hint">
            <?php if ($itemsLocked): ?>
                <b>This order is <?= e($order["order_status"]) ?>.</b> Products and quantities cannot be changed after the order is processed.
            <?php else: ?>
                Edit the selected products or quantities. You can also add or remove products.
                The total amount will be calculated automatically.
            <?php endif; ?>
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
        <?= field_err($errors, "items") ?>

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
                href="<?= e(rtrim(BASE, "/") . "/customer-order/admin/index.php") ?>"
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

// R1: products are read-only once the order is processed
const itemsLocked = <?= $itemsLocked ? "true" : "false" ?>;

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

function addProductRow(selectedId = "", selectedQty = 1, rowError = "") {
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
        // R4: show the stock; out-of-stock products cannot be chosen
        option.textContent = product.name + (product.stock > 0
            ? " (" + product.stock + " in stock)"
            : " (out of stock)");
        option.disabled = product.stock <= 0 && String(product.id) !== String(selectedId);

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
    quantity.max = "<?= ORDER_MAX_QTY ?>";
    quantity.step = "1";
    quantity.value = selectedQty;
    quantity.required = true;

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

    if (itemsLocked) {
        select.disabled = true;
        quantity.disabled = true;
    }

    const priceCell = document.createElement("td");
    priceCell.textContent = "RM 0.00";

    const subtotalCell = document.createElement("td");
    subtotalCell.textContent = "RM 0.00";

    const actionCell = document.createElement("td");
    const removeButton = document.createElement("button");

    removeButton.type = "button";
    removeButton.className = "order-remove";
    removeButton.textContent = "Remove";

    if (itemsLocked) {
        removeButton.style.display = "none";
    }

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

if (itemsLocked) {
    document.getElementById("addProductButton").style.display = "none";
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
    addProductRow(item.product_id, item.quantity, item.error || "");
});

if (!initialRows.length) {
    addProductRow();
}
</script>

<?php page_end(); ?>