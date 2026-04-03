<?php
header("Content-Type: application/json");

// 資料庫連線
require_once('db_connect.php');

// 讀取 JSON 輸入
$data = json_decode(file_get_contents("php://input"), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(["error" => "無效的 JSON 格式"]);
    exit;
}

// 資料擷取
$tea_id = $data["tea_id"] ?? null;
$tea_name = $data["tea_name"] ?? "";
$tea_gender = $data["tea_gender"] ?? "";
$tea_contact_number = $data["tea_contact_number"] ?? "";
$tea_line_id = $data["tea_line_id"] ?? null;
$tea_account_number = $data["tea_account_number"] ?? "";
$tea_password = $data["tea_password"] ?? "";
$tea_state = $data["tea_state"] ?? 0;
$tea_joining_date = $data["tea_joining_date"] ?? "";
$tea_resignation_date = $data["tea_resignation_date"] ?? null;
// 處理空的離職日期：將空字串或 0000-00-00 轉為 NULL
if (empty($tea_resignation_date) || $tea_resignation_date === '0000-00-00') {
    $tea_resignation_date = null;
}

if (!$tea_id || !$tea_name || !$tea_contact_number || !$tea_account_number || !$tea_password || !$tea_joining_date) {
    http_response_code(400);
    echo json_encode(["error" => "請填寫所有必要欄位"]);
    exit;
}

$sql = "UPDATE teacher SET 
    tea_name = ?, 
    tea_gender = ?, 
    tea_contact_number = ?, 
    tea_line_id = ?, 
    tea_account_number = ?, 
    tea_password = ?, 
    tea_state = ?, 
    tea_joining_date = ?, 
    tea_resignation_date = ?
    WHERE tea_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param(
    "sissssissi", 
    $tea_name, 
    $tea_gender, 
    $tea_contact_number, 
    $tea_line_id, 
    $tea_account_number, 
    $tea_password, 
    $tea_state, 
    $tea_joining_date, 
    $tea_resignation_date, 
    $tea_id
);

if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    http_response_code(500);
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
