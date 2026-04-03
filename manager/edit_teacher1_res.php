<?php
header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'db_connect.php';

$tea_id = $_POST['tea_id'] ?? null;
if (!$tea_id) {
    echo json_encode(['success' => false, 'message' => '缺少老師ID']);
    exit;
}

$tea_name = trim($_POST['tea_name'] ?? '');
$tea_gender = isset($_POST['tea_gender']) ? (int)$_POST['tea_gender'] : 0;
$tea_contact_number = trim($_POST['tea_contact_number'] ?? '');
$tea_account_number = trim($_POST['tea_account_number'] ?? '');
$tea_line_id = trim($_POST['tea_line_id'] ?? '');
$tea_introduction = trim($_POST['tea_introduction'] ?? '');
$tea_state = isset($_POST['tea_state']) ? (int)$_POST['tea_state'] : null;
$tea_resignationdate = $_POST['tea_resignationdate'] ?? null;
$tea_joining_date = $_POST['tea_joining_date'] ?? null;
$tea_password = $_POST['tea_password'] ?? ''; // 密碼（編輯可選填）

// === server-side 必填驗證 ===
if (!$tea_name) {
    echo json_encode(['success' => false, 'message' => '老師姓名為必填']);
    exit;
}
if (!$tea_account_number) {
    echo json_encode(['success' => false, 'message' => '帳號為必填']);
    exit;
}
// 若後端收到入職日期，檢查格式
if ($tea_joining_date !== null && $tea_joining_date !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tea_joining_date)) {
        echo json_encode(['success' => false, 'message' => '入職日期格式錯誤']);
        exit;
    }
}
// 若收到離職日期，檢查格式
if ($tea_resignationdate !== null && $tea_resignationdate !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tea_resignationdate)) {
        echo json_encode(['success' => false, 'message' => '離職日期格式錯誤']);
        exit;
    }
}

// ---------- 處理圖片 ----------
$image_path = null;
if (!empty($_FILES['tea_image']['name'])) {
    $target_dir = "uploads/teachers/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);

    $ext = pathinfo($_FILES['tea_image']['name'], PATHINFO_EXTENSION);
    $new_file = 'teacher_' . uniqid() . '.' . $ext;
    $target_file = $target_dir . $new_file;

    if (move_uploaded_file($_FILES['tea_image']['tmp_name'], $target_file)) {
        $image_path = $target_file;
    } else {
        echo json_encode(['success' => false, 'message' => '圖片上傳失敗']);
        exit;
    }
}

// ---------- 組合更新欄位 ----------
$fields = "tea_name=?, tea_gender=?, tea_contact_number=?, tea_account_number=?, tea_line_id=?, tea_introduction=?";
$types = "sissss";
$params = [$tea_name, $tea_gender, $tea_contact_number, $tea_account_number, $tea_line_id, $tea_introduction];

// 若後端有收到加入日期，將其加入更新欄位
if ($tea_joining_date !== null) {
    $fields .= ", tea_joining_date=?";
    $types .= "s";
    $params[] = $tea_joining_date;
}

if ($tea_state !== null) {
    $fields .= ", tea_state=?";
    $types .= "i";
    $params[] = $tea_state;
}

if ($tea_resignationdate !== null) {
    $fields .= ", tea_resignation_date=?";
    $types .= "s";
    $params[] = $tea_resignationdate;
}

if ($image_path !== null) {
    $fields .= ", tea_image=?";
    $types .= "s";
    $params[] = $image_path;
}

// ✅ 若密碼欄位有輸入值才更新（避免空白覆蓋）
if (!empty($tea_password)) {
    $fields .= ", tea_password=?";
    $types .= "s";
    $params[] = password_hash($tea_password, PASSWORD_DEFAULT);
}

$params[] = $tea_id;
$types .= "i";

// ---------- 執行 SQL ----------
$sql = "UPDATE teacher SET $fields WHERE tea_id=?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'SQL準備失敗：' . $conn->error]);
    exit;
}

$stmt->bind_param($types, ...$params);
if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => '老師資料已更新']);
} else {
    echo json_encode(['success' => false, 'message' => '更新失敗：' . $stmt->error]);
}

$stmt->close();
$conn->close();
?>
