<?php
date_default_timezone_set('Asia/Taipei');
header('Content-Type: text/plain');
require_once('db_connect.php');

// 讀取 JSON
$raw  = file_get_contents("php://input");
$data = json_decode($raw, true);

if (!$data || !is_array($data)) {
    exit("❌ 無法解析 QRCode 資料格式");
}

$now         = date("Y-m-d H:i:s");
$today       = date('Y-m-d');
$nowTime     = date('H:i:s');
$timeDisplay = date("H:i:s");

try {

    /* ==========================================================
        🟦 老師 — 自動判斷簽到 or 簽退（不限時間）
    ========================================================== */
    if (isset($data['tea_id'], $data['tea_name'])) {

        $tea_id   = (int)$data['tea_id'];
        $tea_name = trim($data['tea_name']);

        // 找是否有「未簽退」紀錄
        $stmt = $pdo->prepare("
            SELECT tea_att_id
            FROM teacher_attendance
            WHERE tea_id = ? AND tea_att_sign_out_time IS NULL
            ORDER BY tea_att_id DESC LIMIT 1
        ");
        $stmt->execute([$tea_id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($record) {
            // 自動簽退
            $stmt = $pdo->prepare("
                UPDATE teacher_attendance
                SET tea_att_sign_out_time = ?
                WHERE tea_att_id = ?
            ");
            $stmt->execute([$now, $record['tea_att_id']]);

            exit("🟡 老師 {$tea_name} 已自動簽退（{$timeDisplay}）");
        }

        // 自動簽到
        $stmt = $pdo->prepare("
            INSERT INTO teacher_attendance
            (tea_id, tea_att_username, tea_att_sign_in_time, tea_att_note)
            VALUES (?, ?, ?, 'QR簽到')
        ");
        $stmt->execute([$tea_id, $tea_name, $now]);

        exit("🟢 老師 {$tea_name} 已自動簽到（{$timeDisplay}）");
    }

    /* ==========================================================
        🟩 學生 — 使用 mem_id，限提前 20 分鐘，只簽到不簽退
    ========================================================== */
    elseif (isset($data['mem_id'], $data['mem_student_name'])) {

        $mem_id  = (int)$data['mem_id'];
        $stuName = trim($data['mem_student_name']);

        // 取得學生資料
        $stmt = $pdo->prepare("SELECT * FROM member WHERE mem_id = ?");
        $stmt->execute([$mem_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            exit("❌ 找不到學生資料（ID: {$mem_id}）");
        }

        /* 學生可提前簽到時間（20 分鐘） */
        $allowEarly = 20;

        // 自動判斷課程是否進行中（含提前）
        $sql = "
            SELECT 
                c.cour_id,
                c.cour_name,
                ct.course_ti_start_time,
                ct.course_ti_end_time
            FROM course_time ct
            JOIN course c ON c.cour_id = ct.cour_id
            WHERE ct.course_ti_date = :today
              AND (
                  :nowTime BETWEEN 
                  SUBTIME(ct.course_ti_start_time, SEC_TO_TIME(:early * 60))
                  AND ct.course_ti_end_time
              )
              AND c.cour_state = 0
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':today'  => $today,
            ':nowTime'=> $nowTime,
            ':early'  => $allowEarly
        ]);
        $course = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$course) {
            exit("⚠️ 現在時間沒有對應課程（{$nowTime}）");
        }

        $cour_id   = $course['cour_id'];
        $cour_name = $course['cour_name'];

        // 已簽到過？
        $stmt = $pdo->prepare("
            SELECT stu_att_id, stu_att_sign_in_time
            FROM student_attendance
            WHERE mem_id = ?
              AND cour_id = ?
              AND DATE(stu_att_sign_in_time) = CURDATE()
            LIMIT 1
        ");
        $stmt->execute([$mem_id, $cour_id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($record) {
            $signed = date("H:i:s", strtotime($record['stu_att_sign_in_time']));
            exit("❗ {$stuName} 今天 {$signed} 已簽到過課程：{$cour_name}");
        }

        // 新增簽到紀錄（不簽退）
        $stmt = $pdo->prepare("
            INSERT INTO student_attendance
            (mem_id, stu_att_name, cour_id, stu_att_sign_in_time)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$mem_id, $stuName, $cour_id, $now]);

        exit("🟢 學生 {$stuName} 已成功簽到課程：{$cour_name}（{$timeDisplay}）");
    }

    /* ==========================================================
        不符合格式
    ========================================================== */
    else {
        exit("❌ QR Code 缺少必要資訊（tea_id 或 mem_id）");
    }

} catch (Exception $e) {
    http_response_code(500);
    exit("❌ 系統錯誤：" . $e->getMessage());
}
