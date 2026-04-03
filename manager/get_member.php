<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');
require_once 'db_connect.php';

try {
    $sql = "SELECT mem_id, mem_student_name, mem_parent_name, mem_gender, mem_contact_number, mem_account_number, mem_state FROM member";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($members, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    echo json_encode([
        'error' => true,
        'message' => '資料查詢失敗：' . $e->getMessage()
    ]);
}
