<?php
session_start();

if (!isset($_SESSION['is_admin'])) {
    // 添加調試日誌
    error_log("Admin check failed: is_admin not set in session");
    header("Location: login.php");
    exit();
}

if ($_SESSION['is_admin'] !== true) {
    // 添加調試日誌
    error_log("Admin check failed: is_admin is not true");
    header("Location: login.php");
    exit();
}
?>