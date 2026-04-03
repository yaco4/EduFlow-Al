<?php
require_once("db_config.php");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $man_id = intval($_POST["man_id"]);
    $new_password = trim($_POST["new_password"]);

    if ($man_id > 0 && !empty($new_password)) {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE manager SET man_password = ? WHERE man_id = ?");
        $stmt->bind_param("si", $hashed_password, $man_id);
        $stmt->execute();
        $stmt->close();

        echo "<script>alert('密碼修改成功！'); window.location.href='assign_role.php';</script>";
    } else {
        echo "<script>alert('請輸入有效的密碼！'); history.back();</script>";
    }
}
?>
