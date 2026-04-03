<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_connect.php';

// 檢查時間衝突的函數 (地點)
function checkLocationConflict($conn, $locationName, $date, $startTime, $endTime, $excludeId = null) {
    $sql = "SELECT * FROM location_applications 
            WHERE loc_app_location_name = ? 
            AND loc_app_date = ? 
            AND loc_app_status = 1  -- 只檢查已核准的申請
            AND (
                (? BETWEEN loc_app_start_time AND loc_app_end_time) 
                OR (? BETWEEN loc_app_start_time AND loc_app_end_time)
                OR (loc_app_start_time BETWEEN ? AND ?)
                OR (loc_app_end_time BETWEEN ? AND ?)
            )";
    
    if ($excludeId) {
        $sql .= " AND loc_app_id != ?";
    }
    
    $stmt = $conn->prepare($sql);
    
    if ($excludeId) {
        $stmt->bind_param("ssssssssi", 
            $locationName, $date, 
            $startTime, $endTime,
            $startTime, $endTime,
            $startTime, $endTime,
            $excludeId);
    } else {
        $stmt->bind_param("ssssssss", 
            $locationName, $date, 
            $startTime, $endTime,
            $startTime, $endTime,
            $startTime, $endTime);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // 共用欄位處理
    $name = $_POST['name'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $contact = $_POST['contact_person'] ?? '';
    $reason = $_POST['reason'] ?? '';

    // 基本驗證
    if (empty($name) || empty($phone) || empty($contact) || empty($reason)) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '❌ 請填寫所有必填欄位';
        header("Location: ".$_SERVER['HTTP_REFERER']);
        exit;
    }

    // 電話號碼驗證
    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '❌ 電話號碼必須是10位數字';
        header("Location: ".$_SERVER['HTTP_REFERER']);
        exit;
    }

    // 時間驗證
    if (strtotime($start_time) >= strtotime($end_time)) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '❌ 結束時間必須晚於開始時間';
        header("Location: ".$_SERVER['HTTP_REFERER']);
        exit;
    }

    // 防止SQL注入
    $name = $conn->real_escape_string($name);
    $phone = $conn->real_escape_string($phone);
    $contact = $conn->real_escape_string($contact);
    $reason = $conn->real_escape_string($reason);
    $start_time = $conn->real_escape_string($start_time);
    $end_time = $conn->real_escape_string($end_time);

    // 地點申請處理
    if (isset($_POST['submit_location'])) {
        $location = $_POST['location_name'] ?? '';
        if (empty($location)) {
            $_SESSION['toastType'] = 'error';
            $_SESSION['toastMessage'] = '❌ 請選擇地點';
            header("Location: ".$_SERVER['HTTP_REFERER']);
            exit;
        }
        $location = $conn->real_escape_string($location);

// 從選擇的地點獲取容納人數
$capacitySql = "SELECT pla_capacity FROM place WHERE pla_pace_name = '$location'";
$capacityResult = $conn->query($capacitySql);
if ($capacityResult->num_rows > 0) {
    $capacity = $capacityResult->fetch_assoc()['pla_capacity'];
} else {
    $capacity = 20; // 如果查詢失敗的備用值
}

        // 檢查申請模式
        $isWeekly = isset($_POST['selected_days']) && !empty($_POST['selected_days']);
        
        // 週期性申請處理
if ($isWeekly) {
    $startDate = $_POST['start_date'] ?? '';
    if (empty($startDate)) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '❌ 請填寫開始日期';
        header("Location: ".$_SERVER['HTTP_REFERER']);
        exit;
    }

    $selectedDays = explode(',', $_POST['selected_days']);
    $intervalWeeks = intval($_POST['repeat_interval'] ?? 1);
    $weeklyGroupId = uniqid();
    $successCount = 0;
    $errorCount = 0;

    try {
        $dateObj = new DateTime($startDate);
        
        // 計算未來4週的日期
        for ($week = 0; $week < 4; $week++) {
            foreach ($selectedDays as $day) {
                $targetDate = clone $dateObj;
                $daysToAdd = ($day - $targetDate->format('w') + 7) % 7;
                $daysToAdd += $week * $intervalWeeks * 7;
                $targetDate->modify("+{$daysToAdd} days");
                
                $formattedDate = $targetDate->format('Y-m-d');

                // 檢查時間衝突
                if (checkLocationConflict($conn, $location, $formattedDate, $start_time, $end_time)) {
                    $errorCount++;
                    continue; // 跳過衝突的日期
                }

                $sql = "INSERT INTO location_applications (
                    loc_app_name, 
                    loc_app_location_name, 
                    loc_app_date, 
                    loc_app_start_time,
                    loc_app_end_time,
                    loc_app_phone, 
                    loc_app_contact_person, 
                    loc_app_reason,
                    loc_app_capacity,
                    loc_app_status,
                    is_weekly,
                    weekly_group_id
                ) VALUES (
                    '$name', 
                    '$location', 
                    '$formattedDate', 
                    '$start_time',
                    '$end_time',
                    '$phone', 
                    '$contact', 
                    '$reason',
                    $capacity,
                    0,
                    1,
                    '$weeklyGroupId'
                )";

                if ($conn->query($sql)) {
                    $successCount++;
                } else {
                    $errorCount++;
                }
            }
        }

        if ($successCount > 0) {
            $_SESSION['toastType'] = $errorCount > 0 ? 'warning' : 'success';
            $_SESSION['toastMessage'] = "✅ 成功送出 {$successCount} 筆地點申請！" . ($errorCount > 0 ? " ({$errorCount} 筆因時間衝突被跳過)" : "");
        } else {
            $_SESSION['toastType'] = 'error';
            $_SESSION['toastMessage'] = '❌ 所有申請時段都與已有預約衝突';
        }
    } catch (Exception $e) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '❌ 日期處理錯誤: ' . $e->getMessage();
    }
        } else {
            // 單次申請處理
            $date = $_POST['single_date'] ?? '';
            if (empty($date)) {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 請填寫使用日期';
                header("Location: ".$_SERVER['HTTP_REFERER']);
                exit;
            }

            // 在檢查時間衝突的部分修改如下：
if (checkLocationConflict($conn, $location, $date, $start_time, $end_time)) {
    $_SESSION['toastType'] = 'error';
    $_SESSION['toastMessage'] = '❌ 申請失敗：該時段已被預約';
    
    // 保存表單數據到 session，以便重新填充表單
    $_SESSION['formData'] = [
        'name' => $name,
        'location_name' => $location,
        'single_date' => $date,
        'start_time' => $start_time,
        'end_time' => $end_time,
        'phone' => $phone,
        'contact_person' => $contact,
        'reason' => $reason
    ];
    
    header("Location: ".$_SERVER['HTTP_REFERER']);
    exit;
}

            $sql = "INSERT INTO location_applications (
                loc_app_name, 
                loc_app_location_name, 
                loc_app_date, 
                loc_app_start_time,
                loc_app_end_time,
                loc_app_phone, 
                loc_app_contact_person, 
                loc_app_reason,
                loc_app_capacity,
                loc_app_status,
                is_weekly,
                weekly_group_id
            ) VALUES (
                '$name', 
                '$location', 
                '$date', 
                '$start_time',
                '$end_time',
                '$phone', 
                '$contact', 
                '$reason',
                $capacity,
                0,
                0,
                NULL
            )";

            if ($conn->query($sql)) {
                $_SESSION['toastType'] = 'success';
                $_SESSION['toastMessage'] = '✅ 地點申請已成功送出！';
            } else {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 地點申請失敗：' . $conn->error;
            }
        }
    }
    
    // 設備申請
    elseif (isset($_POST['submit_equipment'])) {
        $equipment = $_POST['equipment_name'] ?? '';
        $quantity = intval($_POST['equipment_quantity'] ?? 1);
        $equipment = $conn->real_escape_string($equipment);
        
        // 檢查設備可用數量
        $sql = "SELECT equ_available_quantity FROM equipment WHERE equ_name = '$equipment' AND equ_status = 0";
        $result = $conn->query($sql);
        if ($result->num_rows === 0) {
            $_SESSION['toastType'] = 'error';
            $_SESSION['toastMessage'] = '❌ 選擇的設備不可用';
            header("Location: ".$_SERVER['HTTP_REFERER']);
            exit;
        }
        
        $available = $result->fetch_assoc()['equ_available_quantity'];
        if ($quantity > $available) {
            $_SESSION['toastType'] = 'error';
            $_SESSION['toastMessage'] = '❌ 申請數量超過可用數量';
            header("Location: ".$_SERVER['HTTP_REFERER']);
            exit;
        }
        
        // 檢查是單次還是週期性申請
        $isWeekly = isset($_POST['start_date']) && isset($_POST['selected_days']) && !empty($_POST['selected_days']);
        
        if ($isWeekly) {
            $startDate = $_POST['start_date'] ?? '';
            if (empty($startDate)) {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 請填寫開始日期';
                header("Location: ".$_SERVER['HTTP_REFERER']);
                exit;
            }

            $selectedDays = explode(',', $_POST['selected_days']);
            $intervalWeeks = intval($_POST['repeat_interval'] ?? 1);
            $weeklyGroupId = uniqid();
            $successCount = 0;
            $errorCount = 0;

            try {
                $dateObj = new DateTime($startDate);
                
                // 計算未來4週的日期
                for ($week = 0; $week < 4; $week++) {
                    foreach ($selectedDays as $day) {
                        $targetDate = clone $dateObj;
                        $daysToAdd = ($day - $targetDate->format('w') + 7) % 7;
                        $daysToAdd += $week * $intervalWeeks * 7;
                        $targetDate->modify("+{$daysToAdd} days");
                        
                        $formattedDate = $targetDate->format('Y-m-d');

                        $sql = "INSERT INTO equipment_applications (
                            equ_app_name, 
                            equ_app_equipment_name, 
                            equ_app_date, 
                            equ_app_start_time, 
                            equ_app_end_time,
                            equ_app_phone, 
                            equ_app_contact_person, 
                            equ_app_reason,
                            equ_app_status,
                            is_weekly,
                            weekly_group_id,
                            equ_app_quantity
                        ) VALUES (
                            '$name', 
                            '$equipment', 
                            '$formattedDate', 
                            '$start_time',
                            '$end_time',
                            '$phone', 
                            '$contact', 
                            '$reason',
                            0,
                            1,
                            '$weeklyGroupId',
                            $quantity
                        )";

                        if ($conn->query($sql)) {
                            $successCount++;
                        } else {
                            $errorCount++;
                        }
                    }
                }

                if ($successCount > 0) {
                    $_SESSION['toastType'] = $errorCount > 0 ? 'warning' : 'success';
                    $_SESSION['toastMessage'] = "✅ 成功送出 {$successCount} 筆設備申請！" . ($errorCount > 0 ? " ({$errorCount} 筆失敗)" : "");
                } else {
                    $_SESSION['toastType'] = 'error';
                    $_SESSION['toastMessage'] = '❌ 設備申請失敗';
                }
            } catch (Exception $e) {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 日期處理錯誤: ' . $e->getMessage();
            }
        } else {
            // 單次申請處理
            $date = $_POST['single_date'] ?? '';
            if (empty($date)) {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 請選擇使用日期';
                header("Location: ".$_SERVER['HTTP_REFERER']);
                exit;
            }
            
            $date = $conn->real_escape_string($date);
            
            $sql = "INSERT INTO equipment_applications (
                equ_app_name, 
                equ_app_equipment_name, 
                equ_app_date, 
                equ_app_start_time, 
                equ_app_end_time, 
                equ_app_phone, 
                equ_app_contact_person, 
                equ_app_reason,
                equ_app_status,
                is_weekly,
                weekly_group_id,
                equ_app_quantity
            ) VALUES (
                '$name', 
                '$equipment', 
                '$date', 
                '$start_time',
                '$end_time',
                '$phone', 
                '$contact', 
                '$reason',
                '0',
                '0',
                NULL,
                $quantity
            )";
            
            if ($conn->query($sql) === TRUE) {
                $_SESSION['toastType'] = 'success';
                $_SESSION['toastMessage'] = '✅ 設備申請已成功送出！';
            } else {
                $_SESSION['toastType'] = 'error';
                $_SESSION['toastMessage'] = '❌ 設備申請失敗：' . $conn->error;
            }
        }
    }
}

$conn->close();

// 回到原頁面（地點及設備申請）
header("Location: ".$_SERVER['HTTP_REFERER']);
exit;
?>>