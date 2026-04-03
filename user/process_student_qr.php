<?php
// process_student_qr.php

header('Content-Type: application/json');
date_default_timezone_set('Asia/Taipei');

require_once __DIR__ . '/db_connect.php';

// 驗證 QRCode 資料格式
$raw = $_GET['data'] ?? '';
if (!$raw || !str_starts_with($raw, 'SIGNIN:')) {
  echo json_encode(['success' => false, 'message' => '無效的 QRCode 格式']);
  exit;
}

// 拆解 QRCode 字串（格式為 SIGNIN:stu_id=6&stu_name=王小明）
parse_str(str_replace('SIGNIN:', '', $raw), $data);
$stu_id = $data['stu_id'] ?? '';
$stu_name = isset($data['stu_name']) ? urldecode($data['stu_name']) : '';

if (!$stu_id || !$stu_name) {
  echo json_encode(['success' => false, 'message' => '缺少必要資料']);
  exit;
}

// 從 students 表查出 stu_code 和 stu_class
$stmt = $pdo->prepare("SELECT stu_code, stu_class FROM students WHERE stu_id = ?");
$stmt->execute([$stu_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
  echo json_encode(['success' => false, 'message' => '查無此學生']);
  exit;
}

$stu_code = $student['stu_code'];
$stu_class = $student['stu_class'];
$sign_time = date('Y-m-d H:i:s');

// 寫入 student_attendance 表
$insert = $pdo->prepare("
  INSERT INTO student_attendance 
  (stu_code, stu_att_name, stu_att_class, stu_att_sign_in_time, stu_att_sign_out_time)
  VALUES (?, ?, ?, ?, NULL)
");

$insert->execute([$stu_code, $stu_name, $stu_class, $sign_time]);

echo json_encode([
  'success' => true,
  'message' => '簽到成功',
  'stu_code' => $stu_code,
  'stu_class' => $stu_class,
  'stu_name' => $stu_name,
  'sign_time' => $sign_time
]);
