<?php
header('Content-Type: application/json; charset=utf-8');

require_once('db_connect.php');

// 確保連線物件存在
if (!isset($conn) || !($conn instanceof mysqli)) {
    echo json_encode([
        "status"  => "error",
        "message" => "資料庫連線物件未正確建立"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$conn->set_charset("utf8mb4");

// 檢查連線是否成功
if ($conn->connect_error) {
    echo json_encode([
        "status"  => "error",
        "message" => "資料庫連線失敗：" . $conn->connect_error
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$sql = "SELECT pla_id, pla_pace_name, pla_capacity, pla_state FROM place";
$result = $conn->query($sql);

// 檢查查詢是否成功
if ($result === false) {
    echo json_encode([
        "status"  => "error",
        "message" => "查詢失敗：" . $conn->error
    ], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$locations = [];

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {

        // 將 match 改為 switch，提高版本相容性
        $state = (int)$row['pla_state'];
        switch ($state) {
            case 0:
                $state_text = "🟢可借用";
                break;
            case 1:
                $state_text = "⚠️維修中";
                break;
            case 2:
                $state_text = "🔴使用中";
                break;
            default:
                $state_text = "未知";
                break;
        }

        $locations[] = [
            "pla_id"          => $row["pla_id"],
            "pla_pace_name"   => $row["pla_pace_name"],
            "pla_capacity"    => $row["pla_capacity"],
            "pla_state"       => $row["pla_state"],
            "pla_state_text"  => $state_text
        ];
    }
}

echo json_encode($locations, JSON_UNESCAPED_UNICODE);
$conn->close();
