<?php
require_once 'db_config.php';
ini_set('display_errors', 1);
error_reporting(E_ALL);

$startDate = $_GET['start'] ?? '2024-01-01';
$endDate = $_GET['end'] ?? date('Y-m-d');

// 教室使用率
$stmt = $pdo->query("SELECT COUNT(*) AS total FROM place");
$totalPlace = $stmt->fetch()['total'];
$stmt = $pdo->query("SELECT COUNT(DISTINCT tea_cou_classroom) AS used FROM teacher_course WHERE tea_cou_status = 1");
$usedPlace = $stmt->fetch()['used'];
$classroom_usage = $totalPlace > 0 ? $usedPlace / $totalPlace : 0;

// 老師資料
$stmt = $pdo->query("SELECT * FROM teacher WHERE tea_state = 0");
$teachers = $stmt->fetchAll();

foreach ($teachers as &$teacher) {
    $name = $teacher['tea_name'];

    // 找出老師開的課程 ID
    $stmt = $pdo->prepare("SELECT c.cour_id FROM teacher_course tc JOIN course c ON tc.tea_cou_name = c.cour_name WHERE tc.tea_cou_teacher = ?");
    $stmt->execute([$name]);
    $course_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($course_ids)) {
        $teacher['students'] = 0;
        $teacher['income'] = 0;
        $teacher['refund'] = 0;
        $teacher['hours'] = 0;
        $teacher['salary'] = 0;
        $teacher['benefit'] = 0;
        continue;
    }

    // 產生 SQL IN 的 ? 佔位符
    $placeholders = implode(',', array_fill(0, count($course_ids), '?'));

    // 學生人數
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM member_course WHERE cour_id IN ($placeholders)");
    $stmt->execute($course_ids);
    $teacher['students'] = (int) $stmt->fetchColumn();

    // 收入
    $params = array_merge($course_ids, [$startDate, $endDate]);
    $stmt = $pdo->prepare("SELECT SUM(cas_amount) FROM cash_flow WHERE cour_id IN ($placeholders) AND cas_cash_flow_type = 0 AND cas_transaction_date_and_time BETWEEN ? AND ?");
    $stmt->execute($params);
    $teacher['income'] = (int) $stmt->fetchColumn();

    // 退費
    $stmt = $pdo->prepare("SELECT SUM(ref_actual_amount) FROM refund_request WHERE cour_id IN ($placeholders) AND ref_date BETWEEN ? AND ?");
    $stmt->execute($params);
    $teacher['refund'] = (int) $stmt->fetchColumn();

    // 授課時數
    $stmt = $pdo->prepare("SELECT tea_cou_start_time, tea_cou_end_time FROM teacher_course WHERE tea_cou_teacher = ?");
    $stmt->execute([$name]);
    $hours = 0;
    while ($row = $stmt->fetch()) {
        if (!empty($row['tea_cou_start_time']) && !empty($row['tea_cou_end_time'])) {
            $start = strtotime($row['tea_cou_start_time']);
            $end = strtotime($row['tea_cou_end_time']);
            $hours += ($end - $start) / 3600;
        }
    }
    $teacher['hours'] = round($hours, 1);

    // 薪資與性價比
    $teacher['salary'] = round($hours * 250);
    $teacher['benefit'] = $hours > 0 ? round(($teacher['income'] + $teacher['students'] * 1000 - $teacher['refund']) / $hours, 2) : 0;
}

header('Content-Type: application/json');
echo json_encode([
    'classroom_usage' => $classroom_usage,
    'teachers' => $teachers
]);
?>
