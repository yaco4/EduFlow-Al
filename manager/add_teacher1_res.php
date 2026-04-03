<?php 
header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_connect.php';

// 取得 POST 資料
$cname = trim($_POST['cname'] ?? '');
$gender = (int)($_POST['gender'] ?? 0);
$phone = trim($_POST['phone'] ?? '');
$lineid = trim($_POST['lineid'] ?? '');
$acc = trim($_POST['acc'] ?? '');
$pass = trim($_POST['pass'] ?? '');
$state = (int)($_POST['state'] ?? 0);
$joiningdate = $_POST['joiningdate'] ?? '';
$resignationdate = $_POST['resignationdate'] ?? '';
$introduction = trim($_POST['bio'] ?? '');

// === 1️⃣ 必填欄位檢查 ===
if (!$cname || !$acc || !$pass || !$joiningdate) {
    echo json_encode(['success'=>false,'message'=>'必填欄位未填寫']); 
    exit;
}

// === 2️⃣ 日期格式檢查 ===
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $joiningdate)) {
    echo json_encode(['success'=>false,'message'=>'入職日期格式錯誤']); exit;
}
if ($resignationdate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $resignationdate)) {
    echo json_encode(['success'=>false,'message'=>'離職日期格式錯誤']); exit;
}

// === 3️⃣ 帳號是否已存在檢查 ===
$check_sql = "SELECT tea_id FROM teacher WHERE tea_account_number = ?";
$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("s", $acc);
$check_stmt->execute();
$check_stmt->store_result();
if ($check_stmt->num_rows > 0) {
    echo json_encode(['success'=>false,'message'=>'帳號已存在，請使用其他帳號']); 
    exit;
}
$check_stmt->close();

// === 4️⃣ 密碼加密 ===
$pass_hashed = password_hash($pass, PASSWORD_DEFAULT);

// === 5️⃣ 處理頭像上傳 ===
$image_path = null;
if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = "uploads/teachers/";
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);

    $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
    $filename = "teacher_" . uniqid() . "." . $ext;
    $image_path = $upload_dir . $filename;

    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $image_path)) {
        echo json_encode(['success'=>false,'message'=>'頭像上傳失敗']);
        exit;
    }
}


// === 6️⃣ SQL 新增老師 ===
$fields = "tea_name, tea_gender, tea_contact_number, tea_line_id, tea_account_number, tea_password, tea_state, tea_joining_date, tea_resignation_date, tea_introduction";
$placeholders = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?";
$params = [$cname, $gender, $phone, $lineid, $acc, $pass_hashed, $state, $joiningdate, $resignationdate ?: null, $introduction];
$types = "sissssisss";

if ($image_path) {
    $fields .= ", tea_image";
    $placeholders .= ", ?";
    $types .= "s";
    $params[] = $image_path;
}

$sql = "INSERT INTO teacher ($fields) VALUES ($placeholders)";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success'=>false,'message'=>'SQL準備失敗：'.$conn->error]); exit;
}

// 綁定參數並執行
$stmt->bind_param($types, ...$params);
if ($stmt->execute()) {
    echo json_encode(['success'=>true,'message'=>'✅ 老師新增成功']);
} else {
    echo json_encode(['success'=>false,'message'=>'SQL執行失敗：'.$stmt->error]);
}

$stmt->close();
$conn->close();
?>
