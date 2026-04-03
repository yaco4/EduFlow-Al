<?php
header('Content-Type: application/json; charset=utf-8');
require_once('db_connect.php');

// 建議設定連線編碼（若 db_connect.php 尚未設定）
if ($conn instanceof mysqli) {
    $conn->set_charset("utf8mb4");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name     = trim($_POST["name"] ?? "");
    $capacity = intval($_POST["capacity"] ?? 0);
    $status   = $_POST["status"] ?? 0;

    // 基本欄位檢查
    if ($name === "" || $capacity <= 0) {
        echo json_encode([
            "status"  => "error",
            "message" => "資料不完整或格式錯誤"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 狀態轉換（中文轉數字）－移除 match，改用 if / else，相容 PHP 7
    if (!is_numeric($status)) {
        if ($status === "🟢可借用") {
            $status = 0;
        } elseif ($status === "⚠️維修中") {
            $status = 1;
        } elseif ($status === "🔴使用中") {
            $status = 2;
        } else {
            $status = 0; // 預設值
        }
    } else {
        $status = intval($status);
    }

    // 檢查是否重複名稱
    $check_sql = "SELECT COUNT(*) AS count FROM place WHERE pla_pace_name = ?";
    $stmt = $conn->prepare($check_sql);
    if (!$stmt) {
        echo json_encode([
            "status"  => "error",
            "message" => "預備查詢失敗：" . $conn->error
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt->bind_param("s", $name);
    $stmt->execute();
    $result = $stmt->get_result();
    $row    = $result->fetch_assoc();
    $stmt->close();

    if ($row['count'] > 0) {
        echo json_encode([
            "status"  => "error",
            "message" => "地點名稱已存在，請使用其他名稱！"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 寫入資料庫
    $sql = "INSERT INTO place (pla_pace_name, pla_capacity, pla_state) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode([
            "status"  => "error",
            "message" => "預備新增失敗：" . $conn->error
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt->bind_param("sii", $name, $capacity, $status);

    if ($stmt->execute()) {
        // mysqli_stmt 也有 insert_id，或可用 $conn->insert_id
        $last_id = $stmt->insert_id ?: $conn->insert_id;
        echo json_encode([
            "status" => "success",
            "id"     => $last_id
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            "status"  => "error",
            "message" => $stmt->error
        ], JSON_UNESCAPED_UNICODE);
    }

    $stmt->close();
}

$conn->close();
?>
