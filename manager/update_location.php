<?php
header('Content-Type: application/json');
require_once('db_connect.php');

if ($conn->connect_error) {
    echo json_encode(["status" => "error", "message" => "資料庫連線失敗：" . $conn->connect_error]);
    exit;
}

error_log("🔍 收到的 POST 數據: " . json_encode($_POST));

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["id"], $_POST["name"], $_POST["capacity"], $_POST["status"])) {
        error_log("❌ 缺少必要參數");
        echo json_encode(["status" => "error", "message" => "缺少必要參數"]);
        exit;
    }

    $id = intval($_POST["id"]);
    $name = trim($_POST["name"]);
    $capacity = intval($_POST["capacity"]);
    $status = trim($_POST["status"]);

    if ($name === "") {
        echo json_encode(["status" => "error", "message" => "地點名稱不能為空"]);
        exit;
    }

    if ($capacity <= 0) {
        echo json_encode(["status" => "error", "message" => "容納人數必須是正整數"]);
        exit;
    }

    $statusMap = ["🟢可借用" => 0, "⚠️維修中" => 1, "🔴使用中" => 2];
    if (isset($statusMap[$status])) {
        $status = $statusMap[$status];
    } else {
        $status = intval($status);
        if (!in_array($status, [0, 1, 2])) {
            echo json_encode(["status" => "error", "message" => "狀態必須為 0、1 或 2"]);
            exit;
        }
    }

    $sql = "UPDATE place SET pla_pace_name = ?, pla_capacity = ?, pla_state = ? WHERE pla_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("siii", $name, $capacity, $status, $id);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success"]);
    } else {
        error_log("❌ SQL 執行錯誤: " . $stmt->error);
        echo json_encode(["status" => "error", "message" => "更新失敗：" . $stmt->error]);
    }

    $stmt->close();
}

$conn->close();
?>
