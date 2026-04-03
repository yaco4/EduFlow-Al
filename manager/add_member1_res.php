<?php
require_once('db_connect.php');

// 取得 POST 資料
$mem_student_name = $_POST["mem_student_name"] ?? null;
$mem_parent_name = $_POST["mem_parent_name"] ?? null;
$mem_gender = $_POST["mem_gender"] ?? null;
$mem_contact_number = $_POST["mem_contact_number"] ?? null;
$mem_account_number = $_POST["mem_account_number"] ?? null;
$mem_password = $_POST["mem_password"] ?? null;
$mem_state = $_POST["mem_state"] ?? null;

// 密碼加密 - 必須啟用
if (!empty($mem_password)) {
    $mem_password = password_hash($mem_password, PASSWORD_DEFAULT);
} else {
    // 如果沒有提供密碼，設定預設密碼
    $mem_password = password_hash('123456', PASSWORD_DEFAULT);
}

// 準備 SQL
$insert_sql = "INSERT INTO member (mem_student_name, mem_parent_name, mem_gender, mem_contact_number, mem_account_number, mem_password, mem_state)
               VALUES (?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($insert_sql);
$stmt->bind_param("ssssssi", $mem_student_name, $mem_parent_name, $mem_gender, $mem_contact_number, $mem_account_number, $mem_password, $mem_state);


// ✅ 檢查帳號是否重複
$check_sql = "SELECT * FROM member WHERE mem_account_number = ?";
$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("s", $mem_account_number);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows > 0) {
    echo "<script>
        alert('帳號已存在，請使用其他帳號。');
        history.back(); // 回上一頁
    </script>";
    exit;
}

// ✅ 執行新增資料
$insert_sql = "INSERT INTO member (mem_student_name, mem_parent_name, mem_gender, mem_contact_number, mem_account_number, mem_password, mem_state) 
               VALUES (?, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($insert_sql);
$stmt->bind_param("ssssssi",
  $mem_student_name,
  $mem_parent_name,
  $mem_gender,          
  $mem_contact_number,
  $mem_account_number,
  $mem_password,
  $mem_state
);


if ($stmt->execute()) {
    echo "<script>
        alert('新增會員成功！');
        window.location.href = 'member.php'; // ✅ 自動跳轉
    </script>";
} else {
    echo "新增失敗：" . $stmt->error;
}

// 關閉連線
$stmt->close();
$check_stmt->close();
$conn->close();
?>
