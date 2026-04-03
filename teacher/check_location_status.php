<?php
header('Content-Type: application/json');

require_once 'db_connect.php';

// 獲取參數
$location = $_GET['location'] ?? '';
$date = $_GET['date'] ?? '';
$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';
$exclude_id = $_GET['exclude_id'] ?? null;

if (empty($location) || empty($date) || empty($start) || empty($end)) {
    echo json_encode(['available' => false, 'message' => '請填寫完整資訊']);
    exit;
}

// 檢查地點狀態
$location_status_sql = "SELECT pla_state FROM place WHERE pla_pace_name = ?";
$stmt = $conn->prepare($location_status_sql);
$stmt->bind_param("s", $location);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['available' => false, 'message' => '地點不存在']);
    exit;
}

$location_status = $result->fetch_assoc()['pla_state'];
if ($location_status == 1) {
    echo json_encode(['available' => false, 'message' => '地點維修中，不可借用']);
    exit;
}

// 檢查時間衝突
$sql = "SELECT la.loc_app_name, la.loc_app_start_time, la.loc_app_end_time 
        FROM location_applications la
        WHERE la.loc_app_location_name = ?
        AND la.loc_app_date = ?
        AND la.loc_app_status = 1  // 只檢查已核准的申請
        AND (
            (? BETWEEN la.loc_app_start_time AND la.loc_app_end_time) 
            OR (? BETWEEN la.loc_app_start_time AND la.loc_app_end_time)
            OR (la.loc_app_start_time BETWEEN ? AND ?)
            OR (la.loc_app_end_time BETWEEN ? AND ?)
        )";
        
if ($exclude_id) {
    $sql .= " AND la.loc_app_id != ?";
}

$stmt = $conn->prepare($sql);

if ($exclude_id) {
    $stmt->bind_param("ssssssssi", $location, $date, $start, $end, $start, $end, $start, $end, $exclude_id);
} else {
    $stmt->bind_param("ssssssss", $location, $date, $start, $end, $start, $end, $start, $end);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $conflict = $result->fetch_assoc();
    $message = '該時段已被 ' . $conflict['loc_app_name'] . ' 預約 (' . 
               substr($conflict['loc_app_start_time'], 0, 5) . ' - ' . 
               substr($conflict['loc_app_end_time'], 0, 5) . ')';
    echo json_encode(['available' => false, 'message' => $message]);
} else {
    echo json_encode(['available' => true, 'message' => '時間可用']);
}

$conn->close();
?>