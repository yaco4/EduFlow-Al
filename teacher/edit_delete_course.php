<?php
/**
 * 編輯 / 刪除 / 移動：單一已排的課程時段（course_time）
 * 規則：
 *  - 儲存變更時，如果星期/時間/教室有任何變更 => 以「移動」語意處理：
 *      1) 新增一筆新時段（新設定）
 *      2) 刪除原時段
 *    整個流程包在同一個交易，任何一步失敗則回滾
 *  - 刪除按鈕：直接刪除（主鍵）
 * 權限：僅限該時段之老師本人（ct.tea_id = $_SESSION['teacher_id']）
 */
session_start();

/* 1) DB 連線 */
require_once 'db_connect.php';

/* 2) 登入老師 */
$current_teacher_id = $_SESSION['teacher_id'] ?? 0;
if ($current_teacher_id <= 0) {
    die('請先登入');
}

/* 3) 時段 ID */
$course_ti_id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
if ($course_ti_id <= 0) {
    die('無效的時段ID');
}

/* 4) 讀取該時段並驗證擁有權（JOIN 取得顯示資訊） */
$sql_slot = "
SELECT 
  ct.course_ti_id, ct.cour_id, ct.pla_id, ct.tea_id,
  ct.course_ti_week, ct.course_ti_start_time, ct.course_ti_end_time,
  c.cour_name, t.tea_name, p.pla_pace_name
FROM course_time ct
JOIN course  c ON c.cour_id = ct.cour_id
LEFT JOIN teacher t ON t.tea_id = ct.tea_id
LEFT JOIN place   p ON p.pla_id = ct.pla_id
WHERE ct.course_ti_id = :id AND ct.tea_id = :tid
";
$stmt = $pdo->prepare($sql_slot);
$stmt->execute([':id'=>$course_ti_id, ':tid'=>$current_teacher_id]);
$slot = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$slot) {
    die('課程不存在或您沒有權限訪問此課程');
}

/* 5) 教室清單 */
$places = $pdo->query("
    SELECT pla_id, pla_pace_name 
    FROM place 
    WHERE pla_state = 0 
    ORDER BY pla_pace_name
")->fetchAll(PDO::FETCH_ASSOC);

$success_message = $error_message = '';

/* 6) 表單提交 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* === 儲存變更（移動語意） === */
    if (isset($_POST['update_slot'])) {
        $day_of_week = (int)($_POST['day_of_week'] ?? 0);
        $pla_id      = (int)($_POST['classroom'] ?? 0);
        $start_time  = trim($_POST['start_time'] ?? '');
        $end_time    = trim($_POST['end_time'] ?? '');

        if ($day_of_week < 1 || $day_of_week > 7) {
            $error_message = '請選擇正確的星期。';
        } elseif ($start_time >= $end_time) {
            $error_message = '結束時間必須晚於開始時間。';
        } else {
            // 是否真的有變更
            $old_week = (int)$slot['course_ti_week'];
            $old_pla  = (int)$slot['pla_id'];
            $old_st   = date('H:i', strtotime($slot['course_ti_start_time']));
            $old_et   = date('H:i', strtotime($slot['course_ti_end_time']));
            $changed  = ($day_of_week !== $old_week) || ($pla_id !== $old_pla) || ($start_time !== $old_st) || ($end_time !== $old_et);

            if (!$changed) {
                $success_message = '未偵測到變更，資料無需修改。';
            } else {
                try {
                    // 先做衝突檢查：同一天同時段，教室或老師是否衝突（排除自己）
                    $chk = $pdo->prepare("
                        SELECT COUNT(*) FROM course_time
                        WHERE course_ti_week = :w
                          AND course_ti_id <> :id
                          AND (pla_id = :pla OR tea_id = :tid)
                          AND (
                               (course_ti_start_time <= :st AND course_ti_end_time >  :st)
                            OR (course_ti_start_time <  :et AND course_ti_end_time >= :et)
                            OR (course_ti_start_time >= :st AND course_ti_end_time <= :et)
                          )
                    ");
                    $chk->execute([
                        ':w'  => $day_of_week,
                        ':id' => $course_ti_id,
                        ':pla'=> $pla_id,
                        ':tid'=> $current_teacher_id,
                        ':st' => $start_time,
                        ':et' => $end_time
                    ]);
                    if ((int)$chk->fetchColumn() > 0) {
                        throw new Exception('該時段教室或老師已有安排，請改其他時段/教室。');
                    }

                    // 交易：新增新時段 -> 刪除舊時段
                    $pdo->beginTransaction();

                    // 1) 新增新時段（沿用原 cour_id, tea_id）
                    $ins = $pdo->prepare("
                        INSERT INTO course_time
                            (cour_id, pla_id, tea_id, course_ti_week, course_ti_start_time, course_ti_end_time)
                        VALUES
                            (:cid, :pla, :tid, :w, :st, :et)
                    ");
                    $ins->execute([
                        ':cid' => (int)$slot['cour_id'],
                        ':pla' => $pla_id,
                        ':tid' => $current_teacher_id,
                        ':w'   => $day_of_week,
                        ':st'  => $start_time,
                        ':et'  => $end_time
                    ]);

                    // 2) 刪除舊時段（僅主鍵）
                    $del = $pdo->prepare("DELETE FROM course_time WHERE course_ti_id = :id LIMIT 1");
                    $del->execute([':id' => $course_ti_id]);
                    if ($del->rowCount() < 1) {
                        // 新增成功但刪除不到—回滾避免重複
                        $pdo->rollBack();
                        throw new Exception('刪除舊時段失敗，未完成移動。');
                    }

                    $pdo->commit();
                    header("Location: schedule.php?moved=1");
                    exit;

                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error_message = '儲存失敗：' . $e->getMessage();
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if ($e->getCode() === '23000') {
                        $error_message = '儲存失敗：此時段與其他關聯資料衝突（外鍵限制）。';
                    } else {
                        $error_message = '儲存失敗：' . $e->getMessage();
                    }
                }
            }
        }

        // 重新載入顯示資料
        $stmt = $pdo->prepare($sql_slot);
        $stmt->execute([':id'=>$course_ti_id, ':tid'=>$current_teacher_id]);
        $slot = $stmt->fetch(PDO::FETCH_ASSOC);

    /* === 刪除時段 === */
    } elseif (isset($_POST['delete_slot'])) {
        try {
            $pdo->beginTransaction();

            // 再驗證擁有權（行鎖）
            $chk = $pdo->prepare("
                SELECT 1 FROM course_time 
                WHERE course_ti_id = :id AND tea_id = :tid
                FOR UPDATE
            ");
            $chk->execute([':id'=>$course_ti_id, ':tid'=>$current_teacher_id]);
            if (!$chk->fetchColumn()) {
                $pdo->rollBack();
                $error_message = '無法刪除：找不到該時段或您無權限。';
            } else {
                $del = $pdo->prepare("DELETE FROM course_time WHERE course_ti_id = :id LIMIT 1");
                $del->execute([':id'=>$course_ti_id]);

                if ($del->rowCount() < 1) {
                    $pdo->rollBack();
                    $error_message = '刪除未生效：可能已不存在或受到外鍵限制。';
                } else {
                    $pdo->commit();
                    header("Location: schedule.php?deleted=1");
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
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<title>編輯課程時段</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet" href="common.css">
<style>
  .form-container { max-width: 820px; margin: 0 auto; padding-bottom: 80px; }
  .action-bar {
    display:flex; justify-content:space-between; gap:12px;
    position:sticky; bottom:16px; background:#fff; padding:12px 0;
  }
  #content { margin-left:250px; padding:20px; min-height:100vh; }
  @media (max-width:768px){ #content{ margin-left:0; } }
</style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <div class="container-fluid mt-4">
    <div class="form-container">
      <h2 class="mb-3"><i class="fa-solid fa-pen-to-square me-2"></i>編輯課程時段</h2>
      <div class="mb-3 text-muted">
        課程：<strong><?=htmlspecialchars($slot['cour_name'])?></strong>　
        老師：<?=htmlspecialchars($slot['tea_name'] ?: '—')?>　
        目前教室：<?=htmlspecialchars($slot['pla_pace_name'] ?: '—')?>
      </div>

      <?php if (!empty($success_message)): ?>
        <div class="alert alert-success"><?=$success_message?></div>
      <?php endif; ?>
      <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger"><?=$error_message?></div>
      <?php endif; ?>

      <form method="post">
        <input type="hidden" name="id" value="<?=$course_ti_id?>">

        <div class="card mb-4">
          <div class="card-header">時間與地點（變更後將移動並刪除原時段）</div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label">星期</label>
                <select name="day_of_week" class="form-select" required>
                  <?php
                    $map = [1=>'星期一',2=>'星期二',3=>'星期三',4=>'星期四',5=>'星期五',6=>'星期六',7=>'星期日'];
                    foreach ($map as $k=>$label) {
                      $sel = $k == (int)$slot['course_ti_week'] ? 'selected' : '';
                      echo "<option value=\"$k\" $sel>$label</option>";
                    }
                  ?>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label">開始時間</label>
                <input type="time" name="start_time" class="form-control"
                       value="<?=htmlspecialchars(date('H:i', strtotime($slot['course_ti_start_time'])))?>" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">結束時間</label>
                <input type="time" name="end_time" class="form-control"
                       value="<?=htmlspecialchars(date('H:i', strtotime($slot['course_ti_end_time'])))?>" required>
              </div>
              <div class="col-12">
                <label class="form-label">教室</label>
                <select name="classroom" id="classroom" class="form-select" required>
                  <option value="">-- 請選擇教室 --</option>
                  <?php foreach ($places as $p): ?>
                    <option value="<?=$p['pla_id']?>" <?=$p['pla_id']==$slot['pla_id']?'selected':''?>>
                      <?=htmlspecialchars($p['pla_pace_name'])?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="action-bar">
          <div>
            <a href="schedule.php" class="btn btn-secondary">
              <i class="fa-solid fa-arrow-left me-2"></i>返回
            </a>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" name="update_slot" class="btn btn-primary">
              <i class="fa-solid fa-right-left me-2"></i>儲存（移動）
            </button>
            <!-- formnovalidate：避免刪除被必填欄位攔下 -->
            <button type="submit" name="delete_slot" class="btn btn-danger"
                    formnovalidate
                    onclick="return confirm('確定要刪除此時段嗎？')">
              <i class="fa-solid fa-trash-can me-2"></i>刪除此時段
            </button>
          </div>
        </div>
      </form>

    </div>
  </div>

  <?php include 'footer.php'; ?>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
  $(function(){
    $('#classroom').select2({ theme:'bootstrap-5', width:'100%' });
  });
</script>
</body>
</html>
