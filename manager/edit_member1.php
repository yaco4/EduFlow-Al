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
$mem_id = $data["mem_id"] ?? null;
$mem_student_name = trim($data["mem_student_name"] ?? "");
$mem_parent_name = trim($data["mem_parent_name"] ?? "");
$mem_gender = isset($data["mem_gender"]) ? (int)$data["mem_gender"] : 0;
$mem_contact_number = trim($data["mem_contact_number"] ?? "");
$mem_account_number = trim($data["mem_account_number"] ?? "");
$mem_password = $data["mem_password"] ?? "";
$mem_state = isset($data["mem_state"]) ? (int)$data["mem_state"] : 0;

// 必填欄位檢查（編輯時密碼為選填）
if (!$mem_id || !$mem_student_name || !$mem_contact_number || !$mem_account_number) {
    http_response_code(400);
    echo json_encode(["error" => "請填寫所有必要欄位"]);
    exit;
}

// 開始組合可變更新欄位
$fields = "mem_student_name = ?, mem_parent_name = ?, mem_gender = ?, mem_contact_number = ?, mem_account_number = ?";
$types = "ssiss"; // s: student_name, s: parent_name, i: gender, s: contact, s: account
$params = [$mem_student_name, $mem_parent_name, $mem_gender, $mem_contact_number, $mem_account_number];

// 若有輸入密碼，則加密後一併更新
if ($mem_password !== null && $mem_password !== '') {
    $fields .= ", mem_password = ?";
    $types .= "s";
    $params[] = password_hash($mem_password, PASSWORD_DEFAULT);
}

// 最後加入狀態欄位
$fields .= ", mem_state = ?";
$types .= "i";
$params[] = $mem_state;

// mem_id 為條件（整數）
$params[] = $mem_id;
$types .= "i";

$sql = "UPDATE member SET $fields WHERE mem_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["error" => "SQL 準備失敗：" . $conn->error]);
    exit;
}

$stmt->bind_param($types, ...$params);
if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    http_response_code(500);
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
