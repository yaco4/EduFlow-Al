<?php
session_start();

// 確保使用者已登入
if (!isset($_SESSION["username"])) {
    header("Location: login.php");
    exit();
}

// 使用 PDO 連接資料庫
require_once 'db_connect.php';

$teacher_id = $_SESSION['teacher_id'];

/* ----------------------------------------------------
    ⭐ 專門取得一門課程的完整規律課資訊（共用）
    【修正】：新增 $start_ti_id 參數，以支援精確時段查詢。
    【用途】：
    1. 傳入 $start_ti_id：取得單一精確時段組（用於郵件通知和換課列表顯示）。
    2. 未傳入 $start_ti_id：取得最長規律組（作為課程的通用代表資訊）。
---------------------------------------------------- */
function getCourseScheduleInfo($pdo, $cour_id, $start_ti_id = null)
{
    // 星期對照表
    $week_map = [
        0 => '日', 1 => '一', 2 => '二', 3 => '三', 
        4 => '四', 5 => '五', 6 => '六', 7 => '日',
    ];
    
    $rows = [];

    // ------------------------------------------------------------------------------------------------
    // A. 處理指定單一時段組 (精確查詢：用於換課)
    // ------------------------------------------------------------------------------------------------
    if ($start_ti_id) {
        // 1. 找到該 course_ti_id 的所有規律屬性
        $stmt = $pdo->prepare("
            SELECT course_ti_week, course_ti_start_time, course_ti_end_time, tea_id, pla_id 
            FROM course_time 
            WHERE course_ti_id = ? AND cour_id = ?
        ");
        $stmt->execute([$start_ti_id, $cour_id]);
        $first_ti = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$first_ti) return null;

        // 2. 再用規律屬性找回所有屬於此組的 course_time 記錄
        $stmt = $pdo->prepare("
            SELECT * FROM course_time
            WHERE cour_id = ?
            AND course_ti_week = ?
            AND course_ti_start_time = ?
            AND course_ti_end_time = ?
            AND tea_id = ?
            AND pla_id = ?
            ORDER BY course_ti_date ASC
        ");
        $stmt->execute([
            $cour_id, 
            $first_ti['course_ti_week'], 
            $first_ti['course_ti_start_time'], 
            $first_ti['course_ti_end_time'], 
            $first_ti['tea_id'], 
            $first_ti['pla_id']
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ------------------------------------------------------------------------------------------------
    // B. 處理未指定，尋找最長組 (通用代表資訊)
    // ------------------------------------------------------------------------------------------------
    } else {
        // 1. 取得完整課程時段，依日期排序
        $stmt = $pdo->prepare("
            SELECT * FROM course_time
            WHERE cour_id = ?
            ORDER BY course_ti_date ASC
        ");
        $stmt->execute([$cour_id]);
        $all_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($all_rows)) return null;

        // 2. 尋找最長且最早的連續課程組
        $best_group = [];
        $current_group = [];
        $key_template = null;

        foreach ($all_rows as $row) {
            $current_key_str = implode('_', [
                $row['tea_id'],
                $row['pla_id'],
                $row['course_ti_start_time'],
                $row['course_ti_end_time'],
                $row['course_ti_week'], 
            ]);
            
            if ($key_template === null) {
                $key_template = $current_key_str;
                $current_group[] = $row;
            } elseif ($current_key_str === $key_template) {
                $current_group[] = $row;
            } else {
                if (count($current_group) > count($best_group)) {
                    $best_group = $current_group;
                }
                
                $key_template = $current_key_str;
                $current_group = [$row];
            }
        }
        
        // 檢查最後一組是否為最長
        if (count($current_group) > count($best_group)) {
            $best_group = $current_group;
        }
        
        $rows = empty($best_group) ? $all_rows : $best_group;
    }
    
    // 確保 $rows 至少有資料
    if (empty($rows)) return null;

    // 以下為原有的格式化邏輯
    // ------------------------------------------------------------------------------------------------

    $first = $rows[0];
    $last  = end($rows);
    $total_sessions = count($rows);

    $w_index = intval($first['course_ti_week']);
    $week_chinese = $week_map[$w_index] ?? '未設定';

    $time_range = substr($first['course_ti_start_time'], 0, 5) . " – " . substr($first['course_ti_end_time'], 0, 5);

    // 上課期間 (已經是 Y/m/d 格式)
    $period = date('Y/m/d', strtotime($first['course_ti_date'])) . " – " . date('Y/m/d', strtotime($last['course_ti_date']));
    
    // 取得地點名稱
    $pla_name = "未設定";
    if (!empty($first['pla_id'])) {
        $stmt = $pdo->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ?");
        $stmt->execute([$first['pla_id']]);
        $pla = $stmt->fetchColumn();
        if ($pla) $pla_name = $pla;
    }

    // 取得老師名稱
    $tea_name = "未設定";
    if (!empty($first['tea_id'])) {
        $stmt = $pdo->prepare("SELECT tea_name FROM teacher WHERE tea_id = ?");
        $stmt->execute([$first['tea_id']]);
        $teacher = $stmt->fetchColumn();
        if ($teacher) $tea_name = $teacher;
    }

    // 製作日期列表 (僅用於郵件，HTML表格不需顯示)
    $date_list = [];
    foreach ($rows as $r) {
        $w_idx_row = intval($r['course_ti_week']);
        $w_ch = $week_map[$w_idx_row] ?? '未設定';
        $d = date('Y/m/d', strtotime($r['course_ti_date']));
        $date_list[] = "{$d}({$w_ch})";
    }
    $date_list_str = implode("、", $date_list);

    return [
        'period'           => $period,
        'week'             => $week_chinese,
        'total_sessions' => $total_sessions,
        'time'             => $time_range,
        'place'            => $pla_name,
        'teacher'          => $tea_name,
        'dates'            => $date_list_str
    ];
}

/* ----------------------------------------------------
    📨 寄信函式（使用精確的 time_group 查詢）
---------------------------------------------------- */
function sendEmailNotification($pdo, $cha_id, $is_approved)
{
    require __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require __DIR__ . '/PHPMailer/src/SMTP.php';
    require __DIR__ . '/PHPMailer/src/Exception.php';

    // 取得換課資料，包含 time_group ID
    $stmt = $pdo->prepare("
        SELECT cc.*, m.mem_student_name, m.mem_account_number AS mem_email,
               oc.cour_name AS original_course_name,
               nc.cour_name AS new_course_name
        FROM change_course cc
        JOIN member m ON cc.mem_id = m.mem_id
        JOIN course oc ON cc.original_cour_id = oc.cour_id
        JOIN course nc ON cc.new_cour_id = nc.cour_id
        WHERE cc.cha_id = ?
    ");
    $stmt->execute([$cha_id]);
    $cc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cc) {
        error_log("Mail error: change_course not found for cha_id={$cha_id}");
        return false;
    }

    // ⭐ 核心修正：使用精確的 time_group ID
    $ori = getCourseScheduleInfo($pdo, $cc['original_cour_id'], $cc['original_time_group']);
    $new = getCourseScheduleInfo($pdo, $cc['new_cour_id'], $cc['new_time_group']);

    if (!$ori || !$new) {
        error_log("Mail error: course_time not found for cour_id ori={$cc['original_cour_id']} or new={$cc['new_cour_id']} with precise time group.");
        // 如果抓不到精確時段，可以發送警告信件，但這裡先阻止發送，避免資訊錯誤
        return false;
    }
    
    // (您的 getCourseScheduleInfo 已經返回 Y/m/d - Y/m/d 格式，這裡無需再轉換，保留原變數名)
    $ori_period = $ori['period'];
    $new_period = $new['period'];


    // 🧩 組出你要的區塊文字
    $ori_html = "
        <strong>{$cc['original_course_name']}</strong><br>
        🕓 課程期間：{$ori_period}<br>
        📅 上課日：每週{$ori['week']}，共 {$ori['total_sessions']} 堂<br>
        ⏰ 課程時間：{$ori['time']}<br>
        🏫 地點：{$ori['place']}<br>
        👩‍🏫 老師：{$ori['teacher']}<br>
        上課日期：{$ori['dates']}<br>
    ";

    $new_html = "
        <strong>{$cc['new_course_name']}</strong><br>
        🕓 課程期間：{$new_period}<br>
        📅 上課日：每週{$new['week']}，共 {$new['total_sessions']} 堂<br>
        ⏰ 課程時間：{$new['time']}<br>
        🏫 地點：{$new['place']}<br>
        👩‍🏫 老師：{$new['teacher']}<br>
        上課日期：{$new['dates']}<br>
    ";

    // 建立 PHPMailer（用完整 namespace）
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    try {
        // SMTP 設定
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = '123Testhhh@gmail.com';
        $mail->Password   = 'xzpx aewr cagf aswl';
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        // 收件人
        $mail->setFrom('your-email@gmail.com', '課程管理系統');
        $mail->addAddress($cc['mem_email'], $cc['mem_student_name']);

        // 🔔 信件內容
        if ($is_approved) {
            $mail->Subject = '【課程管理系統】您的換課申請已核准';
            $mail->isHTML(true);
            $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 640px; margin:auto;'>
                    <h2>親愛的 {$cc['mem_student_name']} 您好：</h2>
                    <p>您的換課申請已<b>核准</b>，詳細資訊如下：</p>
                    <h3>原課程 (已退選時段)</h3>
                    <div style='margin-left:1em;'>{$ori_html}</div>
                    <h3>新課程 (已加入時段)</h3>
                    <div style='margin-left:1em;'>{$new_html}</div>
                    <p>請登入系統查看最新課程列表。</p>
                    <p>© AI教學中心</p>
                </div>
            ";
        } else {
            $mail->Subject = '【課程管理系統】您的換課申請已拒絕';
            $mail->isHTML(true);
            $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 640px; margin:auto;'>
                    <h2>親愛的 {$cc['mem_student_name']} 您好：</h2>
                    <p>很抱歉，您的換課申請已<b>被拒絕</b>，詳細資訊如下：</p>
                    <p><strong>拒絕原因：</strong>" . nl2br(htmlspecialchars($cc['cha_response'] ?? '未提供')) . "</p>
                    <h3>原課程</h3>
                    <div style='margin-left:1em;'>{$ori_html}</div>
                    <h3>申請換至</h3>
                    <div style='margin-left:1em;'>{$new_html}</div>
                    <p>如有疑問，歡迎與我們聯繫。</p>
                    <p>© AI教學中心</p>
                </div>
            ";
        }

        $mail->send();
        return true;

    } catch (\Exception $e) {
        error_log("Mail error: " . $e->getMessage());
        $_SESSION['mail_error'] = "信件通知發送失敗，請檢查系統設定：" . $e->getMessage();
        return false;
    }
}


/* ----------------------------------------------------
    ✔ 核准與拒絕 (此處邏輯保持不變)
---------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['approve'])) {

        $cha_id = $_POST['cha_id'];

        // 更新狀態
        $pdo->prepare("UPDATE change_course SET cha_state = 1 WHERE cha_id = ?")
            ->execute([$cha_id]);

        // 取得資料
        $stmt = $pdo->prepare("SELECT mem_id, original_cour_id, new_cour_id FROM change_course WHERE cha_id = ?");
        $stmt->execute([$cha_id]);
        $cc = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cc) {
            // 原課程取消
            $pdo->prepare("UPDATE member_course SET m_cour_state = 3 WHERE mem_id = ? AND cour_id = ?")
                ->execute([$cc['mem_id'], $cc['original_cour_id']]);

            // 新課程加入
            $pdo->prepare("
                INSERT INTO member_course (mem_id, cour_id, m_cour_state)
                VALUES (?, ?, 0)
                ON DUPLICATE KEY UPDATE m_cour_state = 0
            ")->execute([$cc['mem_id'], $cc['new_cour_id']]);
        }

        sendEmailNotification($pdo, $cha_id, true);

        $_SESSION['success_message'] = "換課申請已核准";
        header("Location: review_change_requests.php");
        exit();
    }

    if (isset($_POST['reject'])) {

        $cha_id = $_POST['cha_id'];
        $response = trim($_POST['response']);

        if ($response === '') {
            $_SESSION['error_message'] = "拒絕原因不能空白";
            header("Location: review_change_requests.php");
            exit();
        }

        // 這裡需要先取得 cha_response 的值，因為 sendEmailNotification 函式需要它來發送給學生
        $stmt = $pdo->prepare("
            UPDATE change_course
            SET cha_state = 2, cha_response = ?
            WHERE cha_id = ?
        ");
        $stmt->execute([$response, $cha_id]);
        
        // 由於 cha_response 已經更新到資料庫，sendEmailNotification 會從資料庫取得最新值
        sendEmailNotification($pdo, $cha_id, false);

        $_SESSION['success_message'] = "換課申請已拒絕";
        header("Location: review_change_requests.php");
        exit();
    }
}

/* ----------------------------------------------------
    ✔ 查詢老師需要審核的申請
    【邏輯】：審核權限應根據學生要換入的「新課程」的「精確時段」所屬的老師來決定。
---------------------------------------------------- */
$stmt = $pdo->prepare("
    SELECT cc.*, m.mem_student_name,
           oc.cour_name AS original_course_name,
           nc.cour_name AS new_course_name
    FROM change_course cc
    JOIN member m ON cc.mem_id = m.mem_id
    JOIN course oc ON cc.original_cour_id = oc.cour_id
    JOIN course nc ON cc.new_cour_id = nc.cour_id
    -- 確保只抓取老師有權限審核的換課，即換入時段的 tea_id 等於目前登入的 $teacher_id
    JOIN course_time ct1 ON ct1.course_ti_id = cc.new_time_group 
    WHERE cc.cha_state = 0
      AND ct1.tea_id = ?
    ORDER BY cc.cha_operation_date_and_time DESC
");
$stmt->execute([$teacher_id]);
$change_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);


// 幫每一筆申請補上 HTML 顯示資訊 (使用精確的 time_group)
foreach ($change_requests as &$request) {
    // ⭐ 核心修正：使用精確的 original_time_group
    $ori = getCourseScheduleInfo($pdo, $request['original_cour_id'], $request['original_time_group']);
    // ⭐ 核心修正：使用精確的 new_time_group
    $new = getCourseScheduleInfo($pdo, $request['new_cour_id'], $request['new_time_group']);

    // 預設值處理
    $ori = $ori ?? ['teacher' => '查無資料', 'week' => 'N/A', 'time' => '--:--', 'period' => 'N/A – N/A'];
    $new = $new ?? ['teacher' => '查無資料', 'week' => 'N/A', 'time' => '--:--', 'period' => 'N/A – N/A'];


    // 原課程資訊
    $p_ori = explode(' – ', $ori['period']);
    $startDate_ori = isset($p_ori[0]) ? $p_ori[0] : '';
    $endDate_ori   = isset($p_ori[1]) ? $p_ori[1] : '';

    $request['original_course_display_html'] = "
        <span style='color:#555;'>教師：".htmlspecialchars($ori['teacher'])."</span><br>
        <span style='color:#666;'>📅 {$startDate_ori} – {$endDate_ori}</span><br>
        <span style='color:#666;'>⏰ 每週{$ori['week']} {$ori['time']}</span>
    ";

    // 新課程資訊
    $p_new = explode(' – ', $new['period']);
    $startDate_new = isset($p_new[0]) ? $p_new[0] : '';
    $endDate_new   = isset($p_new[1]) ? $p_new[1] : '';

    $request['new_course_display_html'] = "
        <span style='color:#555;'>教師：".htmlspecialchars($new['teacher'])."</span><br>
        <span style='color:#666;'>📅 {$startDate_new} – {$endDate_new}</span><br>
        <span style='color:#666;'>⏰ 每週{$new['week']} {$new['time']}</span>
    ";
}
unset($request);

// 🔔 通知列表 (保持原樣)
$stmt = $pdo->prepare("
    SELECT * FROM teacher_notifications 
    WHERE tea_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$teacher_id]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 標記通知為已讀 (保持原樣)
$stmt = $pdo->prepare("
    UPDATE teacher_notifications 
    SET is_read = 1 
    WHERE tea_id = ? AND is_read = 0
");
$stmt->execute([$teacher_id]);
?>


<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>換課管理</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="common.css">
</head>

<body>
<?php include 'sidebar.php'; ?>

<div id="content">
    <?php include 'navbar.php'; ?>

    <div class="container-fluid mt-4">
    <h2 class="mb-4">🔄換課管理</h2>

        <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= $_SESSION['success_message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?= $_SESSION['error_message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['warning_message'])): ?>
        <div class="alert alert-warning alert-dismissible" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= $_SESSION['warning_message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['warning_message']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['mail_error'])): ?>
        <div class="alert alert-warning alert-dismissible" role="alert">
            <i class="fas fa-envelope me-2"></i><?= $_SESSION['mail_error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['mail_error']); ?>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="alert alert-info mb-0">
                <i class="fas fa-info-circle me-2"></i>目前<?= empty($change_requests) ? '沒有' : '共有 ' . count($change_requests) . ' 筆' ?>待審核的換課申請。
            </div>
            
            <div class="dropdown">
                <button class="btn btn-primary dropdown-toggle position-relative" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-bell"></i>
                    <?php 
                        $unread_count = 0;
                        foreach ($notifications as $notification) {
                            if (!$notification['is_read']) {
                                $unread_count++;
                            }
                        }
                        if ($unread_count > 0): 
                    ?>
                        <span class="notification-badge bg-danger rounded-pill"><?= $unread_count ?></span>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu notification-dropdown" aria-labelledby="notificationDropdown">
                    <?php if (empty($notifications)): ?>
                        <li class="notification-item text-center py-3">沒有通知</li>
                    <?php else: ?>
                        <?php foreach ($notifications as $notification): ?>
                            <li class="notification-item <?= $notification['is_read'] ? '' : 'unread' ?>">
                                <div class="notification-content"><?= htmlspecialchars($notification['content']) ?></div>
                                <div class="notification-time mt-2">
                                    <i class="far fa-clock me-1"></i><?= date('Y-m-d H:i', strtotime($notification['created_at'])) ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <?php if (!empty($change_requests)): ?>
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>申請日期</th>
                            <th>學員姓名</th>
                            <th>原課程 (換出)</th>
                            <th>新課程 (換入)</th>
                            <th>換課原因</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($change_requests as $request): ?>
                            <tr>
                                <td><?= date('Y-m-d H:i', strtotime($request['cha_operation_date_and_time'])) ?></td>
                                <td><?= htmlspecialchars($request['mem_student_name']) ?></td>
                                
                                <td>
                                    <div style="font-size:14px; line-height:1.6;">
                                        <strong style="font-size:15px; color:#333;">
                                            <?= htmlspecialchars($request['original_course_name']) ?>
                                        </strong><br>
                                        <?= $request['original_course_display_html'] ?>
                                    </div>
                                </td>

                                <td>
                                    <div style="font-size:14px; line-height:1.5;">
                                        <strong style="font-size:15px; color:#333;">
                                            <?= htmlspecialchars($request['new_course_name']) ?>
                                        </strong><br>
                                        <?= $request['new_course_display_html'] ?>
                                    </div>
                                </td>

                                <td><?= nl2br(htmlspecialchars($request['cha_reason'])) ?></td>
                                <td>
                                    <div class="d-flex action-buttons">
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="cha_id" value="<?= $request['cha_id'] ?>">
                                            <button type="submit" name="approve" class="btn btn-success btn-sm me-2">
                                                <i class="fas fa-check"></i> 核准
                                            </button>
                                        </form>
                                        
                                        <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                                data-bs-target="#reviewModal" 
                                                data-id="<?= $request['cha_id'] ?>">
                                            <i class="fas fa-times"></i> 拒絕
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h5 class="modal-title" id="reviewModalLabel">拒絕換課申請</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="cha_id" id="modalChaId" value="">
                        <div class="mb-3">
                            <label for="response" class="form-label">拒絕原因 <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="response" name="response" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" name="reject" class="btn btn-danger">
                            <i class="fas fa-times"></i> 確認拒絕
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var reviewModal = document.getElementById('reviewModal');
        reviewModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var chaId = button.getAttribute('data-id');
            
            var modal = this;
            modal.querySelector('#modalChaId').value = chaId;
        });
    </script>
</div>
</body>
</html>