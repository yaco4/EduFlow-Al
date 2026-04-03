<?php
ob_start();
session_start();
require_once "db_connect.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        // 1️⃣ 先檢查帳號是否存在
        $checkStmt = $pdo->prepare("SELECT mem_id FROM member WHERE mem_account_number = ?");
        $checkStmt->execute([$_POST['mem_account_number']]);
        if ($checkStmt->fetch()) {
            die("<script>alert('此帳號已被註冊，請使用其他帳號'); window.history.back();</script>");
        }

        // 2️⃣ 密碼加密
        $hashedPassword = password_hash($_POST['mem_password'], PASSWORD_DEFAULT);

        // 3️⃣ 新增會員資料（包含密碼）
        $stmt = $pdo->prepare("
            INSERT INTO member 
            (mem_parent_name, mem_student_name, mem_contact_number, 
             mem_account_number, mem_password, mem_ID_card, mem_gender, 
             mem_date_of_birth, mem_line_id, mem_registration_date, mem_state) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 0)
        ");

        $stmt->execute([
            $_POST['mem_parent_name'],
            $_POST['mem_student_name'],
            $_POST['mem_contact_number'],
            $_POST['mem_account_number'],
            $hashedPassword, // 加密後的密碼
            $_POST['mem_ID_card'],
            $_POST['mem_gender'],
            $_POST['mem_date_of_birth'],
            $_POST['mem_line_id']
        ]);

        $new_id = $pdo->lastInsertId();

        // 4️⃣ 設定 Session，自動登入
        $_SESSION['mem_id'] = $new_id;
        $_SESSION['mem_parent_name'] = $_POST['mem_parent_name'];
        $_SESSION['mem_account_number'] = $_POST['mem_account_number'];

        header("Location: after_login.php");
        exit;

    } catch (PDOException $e) {
        die("註冊失敗: " . $e->getMessage());
    }
} else {
    header("Location: index.php");
    exit;
}
ob_end_flush();
