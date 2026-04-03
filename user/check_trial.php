<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connect.php';

// 取得 POST 參數
$mem_id = isset($_POST['mem_id']) ? intval($_POST['mem_id']) : 0;
$cour_id = isset($_POST['cour_id']) ? intval($_POST['cour_id']) : 0;

if ($mem_id === 0 || $cour_id === 0) {
    echo json_encode(["success" => false, "message" => "缺少必要參數"]);
    exit;
}

// 撈會員 trial 狀態
$stmt = $conn->prepare("SELECT mem_is_trial FROM member WHERE mem_id = ?");
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$result = $stmt->get_result();
$member = $result->fetch_assoc();
$mem_is_trial = $member['mem_is_trial'] ?? 1; // 預設已完成

// 撈課程提醒設定
$stmt = $conn->prepare("SELECT cour_trial_remind FROM course WHERE cour_id = ?");
$stmt->bind_param("i", $cour_id);
$stmt->execute();
$result = $stmt->get_result();
$course = $result->fetch_assoc();
$cour_trial_remind = $course['cour_trial_remind'] ?? 1; // 預設不提醒

$showModal = ($cour_trial_remind == 0 && $mem_is_trial == 0);

echo json_encode([
    "success" => true,
    "showModal" => $showModal,
    "message" => $showModal ? "尚未參加體驗課" : "可直接加入購物車"
]);
