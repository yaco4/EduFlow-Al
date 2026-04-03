<?php 
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_config.php';

// ✅ 查詢所有老師資料（含頭像與介紹）
$sql = "SELECT 
            tea_id,
            tea_name, 
            tea_gender, 
            tea_contact_number, 
            tea_account_number, 
            tea_state, 
            tea_line_id, 
            tea_joining_date, 
            tea_resignation_date, 
            tea_image, 
            tea_introduction
        FROM teacher
        ORDER BY tea_id ASC";

$result = $conn->query($sql);
$teachers = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // 若頭像為空，預設圖
        if (empty($row['tea_image'])) {
            $row['tea_image'] = 'images/default_teacher.png';
        }

        // 若介紹為空，預設空字串
        if (empty($row['tea_introduction'])) {
            $row['tea_introduction'] = '';
        }

        // 🔧 處理離職日期：將0000-00-00轉為null
        if (isset($row['tea_resignation_date']) && $row['tea_resignation_date'] === '0000-00-00') {
            $row['tea_resignation_date'] = null;
        }

        $teachers[] = $row;
    }
}

echo json_encode($teachers, JSON_UNESCAPED_UNICODE);
$conn->close();
?>
