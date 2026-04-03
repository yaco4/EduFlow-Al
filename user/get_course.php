<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/db_connect.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // 查詢所有開課中的課程，包含體驗課相關欄位
    $query = "
        SELECT 
            cour_id,
            cour_name,
            cour_price,
            cour_total_people,
            cour_total_sessions,
            cour_content,
            cour_requirements,
            cour_state,
            cour_trial_remind,
            COALESCE(cour_is_trial, 0) as cour_is_trial,
            cour_related_course_id,
            cour_image
        FROM course 
        WHERE cour_state = 0
        ORDER BY cour_name ASC
    ";
    
    $result = $conn->query($query);
    
    if (!$result) {
        throw new Exception("查詢失敗: " . $conn->error);
    }
    
    $courses = [];
    while ($row = $result->fetch_assoc()) {
        // 數據類型轉換
        $courses[] = [
            'cour_id' => (int)$row['cour_id'],
            'cour_name' => $row['cour_name'],
            'cour_price' => (int)$row['cour_price'],
            'cour_total_people' => (int)$row['cour_total_people'],
            'cour_total_sessions' => (int)$row['cour_total_sessions'],
            'cour_content' => $row['cour_content'],
            'cour_requirements' => $row['cour_requirements'],
            'cour_state' => (int)$row['cour_state'],
            'cour_trial_remind' => (int)$row['cour_trial_remind'],
            'cour_is_trial' => (int)$row['cour_is_trial'],
            'cour_related_course_id' => $row['cour_related_course_id'] ? (int)$row['cour_related_course_id'] : null,
            'cour_image' => $row['cour_image'] ?: 'default.jpg'
        ];
    }
    
    echo json_encode([
        'success' => true,
        'courses' => $courses
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
