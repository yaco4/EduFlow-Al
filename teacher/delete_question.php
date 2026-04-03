<?php
require_once 'db_connect.php';

if ($conn->connect_error) {
    die("連線失敗：" . $conn->connect_error);
}

$que_id = isset($_GET['que_id']) ? intval($_GET['que_id']) : 0;
if ($que_id <= 0) {
    die("錯誤：無效的問題ID");
}

// 刪除該問題的選項
$conn->query("DELETE FROM Options WHERE que_id=$que_id");

// 刪除該問題
if ($conn->query("DELETE FROM Questions WHERE que_id=$que_id") === TRUE) {
    echo "<script>alert('刪除成功'); window.location.href='teacher_courses_res.php';</script>";
} else {
    echo "刪除失敗：" . $conn->error;
}

$conn->close();
?>
