<?php
require_once 'db_connect.php';

$data = json_decode(file_get_contents('php://input'), true);

$tea_id = $data['tea_id'] ?? 0;
$tea_name = $data['tea_name'] ?? '';
$type = $data['type'] ?? '';

if (!$tea_id || !$tea_name || !in_array($type, ['signin', 'signout'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => '資料不完整']);
    exit;
}

// 查詢並驗證老師資料
$stmt = $pdo->prepare("SELECT tea_account_number, tea_name FROM teacher WHERE tea_id = ?");
$stmt->execute([$tea_id]);
$teacher = $stmt->fetch();

if (!$teacher || $teacher['tea_name'] !== $tea_name) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => '查無符合老師資料']);
    exit;
}

$username = $teacher['tea_account_number']; // 用來寫入 teacher_attendance

// 執行簽到或簽退
if ($type === 'signin') {
    $stmt = $pdo->prepare("INSERT INTO teacher_attendance (tea_att_username, tea_att_sign_in_time) VALUES (?, NOW())");
    $stmt->execute([$username]);
} elseif ($type === 'signout') {
    $stmt = $pdo->prepare("UPDATE teacher_attendance 
                           SET tea_att_sign_out_time = NOW()
                           WHERE tea_att_username = ? AND tea_att_sign_out_time IS NULL 
                           ORDER BY tea_att_sign_in_time DESC LIMIT 1");
    $stmt->execute([$username]);
}

echo json_encode(['status' => 'success']);



?>
