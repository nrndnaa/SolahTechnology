<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../customer-order/order_rules.php";
require_once __DIR__ . "/../includes/layout.php";

/*
 * CF-3 (T10 Change Credential Settings): a staff member forgot the password.
 * The admin sets a temporary password; the staff must change it at the next login.
 * The old password is never shown because only its hash is stored (T7).
 */
order_require_role("admin");

$done = null;
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    order_check_csrf();
    $uid = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);

    $st = $pdo->prepare("SELECT user_id, user_name FROM `user` WHERE user_id = ? AND user_role = 'staff'");
    $st->execute([$uid ?: 0]);
    $target = $st->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        $error = "Staff account not found.";
    } else {
        // Temporary password: 4 letters + 6 digits, shown only once on this screen
        $temp = "Temp" . random_int(100000, 999999);
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE `user` SET user_password = ? WHERE user_id = ?")
            ->execute([password_hash($temp, PASSWORD_DEFAULT), $target["user_id"]]);
        $pdo->prepare("DELETE FROM order_password_reset WHERE user_id = ?")->execute([$target["user_id"]]);
        $pdo->prepare("INSERT INTO order_password_reset (user_id, must_change) VALUES (?, 1)")->execute([$target["user_id"]]);
        $pdo->commit();
        $done = ["name" => $target["user_name"], "temp" => $temp];
    }
}

$staff = $pdo->query("SELECT u.user_id, u.user_name, u.user_email, COALESCE(r.must_change, 0) AS must_change_password
    FROM `user` u LEFT JOIN order_password_reset r ON r.user_id = u.user_id
    WHERE u.user_role = 'staff' ORDER BY u.user_name")
    ->fetchAll(PDO::FETCH_ASSOC);

page_start("Order fulfilment", "Reset Staff Password", "Give a staff member a temporary password when they forget theirs.");
order_styles();
?>

<?php if ($done): ?>
    <div class="flash" role="status">
        Temporary password for <b><?= e($done["name"]) ?></b>: <code style="font-size:16px"><?= e($done["temp"]) ?></code><br>
        Give it to the staff member in person. They must change it at their next login. It will not be shown again.
    </div>
<?php endif; ?>
<?php if ($error): ?><div class="flash err" role="alert"><?= e($error) ?></div><?php endif; ?>

<section class="panel" style="max-width:760px">
    <div class="ph"><strong>Staff accounts</strong><small><?= count($staff) ?> staff</small></div>
    <div class="wrap">
        <table>
            <thead><tr><th>Username</th><th>Email</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($staff as $s): ?>
                <tr>
                    <td><?= e($s["user_name"]) ?></td>
                    <td><?= e($s["user_email"]) ?></td>
                    <td>
                        <?php if ((int)$s["must_change_password"] === 1): ?>
                            <span class="bdg warn">Must change password</span>
                        <?php else: ?>
                            <span class="bdg ok">Active</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" onsubmit="return confirm('Reset this staff password? The old password will stop working.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$s["user_id"] ?>">
                            <button class="btn" type="submit"><i data-lucide="key-round" style="width:16px;height:16px"></i> Reset password</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<p><a class="btn" href="<?= e(rtrim(BASE, "/") . "/customer-order/admin/index.php") ?>">Back to Customer Orders</a></p>

<?php page_end(); ?>
