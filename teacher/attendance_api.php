<?php
// attendance_api.php
session_start();
header('Content-Type: application/json');

$teacherId = $_SESSION['teacher_id'] ?? 0;
if (!$teacherId) {
    echo json_encode(['success' => false, 'message' => '未登入教師']);
    exit;
}

require_once 'db_connect.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $ym       = $_GET['ym']       ?? '';
    $courId   = $_GET['cour_id']  ?? '';
    $week     = $_GET['week']     ?? '';
    $start    = $_GET['start']    ?? '';
    $end      = $_GET['end']      ?? '';
    $search   = trim($_GET['search'] ?? '');

    $params = [':tea_id' => $teacherId];

    // 【改進】更寬鬆的時段篩選邏輯
    $sql = "
        SELECT 
            sa.stu_att_id,
            sa.cour_id,
            c.cour_name,
            sa.stu_att_name,
            sa.stu_att_sign_in_time
        FROM student_attendance sa
        JOIN course c ON sa.cour_id = c.cour_id
        WHERE 1=1
    ";

    // 課程篩選
    if (!empty($courId)) {
        $sql .= " AND sa.cour_id = :cour_id";
    }

    // 年月篩選
    if (!empty($ym)) {
        $sql .= " AND DATE_FORMAT(sa.stu_att_sign_in_time, '%Y-%m') = :ym";
    }

    // 時段篩選：只比對週數和時間範圍（不需要 JOIN course_time）
    if (!empty($week) && !empty($start) && !empty($end)) {
        $sql .= " AND DAYOFWEEK(DATE(sa.stu_att_sign_in_time)) = :week";
        $sql .= " AND TIME(sa.stu_att_sign_in_time) >= :start";
        $sql .= " AND TIME(sa.stu_att_sign_in_time) < :end";
    }

    // 搜尋篩選
    if (!empty($search)) {
        $sql .= " AND sa.stu_att_name LIKE :search";
    }

    $sql .= " ORDER BY sa.stu_att_sign_in_time DESC";

    try {
        $stmt = $pdo->prepare($sql);
        
        if (!empty($courId)) {
            $stmt->bindValue(':cour_id', (int)$courId);
        }
        if (!empty($ym)) {
            $stmt->bindValue(':ym', $ym);
        }
        if (!empty($week) && !empty($start) && !empty($end)) {
            $stmt->bindValue(':week', (int)$week + 1);  // DAYOFWEEK: 1=Sunday, 2=Monday...
            $stmt->bindValue(':start', $start);
            $stmt->bindValue(':end', $end);
        }
        if (!empty($search)) {
            $stmt->bindValue(':search', '%' . $search . '%');
        }
        
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'data' => $rows,
            'debug' => [
                'params' => ['cour_id' => $courId, 'week' => $week, 'start' => $start, 'end' => $end],
                'count' => count($rows)
            ]
        ], JSON_UNESCAPED_UNICODE);

    } catch (PDOException $e) {
        echo json_encode([
            'success' => false,
            'message' => '查詢失敗：' . $e->getMessage()
        ]);
    }
    exit;
}



if ($method === 'POST') {
    $raw  = file_get_contents("php://input");
    $body = json_decode($raw, true) ?: [];

    $action = $body['action'] ?? '';

    // 更新一筆簽到紀錄
    if ($action === 'update') {
        $id      = (int)($body['id'] ?? 0);
        $name    = trim($body['name'] ?? '');
        $timeRaw = $body['time'] ?? '';

        if (!$id || $name === '' || $timeRaw === '') {
            echo json_encode(['success' => false, 'message' => '缺少必要欄位']);
            exit;
        }

        // datetime-local: 2025-11-15T18:20 -> 2025-11-15 18:20:00
        $time = str_replace('T', ' ', $timeRaw);
        if (strlen($time) === 16) {
            $time .= ':00';
        }

        $stmt = $pdo->prepare("
            UPDATE student_attendance sa
            JOIN course_time ct 
              ON ct.cour_id = sa.cour_id
             AND DATE(sa.stu_att_sign_in_time) = ct.course_ti_date
            SET sa.stu_att_name = :name,
                sa.stu_att_sign_in_time = :time
            WHERE sa.stu_att_id = :id
              AND ct.tea_id = :tea_id
        ");
        $ok = $stmt->execute([
            ':name'   => $name,
            ':time'   => $time,
            ':id'     => $id,
            ':tea_id' => $teacherId
        ]);

        if ($ok && $stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => '更新成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '更新失敗或沒有權限']);
        }
        exit;
    }

    // 刪除一筆簽到紀錄
    if ($action === 'delete') {
        $id = (int)($body['id'] ?? 0);
        if (!$id) {
            echo json_encode(['success' => false, 'message' => '缺少紀錄ID']);
            exit;
        }

        $stmt = $pdo->prepare("
            DELETE sa
            FROM student_attendance sa
            JOIN course_time ct 
              ON ct.cour_id = sa.cour_id
             AND DATE(sa.stu_att_sign_in_time) = ct.course_ti_date
            WHERE sa.stu_att_id = :id
              AND ct.tea_id = :tea_id
        ");
        $ok = $stmt->execute([
            ':id'     => $id,
            ':tea_id' => $teacherId
        ]);

        if ($ok && $stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => '刪除成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '刪除失敗或沒有權限']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'message' => '未知的動作']);
    exit;
}

echo json_encode(['success' => false, 'message' => '不支援的請求方法']);

// 檢查參數
error_log("DEBUG: GET params = " . json_encode($_GET));
error_log("DEBUG: POST params = " . json_encode($_POST));

$cour_id = $_GET['cour_id'] ?? '';
$week = $_GET['week'] ?? '';
$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';
$search = $_GET['search'] ?? '';
$ym = $_GET['ym'] ?? '';
