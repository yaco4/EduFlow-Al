<?php
header('Content-Type: application/json');

require_once 'db_connect.php';

if ($conn->connect_error) {
    die(json_encode(['error' => '資料庫連線失敗']));
}

$date = $_POST['date'] ?? '';
$start_time = $_POST['start_time'] ?? '';
$end_time = $_POST['end_time'] ?? '';
$start_date = $_POST['start_date'] ?? '';
$selected_days = isset($_POST['selected_days']) ? explode(',', $_POST['selected_days']) : [];
$repeat_interval = $_POST['repeat_interval'] ?? 1;

if ((empty($date) && (empty($start_date) || empty($selected_days))) || empty($start_time) || empty($end_time)) {
    echo json_encode(['error' => '請提供完整的日期和時間資訊']);
    exit;
}

// 查詢所有可用的地點
$sql = "SELECT pla_pace_name, pla_capacity FROM place WHERE pla_state IN (0, 2)";
$result = $conn->query($sql);
$allLocations = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $allLocations[] = $row;
    }
}

// 檢查每個地點在指定時間是否可用
$availableLocations = [];
foreach ($allLocations as $location) {
    $locationName = $location['pla_pace_name'];
    $isAvailable = true;
    
    // 如果是單次預約
    if (!empty($date)) {
        $checkDate = $date;
        $conflictSql = "SELECT COUNT(*) as conflict_count FROM location_applications 
                       WHERE loc_app_location_name = ? 
                       AND loc_app_date = ? 
                       AND loc_app_status = 1
                       AND (
                           (? BETWEEN loc_app_start_time AND loc_app_end_time) 
                           OR (? BETWEEN loc_app_start_time AND loc_app_end_time)
                           OR (loc_app_start_time BETWEEN ? AND ?)
                           OR (loc_app_end_time BETWEEN ? AND ?)
                       )";
        
        $stmt = $conn->prepare($conflictSql);
        $stmt->bind_param("ssssssss", 
            $locationName, $checkDate, 
            $start_time, $end_time,
            $start_time, $end_time,
            $start_time, $end_time);
        $stmt->execute();
        $conflictResult = $stmt->get_result();
        $conflictCount = $conflictResult->fetch_assoc()['conflict_count'];
        
        if ($conflictCount > 0) {
            $isAvailable = false;
        }
    } 
    // 如果是週期性預約
    else {
        $startDate = new DateTime($start_date);
        $endDate = (new DateTime($start_date))->modify('+3 months'); // 檢查未來3個月
        
        // 檢查所有重複日期
        while ($startDate <= $endDate) {
            $currentDayOfWeek = $startDate->format('w'); // 0=日, 1=一, ..., 6=六
            
            if (in_array($currentDayOfWeek, $selected_days)) {
                $checkDate = $startDate->format('Y-m-d');
                
                $conflictSql = "SELECT COUNT(*) as conflict_count FROM location_applications 
                               WHERE loc_app_location_name = ? 
                               AND loc_app_date = ? 
                               AND loc_app_status = 1
                               AND (
                                   (? BETWEEN loc_app_start_time AND loc_app_end_time) 
                                   OR (? BETWEEN loc_app_start_time AND loc_app_end_time)
                                   OR (loc_app_start_time BETWEEN ? AND ?)
                                   OR (loc_app_end_time BETWEEN ? AND ?)
                               )";
                
                $stmt = $conn->prepare($conflictSql);
                $stmt->bind_param("ssssssss", 
                    $locationName, $checkDate, 
                    $start_time, $end_time,
                    $start_time, $end_time,
                    $start_time, $end_time);
                $stmt->execute();
                $conflictResult = $stmt->get_result();
                $conflictCount = $conflictResult->fetch_assoc()['conflict_count'];
                
                if ($conflictCount > 0) {
                    $isAvailable = false;
                    break;
                }
            }
            
            // 根據重複間隔增加天數
            $startDate->modify('+' . $repeat_interval . ' weeks');
        }
    }
    
    if ($isAvailable) {
        $availableLocations[] = $location;
    }
}

$conn->close();

echo json_encode(['availableLocations' => $availableLocations]);
?>