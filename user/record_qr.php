<?php
date_default_timezone_set('Asia/Taipei');
header('Content-Type: application/json');

require_once __DIR__ . '/db_connect.php';

// 讀取 JSON 請求
$data = json_decode(file_get_contents('php://input'), true);
$stu_id = $data['stu_id'] ?? 0;
$stu_name = $data['stu_name'] ?? '';
$type = $data['type'] ?? '';

if (!$stu_id || !$stu_name || !in_array($type, ['signin', 'signout'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => '資料不完整']);
    exit;
}

// 查詢學生資料
$stmt = $pdo->prepare("SELECT stu_code, stu_name, stu_class FROM students WHERE stu_code = ?");
$stmt->execute([$stu_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || $student['stu_name'] !== $stu_name) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => '查無符合學生資料']);
    exit;
}

// 寫入學生簽到或簽退
if ($type === 'signin') {
    $stmt = $pdo->prepare("INSERT INTO student_attendance (stu_code, stu_att_name, stu_att_class, stu_att_sign_in_time)
                           VALUES (?, ?, ?, NOW())");
    $stmt->execute([$stu_id, $stu_name, $student['stu_class']]);
} elseif ($type === 'signout') {
    $stmt = $pdo->prepare("UPDATE student_attendance
                           SET stu_att_sign_out_time = NOW()
                           WHERE stu_code = ? AND stu_att_sign_out_time IS NULL
                           ORDER BY stu_att_sign_in_time DESC LIMIT 1");
    $stmt->execute([$stu_id]);
}

echo json_encode(['status' => 'success', 'message' => '✅ ' . ($type === 'signin' ? '簽到成功' : '簽退成功')]);
?>
