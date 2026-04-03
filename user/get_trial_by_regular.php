<?php
// get_trial_by_regular.php
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once __DIR__ . '/db_connect.php';

$mysqli = $conn;
$mysqli->set_charset("utf8mb4");
date_default_timezone_set('Asia/Taipei');

$cour_id = isset($_GET['cour_id']) ? (int)$_GET['cour_id'] : 0;
if (!$cour_id) {
    echo json_encode(['success' => false, 'message' => 'missing cour_id'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1) 找對應體驗課（體驗課 cour_is_trial=1 且 cour_related_course_id=正課id）
$stmt = $mysqli->prepare("
    SELECT c.*
    FROM course c
    WHERE c.cour_is_trial = 1
      AND c.cour_related_course_id = ?
      AND c.cour_state = 0
    LIMIT 1
");
$stmt->bind_param("i", $cour_id);
$stmt->execute();
$res = $stmt->get_result();
$trial = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$trial) {
    echo json_encode([
        'success'   => true,
        'has_trial' => false,
        'trial'     => null,
        'next_time' => null
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$trial_id = (int)$trial['cour_id'];
$today = date('Y-m-d');

// 2) 找該體驗課「今天(含)以後」最近一筆時段，JOIN 老師/地點
$stmt2 = $mysqli->prepare("
    SELECT
        ct.course_ti_id,
        ct.course_ti_date,
        ct.course_ti_week,
        ct.course_ti_start_time,
        ct.course_ti_end_time,
        ct.tea_id,
        ct.pla_id,

        t.tea_name,
        p.pla_pace_name AS place_name
    FROM course_time ct
    LEFT JOIN teacher t ON t.tea_id = ct.tea_id
    LEFT JOIN place   p ON p.pla_id = ct.pla_id
    WHERE ct.cour_id = ?
      AND ct.course_ti_date >= ?
    ORDER BY ct.course_ti_date ASC, ct.course_ti_start_time ASC
    LIMIT 1
");
$stmt2->bind_param("is", $trial_id, $today);
$stmt2->execute();
$res2 = $stmt2->get_result();
$next_time = $res2 ? $res2->fetch_assoc() : null;
$stmt2->close();

echo json_encode([
    'success'   => true,
    'has_trial' => true,
    'trial'     => $trial,
    'next_time' => $next_time
], JSON_UNESCAPED_UNICODE);
