<?php
session_start();
if (!isset($_SESSION['mem_id'])) {
    header('Location: login.php');
    exit;
}

$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';

$success_message = '';
$error_message = '';

// =========================================================================
//  輔助函式：解析 mem_ord_item JSON 取出課程 ID (來自您的範例)
// =========================================================================
function extractCourseIdsFlexible($node) {
    $ids = [];
    $walk = function ($n) use (&$ids, &$walk) {
        if (is_array($n)) {
            $looksLikeItem = isset($n['name']) || isset($n['time']);
            foreach ($n as $k => $v) {
                $key = is_string($k) ? strtolower($k) : $k;
                if (is_numeric($v)) {
                    if ($key === 'id' && $looksLikeItem) {
                        $ids[] = (int)$v;
                        continue;
                    }
                    if (
                        (is_string($key) && strpos($key, 'id') !== false &&
                            (strpos($key, 'cour') !== false || strpos($key, 'course') !== false))
                        || $key === 'cid'
                        || $key === 'c_id'
                    ) {
                        $ids[] = (int)$v;
                        continue;
                    }
                }
                $walk($v);
            }
        }
    };
    $walk($node);
    return array_values(array_unique(array_filter($ids, fn($x) => $x > 0)));
}

// 處理提交 (POST 區塊)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_change'])) {

    $original_course = $_POST['original_course'];
    // 【修改點 1】新增：抓取原課程時段的 ID，變數名為 original_ti_id
    $original_ti_id = $_POST['original_course_time']; 
    $new_course = $_POST['new_course'];
    $new_time_group = $_POST['new_course_time'];
    $reason = $_POST['reason'];

    try {
        $pdo->beginTransaction();

        // 【修改點 2】修正 INSERT 語句，加入 original_time_group 欄位
        $stmt = $pdo->prepare("
            INSERT INTO change_course
            (mem_id, original_cour_id, original_time_group, new_cour_id, new_time_group, cha_reason, cha_operation_date_and_time, cha_status)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), 'pending')
        ");
        // 【修改點 3】修正 execute 參數，加入 $original_ti_id
        $stmt->execute([$mem_id, $original_course, $original_ti_id, $new_course, $new_time_group, $reason]);


        // 【修改點 4】找原課程老師：使用精確的 original_time_group (即 course_ti_id) 來查詢
        $stmt = $pdo->prepare("
            SELECT ct.tea_id, t.tea_name, c.cour_name
            FROM course_time ct
            JOIN teacher t ON ct.tea_id = t.tea_id
            JOIN course c ON ct.cour_id = c.cour_id
            WHERE ct.course_ti_id = ?
        ");
        $stmt->execute([$original_ti_id]);
        $teacher_info = $stmt->fetch(PDO::FETCH_ASSOC);

        // 學生名
        $stmt = $pdo->prepare("SELECT mem_student_name FROM member WHERE mem_id = ?");
        $stmt->execute([$mem_id]);
        $student_info = $stmt->fetch(PDO::FETCH_ASSOC);

        // 新課名
        $stmt = $pdo->prepare("SELECT cour_name FROM course WHERE cour_id = ?");
        $stmt->execute([$new_course]);
        $new_course_name = $stmt->fetchColumn();

        // 插入老師通知
        // 檢查 $teacher_info 是否存在，防止找不到老師時報錯
        if ($teacher_info && $teacher_info['tea_id']) {
             $notification_content =
                 "學員 {$student_info['mem_student_name']} 申請從您的課程 {$teacher_info['cour_name']} 換至 {$new_course_name}（含指定時段），原因：{$reason}";

             $stmt = $pdo->prepare("
                 INSERT INTO teacher_notifications
                 (tea_id, content, is_read, related_course_id, created_at)
                 VALUES (?, ?, 0, ?, NOW())
             ");
             $stmt->execute([$teacher_info['tea_id'], $notification_content, $original_course]);
        }


        $pdo->commit();

        $success_message = '換課申請已成功提交，請等待審核';
        $_POST = [];

    } catch (Exception $e) {
        $pdo->rollBack();
        $error_message = "提交失敗：" . $e->getMessage();
    }
}


// =========================================================================
//  **新的** 撈已報名課程：合併 member_course 與 member_order_records
// =========================================================================
$owned_course_ids = []; 
$ids_from_mc = [];
$ids_from_orders = [];

// 1. 抓取 member_course 中的 ID (舊邏輯的 IDs)
$stmt = $pdo->prepare("
    SELECT cour_id
    FROM member_course
    WHERE mem_id = ? AND m_cour_state IN (0,1)
    GROUP BY cour_id
");
$stmt->execute([$mem_id]);
$ids_from_mc = $stmt->fetchAll(PDO::FETCH_COLUMN); // 只抓 cour_id 欄位

// 2. 抓取 member_order_records 中的 ID (JSON 解析)
$stmt = $pdo->prepare("
    SELECT mem_ord_item
    FROM member_order_records
    WHERE mem_id = ?
      AND mem_result = 1      -- 審核通過
      AND mem_ord_state = 0   -- 已繳費
      AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
");
$stmt->execute([$mem_id]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($orders as $order) {
    $decoded = json_decode($order['mem_ord_item'], true);
    if ($decoded) {
        $ids_from_orders = array_merge($ids_from_orders, extractCourseIdsFlexible($decoded));
    }
}

// 3. 合併並去重，得到最終的課程 ID 列表
$owned_course_ids = array_unique(array_merge($ids_from_mc, $ids_from_orders));
$enrolled_courses = [];

// 4. 用最終 ID 列表去 course 表抓取課程名稱
if (!empty($owned_course_ids)) {
    $placeholders = implode(',', array_fill(0, count($owned_course_ids), '?'));
    
    $sql = "SELECT cour_id, cour_name FROM course WHERE cour_id IN ($placeholders) ORDER BY cour_name";
    $stmt = $pdo->prepare($sql);
    // 注意: array_values 是確保鍵值從 0 開始連續，與 PDO::execute 匹配
    $stmt->execute(array_values($owned_course_ids));
    $enrolled_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// =========================================================================
//  撈可更換課程：排除已擁有的課程
// =========================================================================
$sql_new = "SELECT cour_id, cour_name FROM course WHERE cour_state = 0";
$params_new = [];

if (!empty($owned_course_ids)) {
    // 排除上面找到的 $owned_course_ids 列表
    $placeholders = implode(',', array_fill(0, count($owned_course_ids), '?'));
    $sql_new .= " AND cour_id NOT IN ($placeholders)";
    $params_new = array_values($owned_course_ids);
}

$sql_new .= " ORDER BY cour_name";

$stmt = $pdo->prepare($sql_new);
$stmt->execute($params_new);
$all_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>換課申請</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body { background-color:#f5f5f5; padding-top:20px; }
        .form-container { max-width:800px; margin:40px auto; padding:30px; background:white;
            border-radius:10px; box-shadow:0 4px 12px rgba(0,0,0,0.1); }
        .page-title { color:#3d5a80; margin-bottom:25px; text-align:center;
            padding-bottom:15px; font-weight:600; border-bottom:2px solid #eee; }
    </style>
</head>

<body>

<?php include 'navbar.php'; ?>

<div class="container form-container">

    <h2 class="page-title">換課申請</h2>

    <?php if ($success_message): ?>
        <div class="alert alert-success"><?= $success_message ?></div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger"><?= $error_message ?></div>
    <?php endif; ?>

    <form method="post">

        <div class="mb-4">
            <label class="form-label">原課程</label>
            <select class="form-select" id="original_course" name="original_course" required>
                <option value="">-- 請選擇 --</option>
                <?php if (empty($enrolled_courses)): ?>
                    <option disabled>查無可更換的已購課程</option>
                <?php else: ?>
                    <?php foreach ($enrolled_courses as $c): ?>
                        <option value="<?= $c['cour_id'] ?>"><?= $c['cour_name'] ?></option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>

        <div class="mb-4">
            <label class="form-label">原課程時段</label>
            <select class="form-select" id="original_course_time" name="original_course_time" required disabled>
                <option value="">-- 請先選擇原課程 --</option>
            </select>
        </div>


        <div class="mb-4">
            <label class="form-label">新課程</label>
            <select class="form-select" id="new_course" name="new_course" required>
                <option value="">-- 請選擇 --</option>
                <?php foreach ($all_courses as $c): ?>
                    <option value="<?= $c['cour_id'] ?>"><?= $c['cour_name'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>


        <div class="mb-4">
            <label class="form-label">新課程時段</label>
            <select class="form-select" id="new_course_time" name="new_course_time" required disabled>
                <option value="">-- 請先選擇新課程 --</option>
            </select>
        </div>


        <div class="mb-4">
            <label class="form-label">換課原因</label>
            <textarea class="form-control" name="reason" required></textarea>
        </div>


        <button type="submit" name="submit_change" class="btn btn-primary w-100">提交申請</button>
    </form>

</div>

<script>
// 【修改點 5】新增：原課程變動時，載入原課程時段
document.getElementById('original_course').addEventListener('change', function() {
    let cour_id = this.value;
    let timeSel = document.getElementById('original_course_time');

    timeSel.innerHTML = '<option>載入中...</option>';
    timeSel.disabled = true;

    if (!cour_id) {
        timeSel.innerHTML = '<option value="">-- 請先選擇原課程 --</option>';
        return;
    }

    // 呼叫 get_course_time_groups.php 取得該課程 ID 下的所有規律時段
    fetch('get_course_time_groups.php?cour_id=' + cour_id)
        .then(res => res.json())
        .then(data => {
            timeSel.innerHTML = '<option value="">-- 請選擇時段 --</option>'; // 確保有預設選項
            if (!data.length) {
                timeSel.innerHTML += '<option disabled>沒有可選時段</option>';
                return;
            }

            data.forEach(g => {
                let text =
                    `每週${g.week} ${g.time}｜${g.teacher}｜${g.place}（${g.count}堂）｜${g.start}–${g.end}`;
                // g.group_id 必須是該時段組的第一筆 course_ti_id
                timeSel.options.add(new Option(text, g.group_id)); 
            });

            timeSel.disabled = false;
        });
});

// 新課程變動時，載入新課程時段 (保持不變)
document.getElementById('new_course').addEventListener('change', function() {
    let cour_id = this.value;
    let timeSel = document.getElementById('new_course_time');

    timeSel.innerHTML = '<option>載入中...</option>';
    timeSel.disabled = true;

    if (!cour_id) {
        timeSel.innerHTML = '<option value="">-- 請先選擇新課程 --</option>';
        return;
    }

    fetch('get_course_time_groups.php?cour_id=' + cour_id)
        .then(res => res.json())
        .then(data => {
            timeSel.innerHTML = '<option value="">-- 請選擇時段 --</option>'; // 確保有預設選項
            if (!data.length) {
                timeSel.innerHTML += '<option disabled>沒有可選時段</option>';
                return;
            }

            data.forEach(g => {
                let text =
                    `每週${g.week} ${g.time}｜${g.teacher}｜${g.place}（${g.count}堂）｜${g.start}–${g.end}`;
                timeSel.options.add(new Option(text, g.group_id));
            });

            timeSel.disabled = false;
        });
});
</script>

    <?php include 'footer.php'; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // 自動關閉警告訊息
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                new bootstrap.Alert(alert).close();
            });
        }, 5000); // 5秒後自動關閉
    </script>
</body>
</html>