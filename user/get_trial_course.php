<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connect.php';

// 支援兩種參數名稱：course_id 和 cour_id
$regular_course_id = 0;
if (isset($_GET['course_id'])) {
    $regular_course_id = (int)$_GET['course_id'];
} else if (isset($_GET['cour_id'])) {
    $regular_course_id = (int)$_GET['cour_id'];
}

if ($regular_course_id <= 0) {
    echo json_encode(['success' => false, 'message' => '無效的課程ID']);
    exit;
}

try {
    // 查找所有關聯的體驗課（每門體驗課帶出最早一個時段）
    $query = "
        SELECT 
            c.cour_id,
            c.cour_name,
            c.cour_price,
            c.cour_content,
            c.cour_total_sessions,
            c.cour_image
        FROM course c
        WHERE c.cour_related_course_id = ? 
        AND c.cour_is_trial = 1 
        AND c.cour_state = 0
        ORDER BY c.cour_id ASC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $regular_course_id);
    $stmt->execute();
    $coursesRes = $stmt->get_result();

    $trialCourses = [];
    while ($courseRow = $coursesRes->fetch_assoc()) {
        $trialId = (int)$courseRow['cour_id'];
        // 找出該體驗課所有時段（含過去與未來，由前端做過期檢查）
        $ts = $conn->prepare("SELECT course_ti_id, course_ti_date, course_ti_start_time, course_ti_end_time, course_ti_week, tea_id, pla_id FROM course_time WHERE cour_id=? ORDER BY course_ti_date ASC, course_ti_start_time ASC");
        $ts->bind_param("i", $trialId);
        $ts->execute();
        $timeRes = $ts->get_result();
        $ts->close();
        $availableTimes = [];
        while ($timeRow = $timeRes->fetch_assoc()) {
            // 老師
            $tea_name = null;
            if (!empty($timeRow['tea_id'])) {
                $teacherStmt = $conn->prepare("SELECT tea_name FROM teacher WHERE tea_id = ?");
                $teacherStmt->bind_param("i", $timeRow['tea_id']);
                $teacherStmt->execute();
                $tr = $teacherStmt->get_result();
                if ($tr->num_rows > 0) { $tea_name = $tr->fetch_assoc()['tea_name']; }
                $teacherStmt->close();
            }
            // 地點
            $place_name = null;
            if (!empty($timeRow['pla_id'])) {
                $placeStmt = $conn->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ? AND pla_state = 0");
                $placeStmt->bind_param("i", $timeRow['pla_id']);
                $placeStmt->execute();
                $pr = $placeStmt->get_result();
                if ($pr->num_rows > 0) { $place_name = $pr->fetch_assoc()['pla_pace_name']; }
                $placeStmt->close();
            }
            $availableTimes[] = [
                'course_ti_id' => (int)$timeRow['course_ti_id'],
                'course_ti_date' => $timeRow['course_ti_date'],
                'course_ti_start_time' => $timeRow['course_ti_start_time'],
                'course_ti_end_time' => $timeRow['course_ti_end_time'],
                'course_ti_week' => (int)$timeRow['course_ti_week'],
                'tea_name' => $tea_name,
                'place_name' => $place_name
            ];
        }

        $trialCourses[] = [
            'cour_id' => $trialId,
            'cour_name' => $courseRow['cour_name'],
            'cour_price' => (int)$courseRow['cour_price'],
            'cour_content' => $courseRow['cour_content'],
            'cour_total_sessions' => (int)$courseRow['cour_total_sessions'],
            'cour_image' => $courseRow['cour_image'],
            'available_times' => $availableTimes
        ];
    }

    if (!empty($trialCourses)) {
        echo json_encode([
            'success' => true,
            'has_trial' => true,
            'trial_courses' => $trialCourses
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'has_trial' => false,
            'message' => '沒有相關的體驗課'
        ]);
    }

    $stmt->close();

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => '查詢失敗: ' . $e->getMessage()
    ]);
}
?>