<?php
/* ====== 反快取（避免顯示舊表格/BFCache 回復舊 DOM）====== */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

session_start();

/* ===================== 1) 資料庫連線 ===================== */
require_once 'db_connect.php';

/* ===================== 2) 權限：目前登入老師 ===================== */
$current_teacher_id = $_SESSION['teacher_id'] ?? 0;
if (!$current_teacher_id) {
    die('尚未登入或無教師身分。');
}

/* ====== 工具：偵測 course 表是否存在 tea_id 欄位 ====== */
$courseHasTeacherCol = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM `course` LIKE 'tea_id'");
    $courseHasTeacherCol = (bool)$colStmt->fetch(PDO::FETCH_ASSOC);
} catch (\Throwable $th) {
    $courseHasTeacherCol = false;
}

/* ===================== 3) 可用教室 ===================== */
$places = $pdo->query("
    SELECT pla_id, pla_pace_name
    FROM place
    WHERE pla_state = 0
    ORDER BY pla_pace_name
")->fetchAll(PDO::FETCH_ASSOC);

/* ===================== 4) 可選課程（啟用且尚未被安排） ===================== */
$sqlEligible = "
    SELECT c.cour_id, c.cour_name
    FROM course c
    WHERE c.cour_state = 0
";
$paramsEligible = [];

if ($courseHasTeacherCol) {
    $sqlEligible .= " AND c.tea_id = :tid";
    $paramsEligible[':tid'] = $current_teacher_id;
}

$sqlEligible .= "
    AND NOT EXISTS (
        SELECT 1 FROM course_time ct
        WHERE ct.cour_id = c.cour_id
    )
    ORDER BY c.cour_name
";

$stmtEligible = $pdo->prepare($sqlEligible);
$stmtEligible->execute($paramsEligible);
$eligibleCourses = $stmtEligible->fetchAll(PDO::FETCH_ASSOC);

/* ===================== 5) 新增時段 ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_course'])) {
    $course_id  = (int)($_POST['course_id'] ?? 0);
    $teacher_id = (int)($_POST['teacher_id'] ?? 0);
    $pla_id     = (int)($_POST['classroom'] ?? 0);
    $week       = (int)($_POST['day_of_week'] ?? 0);
    $start_time = trim($_POST['start_time'] ?? '');
    $end_time   = trim($_POST['end_time'] ?? '');

    if ($teacher_id !== $current_teacher_id) {
        $error_message = "無權操作：僅能安排自己的課程。";
    } elseif ($start_time >= $end_time) {
        $error_message = "結束時間必須晚於開始時間。";
    } else {
        $sqlCheck = "
            SELECT 1
            FROM course c
            WHERE c.cour_id = :cid
              AND c.cour_state = 0
        ";
        $paramsCheck = [':cid'=>$course_id];

        if ($courseHasTeacherCol) {
            $sqlCheck .= " AND c.tea_id = :tid";
            $paramsCheck[':tid'] = $current_teacher_id;
        }

        $sqlCheck .= "
            AND NOT EXISTS (
                SELECT 1 FROM course_time ct
                WHERE ct.cour_id = c.cour_id
            )
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sqlCheck);
        $stmt->execute($paramsCheck);

        if (!$stmt->fetchColumn()) {
            $error_message = "此課程目前不可安排（可能已被安排或不屬於您）。";
        } else {
            try {
                $pdo->beginTransaction();

                // 教室存在性
                $stmt = $pdo->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ?");
                $stmt->execute([$pla_id]);
                if (!$stmt->fetch(PDO::FETCH_ASSOC)) throw new Exception("教室不存在。");

                // 課程存在性
                if ($courseHasTeacherCol) {
                    $stmt = $pdo->prepare("SELECT cour_name FROM course WHERE cour_id = ? AND cour_state = 0 AND tea_id = ?");
                    $stmt->execute([$course_id, $current_teacher_id]);
                } else {
                    $stmt = $pdo->prepare("SELECT cour_name FROM course WHERE cour_id = ? AND cour_state = 0");
                    $stmt->execute([$course_id]);
                }
                $course = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$course) throw new Exception("課程不存在或不屬於您。");

                // 衝突檢查（教室或老師同時段）
                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM course_time
                    WHERE course_ti_week = :w
                      AND (pla_id = :pla OR tea_id = :tid)
                      AND (
                            (course_ti_start_time <= :st AND course_ti_end_time >  :st)
                         OR (course_ti_start_time <  :et AND course_ti_end_time >= :et)
                         OR (course_ti_start_time >= :st AND course_ti_end_time <= :et)
                      )
                ");
                $stmt->execute([
                    ':w'   => $week,
                    ':pla' => $pla_id,
                    ':tid' => $current_teacher_id,
                    ':st'  => $start_time,
                    ':et'  => $end_time
                ]);
                if ((int)$stmt->fetchColumn() > 0) {
                    throw new Exception("時段衝突：教室或老師在該時段已有安排。");
                }

                // 寫入 course_time
                $stmt = $pdo->prepare("
                    INSERT INTO course_time
                        (cour_id, pla_id, tea_id, course_ti_week, course_ti_start_time, course_ti_end_time)
                    VALUES
                        (:cid, :pla, :tid, :w, :st, :et)
                ");
                $stmt->execute([
                    ':cid' => $course_id,
                    ':pla' => $pla_id,
                    ':tid' => $current_teacher_id,
                    ':w'   => $week,
                    ':st'  => $start_time,
                    ':et'  => $end_time
                ]);

                $pdo->commit();
                header("Location: schedule.php");
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error_message = "新增課程失敗：" . $e->getMessage();
            }
        }
    }
}

/* ===================== 6) 刪除時段 ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_course_ti_id'])) {
    $delete_id = (int)($_POST['delete_course_ti_id'] ?? 0);
    if ($delete_id <= 0) {
        $error_message = "參數錯誤，無法刪除。";
    } else {
        try {
            $pdo->beginTransaction();

            $chk = $pdo->prepare("SELECT 1 FROM course_time WHERE course_ti_id = :id AND tea_id = :tid FOR UPDATE");
            $chk->execute([':id' => $delete_id, ':tid' => $current_teacher_id]);
            if (!$chk->fetchColumn()) {
                $pdo->rollBack();
                $error_message = '無法刪除：找不到該時段或您無權限。';
            } else {
                $del = $pdo->prepare("DELETE FROM course_time WHERE course_ti_id = :id LIMIT 1");
                $del->execute([':id' => $delete_id]);
                if ($del->rowCount() < 1) {
                    $pdo->rollBack();
                    $error_message = '刪除未生效：可能已不存在或受到外鍵限制。';
                } else {
                    $pdo->commit();
                    header('Location: schedule.php?deleted=1');
                    exit;
                }
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() === '23000') {
                $error_message = '無法刪除：此時段已有關聯資料（例如點名/教學紀錄）。';
            } else {
                $error_message = '刪除失敗：' . $e->getMessage();
            }
        }
    }
}

/* ===================== 7) 搜尋並取出資料 ===================== */
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$sqlRows = "
SELECT 
    ct.course_ti_id,
    ct.cour_id,
    ct.pla_id,
    ct.tea_id,
    ct.course_ti_week,
    ct.course_ti_start_time,
    ct.course_ti_end_time,
    c.cour_name,
    p.pla_pace_name,
    t.tea_name
FROM course_time ct
JOIN course  c ON c.cour_id = ct.cour_id
LEFT JOIN place   p ON p.pla_id  = ct.pla_id
LEFT JOIN teacher t ON t.tea_id  = ct.tea_id
WHERE ct.tea_id = :tid
";
if ($search !== '') {
    $sqlRows .= " AND (c.cour_name LIKE :kw OR p.pla_pace_name LIKE :kw OR t.tea_name LIKE :kw)";
}
$sqlRows .= " ORDER BY ct.course_ti_start_time, ct.course_ti_week";

$stmtRows = $pdo->prepare($sqlRows);
$stmtRows->bindValue(':tid', $current_teacher_id, PDO::PARAM_INT);
if ($search !== '') {
    $kw = '%'.$search.'%';
    $stmtRows->bindValue(':kw', $kw, PDO::PARAM_STR);
}
$stmtRows->execute();
$rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

/* ===================== 8) 動態產生「一小時一節」時間列 ===================== */
/* 依資料決定最早與最晚的小時；若沒有任何課，使用預設範圍。 */
$defaultStartHour = 8;   // 若無資料，預設從 08:00 開始
$defaultEndHour   = 21;  // 若無資料，預設到 20:00–21:00

if (empty($rows)) {
    $startHour = $defaultStartHour;
    $endHour   = $defaultEndHour;
} else {
    $minHour = 24;
    $maxHour = 0;
    foreach ($rows as $r) {
        $hStart = (int)date('H', strtotime($r['course_ti_start_time']));
        $hEnd   = (int)date('H', strtotime($r['course_ti_end_time']));
        if ($hStart < $minHour) $minHour = $hStart;
        if ($hEnd   > $maxHour) $maxHour = $hEnd;
    }
    // $maxHour 本身是「結束小時」，時間列要到 maxHour-1 這一節
    $startHour = $minHour;
    $endHour   = max($maxHour, $minHour + 1); // 至少有一節
}

$timeSlots = [];  // 例如 ["08:00 - 09:00", "09:00 - 10:00", ...]
for ($h = $startHour; $h < $endHour; $h++) {
    $from = sprintf('%02d:00', $h);
    $to   = sprintf('%02d:00', $h + 1);
    $timeSlots[] = "$from - $to";
}

/* ===================== 9) 整理成 [時段][星期] ===================== */
/* 假設每個時段正好 1 小時；slotKey 以「HH:00 - HH:00」對應到上面 timeSlots。 */
$schedule = [];  // $schedule['08:00 - 09:00'][1..7] = 資料
foreach ($rows as $r) {
    $slotKey = date('H:00', strtotime($r['course_ti_start_time'])) . ' - ' .
               date('H:00', strtotime($r['course_ti_end_time']));
    $dow     = (int)$r['course_ti_week'];

    $schedule[$slotKey][$dow] = [
        'id'        => (int)$r['course_ti_id'],
        'name'      => $r['cour_name'],
        'teacher'   => $r['tea_name'] ?: '—',
        'classroom' => $r['pla_pace_name'] ?: '—'
    ];
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<title>排課管理</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<link rel="stylesheet" href="teacher.css">
<link rel="stylesheet" href="common.css">
<style>
:root{
  --slot-h: 160px;
  --time-col-w: 160px;
  --title-size: 1.15rem;
  --text-size: 1rem;
}
.course-table{ width:100%; border-collapse:collapse; table-layout:fixed; }
.course-table thead th{ text-align:center; }
.course-table thead th:first-child{ width:var(--time-col-w); }
.course-table thead th:not(:first-child){ width:calc((100% - var(--time-col-w))/7); }
.course-table tbody th,
.course-table tbody td{
  height:var(--slot-h);
  padding:12px;
  position:relative;
  overflow:hidden;
  background:#fff;
  vertical-align:top;
}

/* 左側時間欄：三行顯示（開始 / - / 結束），棕色底 */
.course-table tbody th.time-col{
  padding:0;
  background:#fff;
  color: #000;;
  border-right:1px solid #e0d3c7;
}
.time-col-inner{
  height:var(--slot-h);
  display:flex;
  flex-direction:column;
  align-items:center;
  justify-content:center;
  font-weight:700;
  font-size:1rem;
  line-height:1.2;
}
.time-col-inner .time-part{ margin:2px 0; }
.time-col-inner .time-sep{ margin:0; }

/* 課程卡片 */
.course-card{
  height:100%;
  width:100%;
  border-radius:12px;
  background:#f8fafc;
  box-shadow:inset 0 0 0 1px #e9eff5;
  padding:16px;
  display:flex;
  flex-direction:column;
  align-items:center;
  justify-content:center;
  gap:.35rem;
  text-align:center;
}
.course-title{ font-weight:800; font-size:var(--title-size); line-height:1.35; }
.course-text{ font-size:var(--text-size); line-height:1.6; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.course-card .edit-btn{ margin-top:.25rem; align-self:center; }
.course-card .edit-btn.btn{ padding:.35rem .55rem; border-radius:10px; }

/* 搜尋與按鈕列 */
.search-container {display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}
.search-box {max-width:420px}
.action-buttons {display:flex;gap:10px;margin-bottom:20px}

/* Select2：課程紅點 */
#select2-course_id-results .select2-results__option{
  position:relative;
  padding-right:28px;
}
#select2-course_id-results .select2-results__option:not(.select2-results__option--loading)::after{
  content:'';
  position:absolute;
  top:10px;
  right:10px;
  width:8px;
  height:8px;
  border-radius:50%;
  background:#e53935;
}
#select2-classroom-results .select2-results__option::after{ content:none!important; }
#select2-classroom-results .select2-results__option{ padding-right:12px!important; }
</style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
<?php include 'navbar.php'; ?>

<div class="container-fluid mt-4">

  <?php if (!empty($_GET['deleted'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
      已刪除時段。
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>
  <?php if (!empty($_GET['moved'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
      已更新並移動時段。
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>

  <div class="search-container">
    <h2 class="mb-0">🗓️排課管理</h2>
    <form method="GET" class="search-box">
      <div class="input-group">
        <input type="text" class="form-control" name="search" placeholder="搜尋課程／教室／老師..." value="<?php echo htmlspecialchars($search); ?>">
        <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
        <?php if ($search !== ''): ?>
          <a href="schedule.php" class="btn btn-outline-danger"><i class="fas fa-times"></i></a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <?php if (isset($error_message)): ?>
  <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
  <?php endif; ?>

  <div class="action-buttons">
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
      <i class="fas fa-plus me-2"></i>新增時段
    </button>
  </div>

  <div class="table-responsive">
    <table class="course-table table table-bordered align-middle">
      <thead class="table-light">
        <tr>
          <th>時間</th>
          <th>星期一</th><th>星期二</th><th>星期三</th><th>星期四</th><th>星期五</th><th>星期六</th><th>星期日</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($timeSlots as $slotLabel): ?>
        <?php
          list($startLabel, $endLabel) = explode(' - ', $slotLabel);
          $days = $schedule[$slotLabel] ?? [];
        ?>
        <tr>
          <th class="time-col">
            <div class="time-col-inner">
              <div class="time-part"><?php echo htmlspecialchars($startLabel); ?></div>
              <div class="time-sep">-</div>
              <div class="time-part"><?php echo htmlspecialchars($endLabel); ?></div>
            </div>
          </th>
          <?php for ($dow=1; $dow<=7; $dow++): ?>
            <?php if (isset($days[$dow])): $d=$days[$dow]; ?>
              <td>
                <div class="course-card">
                  <div class="course-title"><?php echo htmlspecialchars($d['name']); ?></div>
                  <div class="course-text">老師：<?php echo htmlspecialchars($d['teacher']); ?></div>
                  <div class="course-text">教室：<?php echo htmlspecialchars($d['classroom']); ?></div>
                  <div class="d-flex gap-2">
                    <a href="edit_delete_course.php?id=<?php echo (int)$d['id']; ?>" class="btn btn-sm btn-warning edit-btn">
                      <i class="fas fa-edit"></i>
                    </a>
                    <form method="POST" onsubmit="return confirm('確定要刪除此時段嗎？');" style="display:inline;">
                      <input type="hidden" name="delete_course_ti_id" value="<?php echo (int)$d['id']; ?>">
                      <button type="submit" class="btn btn-sm btn-danger" title="刪除">
                        <i class="fas fa-trash"></i>
                      </button>
                    </form>
                  </div>
                </div>
              </td>
            <?php else: ?>
              <td><div class="course-card"></div></td>
            <?php endif; ?>
          <?php endfor; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal：新增時段 -->
<div class="modal fade" id="addCourseModal" tabindex="-1" aria-labelledby="addCourseModalLabel" aria-hidden="true">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title">新增時段</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <div class="mb-3">
          <label for="course_id" class="form-label">選擇課程</label>
          <select class="form-select" id="course_id" name="course_id" required>
            <option value="">-- 請選擇課程 --</option>
            <?php foreach ($eligibleCourses as $c): ?>
              <option value="<?php echo (int)$c['cour_id']; ?>"><?php echo htmlspecialchars($c['cour_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <input type="hidden" name="teacher_id" value="<?php echo (int)$current_teacher_id; ?>">

        <div class="mb-3">
          <label for="classroom" class="form-label">教室</label>
          <select class="form-select" id="classroom" name="classroom" required>
            <option value="">-- 請選擇教室 --</option>
            <?php foreach ($places as $p): ?>
              <option value="<?php echo (int)$p['pla_id']; ?>"><?php echo htmlspecialchars($p['pla_pace_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label for="day_of_week" class="form-label">星期</label>
            <select class="form-select" id="day_of_week" name="day_of_week" required>
              <option value="">-- 請選擇 --</option>
              <option value="1">一</option><option value="2">二</option><option value="3">三</option>
              <option value="4">四</option><option value="5">五</option><option value="6">六</option><option value="7">日</option>
            </select>
          </div>
          <div class="col-md-4">
            <label for="start_time" class="form-label">開始時間</label>
            <input type="time" class="form-control" id="start_time" name="start_time" required>
          </div>
          <div class="col-md-4">
            <label for="end_time" class="form-label">結束時間</label>
            <input type="time" class="form-control" id="end_time" name="end_time" required>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
        <button type="submit" class="btn btn-primary" name="add_course">儲存</button>
      </div>
    </form>
  </div></div>
</div>

<?php include 'footer.php'; ?>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(function(){
  $('#course_id').select2({ theme: 'bootstrap-5', width: '100%' });
  $('#classroom').select2({ theme: 'bootstrap-5', width: '100%' });
});

/* BFCache 返回時強制刷新 */
window.addEventListener('pageshow', function (e) {
  if (e.persisted) location.reload();
});
</script>
</body>
</html>
