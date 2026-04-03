<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("db_config.php");

$man_id = $_SESSION['man_id'] ?? null;
$old = $_POST['old_password'] ?? '';
$new = $_POST['new_password'] ?? '';

if (!$man_id) {
    echo "<script>alert('未登入或 session 遺失'); history.back();</script>";
    exit;
}

// 取得資料庫中目前密碼
$stmt = $conn->prepare("SELECT man_password FROM manager WHERE man_id = ?");
$stmt->bind_param("i", $man_id);
$stmt->execute();
$stmt->bind_result($hash);
$stmt->fetch();
$stmt->close();

// ✅ 同時支援加密與明碼檢查
if (!password_verify($old, $hash) && $old !== $hash) {
    echo "<script>alert('舊密碼錯誤'); history.back();</script>";
    exit;
}

// 更新為加密密碼
$new_hash = password_hash($new, PASSWORD_DEFAULT);
$update = $conn->prepare("UPDATE manager SET man_password = ? WHERE man_id = ?");
$update->bind_param("si", $new_hash, $man_id);

if ($update->execute()) {
    echo "
    <script>
        alert('密碼更新成功！請重新登入。');
        window.location.href='logout.php';
    </script>";
} else {
    echo "<script>alert('密碼更新失敗，請稍後再試'); history.back();</script>";
}
?>
