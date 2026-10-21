<?php require_once __DIR__ . "/includes/auth.php"; go(user() ? "/dashboard.php" : "/auth/login.php");
