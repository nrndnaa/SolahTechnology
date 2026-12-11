<?php

/**
 * STOCK RULES – Inventory & Stock Management Module (Module 2)
 * ------------------------------------------------------------------
 * Every quality tactic from the SQAD (Nurin Irdina, CB23090) lives here, so the admin
 * pages, the staff pages and the dashboard follow exactly the same rules.
 *
 *  FC  Functional Correctness (target 95%)
 *    FC-1 Add a stock record      T1 Input validation      -> validate_stock(), stock_create()
 *                                 T2 Limit possible options -> product drop-down (forms)
 *    FC-2 Update with a reason    T1 Transactions          -> stock_update() (BEGIN, SELECT .. FOR UPDATE, COMMIT)
 *                                 T2 Audit trail           -> stock_adjustment row with old/new quantity, reason, user, time
 *    FC-3 Delete where permitted  T1 Enforce business rules -> stock_delete_block(): quantity must be 0 and no adjustment/order/purchase history
 *                                 T2 Exceptions            -> stock_delete() rolls back and shows a clear message
 *                                 (admin-only + CSRF protect the delete request)
 *  OP  Operability (target 90%)
 *    OP-1 Find a product          T1 Support user initiative -> get_stock_list() (stock pages + dashboard)
 *                                 T2 Maintain system model -> one row = name, SKU, qty, reorder, location, status badge
 *    OP-2 Update a quantity       T1 Maintain task model   -> dashboard quick action, Edit/Update button, pre-filled form
 *                                 T2 Constrain input and Cancel -> reason drop-down, number 0..9,999, Cancel button
 *    OP-3 Understand feedback     T1 Provide clear feedback -> validate_stock() returns messages shown beside the fields
 *                                 T2 Consistent feedback   -> stock_err(), stock_cls(), stock_styles(), flash(), badge()
 *  FT  Fault Tolerance (target 95%)
 *    FT-1 Negative / non-numeric  T1 Exception detection   -> stock_parse_int() (FILTER_VALIDATE_INT)
 *                                 T2 Exception prevention  -> type=number min=0 + UNSIGNED NOT NULL (stock_quality.sql)
 *    FT-2 Missing / inconsistent  T1 Exception detection   -> required fields, reserved <= available, 0 accepted
 *                                 T2 Exception prevention  -> reason drop-down, min=0 inputs, Cancel button
 *                                 (also: stock_pick_fields() whitelist + PDO prepared statements)
 *    FT-3 Database failure        T1 Checkpoint / rollback -> rollBack() in stock_create/update/delete
 *                                 T2 Exception handling    -> try/catch + error_log() + friendly message
 *
 * Working quantity range (SQAD section 5.0): 0 to 9,999 units.
 */

const STOCK_MAX_QTY     = 9999;
const STOCK_MAX_LOC_LEN = 50;                       // inventory.storage_location is VARCHAR(50)
const STOCK_REASONS     = ["Received", "Damaged", "Returned", "Stock count adjustment"];
const STOCK_STATUSES    = ["In Stock", "Low Stock", "Out of Stock"];
const STOCK_FIELDS      = ["product_id", "available_quantity", "reserved_quantity", "reorder_level", "storage_location", "reason"];

/** A rule was broken, or a save failed safely. getMessage() is always safe to show to the user. */
class StockRuleException extends Exception {}

/* ------------------------------------------------------------------ */
/*  FT-1 / FT-2 : validation (Exceptions, Maintain integrity, Limit access) */
/* ------------------------------------------------------------------ */

/** FT-2 T2 (Limit access): only approved field names are read from the request; everything else is ignored. */
function stock_pick_fields(array $post)
{
    $out = [];
    foreach (STOCK_FIELDS as $f) {
        $v = $post[$f] ?? "";
        $out[$f] = is_string($v) ? trim($v) : "";   // arrays or other junk become "" (and fail validation)
    }
    return $out;
}

/**
 * FT-1 T1 (Exceptions): the only place that decides whether a quantity is a valid whole number.
 * Returns [int|null, error|null].
 */
function stock_parse_int($raw, $label, $max = STOCK_MAX_QTY)
{
    $raw = is_string($raw) ? trim($raw) : "";
    if ($raw === "") return [null, "$label is required."];
    $n = filter_var($raw, FILTER_VALIDATE_INT);
    if ($n === false) {
        return [null, preg_match('/^-\d+$/', $raw)
            ? "$label cannot be negative."
            : "$label must be a whole number (digits only, for example 25)."];
    }
    if ($n < 0)    return [null, "$label cannot be negative."];
    if ($n > $max) return [null, "$label cannot be more than " . number_format($max) . "."];
    return [$n, null];
}

/**
 * Validates one Add/Edit/Update request. Nothing is written here.
 *
 * @param array      $in       output of stock_pick_fields()
 * @param array|null $current  the stored inventory row when editing, null when adding
 * @param array      $only     optional list of fields that this form actually submits (staff form: available_quantity, reason)
 * @return array [$clean, $errors]  $errors is field => plain-language message (OP-3 T1)
 */
function validate_stock(PDO $pdo, array $in, $current = null, array $only = [])
{
    $errors = [];
    $clean = [];
    $want = fn($f) => !$only || in_array($f, $only, true);

    // Product (add only): must be chosen, must exist, must not already have a stock record
    if (!$current && $want("product_id")) {
        $pid = filter_var($in["product_id"], FILTER_VALIDATE_INT);
        if ($in["product_id"] === "" || $pid === false || $pid < 1) {
            $errors["product_id"] = "Please select a product.";
        } else {
            $st = $pdo->prepare("SELECT COUNT(*) FROM product WHERE product_id = ?");
            $st->execute([$pid]);
            if (!(int)$st->fetchColumn()) {
                $errors["product_id"] = "The selected product is not registered.";
            } else {
                $st = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE product_id = ?");
                $st->execute([$pid]);
                if ((int)$st->fetchColumn()) $errors["product_id"] = "That product already has a stock record.";
                else $clean["product_id"] = $pid;
            }
        }
    }

    // Quantities (FT-1, FT-2): whole numbers 0..9,999, 0 is allowed
    $labels = ["available_quantity" => "Available quantity", "reserved_quantity" => "Reserved quantity", "reorder_level" => "Reorder level"];
    foreach ($labels as $f => $label) {
        if (!$want($f)) continue;
        [$n, $err] = stock_parse_int($in[$f], $label);
        if ($err) $errors[$f] = $err;
        else $clean[$f] = $n;
    }

    // Consistency: reserved quantity can never be above available quantity (uses the stored value if the form did not send it)
    $avail = $clean["available_quantity"] ?? ($current["available_quantity"] ?? null);
    $res   = $clean["reserved_quantity"]  ?? ($current["reserved_quantity"]  ?? null);
    if (!isset($errors["available_quantity"]) && !isset($errors["reserved_quantity"]) && $avail !== null && $res !== null && $res > $avail) {
        $errors[$want("reserved_quantity") ? "reserved_quantity" : "available_quantity"] = $want("reserved_quantity")
            ? "Reserved quantity ($res) cannot be more than available quantity ($avail)."
            : "Available quantity cannot be lower than the reserved quantity ($res).";
    }

    // Storage location: optional, but must fit the column
    if ($want("storage_location")) {
        if (mb_strlen($in["storage_location"]) > STOCK_MAX_LOC_LEN) $errors["storage_location"] = "Storage location can be at most " . STOCK_MAX_LOC_LEN . " characters.";
        else $clean["storage_location"] = $in["storage_location"];
    }

    // Reason (FC-2 / OP-2 T2): required whenever an existing quantity is changed; must be one of the drop-down values
    if ($current && $want("reason") && isset($clean["available_quantity"]) && $clean["available_quantity"] != (int)$current["available_quantity"]) {
        if ($in["reason"] === "") $errors["reason"] = "Please select a reason for the change.";
        elseif (!in_array($in["reason"], STOCK_REASONS, true)) $errors["reason"] = "Please choose a reason from the list.";
        else $clean["reason"] = $in["reason"];
    }
    return [$clean, $errors];
}

/* ------------------------------------------------------------------ */
/*  Small shared helpers (OP-3 T2 Abstract common services)            */
/* ------------------------------------------------------------------ */

/** Status text for a record: In Stock / Low Stock / Out of Stock (FC-1, FC-2). Same rule everywhere. */
function stock_status_of(array $row)
{
    return stock_status($row["available_quantity"], $row["reorder_level"]);
}

function stock_err(array $errors, $field)
{
    return isset($errors[$field]) ? '<span class="field-err">' . e($errors[$field]) . '</span>' : "";
}
function stock_cls(array $errors, $field)
{
    return isset($errors[$field]) ? ' class="has-err"' : "";
}

/** Styles for the messages beside each field (printed once per page). */
function stock_styles()
{
    echo '<style>
.field-err{display:block;color:var(--bad,#C0443C);font-size:12px;font-weight:600;margin-top:5px}
.field-err::before{content:"\26A0  "}
input.has-err,select.has-err{border-color:var(--bad,#C0443C)!important;background:#FFF6F5!important}
.hint{display:block;font-size:11px;color:var(--silver,#888);margin-top:5px}
.cur{margin:0 0 14px;font-size:13px}
</style>';
}

/** Reason drop-down options with a "please select" first line. */
function stock_reason_options($sel = "")
{
    return '<option value="">-- Select reason --</option>' . options(STOCK_REASONS, $sel);
}

/** Row-locking clause for MySQL; SQLite (used by the automated tests) has no FOR UPDATE. */
function stock_lock_clause(PDO $pdo)
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === "mysql" ? " FOR UPDATE" : "";
}

/** True once stock_quality.sql has added previous_quantity / new_quantity to stock_adjustment. */
function stock_has_audit_columns(PDO $pdo)
{
    static $cache = [];
    $k = spl_object_id($pdo);
    if (!isset($cache[$k])) {
        try {
            $pdo->query("SELECT previous_quantity, new_quantity FROM stock_adjustment LIMIT 0");
            $cache[$k] = true;
        } catch (PDOException $e) {
            $cache[$k] = false;
            error_log("stock_adjustment.previous_quantity missing: run inventory-stock/stock_quality.sql");
        }
    }
    return $cache[$k];
}

/* ------------------------------------------------------------------ */
/*  OP-1 T1 : one routine that finds stock (stock pages AND dashboard) */
/* ------------------------------------------------------------------ */

/**
 * @param string $search text matched against product name, SKU, category, brand and storage location
 * @param string $status "" (all) | "In Stock" | "Low Stock" | "Out of Stock" | "restock" (Low + Out)
 * @return array rows of inventory + product_name + sku + status, ordered by stock_id
 */
function get_stock_list(PDO $pdo, $search = "", $status = "")
{
    $like = "%" . trim((string)$search) . "%";
    $st = $pdo->prepare("SELECT i.*, p.product_name, p.sku FROM inventory i JOIN product p ON p.product_id = i.product_id
                         WHERE (p.product_name LIKE ? OR p.sku LIKE ? OR p.category LIKE ? OR p.brand LIKE ? OR COALESCE(i.storage_location,'') LIKE ?) ORDER BY i.stock_id");
    $st->execute([$like, $like, $like, $like, $like]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $r["status"] = stock_status_of($r);
        if ($status === "restock" ? $r["status"] === "In Stock" : ($status !== "" && in_array($status, STOCK_STATUSES, true) && $r["status"] !== $status)) continue;
        $out[] = $r;
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/*  Writes: FC-1 / FC-2 / FC-3, protected by FT-3 (rollback + exceptions) */
/* ------------------------------------------------------------------ */

/** FT-3 T2 (Exceptions): log the technical error for the developer, show a friendly message to the user. */
function stock_fail(Throwable $e, $what)
{
    error_log("[stock] $what failed: " . $e->getMessage());
    return new StockRuleException("The stock record could not be $what. Nothing was changed. Please try again.");
}

/** FC-1: saves one new stock record. Returns the new stock_id. */
function stock_create(PDO $pdo, array $clean)
{
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO inventory (product_id, available_quantity, reserved_quantity, reorder_level, storage_location) VALUES (?,?,?,?,?)")
            ->execute([$clean["product_id"], $clean["available_quantity"], $clean["reserved_quantity"], $clean["reorder_level"], $clean["storage_location"] ?? ""]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {                                   // FT-3 T1: rollback
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw stock_fail($e, "saved");
    }
}

/**
 * FC-2: changes one stock record and logs the quantity change in ONE transaction.
 * $changes may only hold available_quantity, reserved_quantity, reorder_level, storage_location (Limit access).
 * Returns true if anything changed, false if the values were identical.
 */
function stock_update(PDO $pdo, $stockId, array $changes, $reason, $userId)
{
    $cols = array_intersect_key($changes, array_flip(["available_quantity", "reserved_quantity", "reorder_level", "storage_location"]));
    $audit = stock_has_audit_columns($pdo);
    try {
        $pdo->beginTransaction();
        // FC-2 T1: lock the row so two users cannot update it at the same time
        $st = $pdo->prepare("SELECT * FROM inventory WHERE stock_id = ?" . stock_lock_clause($pdo));
        $st->execute([(int)$stockId]);
        $cur = $st->fetch();
        if (!$cur) {
            $pdo->rollBack();
            throw new StockRuleException("This stock record no longer exists.");
        }

        $new = array_merge($cur, $cols);
        // Re-check the rule on the locked row, in case another user changed it after the form was opened
        if ((int)$new["reserved_quantity"] > (int)$new["available_quantity"]) {
            $pdo->rollBack();
            throw new StockRuleException("Reserved quantity (" . (int)$new["reserved_quantity"] . ") cannot be more than available quantity (" . (int)$new["available_quantity"] . ").");
        }
        $diff = (int)$new["available_quantity"] - (int)$cur["available_quantity"];
        $changed = false;
        foreach ($cols as $c => $v) if ((string)$cur[$c] !== (string)$v) {
            $changed = true;
            break;
        }
        if (!$changed) {
            $pdo->rollBack();
            return false;
        }

        $set = [];
        $vals = [];
        foreach ($cols as $c => $v) {
            $set[] = "$c = ?";
            $vals[] = $v;
        }        // column names come from the fixed list above
        $set[] = "last_updated = CURRENT_TIMESTAMP";
        $vals[] = (int)$stockId;
        $pdo->prepare("UPDATE inventory SET " . implode(", ", $set) . " WHERE stock_id = ?")->execute($vals);

        // FC-2 T2: audit trail – who, when, why, old quantity and new quantity
        if ($diff !== 0) {
            $sql = "INSERT INTO stock_adjustment (stock_id, staff_id, adjustment_type, quantity_changed, adjustment_reason"
                . ($audit ? ", previous_quantity, new_quantity" : "") . ") VALUES (?,?,?,?,?" . ($audit ? ",?,?" : "") . ")";
            $args = [(int)$stockId, (int)$userId, $diff > 0 ? "Increase" : "Decrease", abs($diff), $reason !== "" ? $reason : "Admin edit"];
            if ($audit) {
                $args[] = (int)$cur["available_quantity"];
                $args[] = (int)$new["available_quantity"];
            }
            $pdo->prepare($sql)->execute($args);
        }
        $pdo->commit();
        return true;
    } catch (StockRuleException $e) {
        throw $e;
    } catch (Throwable $e) {                                   // FT-3: undo everything, keep the old quantity
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw stock_fail($e, "updated");
    }
}

/** FC-3 T1: why a record cannot be deleted (null = it may be deleted). Quantity must be 0 and the product must have no adjustment, order or purchase history. */
function stock_delete_block(PDO $pdo, $stockId)
{
    $st = $pdo->prepare("SELECT product_id, available_quantity FROM inventory WHERE stock_id = ?");
    $st->execute([(int)$stockId]);
    $row = $st->fetch();
    if (!$row) return "This stock record no longer exists.";
    $pid = $row["product_id"];
    // FC-3 T1 (business rule): stock must be zero before the record can be deleted
    if ((int)$row["available_quantity"] > 0) {
        return "This stock record cannot be deleted because it still has " . (int)$row["available_quantity"] . " units available. Set the quantity to 0 first.";
    }
    // FC-3 T1 (business rule): a record with adjustment history is kept so the audit trail is never lost
    $st = $pdo->prepare("SELECT COUNT(*) FROM stock_adjustment WHERE stock_id = ?");
    $st->execute([(int)$stockId]);
    if ((int)$st->fetchColumn()) return "This stock record cannot be deleted because it has an adjustment history (audit trail).";
    $st = $pdo->prepare("SELECT COUNT(DISTINCT order_id) FROM order_detail WHERE product_id = ?");
    $st->execute([$pid]);
    $orders = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT COUNT(DISTINCT purchase_id) FROM purchase_detail WHERE product_id = ?");
    $st->execute([$pid]);
    $purch = (int)$st->fetchColumn();
    if ($orders || $purch) {
        $parts = [];
        if ($orders) $parts[] = $orders . " customer order" . ($orders > 1 ? "s" : "");
        if ($purch)  $parts[] = $purch . " purchase record" . ($purch > 1 ? "s" : "");
        return "This stock record cannot be deleted because its product is used in " . implode(" and ", $parts) . ".";
    }
    return null;
}

/** FC-3: deletes one stock record, only if it is not linked to purchase or order history. */
function stock_delete(PDO $pdo, $stockId)
{
    try {
        $pdo->beginTransaction();
        if ($msg = stock_delete_block($pdo, $stockId)) {
            $pdo->rollBack();
            throw new StockRuleException($msg);
        }
        $pdo->prepare("DELETE FROM inventory WHERE stock_id = ?")->execute([(int)$stockId]);
        $pdo->commit();
    } catch (StockRuleException $e) {
        throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw stock_fail($e, "deleted");
    }
}
