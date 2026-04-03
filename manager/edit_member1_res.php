<?php
// 顯示錯誤
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 資料庫連線
require_once('db_connect.php');

// 工具函式：檢查日期格式
function is_valid_date($date) {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
}

// 接收 POST 資料
$tea_id = $_POST['tea_id'] ?? '';
$cname = trim($_POST['cname'] ?? '');
$gender = $_POST['gender'] ?? '';
$phone = trim($_POST['phone'] ?? '');
$lineid = trim($_POST['lineid'] ?? '');
$acc = trim($_POST['acc'] ?? '');
$pass = trim($_POST['pass'] ?? '');
$state = $_POST['state'] ?? '0';
$joiningdate = $_POST['joiningdate'] ?? '';
$resignationdate = $_POST['resignationdate'] ?? '';

// 欄位基本驗證
if (empty($tea_id) || empty($cname) || empty($phone) || empty($acc) || empty($pass) || empty($joiningdate)) {
    die("❌ 請確認所有必要欄位都有填寫。");
}

// 日期格式驗證
if (!is_valid_date($joiningdate)) {
    die("❌ 入職日期格式錯誤，請使用 YYYY-MM-DD 格式。");
}

if (!empty($resignationdate) && !is_valid_date($resignationdate)) {
    die("❌ 離職日期格式錯誤，請使用 YYYY-MM-DD 格式。");
}

// 若離職日為空，設為 NULL
$resignationdate = $resignationdate === '' ? null : $resignationdate;

// 建立 SQL 更新語句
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

if (!$stmt) {
    die("❌ 資料庫準備語句失敗：" . $conn->error);
}

$stmt->bind_param(
    "sissssissi", 
    $cname, 
    $gender, 
    $phone, 
    $lineid, 
    $acc, 
    $pass, 
    $state, 
    $joiningdate, 
    $resignationdate, 
    $tea_id
);

// 執行並回報結果
if ($stmt->execute()) {
    echo "✅ 修改成功！1 秒後返回教師列表頁面...";
    echo '<meta http-equiv="refresh" content="1;url=teachers.php">';
} else {
    echo "❌ 修改失敗：" . $stmt->error;
}

$stmt->close();
$conn->close();
?>
