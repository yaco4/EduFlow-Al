<?php
// send_absence_mail.php - 處理發送給缺席學生的提醒郵件邏輯

session_start();
require 'db_connect.php';

// --- PHPMailer 引入設定 ---
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

header('Content-Type: application/json');

// 1. 授權檢查
$teacherId = $_SESSION['teacher_id'] ?? 0;
if (!$teacherId) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => '未登入或無權限操作。']);
    exit;
}

// 2. 檢查請求方法與參數
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => '無效的請求方法。']);
    exit;
}

$course_ti_id = $_POST['course_ti_id'] ?? '';
$date = $_POST['date'] ?? date('Y-m-d');

if (empty($course_ti_id)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '缺少必要參數: course_ti_id',
        'post' => $_POST
    ]);
    exit;
}

$course_ti_id = (int)$course_ti_id;
$date = date('Y-m-d', strtotime($date));

// 3. 找出所有缺席學生
$debug = $_POST['debug'] ?? false;

// 【改進】先找出該時段的課程ID和課程名稱
$courseInfoSql = "
    SELECT DISTINCT 
        ct.course_ti_id,
        ct.cour_id,
        c.cour_name
    FROM course_time ct
    JOIN course c ON ct.cour_id = c.cour_id
    WHERE ct.course_ti_id = :course_ti_id
    LIMIT 1
";

$courseStmt = $pdo->prepare($courseInfoSql);
$courseStmt->execute([':course_ti_id' => $course_ti_id]);
$courseInfo = $courseStmt->fetch(PDO::FETCH_ASSOC);

if (!$courseInfo) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => '找不到該課程時段'
    ]);
    exit;
}

$cour_id = $courseInfo['cour_id'];
$cour_name = $courseInfo['cour_name'];

// 【重點改進】同時檢查 member_course 和 member_order_records
$sql = "
    SELECT DISTINCT
        m.mem_id,
        m.mem_student_name,
        m.mem_account_number
    FROM member m
    WHERE (
        -- 方案1：在 member_course 中
        EXISTS (
            SELECT 1 
            FROM member_course mc
            WHERE mc.mem_id = m.mem_id 
            AND mc.cour_id = :cour_id
        )
        OR
        -- 方案2：在 member_order_records 的 JSON 中找到課程名稱
        EXISTS (
            SELECT 1 
            FROM member_order_records mor
            WHERE mor.mem_id = m.mem_id
            AND JSON_SEARCH(mor.mem_ord_item, 'one', :cour_name) IS NOT NULL
        )
    )
    AND NOT EXISTS (
        SELECT 1 
        FROM student_attendance sa 
        WHERE 
            sa.mem_id = m.mem_id
            AND sa.cour_id = :cour_id
            AND DATE(sa.stu_att_sign_in_time) = :date
    )
    ORDER BY m.mem_student_name
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':cour_id' => $cour_id,
        ':cour_name' => $cour_name,
        ':date' => $date
    ]);
    $absentStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 【診斷資訊】
    if ($debug) {
        echo json_encode([
            'debug' => true,
            'course_info' => $courseInfo,
            'sql' => $sql,
            'params' => [
                'cour_id' => $cour_id,
                'cour_name' => $cour_name,
                'date' => $date
            ],
            'absent_count' => count($absentStudents),
            'absent_students' => $absentStudents
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '資料庫查詢錯誤: ' . $e->getMessage(),
        'sql_error' => $e->getMessage()
    ]);
    exit;
}

if (empty($absentStudents)) {
    echo json_encode([
        'success' => true,
        'message' => "太棒了！課程 ID: {$course_ti_id}，日期: {$date}，所有學生皆已簽到。",
        'sent_count' => 0
    ]);
    exit;
}

// 4. 發送郵件
$sentCount = 0;
$log = [];
$courseName = $cour_name;  // ← 直接使用前面查詢出的課程名稱

foreach ($absentStudents as $student) {
    $mail = new PHPMailer(true);

    // 修正錯誤的欄位名稱
    $to = $student['mem_account_number'];     // ← 正確的欄位
    $studentName = $student['mem_student_name']; // ← 正確的欄位

    $subject = "【缺席提醒】您的課程 - {$courseName}";

    $htmlBody = "
        <div style='font-family: Arial; max-width: 640px; margin:auto; border:1px solid #ddd; padding:20px; border-radius:8px;'>
            <h2 style='color:#dc2626;'>課程缺席提醒通知</h2>
            <p>親愛的 <strong>{$studentName}</strong> 同學：</p>
            <p>我們注意到您在 <strong>{$date}</strong> 的課程 <strong>{$courseName}</strong> 尚未簽到。</p>
            <p>如已出席請聯繫老師補簽。</p>
            <p style='margin-top:20px;'>AI教學中心</p>
        </div>
    ";

    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = '123Testhhh@gmail.com';
        $mail->Password = 'xzpx aewr cagf aswl';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom('no-reply@yourinstitute.com', 'AI教學中心');
        $mail->addAddress($to, $studentName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        $mail->send();

        $log[] = ['name' => $studentName, 'email' => $to, 'status' => 'Success'];
        $sentCount++;

    } catch (Exception $e) {
        $log[] = ['name' => $studentName, 'email' => $to, 'status' => 'Failure'];
    }
}


// 5. 返回結果
$response = [
    "success" => true,
    "message" => "已發送 {$sentCount} 封缺席提醒郵件。",
    "sent_count" => $sentCount,
    "absent_students" => array_column($absentStudents, 'mem_student_name'),
    "log" => $log
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);

?>
