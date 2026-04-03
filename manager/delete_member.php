<?php
header('Content-Type: application/json');
require_once('db_connect.php');

// 取得 POST 資料
$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['id'])) {
    $member_id = $data['id'];

    try {

        $sql = "DELETE FROM member WHERE mem_id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $member_id, PDO::PARAM_INT);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => '會員資料已刪除']);
        } else {
            echo json_encode(['status' => 'error', 'message' => '刪除失敗']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => '資料庫錯誤: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => '缺少會員 ID']);
}
?>
