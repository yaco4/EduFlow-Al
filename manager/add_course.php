<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require_once('db_connect.php');
    $conn->set_charset("utf8mb4"); // 改用 utf8mb4

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        echo json_encode(["success"=>false,"message"=>"無效的請求方式"]);
        exit;
    }

    // ===== 取得欄位 =====
    $cour_name          = trim($_POST['cour_name'] ?? '');
    $cour_price         = (float)($_POST['cour_price'] ?? 0);
    // 地點和老師欄位移除，預設為 NULL
    $pla_id = null;
    $tea_id = null;
    $cour_total_people  = (int)($_POST['cour_total_people'] ?? 0);
    $cour_content       = trim($_POST['cour_content'] ?? '');
    $cour_requirements  = trim($_POST['cour_requirements'] ?? '');
    $cour_state         = (int)($_POST['cour_state'] ?? 0);
    $cour_trial_remind  = (int)($_POST['cour_trial_remind'] ?? 0);
    $cour_total_sessions= (int)($_POST['cour_total_sessions'] ?? 1);
    
    // 新增體驗課相關欄位
    $cour_is_trial      = (int)($_POST['cour_is_trial'] ?? 0);
    $cour_related_course_id = !empty($_POST['cour_related_course_id']) ? (int)$_POST['cour_related_course_id'] : null;

    $sessions = json_decode($_POST['sessions'] ?? '[]', true);
    if (!is_array($sessions)) $sessions = [];

    // 基本必填
    if ($cour_name === '' || $cour_price < 0 || $cour_total_people <= 0) {
        echo json_encode(["success"=>false,"message"=>"請填寫完整課程資訊"]);
        exit;
    }

    // 不限制總堂數：若 <=0 就採用 sessions 長度或 1
    if ($cour_total_sessions <= 0) {
        $cour_total_sessions = max(1, count($sessions));
    }

    // ===== 圖片處理 =====
    $cour_image_name = 'default.jpg'; // 預設圖片
    if (!empty($_FILES['cour_image']['name']) && is_uploaded_file($_FILES['cour_image']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['cour_image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
            echo json_encode(["success"=>false,"message"=>"圖片格式不支援"]);
            exit;
        }
        $cour_image_name = uniqid('course_').'.'.$ext;
        if(!is_dir('images')) mkdir('images',0777,true);
        if (!move_uploaded_file($_FILES['cour_image']['tmp_name'],'images/'.$cour_image_name)) {
            echo json_encode(["success"=>false,"message"=>"圖片上傳失敗"]);
            exit;
        }
    }

    $conn->begin_transaction();

    // ===== 插入課程（完全採信 cour_total_sessions）=====
    $stmt = $conn->prepare("
        INSERT INTO course
        (cour_name, cour_price, cour_total_people, cour_content, cour_requirements, cour_state, cour_image, cour_trial_remind, cour_total_sessions, cour_is_trial, cour_related_course_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)
    ");
    $stmt->bind_param(
        "sdissisiiii",
        $cour_name,
        $cour_price,
        $cour_total_people,
        $cour_content,
        $cour_requirements,
        $cour_state,
        $cour_image_name,
        $cour_trial_remind,
        $cour_total_sessions,
        $cour_is_trial,
        $cour_related_course_id
    );
    $stmt->execute();
    $course_id = $stmt->insert_id;
    $stmt->close();

    // ===== 插入逐堂課（只存有傳來的；不補齊、不裁切、不限制堂數）=====
    $inserted = 0;
    if (!empty($sessions)) {
        $s_stmt = $conn->prepare("
            INSERT INTO course_sessions
            (cour_id, cour_sess_session_number, cour_sess_topic, cour_sess_content, cour_sess_remind, cour_sess_remind_message)
            VALUES (?,?,?,?,?,?)
        ");
        foreach ($sessions as $s) {
            $num       = (int)($s['cour_sess_session_number'] ?? 0);
            $topic     = (string)($s['cour_sess_topic'] ?? '');
            $content   = (string)($s['cour_sess_content'] ?? '');
            $remind    = (int)($s['cour_sess_remind'] ?? 0);
            $remindMsg = (string)($s['cour_sess_remind_message'] ?? '');
            $s_stmt->bind_param("iissis", $course_id, $num, $topic, $content, $remind, $remindMsg);
            $s_stmt->execute();
            $inserted++;
        }
        $s_stmt->close();
    }

    $conn->commit();

    echo json_encode([
        "success"=>true,
        "message"=>"課程新增成功",
        "cour_id"=>$course_id,
        "inserted_sessions"=>$inserted
    ]);
    $conn->close();
    exit;

} catch (Throwable $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    echo json_encode([
        "success"=>false,
        "message"=>"新增失敗：".$e->getMessage()
    ]);
    if (isset($conn)) $conn->close();
    exit;
}
