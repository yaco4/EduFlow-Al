<?php 
// attendance.php —— 使用 member + student_attendance(mem_id) 的學生簽到紀錄
session_start();
require_once 'db_connect.php';

$teacherId = $_SESSION['teacher_id'] ?? 0;
if (!$teacherId) {
    die('未登入教師');
}

//////////////////////////////
// 🔹 正確合併課程時段（同 cours_id、同老師、同地點、同星期、同時間）
//////////////////////////////
$sql = "
    SELECT
        c.cour_id,
        c.cour_name,

        MIN(ct.course_ti_id) AS course_ti_id,    -- 代表這組的代號
        ct.tea_id,
        ct.pla_id,

        MIN(ct.course_ti_date) AS start_date,
        MAX(ct.course_ti_date) AS end_date,

        ct.course_ti_week,
        ct.course_ti_start_time,
        ct.course_ti_end_time,

        GROUP_CONCAT(ct.course_ti_date ORDER BY ct.course_ti_date SEPARATOR ',') AS all_dates,

        t.tea_name,
        p.pla_pace_name
    FROM course_time ct
    JOIN course c ON c.cour_id = ct.cour_id
    LEFT JOIN teacher t ON t.tea_id = ct.tea_id
    LEFT JOIN place p ON p.pla_id = ct.pla_id
    WHERE ct.tea_id = ?
    GROUP BY 
        c.cour_id,
        ct.tea_id,
        ct.pla_id,
        ct.course_ti_week,
        ct.course_ti_start_time,
        ct.course_ti_end_time
    ORDER BY ct.course_ti_week, ct.course_ti_start_time
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

//////////////////////////////
// 🔹 月份清單（從 student_attendance 取）
//////////////////////////////
$stmt = $pdo->query("
    SELECT DISTINCT DATE_FORMAT(stu_att_sign_in_time, '%Y-%m') AS ym
    FROM student_attendance
    ORDER BY ym ASC
");
$allMonths = $stmt->fetchAll(PDO::FETCH_COLUMN);

$selectedYM = $_GET['ym'] ?? '';
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8" />
    <title>學生簽到紀錄</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="teacher.css">
    <link rel="stylesheet" href="common.css">
    
</head>

<body>
<?php include 'sidebar.php'; ?>

<div id="content" class="container-fluid">
<?php include 'navbar.php'; ?>

<div class="mt-4">
    <h2 class="mb-3">🕒學生簽到紀錄</h2>

    <!-- 搜尋學生 -->
    <input id="search-student" class="form-control mb-3" style="max-width:320px" placeholder="🔍 搜尋學生姓名..." />

    <!-- 月份 -->
    <div class="mb-3">
        <label class="form-label fw-bold">📆 選擇月份：</label>
        <div class="d-flex flex-wrap gap-2">

            <button 
                type="button"
                class="btn month-btn <?= $selectedYM === '' ? 'btn-primary active' : 'btn-outline-primary' ?>" 
                data-ym="">全部</button>

            <?php foreach ($allMonths as $ym): ?>
                <button 
                    type="button"
                    class="btn month-btn <?= $selectedYM === $ym ? 'btn-primary active' : 'btn-outline-primary' ?>" 
                    data-ym="<?= htmlspecialchars($ym) ?>">
                    <?= htmlspecialchars($ym) ?>
                </button>
            <?php endforeach; ?>

        </div>
    </div>

    <!-- 第一步：選擇課程（只看課名） -->
    <div class="mb-3">
        <label class="form-label fw-bold">📚 選擇課程：</label>
        <div class="d-flex flex-wrap gap-2">
            <?php
            // 先整理出「每門課只出現一次」
            $courseNames = [];
            foreach ($courses as $c) {
                $cid = $c['cour_id'];
                if (!isset($courseNames[$cid])) {
                    $courseNames[$cid] = $c['cour_name'];
                }
            }
            ?>

            <!-- 所有課程 -->
            <button
                type="button"
                class="course-course-btn student-class-btn active"
                data-cour-id="">
                <div class="fw-bold">所有課程</div>
            </button>

            <?php foreach ($courseNames as $cid => $name): ?>
                <button
                    type="button"
                    class="course-course-btn student-class-btn"
                    data-cour-id="<?= (int)$cid ?>">
                    <div class="fw-bold"><?= htmlspecialchars($name) ?></div>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 第二步：選擇該課程的時段區間（下拉選單 + 寄信按鈕） -->
    <div class="mb-3 d-flex align-items-end gap-3">
        <div class="flex-grow-1">
            <label for="time-range" class="form-label fw-bold">⏰ 選擇課程時段：</label>
           <!-- ✅ 改成 Bootstrap dropdown：可固定往下展開 -->
<div class="dropdown" style="max-width: 360px;">
    <button
        id="time-range-btn"
        type="button"
        class="form-select text-start dropdown-toggle"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        disabled
        style="max-width: 360px;"
    >
        全部時段
    </button>

    <ul
        id="time-range-menu"
        class="dropdown-menu w-100"
        style="max-height: 360px; overflow: auto;"
    >
        <!-- JS 動態塞選項 -->
    </ul>
</div>

        </div>

        <!-- 【新增：發送缺席提醒按鈕】 -->
        <button 
            id="send-absence-btn" 
            class="btn btn-warning" 
            style="display:none;" 
            disabled
            title="僅能針對單一時段發送，且需在課程開始 30 分鐘後">
            <i class="fas fa-envelope-exclamation"></i> 發送今日缺席提醒
        </button>
    </div>


<!-- 編輯簽到紀錄 Modal（最標準版） -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">編輯簽到紀錄</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <form id="editForm">
                    <input type="hidden" id="editId">

                    <div class="mb-3">
                        <label class="form-label">學生姓名：</label>
                        <input type="text" id="editName" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">簽到時間：</label>
                        <input type="datetime-local" id="editTime" class="form-control" required>
                    </div>
                </form>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                <button type="button" id="saveEditBtn" class="btn btn-primary">確認編輯</button>
            </div>

        </div>
    </div>
</div>


    <!-- 表格 -->
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>課程</th>
                    <th>學生姓名</th>
                    <th>簽到時間</th>
                    <th style="width: 140px;">操作</th>
                </tr>
            </thead>
            <tbody id="attendance-body">
                <tr><td colspan="4" class="text-muted text-center">載入中...</td></tr>
            </tbody>
        </table>
    </div>

</div>

<script>
    // 把 PHP 查到的「所有週期時段」丟給前端 JS 使用
    window.COURSE_TIMES = <?= json_encode($courses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="attendance.js?v=mem-id"></script>
</body>
</html>