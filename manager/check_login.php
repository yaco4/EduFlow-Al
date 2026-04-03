<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ 改這裡，只檢查 man_id 是否存在
if (!isset($_SESSION['man_id'])) {
    header("Location: login.php");
    exit;
}
?>
