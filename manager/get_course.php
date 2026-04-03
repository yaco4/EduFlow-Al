<?php
header('Content-Type: application/json; charset=utf-8');

require_once('db_connect.php');
$conn->set_charset("utf8");
if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "資料庫連線失敗：" . $conn->connect_error]));
}

$week_map = [1=>"星期一",2=>"星期二",3=>"星期三",4=>"星期四",5=>"星期五",6=>"星期六",7=>"星期日"];

// 取所有課程（包含不同狀態）
$result = $conn->query("SELECT * FROM course");
$courses = [];
while($course = $result->fetch_assoc()){
    $cour_id = intval($course['cour_id']);
    // 查詢目前報名人數
    $stmtCount = $conn->prepare("SELECT COUNT(*) as cnt FROM member_course WHERE cour_id=?");
    $stmtCount->bind_param("i", $cour_id);
    $stmtCount->execute();
    $countResult = $stmtCount->get_result();
    $rowCount = $countResult->fetch_assoc();
    $stmtCount->close();
    $course['current_people'] = intval($rowCount['cnt'] ?? 0);
    // 處理課程圖片預設值
    if (empty($course['cour_image'])) {
        $course['cour_image'] = 'default.jpg';
    }
    $course['cour_price'] = intval($course['cour_price']);
    $course['cour_total_sessions'] = intval($course['cour_total_sessions']);
    $course['cour_total_people'] = intval($course['cour_total_people']);
    $course['cour_state'] = intval($course['cour_state']);
    $course['cour_trial_remind'] = intval($course['cour_trial_remind']);
    
    // 處理體驗課相關欄位
    $course['cour_is_trial'] = isset($course['cour_is_trial']) ? intval($course['cour_is_trial']) : 0;
    $course['cour_related_course_id'] = isset($course['cour_related_course_id']) ? intval($course['cour_related_course_id']) : null;

    // 取堂數
    $stmt2 = $conn->prepare("
        SELECT cour_sess_session_number, cour_sess_topic, cour_sess_content, 
               cour_sess_remind, cour_sess_remind_message
        FROM course_sessions
        WHERE cour_id=?
        ORDER BY cour_sess_session_number ASC
    ");
    $stmt2->bind_param("i",$cour_id);
    $stmt2->execute();
    $sess_result = $stmt2->get_result();
    $sessions = [];
    while($sess = $sess_result->fetch_assoc()){
        $sessions[] = [
            'session_number'=>intval($sess['cour_sess_session_number']),
            'topic'=>$sess['cour_sess_topic'],
            'content'=>$sess['cour_sess_content'],
            'remind'=>intval($sess['cour_sess_remind']),
            'remindMsg'=>$sess['cour_sess_remind_message']
        ];
    }
    $stmt2->close();

    // 統計目前上課人數（從 member_course 表）
    $stmt_count = $conn->prepare("SELECT COUNT(*) as enrolled_count FROM member_course WHERE cour_id = ?");
    $stmt_count->bind_param("i", $cour_id);
    $stmt_count->execute();
    $count_result = $stmt_count->get_result();
    $count_row = $count_result->fetch_assoc();
    $course['enrolled_count'] = intval($count_row['enrolled_count'] ?? 0);
    $stmt_count->close();

    // 取課程時間
    $stmt3 = $conn->prepare("
        SELECT ct.course_ti_date, ct.course_ti_week, ct.course_ti_start_time, ct.course_ti_end_time,
               ct.pla_id, ct.tea_id,
               IFNULL(p.pla_pace_name,'未設定') AS pla_pace_name,
               IFNULL(t.tea_name,'未指定') AS teacher_name
        FROM course_time ct
        LEFT JOIN place p ON ct.pla_id = p.pla_id
        LEFT JOIN teacher t ON ct.tea_id = t.tea_id
        WHERE ct.cour_id=?
        ORDER BY ct.course_ti_date ASC
    ");
    $stmt3->bind_param("i",$cour_id);
    $stmt3->execute();
    $time_result = $stmt3->get_result();
    $times = [];
    $timeSlots = []; // 收集所有時段用於後續統計
    
    while($ti = $time_result->fetch_assoc()){
        $week = intval($ti['course_ti_week']);
        $start = substr($ti['course_ti_start_time'], 0, 5);
        $end = substr($ti['course_ti_end_time'], 0, 5);
        
        $times[] = [
            'date' => $ti['course_ti_date'],
            'week' => $week_map[$week] ?? "未知",
            'week_num' => $week,
            'start_time' => $start,
            'end_time' => $end,
            'place' => $ti['pla_pace_name'],
            'teacher' => $ti['teacher_name']
        ];
        
        $timeSlots[] = ['week' => $week, 'start' => $start, 'end' => $end];
    }
    $stmt3->close();
    
    // 統計報名人數 - 從 member_order_records 統計 (解析 JSON)
    $total_enrolled = 0;
    
    $stmt_orders = $conn->prepare("
        SELECT mem_ord_item FROM member_order_records
        WHERE mem_ord_state = 0 
        AND mem_result = 1
        AND (deleted_at IS NULL OR deleted_at='0000-00-00 00:00:00')
    ");
    $stmt_orders->execute();
    $orders_result = $stmt_orders->get_result();
    
    $enrolled_members = []; // 去重：記錄已計算的 mem_id
    
    while($order = $orders_result->fetch_assoc()) {
        $items = json_decode($order['mem_ord_item'], true);
        if (!is_array($items)) continue;
        
        foreach($items as $item) {
            if (!is_array($item)) continue;
            
            // 提取課程ID (支援 "1" 字符串或 1 數字)
            $item_cid = isset($item['id']) ? intval($item['id']) : (isset($item['cour_id']) ? intval($item['cour_id']) : 0);
            
            if ($item_cid == $cour_id) {
                $total_enrolled++;
                error_log("Manager: Found course $cour_id in order, total now: $total_enrolled");
            }
        }
    }
    $stmt_orders->close();
    
    error_log("Manager: Course $cour_id final enrolled count = $total_enrolled");
    
    // 將報名人數附加到每個時段
    foreach($times as &$time) {
        $time['enrolled_count'] = $total_enrolled;
    }
    unset($time);

    $course['sessions'] = $sessions;
    $course['times'] = $times;
    $courses[] = $course;
}

echo json_encode(['success'=>true,'courses'=>$courses],JSON_UNESCAPED_UNICODE);
$conn->close();
?>
