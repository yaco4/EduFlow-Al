<?php
require_once('db_connect.php');
$conn->set_charset("utf8mb4");

// 檢查連線是否成功
if ($conn->connect_error) {
    die("連線失敗：" . $conn->connect_error);
}

// 確保是 POST 請求且有 ID 傳遞
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["id"])) {
    $id = intval($_POST["id"]); // 轉換為整數以防止 SQL Injection
    $sql = "DELETE FROM place WHERE pla_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo "success";
    } else {
        echo "error";
    }

    $stmt->close();
}

$conn->close();
?>
