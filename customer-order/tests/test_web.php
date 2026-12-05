<?php
/**
 * QAS-2 (Confidentiality) and QAS-3 (Operability) automated tests.
 * Starts PHP's built-in web server on the real pages with a fresh test database,
 * then acts as: a visitor who is not logged in, staff, and admin.
 *
 * Run:  php customer-order/tests/test_web.php
 */
require __DIR__ . "/harness.php";

$pdo = fresh_test_db();
$dsn = "sqlite:" . $GLOBALS["__db_path"];
// Copy the project to a temp folder and point ONLY the copy's config/db.php at the test
// database, so the real project files and the real MySQL database are never touched.
$docroot = sys_get_temp_dir() . "/solah_web_" . getmypid();
$copy = function ($src, $dst) use (&$copy) {
    @mkdir($dst, 0777, true);
    foreach (scandir($src) as $f) {
        if ($f === "." || $f === ".." || $f === ".git" || $f === "tests" || $f === "supplier-purchase") continue;
        is_dir("$src/$f") ? $copy("$src/$f", "$dst/$f") : copy("$src/$f", "$dst/$f");
    }
};
$copy(realpath(__DIR__ . "/../.."), "$docroot/SolahTechnology");
file_put_contents("$docroot/SolahTechnology/config/db.php", '<?php
const BASE = "/SolahTechnology/";
$pdo = new PDO(' . var_export($dsn, true) . ', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("PRAGMA foreign_keys = ON");
');
// Sessions are saved in a known folder so the idle-timeout test (TC-S19) can age a session
$sessDir = sys_get_temp_dir() . "/solah_sess_" . getmypid();
@mkdir($sessDir, 0777, true);
$port = 8765;
// Start the web server (works on Windows/XAMPP and Linux)
$null = stripos(PHP_OS, "WIN") === 0 ? "NUL" : "/dev/null";
$server = proc_open(
    [PHP_BINARY, "-d", "session.save_path=$sessDir", "-S", "127.0.0.1:$port", "-t", $docroot],
    [0 => ["pipe", "r"], 1 => ["file", $null, "w"], 2 => ["file", $null, "w"]],
    $pipes
);
register_shutdown_function(function () use ($server) { proc_terminate($server); });
usleep(800000);

const APP = "http://127.0.0.1:8765/SolahTechnology";
const SECRET_NAME = "Ivy Choo";      // customer of ORD-003 in the sample data

class Browser {
    public $jar;
    function __construct() { $this->jar = tempnam(sys_get_temp_dir(), "jar"); }
    function req($method, $path, $data = null) {
        $ch = curl_init(APP . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $headers, $m);
        return ["code" => $code, "headers" => $headers, "body" => substr($raw, $hs), "location" => trim($m[1] ?? "")];
    }
    function get($p) { return $this->req("GET", $p); }
    function post($p, $d) { return $this->req("POST", $p, $d); }
    function csrf($path) {
        preg_match('/name="csrf" value="([a-f0-9]+)"/', $this->get($path)["body"], $m);
        return $m[1] ?? "";
    }
    function login($user, $pass, $role) {
        $t = $this->csrf("/auth/login.php");
        return $this->post("/auth/login.php", ["csrf" => $t, "username" => $user, "password" => $pass, "role" => $role]);
    }
    function sid() {
        foreach (file($this->jar) as $line) if (preg_match('/\tPHPSESSID\t(\S+)/', $line, $m)) return $m[1];
        return "";
    }
}

$adminPages = ["/customer-order/admin/index.php", "/customer-order/admin/view_order.php?id=3",
    "/customer-order/admin/edit_order.php?id=3", "/customer-order/admin/delete_order.php?id=3",
    "/customer-order/admin/order_check.php"];
$staffPages = ["/customer-order/staff/index.php", "/customer-order/staff/add_order.php",
    "/customer-order/staff/view_order.php?id=3", "/customer-order/staff/update_order.php?id=3"];

/* ============================ QAS-2 ============================ */
suite("QAS-2 Confidentiality");

$guest = new Browser();
$bad = [];
foreach (array_merge($adminPages, $staffPages) as $p) {
    $r = $guest->get($p);
    if ($r["code"] !== 302 || !str_contains($r["location"], "/auth/login.php") || str_contains($r["body"], SECRET_NAME)) $bad[] = "$p ({$r["code"]})";
}
check("TC-S01", "R5", "Access control", "Open every order page without logging in (typing the URL)",
    count($adminPages) + count($staffPages) . " order pages", "100% redirected to login; 0 customer records shown",
    $bad ? "Not protected: " . implode(", ", $bad) : "All " . (count($adminPages) + count($staffPages)) . " redirected to login, no data", !$bad);

$bad = [];
foreach (["/customer-order/staff/cancel_order.php", "/customer-order/admin/cancel_order.php", "/customer-order/admin/change_status.php"] as $p) {
    $r = $guest->post($p, ["order_id" => 3, "to" => "Processing"]);
    if ($r["code"] !== 302 || !str_contains($r["location"], "login")) $bad[] = "$p ({$r["code"]})";
}
$st = $pdo->query("SELECT order_status FROM customer_order WHERE order_id = 3")->fetchColumn();
check("TC-S02", "R5", "Access control", "Send order actions (POST) without logging in", "cancel / change status on ORD-003",
    "Redirected to login; order unchanged", ($bad ? "Not protected: " . implode(", ", $bad) : "All redirected") . "; ORD-003 is $st", !$bad && $st === "Pending");

$staff = new Browser();
$sidBefore = (function () use ($staff) { $staff->get("/auth/login.php"); return $staff->sid(); })();
$r = $staff->login("staff", "staff123", "staff");
check("TC-S03", "R5", "Security", "Session ID changes after login (no session fixation)", "staff / staff123",
    "Login OK; new session ID", "HTTP {$r["code"]} → " . basename($r["location"]) . "; session ID " . ($sidBefore !== $staff->sid() ? "changed" : "SAME"),
    $r["code"] === 302 && str_contains($r["location"], "dashboard") && $sidBefore !== $staff->sid());

$bad = [];
foreach ($adminPages as $p) {
    $r = $staff->get($p);
    if ($r["code"] !== 403 || !str_contains($r["body"], "Access denied") || str_contains($r["body"], SECRET_NAME)) $bad[] = "$p ({$r["code"]})";
}
check("TC-S04", "R5", "Access control", "Staff opens admin-only pages", implode(", ", array_map("basename", $adminPages)),
    "100% show Access denied (403); 0 customer records", $bad ? "Problem: " . implode(", ", $bad) : "All 403 Access denied, no data", !$bad);

$t = $staff->csrf("/customer-order/staff/view_order.php?id=3");
$r = $staff->post("/customer-order/admin/delete_order.php", ["csrf" => $t, "order_id" => 3, "confirm_code" => "ORD-003"]);
$exists = (bool)$pdo->query("SELECT COUNT(*) FROM customer_order WHERE order_id = 3")->fetchColumn();
check("TC-S05", "R5,R3", "Access control", "Staff sends a delete request for an order", "POST admin/delete_order.php ORD-003 with valid token",
    "403; order still exists", "HTTP {$r["code"]}; order " . ($exists ? "still exists" : "DELETED"), $r["code"] === 403 && $exists);

$r = $staff->get("/customer-order/staff/view_order.php?id=3");
check("TC-S06", "R5", "Access control", "Staff opens own order page (positive check)", "staff/view_order.php?id=3",
    "200 and customer details shown", "HTTP {$r["code"]}" . (str_contains($r["body"], SECRET_NAME) ? ", details shown" : ", details missing"),
    $r["code"] === 200 && str_contains($r["body"], SECRET_NAME));

$noStore = (bool)preg_match('/Cache-Control:.*no-store/i', $r["headers"]);
check("TC-S07", "R5", "Security", "Order pages are not cached by the browser", "Response headers of view_order.php",
    "Cache-Control: no-store (Back button after logout shows nothing)", $noStore ? "no-store present" : "missing", $noStore);

$admin = new Browser();
$admin->login("admin", "admin123", "admin");
$bad = [];
foreach ($staffPages as $p) {
    $r = $admin->get($p);
    if ($r["code"] !== 403) $bad[] = "$p ({$r["code"]})";
}
check("TC-S08", "R5", "Access control", "Admin opens staff-only pages", implode(", ", array_map("basename", $staffPages)),
    "403 Access denied (roles are separate)", $bad ? "Problem: " . implode(", ", $bad) : "All 403", !$bad);

$r = $staff->post("/customer-order/staff/cancel_order.php", ["order_id" => 3]);
$st = $pdo->query("SELECT order_status FROM customer_order WHERE order_id = 3")->fetchColumn();
check("TC-S09", "R5", "Security", "Cancel request without the form token (CSRF)", "POST cancel_order.php, no csrf",
    "Rejected (400); order unchanged", "HTTP {$r["code"]}; ORD-003 is $st", $r["code"] === 400 && $st === "Pending");

$pdo->exec("UPDATE customer_order SET customer_name = '<script>alert(1)</script>' WHERE order_id = 2");
$r = $staff->get("/customer-order/staff/view_order.php?id=2");
$safe = !str_contains($r["body"], "<script>alert(1)</script>") && str_contains($r["body"], "&lt;script&gt;");
check("TC-S10", "R5", "Security", "Special characters in customer data are shown safely (XSS)", "Name = <script>alert(1)</script>",
    "Shown as text, script does not run", $safe ? "Escaped as &lt;script&gt;" : "NOT escaped", $safe);

$oldSid = $staff->sid();
$staff->get("/auth/logout.php");
$r1 = $staff->get("/customer-order/staff/view_order.php?id=3");
$thief = new Browser();
file_put_contents($thief->jar, "127.0.0.1\tFALSE\t/\tFALSE\t0\tPHPSESSID\t$oldSid\n");
$r2 = $thief->get("/customer-order/staff/view_order.php?id=3");
$ok = $r1["code"] === 302 && $r2["code"] === 302 && !str_contains($r1["body"] . $r2["body"], SECRET_NAME);
check("TC-S11", "R5", "Security", "After logout, order pages need a new login (also with the old session cookie)", "Logout, then open view_order.php; reuse old session ID",
    "100% redirected to login", "After logout: HTTP {$r1["code"]}; old session ID: HTTP {$r2["code"]}", $ok);

$fresh = new Browser();
$r = $fresh->get("/auth/login.php");
$pw = (bool)preg_match('/<input[^>]+name="password"[^>]+type="password"|<input[^>]+type="password"[^>]+name="password"/', $r["body"]);
check("TC-S12", "R5", "Security", "Password is hidden when typed", "Login form",
    "Password field type=password", $pw ? "type=password" : "visible", $pw);


require_once __DIR__ . "/../order_rules.php";
$m = mask_phone("012-1112222");
check("TC-S13", "R5", "Confidentiality", "Phone is partly hidden in the order list", "012-1112222",
    "012-***2222", $m, $m === "012-***2222");

/* ---------- SQAD security tactics added inside the order module (CF-2, CF-3, CF-4, CF-6) ---------- */

// CF-6 (T13 Prepared Statements): 10 SQL injection strings in the order search box
$sqli = ["' OR '1'='1", "' OR 1=1 -- ", "\" OR \"1\"=\"1", "%' OR '%'='", "') OR ('1'='1",
    "1; DROP TABLE customer_order; --", "' UNION SELECT user_name, user_password FROM `user` -- ",
    "admin'--", "' AND 1=0 UNION SELECT 1,2,3 -- ", "ORD-1' OR 'x'='x"];
$staff = new Browser();
$staff->login("staff", "staff123", "staff");
$bad = [];
foreach ($sqli as $q) {
    $r = $staff->get("/customer-order/staff/index.php?q=" . urlencode($q));
    if ($r["code"] !== 200 || str_contains($r["body"], SECRET_NAME) || preg_match('/SQLSTATE|syntax error|PDOException/i', $r["body"])) $bad[] = $q;
}
$tableOk = (bool)$pdo->query("SELECT COUNT(*) FROM customer_order")->fetchColumn();
$normal = str_contains($staff->get("/customer-order/staff/index.php?q=" . urlencode("Ivy"))["body"], SECRET_NAME);   // control: real search still works
check("TC-S14", "R5", "Security", "SQL injection text in the order search returns no extra records (CF-6)",
    count($sqli) . " injection strings, e.g. ' OR '1'='1", "0 of 10 return extra records or a database error; table not dropped",
    ($bad ? count($bad) . " of " . count($sqli) . " succeeded: " . implode(" | ", $bad) : "0 of " . count($sqli) . " succeeded, no database error") . "; orders table " . ($tableOk ? "intact" : "DROPPED") . "; normal search 'Ivy' " . ($normal ? "finds Ivy Choo" : "BROKEN"),
    !$bad && $tableOk && $normal);

// CF-6 (T14 Output Encoding): 5 script strings saved as customer names
$xss = ["<script>alert(1)</script>", "<img src=x onerror=alert(1)>", "<svg onload=alert(1)>",
    "\"><script>alert(2)</script>", "<a href=\"javascript:alert(1)\">x</a>"];
$bad = [];
foreach ($xss as $payload) {
    $pdo->prepare("UPDATE customer_order SET customer_name = ? WHERE order_id = 2")->execute([$payload]);
    $b = $staff->get("/customer-order/staff/view_order.php?id=2")["body"] . $staff->get("/customer-order/staff/index.php")["body"];
    if (str_contains($b, $payload)) $bad[] = $payload;
}
check("TC-S15", "R5", "Security", "Script text in customer data is shown as text and never runs (CF-6)",
    count($xss) . " script strings in the customer name", "0 of 5 run (all encoded) on the list and details pages",
    $bad ? count($bad) . " not encoded: " . implode(" | ", $bad) : "0 of " . count($xss) . " ran; all shown as encoded text", !$bad);
$staff->get("/auth/logout.php");

// CF-2 (T7): same general message for a wrong password and an unknown username 
$g = new Browser();
$r1 = $g->login("staff", "wrongpass1", "staff");
$r2 = $g->login("nobody_here", "wrongpass1", "staff");
preg_match('/id="lerr"[^>]*>([^<]+)</', $r1["body"], $e1);
preg_match('/id="lerr"[^>]*>([^<]+)</', $r2["body"], $e2);
$e1 = trim($e1[1] ?? ""); $e2 = trim($e2[1] ?? "");
check("TC-S16", "R5", "Security", "Wrong password and unknown username show the same general message (CF-2)",
    "staff / wrongpass1; nobody_here / wrongpass1", "Both refused with \"Invalid username or password.\"",
    "Wrong password: \"$e1\"; unknown user: \"$e2\"",
    $r1["code"] === 200 && $r2["code"] === 200 && $e1 === "Invalid username or password." && $e1 === $e2);
$pdo->exec("DELETE FROM login_lock");

// CF-2 (T9 Restrict Login): lock after 5 failed attempts, for 15 minutes
$pdo->prepare("INSERT INTO `user` (user_name, user_password, user_email, user_phone, user_role) VALUES (?,?,?,?,?)")
    ->execute(["staff_lock", password_hash("Lock12345", PASSWORD_DEFAULT), "lock@test.my", "012-0000001", "staff"]);
$g = new Browser();
$refused = 0; $lockedMsg = false;
for ($i = 1; $i <= 5; $i++) {
    $r = $g->login("staff_lock", "wrong$i", "staff");
    if ($r["code"] === 200) $refused++;
    if ($i === 5) $lockedMsg = str_contains($r["body"], "This account is locked");
}
$rRight = $g->login("staff_lock", "Lock12345", "staff");                 // correct password while locked
$lockedOk = $rRight["code"] === 200 && str_contains($rRight["body"], "locked");
$lockId = (int)$pdo->query("SELECT user_id FROM `user` WHERE user_name = 'staff_lock'")->fetchColumn();
$until = (int)$pdo->query("SELECT locked_until FROM login_lock WHERE user_id = $lockId")->fetchColumn();
$mins = round(($until - time()) / 60);
$pdo->exec("UPDATE login_lock SET locked_until = " . (time() - 1) . " WHERE user_id = $lockId");   // 15 minutes pass
$rAfter = $g->login("staff_lock", "Lock12345", "staff");
$afterOk = $rAfter["code"] === 302 && str_contains($rAfter["location"], "dashboard");
check("TC-S17", "R5", "Security", "Account is locked after 5 failed attempts for 15 minutes (CF-2)",
    "5 wrong passwords for staff_lock, then the correct password",
    "5 refused; locked message on the 5th; correct password refused while locked (~15 min); login works after the lock ends",
    "$refused refused; " . ($lockedMsg ? "locked message shown" : "NO locked message") . "; correct password while locked: " . ($lockedOk ? "refused" : "ACCEPTED")
        . "; lock time ~{$mins} min; after lock: " . ($afterOk ? "login OK" : "login FAILED"),
    $refused === 5 && $lockedMsg && $lockedOk && $mins >= 14 && $mins <= 15 && $afterOk);
$g->get("/auth/logout.php");

// CF-3 (T7): only password hashes are stored
$rows = $pdo->query("SELECT user_name, user_password FROM `user`")->fetchAll();
$plain = array_filter($rows, fn($u) => !preg_match('/^\$2y\$\d\d\$.{53}$/', $u["user_password"]) || in_array($u["user_password"], ["admin123", "staff123", "Lock12345"], true));
check("TC-S18", "R5", "Security", "Passwords are stored only as hashes, never as plain text (CF-3)",
    count($rows) . " accounts in the user table", "100% bcrypt hashes ($2y$); 0 plain-text passwords",
    count($rows) - count($plain) . " of " . count($rows) . " are bcrypt hashes; " . count($plain) . " plain text", !$plain);

// CF-4 (T11 Revoke Access): session ends after 15 minutes without activity
function age_session($dir, $sid, $secondsAgo) {
    $f = "$dir/sess_$sid";
    $data = file_get_contents($f);
    $data = preg_replace('/last_activity\|i:\d+;/', "last_activity|i:" . (time() - $secondsAgo) . ";", $data);
    file_put_contents($f, $data);
}
$s = new Browser();
$s->login("staff", "staff123", "staff");
$s->get("/customer-order/staff/index.php");
age_session($sessDir, $s->sid(), 14 * 60);                   // idle 14 minutes -> still allowed
$r14 = $s->get("/customer-order/staff/view_order.php?id=3");
age_session($sessDir, $s->sid(), 16 * 60);                   // idle 16 minutes -> session ends
$r16 = $s->get("/customer-order/staff/view_order.php?id=3");
$msgPage = $s->get("/auth/login.php")["body"];
$r16b = $s->get("/customer-order/staff/index.php");          // the old session is no longer logged in
$ok = $r14["code"] === 200 && $r16["code"] === 302 && str_contains($r16["location"], "/auth/login.php")
    && !str_contains($r16["body"], SECRET_NAME) && str_contains($msgPage, "15 minutes without activity") && $r16b["code"] === 302;
check("TC-S19", "R5", "Security", "Order session ends after 15 minutes without activity (CF-4)",
    "Staff session idle 14 min, then idle 16 min", "14 min: page opens; 16 min: back to the login page with a message, 0 customer data",
    "14 min: HTTP {$r14["code"]}; 16 min: HTTP {$r16["code"]} → " . basename($r16["location"]) . "; message " . (str_contains($msgPage, "15 minutes") ? "shown" : "MISSING") . "; next request HTTP {$r16b["code"]}",
    $ok);

// CF-3 (T10 Change Credential Settings): admin reset -> temporary password -> must change at next login
$pdo->prepare("INSERT INTO `user` (user_name, user_password, user_email, user_phone, user_role) VALUES (?,?,?,?,?)")
    ->execute(["staff_forgot", password_hash("Forgot12345", PASSWORD_DEFAULT), "forgot@test.my", "012-0000002", "staff"]);
$fid = (int)$pdo->query("SELECT user_id FROM `user` WHERE user_name = 'staff_forgot'")->fetchColumn();
$a = new Browser();
$a->login("admin", "admin123", "admin");
$t = $a->csrf("/auth/reset_password.php");
$r = $a->post("/auth/reset_password.php", ["csrf" => $t, "user_id" => $fid]);
preg_match('/<code[^>]*>(Temp\d{6})<\/code>/', $r["body"], $tm);
$temp = $tm[1] ?? "";
$oldPwShown = str_contains($r["body"], "Forgot12345");
$u = new Browser();
$l = $u->login("staff_forgot", $temp, "staff");
$loginToChange = $l["code"] === 302 && str_contains($l["location"], "/auth/change_password.php");
$blocked = $u->get("/customer-order/staff/index.php");
$toChange = $loginToChange && $blocked["code"] === 302 && str_contains($blocked["location"], "/auth/change_password.php") && !str_contains($blocked["body"], SECRET_NAME);
$blockedOk = $toChange;
$t = $u->csrf("/auth/change_password.php");
$c = $u->post("/auth/change_password.php", ["csrf" => $t, "current_password" => $temp, "new_password" => "NewPass2026", "confirm_password" => "NewPass2026"]);
$after = $u->get("/customer-order/staff/index.php");
$u->get("/auth/logout.php");
$tempDead = (new Browser())->login("staff_forgot", $temp, "staff")["code"] === 200;
$flag = (int)$pdo->query("SELECT COUNT(*) FROM order_password_reset WHERE user_id = $fid")->fetchColumn();
check("TC-S20", "R5", "Security", "Admin resets a forgotten password; staff must change it at the next login (CF-3)",
    "Admin resets staff_forgot; staff logs in with the temporary password",
    "Temporary password shown once, old password never shown; login goes to Change Password; order pages blocked until changed; temporary password stops working",
    ($temp ? "Temporary password $temp shown" : "NO temporary password") . "; old password " . ($oldPwShown ? "SHOWN" : "not shown")
        . "; login → " . ($loginToChange ? "change_password.php" : "OTHER") . "; order page before change: " . ($blockedOk ? "blocked" : "OPEN")
        . "; after change: HTTP {$after["code"]}; temporary password " . ($tempDead ? "no longer works" : "STILL WORKS") . "; reset flag " . ($flag ? "still set" : "cleared"),
    $temp && !$oldPwShown && $blockedOk && $c["code"] === 302 && $after["code"] === 200 && $tempDead && $flag === 0);

/* ============================ QAS-3 ============================ */
suite("QAS-3 Operability");

$staff = new Browser();
$staff->login("staff", "staff123", "staff");
$t = $staff->csrf("/customer-order/staff/add_order.php");
$r = $staff->post("/customer-order/staff/add_order.php", [
    "csrf" => $t, "customer_name" => "", "customer_phone" => "012-9998888", "order_date" => date("Y-m-d"),
    "payment_status" => "Unpaid", "order_status" => "Pending", "product_id" => ["5"], "quantity" => ["0"],
]);
$beside = (bool)preg_match('/name="customer_name"[^>]*>\s*<small class="field-err"[^>]*>Customer name is required/s', $r["body"]);
$kept = str_contains($r["body"], 'value="012-9998888"');
$rowErr = str_contains($r["body"], "Quantity must be at least 1.");
check("TC-U01", "R6", "Usability", "Wrong input shows a clear message beside the field", "Empty name, quantity 0",
    "Message under Customer Name and under the product row; typed phone kept",
    ($beside ? "Name message beside field" : "name msg MISSING") . "; " . ($rowErr ? "row message shown" : "row msg MISSING") . "; " . ($kept ? "phone kept" : "phone LOST"),
    $r["code"] === 200 && $beside && $kept && $rowErr);

$body = $staff->get("/customer-order/staff/add_order.php")["body"];
preg_match_all('/<label for="([^"]+)"/', $body, $lab);
$need = ["customer_name", "customer_phone", "order_date", "payment_status", "order_status"];
$missing = array_diff($need, $lab[1]);
check("TC-U02", "R6", "Usability", "Every field on Add Order has a clear label", "Add Order form",
    "5/5 fields labelled; examples shown", $missing ? "Missing: " . implode(", ", $missing) : "5/5 labelled; example placeholders present",
    !$missing && str_contains($body, "e.g. 012-3456789"));

$t = $staff->csrf("/customer-order/staff/add_order.php");
$r = $staff->post("/customer-order/staff/add_order.php", [
    "csrf" => $t, "customer_name" => "Siti Aminah", "customer_phone" => "013-4445555", "order_date" => date("Y-m-d"),
    "payment_status" => "Paid", "order_status" => "Pending", "product_id" => ["5", "3"], "quantity" => ["2", "1"],
]);
$newId = (int)$pdo->query("SELECT MAX(order_id) FROM customer_order")->fetchColumn();
$page = $staff->get("/customer-order/staff/view_order.php?id=$newId")["body"];
$msg = preg_match('/Customer order (ORD-\d+) added successfully\. Total: RM ([\d,]+\.\d\d)/', $page, $mm);
check("TC-U03", "R6", "Usability", "New order shows a success message with its Order ID", "Siti Aminah, Mouse ×2 + Printer ×1",
    "Message with Order ID and total", $msg ? "\"{$mm[0]}\"" : "No message (HTTP {$r["code"]})", $msg && $mm[1] === order_code($newId) && $mm[2] === "887.00");

$hasNext = str_contains($page, "Mark as Processing");
$noSkip = !str_contains($page, "Mark as Delivered") && !str_contains($page, "Mark as Shipped");
check("TC-U04", "R6,R2", "Usability", "Status update is one click and only offers the next step", "View page of a Pending order",
    "'Mark as Processing' + Cancel only", ($hasNext ? "Mark as Processing shown" : "missing") . ($noSkip ? "; no skip buttons" : "; SKIP BUTTONS SHOWN"), $hasNext && $noSkip);

$t = $staff->csrf("/customer-order/staff/view_order.php?id=$newId");
$t0 = microtime(true);
$r = $staff->post("/customer-order/staff/change_status.php", ["csrf" => $t, "order_id" => $newId, "to" => "Processing"]);
$ms = round((microtime(true) - $t0) * 1000);
$st = $pdo->query("SELECT order_status FROM customer_order WHERE order_id = $newId")->fetchColumn();
check("TC-U05", "R6", "Usability", "Update status with the one-click button", order_code($newId) . " → Processing",
    "Status changed (system time well under 30 s)", "Status $st; server time {$ms} ms", $st === "Processing");

$body = $staff->get("/customer-order/staff/update_order.php?id=$newId")["body"];
preg_match('/<select id="order_status".*?<\/select>/s', $body, $sel);
preg_match_all('/<option[^>]*>([^<]+)<\/option>/', $sel[0] ?? "", $opts);
$opts = $opts[1];
check("TC-U06", "R6,R2", "Usability", "Edit form only lists allowed statuses", "Edit page of a Processing order",
    "Processing, Packed, Cancelled", implode(", ", $opts), $opts === ["Processing", "Packed", "Cancelled"]);

$locked = str_contains($body, "cannot be changed after the order is processed") && str_contains($body, "const itemsLocked = true");
check("TC-U07", "R6,R1", "Usability", "Products are read-only after processing, with an explanation", "Edit page of a Processing order",
    "Message shown; product fields disabled", $locked ? "Message shown; fields locked" : "Not locked", $locked);

finish("web");
