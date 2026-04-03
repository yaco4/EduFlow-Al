<?php
session_start();

// 檢查用戶是否已登入
if (!isset($_SESSION["mem_id"])) {
    header("Location: index.php");
    exit();
}

// ⚠️ 只需要載入 PDO 連線，不要再引入舊的 mysqli
require_once __DIR__ . '/db_connect.php';

// 獲取用戶資訊
$mem_id = $_SESSION["mem_id"];

// 處理請假申請提交
$submit_message = "";
$submit_status = "";
$new_leave_id = null;

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["submit_leave"])) {
    try {
        $leave_start_date = $_POST["leave_start_date"];
        $leave_end_date = $_POST["leave_end_date"];
        $course_id = $_POST["cour_id"];
        $leave_reason = $_POST["leave_reason"];
        $leave_type = $_POST["leave_type"];
        
        // 檢查用戶是否真的有報名這課
        $check_stmt = $pdo->prepare("SELECT * FROM member_course WHERE mem_id = ? AND cour_id = ?");
        $check_stmt->execute([$mem_id, $course_id]);
        
        if ($check_stmt->rowCount() > 0) {

            // 插入請假申請
            $stmt = $pdo->prepare("
                INSERT INTO leave_applications 
                (user_id, cour_id, leave_start_date, leave_end_date, leave_reason, leave_type, status, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, '已提交', NOW(), NOW())
            ");
            
            $stmt->execute([$mem_id, $course_id, $leave_start_date, $leave_end_date, $leave_reason, $leave_type]);
            
            $new_leave_id = $pdo->lastInsertId();
            
            $submit_message = "請假已成功提交！";
            $submit_status = "success";

        } else {
            $submit_message = "您未報名此課程，無法申請請假！";
            $submit_status = "danger";
        }
        
    } catch(PDOException $e) {
        $submit_message = "提交失敗：" . $e->getMessage();
        $submit_status = "danger";
    }
}


// 處理補請假申請
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["submit_makeup_leave"])) {
    try {
        $absence_id = $_POST["absence_id"];
        $makeup_leave_reason = $_POST["makeup_leave_reason"];
        $makeup_leave_type = $_POST["makeup_leave_type"];
        
        // 查缺勤紀錄
        $absence_stmt = $pdo->prepare("
            SELECT a.*, c.cour_name, c.tea_id 
            FROM attendance a 
            LEFT JOIN course c ON a.cour_id = c.cour_id 
            WHERE a.id = ? AND a.user_id = ?
        ");
        $absence_stmt->execute([$absence_id, $mem_id]);
        $absence_info = $absence_stmt->fetch();
        
        if ($absence_info) {

            // 判斷是否超過7天
            $absence_date = new DateTime($absence_info['date']);
            $today = new DateTime();
            $interval = $today->diff($absence_date);

            if ($interval->days > 7) {
                throw new Exception("此缺勤記錄已超過7天期限，無法補請假。");
            }

            // 判斷是否已申請過補請假
            $existing_makeup = $pdo->prepare("
                SELECT id FROM leave_applications 
                WHERE user_id = ? AND absence_id = ? AND is_makeup_leave = 1
            ");
            $existing_makeup->execute([$mem_id, $absence_id]);

            if ($existing_makeup->fetch()) {
                throw new Exception("此曠課紀錄已申請過補請假。");
            }

            // 補請假插入
            $stmt = $pdo->prepare("
                INSERT INTO leave_applications 
                (user_id, cour_id, leave_start_date, leave_end_date, leave_reason, leave_type, status, created_at, updated_at, is_makeup_leave, absence_id) 
                VALUES (?, ?, ?, ?, ?, ?, '已提交', NOW(), NOW(), 1, ?)
            ");
            $stmt->execute([
                $mem_id,
                $absence_info['cour_id'],
                $absence_info['date'],
                $absence_info['date'],
                $makeup_leave_reason,
                $makeup_leave_type,
                $absence_id
            ]);

            $submit_message = "補請假申請已提交！";
            $submit_status = "success";

        } else {
            $submit_message = "找不到對應缺勤紀錄！";
            $submit_status = "danger";
        }

    } catch(Exception $e) {
        $submit_message = "補請假失敗：" . $e->getMessage();
        $submit_status = "danger";
    }
}


// 取得用戶課程列表
try {
    $stmt = $pdo->prepare("
        SELECT 
            mc.cour_id,
            COALESCE(c.cour_name, CONCAT('課程 #', mc.cour_id)) AS cour_name,
            COALESCE(t.tea_name, '未指定') AS tea_name
        FROM member_course mc
        LEFT JOIN course c ON mc.cour_id = c.cour_id
        LEFT JOIN course_time ct ON mc.cour_id = ct.cour_id 
            AND ct.course_ti_id = (SELECT MIN(course_ti_id) FROM course_time WHERE cour_id = mc.cour_id)
        LEFT JOIN teacher t ON ct.tea_id = t.tea_id
        WHERE mc.mem_id = ?
        GROUP BY mc.cour_id
        ORDER BY c.cour_name ASC
    ");
    $stmt->execute([$mem_id]);
    $courses = $stmt->fetchAll();

} catch(PDOException $e) {
    $courses = [];
}


// 取得已提交請假紀錄
try {
    $stmt = $pdo->prepare("
        SELECT la.*, 
            COALESCE(c.cour_name, CONCAT('課程 #', la.cour_id)) AS cour_name,
            COALESCE(t.tea_name, '未指定') AS tea_name
        FROM leave_applications la
        LEFT JOIN course c ON la.cour_id = c.cour_id
        LEFT JOIN course_time ct ON la.cour_id = ct.cour_id 
            AND ct.course_ti_id = (SELECT MIN(course_ti_id) FROM course_time WHERE cour_id = la.cour_id)
        LEFT JOIN teacher t ON ct.tea_id = t.tea_id
        WHERE la.user_id = ?
        ORDER BY la.created_at DESC
    ");
    $stmt->execute([$mem_id]);
    $leaves = $stmt->fetchAll();

} catch(PDOException $e) {
    $leaves = [];
}


// 取得缺勤紀錄
try {
    $stmt = $pdo->prepare("
        SELECT a.id, a.date, a.start_time, a.end_time, a.status, a.cour_id,
            COALESCE(c.cour_name, CONCAT('課程 #', a.cour_id)) AS cour_name,
            COALESCE(t.tea_name, '未指定') AS tea_name
        FROM attendance a
        LEFT JOIN course c ON a.cour_id = c.cour_id
        LEFT JOIN course_time ct ON a.cour_id = ct.cour_id 
            AND ct.course_ti_id = (SELECT MIN(course_ti_id) FROM course_time WHERE cour_id = a.cour_id)
        LEFT JOIN teacher t ON ct.tea_id = t.tea_id
        WHERE a.user_id = ? AND (a.status = '缺席' OR a.status = 'absent')
        ORDER BY a.date DESC
    ");
    $stmt->execute([$mem_id]);
    $absences = $stmt->fetchAll();

    // 標記是否已補請假、是否超期
    foreach ($absences as &$absence) {

        // 是否已補請假
        $makeup_stmt = $pdo->prepare("
            SELECT id FROM leave_applications 
            WHERE user_id = ? AND absence_id = ? AND is_makeup_leave = 1
        ");
        $makeup_stmt->execute([$mem_id, $absence["id"]]);
        $absence["has_makeup_leave"] = $makeup_stmt->fetch() ? true : false;

        // 是否超過 7 天
        $absence_date = new DateTime($absence["date"]);
        $today = new DateTime();
        $interval = $today->diff($absence_date);
        $absence["is_overdue"] = $interval->days > 7;
    }

} catch(PDOException $e) {
    $absences = [];
}


// 取得使用者姓名
try {
    $stmt = $pdo->prepare("SELECT mem_student_name, mem_account_number FROM member WHERE mem_id = ?");
    $stmt->execute([$mem_id]);
    $user = $stmt->fetch();

    $user_name = $user["mem_student_name"] ?? $user["mem_account_number"];

} catch(PDOException $e) {
    $user_name = "用戶";
}


// 格式化當前日期與時間供顯示用
$current_date = date("Y年m月d日");
$current_day = date("l"); // 星期幾
$day_translations = [
    'Monday' => '星期一',
    'Tuesday' => '星期二',
    'Wednesday' => '星期三',
    'Thursday' => '星期四',
    'Friday' => '星期五',
    'Saturday' => '星期六',
    'Sunday' => '星期日'
];
$current_day_zh = $day_translations[$current_day];
$current_time = date("H:i");
?>

<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>請假申請</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <?php include 'navbar.php'; ?>
    
    <!-- 主要內容 -->
    <div class="content-wrapper">
        <div class="container">
            <!-- 請假申請頁面主標題 -->
            <div class="section-header">
                <h1 class="text-center"><i class="bi bi-calendar-x"></i> 請假申請</h1>
                <p class="text-center text-muted">申請請假、查看請假記錄及缺勤狀態</p>
            </div>
            
            <!-- 如果有提交訊息，顯示提示 -->
            <?php if(!empty($submit_message)): ?>
                <div class="alert alert-<?php echo $submit_status; ?> alert-dismissible fade show mb-4" role="alert">
                    <i class="bi <?php echo ($submit_status == 'success') ? 'bi-check-circle' : 'bi-exclamation-triangle'; ?>"></i> 
                    <?php echo $submit_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- 主內容區塊 -->
            <div class="row">
                <!-- 學生資訊卡片 -->
                <div class="col-md-4 mb-4">
                    <div class="card student-info-card">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="bi bi-person-badge"></i> 學生資訊</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-3">
                                <div class="student-avatar me-3">
                                    <i class="bi bi-person-circle"></i>
                                </div>
                                <div>
                                    <h5 class="mb-0"><?php echo htmlspecialchars($user_name); ?></h5>
                                    <small class="text-muted">學員ID: <?php echo htmlspecialchars($mem_id); ?></small>
                                </div>
                            </div>
                            <hr>
                            <!-- 已移除「當前學期」這一列 -->
                            <div class="d-flex justify-content-between mb-2">
                                <span><i class="bi bi-calendar-check text-info me-2"></i>請假申請數：</span>
                                <strong><?php echo count($leaves); ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span><i class="bi bi-exclamation-triangle text-danger me-2"></i>曠課次數：</span>
                                <strong><?php echo count($absences); ?></strong>
                            </div>
                        </div>
                    </div>
                    
                    <!-- 請假說明 -->
                    <div class="card mt-4 guide-card">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="bi bi-info-circle"></i> 請假須知</h5>
                        </div>
                        <div class="card-body">
                            <ul class="leave-guide">
                                <li><i class="bi bi-check-circle-fill text-success"></i> 請假提交後將自動記錄至系統</li>
                                <li><i class="bi bi-check-circle-fill text-success"></i> 事病假須提供詳細說明</li>
                                <li><i class="bi bi-check-circle-fill text-success"></i> 請假提交後將不計入曠課紀錄</li>
                                <li><i class="bi bi-info-circle-fill text-info"></i> 可針對已發生的曠課進行補請假</li>
                                <li><i class="bi bi-exclamation-triangle-fill text-danger"></i> 曠課者，請在7天內完成補請假</li>
                                <li><i class="bi bi-exclamation-triangle-fill text-danger"></i> 未請假且未簽到者，系統將自動標記為曠課</li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- 請假申請表單 -->
                <div class="col-md-8 mb-4">
                    <div class="card leave-application-card">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="bi bi-file-earmark-text"></i> 請假申請表</h5>
                        </div>
                        <div class="card-body">
                            <form action="" method="POST">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="leave_start_date" class="form-label"><i class="bi bi-calendar-event"></i> 請假開始日期</label>
                                        <input type="date" class="form-control" id="leave_start_date" name="leave_start_date" required min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="leave_end_date" class="form-label"><i class="bi bi-calendar-event"></i> 請假結束日期</label>
                                        <input type="date" class="form-control" id="leave_end_date" name="leave_end_date" required min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="cour_id" class="form-label"><i class="bi bi-book"></i> 請假課程</label>
                                    <select class="form-select" id="cour_id" name="cour_id" required>
                                        <option value="" selected disabled>
                                            <?php echo count($courses) > 0 ? '請選擇請假課程' : '您目前沒有報名任何課程'; ?>
                                        </option>
                                        <?php if (count($courses) > 0): ?>
                                            <?php foreach($courses as $course): ?>
                                                <option value="<?php echo htmlspecialchars($course['cour_id']); ?>">
                                                    <?php echo htmlspecialchars($course['cour_name']); ?>
                                                    <?php if ($course['tea_name'] !== '未指定'): ?>
                                                        (<?php echo htmlspecialchars($course['tea_name']); ?>)
                                                    <?php else: ?>
                                                        (教練未指定)
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <!-- 調試訊息（開發時使用） -->
                                    <?php if (isset($_GET['debug']) && $_GET['debug'] == '1'): ?>
                                    <small class="text-muted d-block mt-1 border p-2 bg-light">
                                        <strong>[調試信息]</strong><br>
                                        會員ID: <?php echo htmlspecialchars($mem_id); ?> | 
                                        Session: <?php echo isset($_SESSION["mem_id"]) ? '✓' : '✗'; ?><br>
                                        Member Course 記錄: <?php echo $check_result['cnt'] ?? 'N/A'; ?> |
                                        課程數量: <?php echo count($courses); ?><br>
                                        數據庫: <?php echo htmlspecialchars($dbname); ?> |
                                        時間: <?php echo date('Y-m-d H:i:s'); ?>
                                    </small>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="leave_type" class="form-label"><i class="bi bi-tag"></i> 請假類型</label>
                                    <select class="form-select" id="leave_type" name="leave_type" required>
                                        <option value="">請選擇請假類型</option>
                                        <option value="病假">病假</option>
                                        <option value="事假">事假</option>
                                        <option value="其他">其他</option>
                                    </select>
                                </div>
                                                                
                                <div class="mb-4">
                                    <label for="leave_reason" class="form-label"><i class="bi bi-chat-left-text"></i> 請假原因</label>
                                    <textarea class="form-control" id="leave_reason" name="leave_reason" rows="4" required placeholder="請詳細說明請假原因..."></textarea>
                                </div>
                                
                                <div class="d-grid">
                                    <button type="submit" name="submit_leave" class="btn btn-primary btn-lg">
                                        <i class="bi bi-send"></i> 提交請假申請
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 請假紀錄 Tab 系統 -->
            <div class="card mt-4 mb-5">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="leaveRecordTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="submitted-tab" data-bs-toggle="tab" data-bs-target="#submitted" type="button" role="tab" aria-controls="submitted" aria-selected="true">
                                <i class="bi bi-check-circle"></i> 已提交請假
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="absence-tab" data-bs-toggle="tab" data-bs-target="#absence" type="button" role="tab" aria-controls="absence" aria-selected="false">
                                <i class="bi bi-exclamation-triangle"></i> 曠課紀錄
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content" id="leaveRecordTabsContent">
                        <!-- 已提交請假 -->
                        <div class="tab-pane fade show active" id="submitted" role="tabpanel" aria-labelledby="submitted-tab">
                            <?php if (count($leaves) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>提交日期</th>
                                            <th>課程名稱</th>
                                            <th>請假類型</th>
                                            <th>請假期間</th>
                                            <th>狀態</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($leaves as $leave): ?>
                                        <tr data-leave-id="<?php echo $leave['id']; ?>" <?php echo ($new_leave_id && $leave['id'] == $new_leave_id) ? 'class="table-warning"' : ''; ?>>
                                            <td><?php echo date('Y-m-d', strtotime($leave['created_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($leave['cour_name'] ?? '未知課程'); ?>
                                                <?php if(!empty($leave['tea_name']) && $leave['tea_name'] !== '未指定'): ?>
                                                    <br><small class="text-muted">教練: <?php echo htmlspecialchars($leave['tea_name']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                <td>
                                    <span class="badge bg-info">
                                        <?php 
                                        if (isset($leave['is_makeup_leave']) && $leave['is_makeup_leave']) {
                                            // 如果是補請假，顯示實際選擇的請假類型而不是"補請假"
                                            echo htmlspecialchars($leave['leave_type'] ?? '未指定');
                                        } else {
                                            echo htmlspecialchars($leave['leave_type'] ?? '未指定');
                                        }
                                        ?>
                                    </span>
                                </td>
                                            <td><?php echo $leave['leave_start_date']; ?> 至 <?php echo $leave['leave_end_date']; ?></td>
                                            <td>
                                                <span class="badge bg-success">
                                                    <?php 
                                                    if (isset($leave['is_makeup_leave']) && $leave['is_makeup_leave']) {
                                                        echo '補請假已提交';
                                                    } else {
                                                        echo '已提交';
                                                    }
                                                    ?>
                                                </span>
                                                <?php if ($new_leave_id && $leave['id'] == $new_leave_id): ?>
                                                <span class="badge bg-warning ms-1">
                                                    <i class="bi bi-star-fill"></i> 新
                                                </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary view-details" data-id="<?php echo $leave['id']; ?>">
                                                    <i class="bi bi-eye"></i> 詳情
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-info text-center">
                                <i class="bi bi-info-circle"></i> 目前沒有請假申請記錄。
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- 曠課紀錄 -->
                        <div class="tab-pane fade" id="absence" role="tabpanel" aria-labelledby="absence-tab">
                            <?php if (count($absences) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>日期</th>
                                            <th>課程名稱</th>
                                            <th>時間</th>
                                            <th>狀態</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($absences as $absence): ?>
                                        <tr>
                                            <td><?php echo $absence['date']; ?></td>
                                            <td><?php echo htmlspecialchars($absence['cour_name']); ?></td>
                                            <td><?php echo $absence['start_time']; ?> - <?php echo $absence['end_time']; ?></td>
                                            <td><span class="badge bg-danger">曠課</span></td>
                                            <td>
                                                <?php if ($absence['has_makeup_leave']): ?>
                                                    <span class="badge bg-secondary">已補請假</span>
                                                <?php elseif ($absence['is_overdue']): ?>
                                                    <span class="badge bg-dark">已超過7天</span>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-outline-warning make-up-request" data-id="<?php echo $absence['id']; ?>" data-course="<?php echo htmlspecialchars($absence['cour_name']); ?>" data-date="<?php echo $absence['date']; ?>">
                                                        <i class="bi bi-arrow-repeat"></i> 補請假
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-success text-center">
                                <i class="bi bi-check-circle"></i> 恭喜！目前沒有曠課紀錄。
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 請假詳情 Modal -->
    <div class="modal fade" id="leaveDetailsModal" tabindex="-1" aria-labelledby="leaveDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="leaveDetailsModalLabel">
                        <i class="bi bi-file-earmark-text"></i> 請假申請詳情
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="leaveDetailsContent">
                    <!-- 動態載入內容 -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 補請假 Modal -->
    <div class="modal fade" id="makeupLeaveModal" tabindex="-1" aria-labelledby="makeupLeaveModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="makeupLeaveModalLabel">
                        <i class="bi bi-arrow-repeat"></i> 補請假申請
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="makeupLeaveForm" method="POST">
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> 針對已發生的曠課進行補請假申請
                        </div>
                        <div class="mb-3">
                            <label class="form-label">曠課資訊</label>
                            <div class="card bg-light">
                                <div class="card-body">
                                    <p class="mb-1"><strong>課程：</strong><span id="makeup-course-name"></span></p>
                                    <p class="mb-0"><strong>日期：</strong><span id="makeup-absence-date"></span></p>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="makeup_leave_type" class="form-label"><i class="bi bi-tag"></i> 補請假類型</label>
                            <select class="form-select" id="makeup_leave_type" name="makeup_leave_type" required>
                                <option value="">請選擇補請假類型</option>
                                <option value="病假">病假</option>
                                <option value="事假">事假</option>
                                <option value="其他">其他</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="makeup_leave_reason" class="form-label"><i class="bi bi-chat-left-text"></i> 補請假原因</label>
                            <textarea class="form-control" id="makeup_leave_reason" name="makeup_leave_reason" rows="4" required placeholder="請詳細說明補請假的原因..."></textarea>
                        </div>
                        <input type="hidden" id="makeup-absence-id" name="absence_id" value="">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" name="submit_makeup_leave" class="btn btn-warning">
                            <i class="bi bi-send"></i> 提交補請假
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

       <?php include 'footer.php'; ?>


    <!-- JavaScript -->
    <script>
        // 請假詳情查看功能
        document.querySelectorAll('.view-details').forEach(button => {
            button.addEventListener('click', function() {
                const leaveId = this.getAttribute('data-id');
                
                // 從 PHP 資料中找到對應的請假記錄
                const leaves = <?php echo json_encode($leaves); ?>;
                const currentLeave = leaves.find(leave => leave.id == leaveId);
                
                const modalContent = document.getElementById('leaveDetailsContent');
                modalContent.innerHTML = `
                    <div class="row">
                        <div class="col-md-6">
                            <h6><i class="bi bi-book"></i> 課程資訊</h6>
                            <p><strong>課程名稱：</strong>${currentLeave.cour_name || '未知課程'}</p>
                            <p><strong>教練：</strong>${currentLeave.tea_name || '未指定'}</p>
                        </div>
                        <div class="col-md-6">
                            <h6><i class="bi bi-calendar"></i> 請假時間</h6>
                            <p><strong>開始日期：</strong>${currentLeave.leave_start_date}</p>
                            <p><strong>結束日期：</strong>${currentLeave.leave_end_date}</p>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <h6><i class="bi bi-tag"></i> 請假類型</h6>
                            <p><span class="badge bg-info">${currentLeave.leave_type || '未指定'}</span></p>
                        </div>
                        <div class="col-md-6">
                            <h6><i class="bi bi-check-circle"></i> 申請狀態</h6>
                            <p><span class="badge bg-success">${currentLeave.status || '已提交'}</span></p>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <h6><i class="bi bi-chat-left-text"></i> 請假原因</h6>
                            <div class="card bg-light">
                                <div class="card-body">
                                    <p class="mb-0">${currentLeave.leave_reason || '未提供原因'}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <h6><i class="bi bi-clock"></i> 申請時間</h6>
                            <p>${currentLeave.created_at}</p>
                        </div>
                        <div class="col-md-6">
                            <h6><i class="bi bi-arrow-repeat"></i> 最後更新</h6>
                            <p>${currentLeave.updated_at}</p>
                        </div>
                    </div>
                `;
                
                const modal = new bootstrap.Modal(document.getElementById('leaveDetailsModal'));
                modal.show();
            });
        });

        // 補請假功能
        document.querySelectorAll('.make-up-request').forEach(button => {
            button.addEventListener('click', function() {
                const absenceId = this.getAttribute('data-id');
                const courseName = this.getAttribute('data-course');
                const absenceDate = this.getAttribute('data-date');
                
                // 填入補請假表單資訊
                document.getElementById('makeup-absence-id').value = absenceId;
                document.getElementById('makeup-course-name').textContent = courseName;
                document.getElementById('makeup-absence-date').textContent = absenceDate;
                
                const modal = new bootstrap.Modal(document.getElementById('makeupLeaveModal'));
                modal.show();
            });
        });

        // 日期驗證
        document.getElementById('leave_start_date').addEventListener('change', function() {
            const startDate = this.value;
            const endDateInput = document.getElementById('leave_end_date');
            
            if (startDate) {
                endDateInput.min = startDate;
                if (endDateInput.value && endDateInput.value < startDate) {
                    endDateInput.value = startDate;
                }
            }
        });

        document.getElementById('leave_end_date').addEventListener('change', function() {
            const endDate = this.value;
            const startDateInput = document.getElementById('leave_start_date');
            
            if (endDate && startDateInput.value && endDate < startDateInput.value) {
                alert('結束日期不能早於開始日期');
                this.value = startDateInput.value;
            }
        });

        // 表單提交前驗證
        document.querySelector('form').addEventListener('submit', function(e) {
            const startDate = document.getElementById('leave_start_date').value;
            const endDate = document.getElementById('leave_end_date').value;
            const reason = document.getElementById('leave_reason').value.trim();
            
            if (endDate < startDate) {
                e.preventDefault();
                alert('請假結束日期不能早於開始日期');
                return false;
            }
            
        });

        // 導覽列滾動效果
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('mainNavbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // 自動隱藏提示訊息
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert-dismissible');
            alerts.forEach(alert => {
                setTimeout(() => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }, 5000);
            });
        });

        // Tab 切換時的動畫效果
        document.querySelectorAll('#leaveRecordTabs button').forEach(button => {
            button.addEventListener('shown.bs.tab', function(e) {
                const targetPane = document.querySelector(e.target.getAttribute('data-bs-target'));
                targetPane.style.opacity = '0';
                targetPane.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    targetPane.style.transition = 'all 0.3s ease';
                    targetPane.style.opacity = '1';
                    targetPane.style.transform = 'translateY(0)';
                }, 50);
            });
        });

        // 如果成功提交請假，自動跳轉到已提交請假分頁並高亮新記錄
        <?php if($submit_status == 'success' && $new_leave_id): ?>
        document.addEventListener('DOMContentLoaded', function() {
            // 切換到已提交請假分頁
            const submittedTab = document.getElementById('submitted-tab');
            const submittedPane = document.getElementById('submitted');
            
            submittedTab.click();
            
            // 高亮新提交的記錄
            setTimeout(() => {
                const newRow = document.querySelector(`tr[data-leave-id="<?php echo $new_leave_id; ?>"]`);
                if (newRow) {
                    newRow.style.backgroundColor = '#fff3cd';
                    newRow.style.border = '2px solid #ffc107';
                    
                    // 3秒後移除高亮
                    setTimeout(() => {
                        newRow.style.backgroundColor = '';
                        newRow.style.border = '';
                        newRow.style.transition = 'all 0.5s ease';
                    }, 3000);
                    
                    // 滾動到該記錄
                    newRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }, 500);
            
            // 清空表單
            document.querySelector('form').reset();
        });
        <?php endif; ?>
    </script>
</body>
</html>
