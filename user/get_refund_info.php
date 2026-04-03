<?php
session_start();

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/db_connect.php';

$mem_id  = intval($_GET["mem_id"] ?? ($_SESSION["mem_id"] ?? 0));
$cour_id = intval($_GET["cour_id"] ?? 0);

if (!$mem_id || !$cour_id) {
    echo json_encode(["error" => "缺少必要參數"]);
    exit;
}

/* 1️⃣ 取得課程資料 */
$sql = "SELECT cour_name, cour_price, cour_total_sessions 
        FROM course 
        WHERE cour_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$cour_id]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    echo json_encode(["error" => "課程不存在"]);
    exit;
}

/* 2️⃣ 計算已上堂數（學生簽到） */
$sql = "SELECT COUNT(*) 
        FROM student_attendance 
        WHERE mem_id = ? AND cour_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$mem_id, $cour_id]);
$attended = (int)$stmt->fetchColumn();

/* 3️⃣ 剩餘堂數 */
$total_sessions = (int)$course["cour_total_sessions"];
$remaining = max($total_sessions - $attended, 0);

/* 4️⃣ 回傳 */
echo json_encode([
    "name"           => $course["cour_name"],
    "price"          => (int)$course["cour_price"],
    "total_sessions" => $total_sessions,
    "attended"       => $attended,
    "remaining"      => $remaining
], JSON_UNESCAPED_UNICODE);

