<?php 
header('Content-Type: application/json');

require_once 'db_connect.php';

$course_id = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;

if ($course_id <= 0) {
    echo json_encode([
        'success' => false, 
        'message' => '無效的課程ID'
    ]);
    exit;
}

$data = ['success' => false];

// 取得課程規劃
$sql = "SELECT id, features, total_weeks FROM course_plans WHERE course_id = $course_id";
$result = $conn->query($sql);

if ($result->num_rows > 0) {

    $row = $result->fetch_assoc();
    $data['success'] = true;
    $data['features'] = $row['features'];
    $data['total_weeks'] = intval($row['total_weeks']);
    $plan_id = $row['id'];

    // 取得所有週的資料（is_active = 1）
    $weekly_sql = "
        SELECT week_number, content 
        FROM weekly_plans 
        WHERE plan_id = $plan_id 
          AND is_active = 1
        ORDER BY week_number
    ";

    $weekly_result = $conn->query($weekly_sql);

    while ($row = $weekly_result->fetch_assoc()) {
        $weekNum = intval($row['week_number']);
        $data['week' . $weekNum] = $row['content'];
    }

    // 取得課程圖片
    $images_sql = "SELECT image_path, caption FROM course_images WHERE course_id = $course_id";
    $images_result = $conn->query($images_sql);

    $data['images'] = [];
    while ($row = $images_result->fetch_assoc()) {
        $data['images'][] = $row;
    }
}

$conn->close();
echo json_encode($data);

