<?php
header('Content-Type: application/json');
$data = json_decode(file_get_contents("php://input"), true);

// 驗證必填欄位
if (
    empty($data['id']) || empty($data['name']) || empty($data['gender']) ||
    empty($data['phone']) || empty($data['lineId']) || empty($data['account']) ||
    empty($data['password']) || empty($data['state']) || empty($data['joinDate'])
) {
    echo json_encode(["status" => "error", "message" => "缺少必要的資料"]);
    exit;
}

// 資料接收
$teacher_id = $data['id'];
$name = $data['name'];
$gender = $data['gender'];
$phone = $data['phone'];
$lineId = $data['lineId'];
$account = $data['account'];
$password = $data['password'];
$state = $data['state'];
$joinDate = $data['joinDate'];
$resignationDate = $data['resignationDate'] ?? null;

require_once('db_connect.php');

try {

    $sql = "UPDATE teacher SET 
        tea_name = :name,
        tea_gender = :gender,
        tea_contact_number = :phone,
        tea_line_id = :lineId,
        tea_account_number = :account,
        tea_password = :password,
        tea_state = :state,
        tea_joining_date = :joinDate,
        tea_resignation = :resignationDate
        WHERE tea_id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $teacher_id, PDO::PARAM_INT);
    $stmt->bindParam(':name', $name);
    $stmt->bindParam(':gender', $gender);
    $stmt->bindParam(':phone', $phone);
    $stmt->bindParam(':lineId', $lineId);
    $stmt->bindParam(':account', $account);
    $stmt->bindParam(':password', $password);
    $stmt->bindParam(':state', $state);
    $stmt->bindParam(':joinDate', $joinDate);
    $stmt->bindParam(':resignationDate', $resignationDate);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "老師資料已更新"]);
    } else {
        echo json_encode(["status" => "error", "message" => "更新失敗"]);
    }
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "資料庫錯誤: " . $e->getMessage()]);
}
?>
