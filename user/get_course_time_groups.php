<?php
require_once __DIR__ . '/db_connect.php';

$cour_id = $_GET['cour_id'] ?? 0;
if (!$cour_id) {
    echo json_encode([]);
    exit;
}

// 抓所有時段
$stmt = $pdo->prepare("
    SELECT *
    FROM course_time
    WHERE cour_id = ?
    ORDER BY course_ti_date ASC
");
$stmt->execute([$cour_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$rows) {
    echo json_encode([]);
    exit;
}

$groups = [];
foreach ($rows as $r) {
    $key = $r['course_ti_week'] . '_' . $r['course_ti_start_time'] . '_' . $r['course_ti_end_time'] . '_' . $r['tea_id'] . '_' . $r['pla_id'];
    $groups[$key][] = $r;
}

$weekMap = ['日','一','二','三','四','五','六'];

$result = [];

foreach ($groups as $group) {
    $first = $group[0];
    $last = end($group);

    // 老師
    $stmt = $pdo->prepare("SELECT tea_name FROM teacher WHERE tea_id = ?");
    $stmt->execute([$first['tea_id']]);
    $teacher = $stmt->fetchColumn() ?: "未設定";

    // 地點
    $stmt = $pdo->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ?");
    $stmt->execute([$first['pla_id']]);
    $place = $stmt->fetchColumn() ?: "未設定";

    $result[] = [
        "group_id" => $first['course_ti_id'],
        "week" => $weekMap[$first['course_ti_week']],
        "time" => substr($first['course_ti_start_time'], 0, 5) . "–" . substr($first['course_ti_end_time'], 0, 5),
        "teacher" => $teacher,
        "place" => $place,
        "start" => $first['course_ti_date'],
        "end" => $last['course_ti_date'],
        "count" => count($group)
    ];
}

echo json_encode($result);
