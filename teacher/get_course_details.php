<?php
session_start();

require_once 'db_connect.php';

$current_teacher_id = $_SESSION['teacher_id'] ?? 0;
$response = ['success' => false];

if ($current_teacher_id > 0) {
    $course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    // 獲取所有可排課的課程（未排課或已停用的課程）
    $stmt = $pdo->prepare("
        SELECT c.* 
        FROM course c
        WHERE c.cour_state = 0 
        AND c.tea_id = ?
        AND NOT EXISTS (
            SELECT 1 
            FROM teacher_course tc 
            WHERE tc.tea_cou_name = c.cour_name 
            AND tc.tea_cou_teacher_id = ?
            AND tc.tea_cou_status = 1
        )
    ");
    $stmt->execute([$current_teacher_id, $current_teacher_id]);
    $all_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 獲取已排課的課程ID
    $stmt = $pdo->prepare("
        SELECT DISTINCT c.cour_id 
        FROM teacher_course tc
        JOIN course c ON tc.tea_cou_name = c.cour_name
        WHERE tc.tea_cou_teacher_id = ? 
        AND tc.tea_cou_status = 1
    ");
    $stmt->execute([$current_teacher_id]);
    $scheduled_courses = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

    // 如果有傳入課程ID，獲取該課程詳細資訊
    if ($course_id > 0) {
        $stmt = $pdo->prepare("
            SELECT * FROM course 
            WHERE cour_id = ? 
            AND tea_id = ?
            AND cour_state = 0
        ");
        $stmt->execute([$course_id, $current_teacher_id]);
        $course = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($course) {
            $response['course'] = [
                'place_id' => $course['pla_id'],
                'week' => $course['cour_week'],
                'start_time' => $course['cour_start_time'],
                'end_time' => $course['cour_end_time']
            ];
        }
    }

    $response['success'] = true;
    $response['all_courses'] = $all_courses;
    $response['scheduled_courses'] = $scheduled_courses;
}

header('Content-Type: application/json');
echo json_encode($response);
?>