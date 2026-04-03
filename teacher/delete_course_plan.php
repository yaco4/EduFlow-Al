<?php
// delete_course_plan.php
header('Content-Type: application/json');

require_once 'db_connect.php';

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => '資料庫連接失敗']));
}

$course_id = isset($_POST['course_id']) ? intval($_POST['course_id']) : 0;

if ($course_id <= 0) {
    echo json_encode(['success' => false, 'message' => '無效的課程ID']);
    exit;
}

// 開始事務
$conn->begin_transaction();

try {
    // 1. 獲取 plan_id
    $sql = "SELECT id FROM course_plans WHERE course_id = $course_id";
    $result = $conn->query($sql);
    
    if ($result->num_rows === 0) {
        throw new Exception("找不到該課程的規劃記錄");
    }
    
    $row = $result->fetch_assoc();
    $plan_id = $row['id'];
    
    // 2. 刪除 weekly_plans
    $sql = "DELETE FROM weekly_plans WHERE plan_id = $plan_id";
    if (!$conn->query($sql)) {
        throw new Exception("刪除每週計劃失敗: " . $conn->error);
    }
    
    // 3. 刪除 course_images
    $sql = "DELETE FROM course_images WHERE course_id = $course_id";
    if (!$conn->query($sql)) {
        throw new Exception("刪除課程圖片失敗: " . $conn->error);
    }
    
    // 4. 刪除 course_plans
    $sql = "DELETE FROM course_plans WHERE id = $plan_id";
    if (!$conn->query($sql)) {
        throw new Exception("刪除課程計劃失敗: " . $conn->error);
    }
    
    // 提交事務
    $conn->commit();
    
    echo json_encode(['success' => true, 'message' => '課程規劃已成功刪除']);
} catch (Exception $e) {
    // 回滾事務
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>