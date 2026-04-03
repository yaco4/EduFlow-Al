<?php
session_start();

$teacherId = $_SESSION['teacher_id'] ?? null;
if (!$teacherId) {
    header('Location: login.php');
    exit;
}

/* 時區與『可編輯天數』限制（30 天） */
date_default_timezone_set('Asia/Taipei');
$EDIT_LIMIT_DAYS = 30; // 0=不限制；N=最近 N 天內可編輯/刪除
$editableThreshold = $EDIT_LIMIT_DAYS > 0
  ? date("Y-m-d", strtotime("-{$EDIT_LIMIT_DAYS} days"))
  : null;

require_once 'db_connect.php';

/* ✅ 你的 DB 已經有 rec_images/rec_students 了，但保留兼容（不會壞） */
try { $pdo->exec("ALTER TABLE teaching_records ADD COLUMN rec_images TEXT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE teaching_records ADD COLUMN rec_students TEXT NULL"); } catch (Exception $e) {}

/* ✅ session_id 欄位（正式接上 session） */
try { $pdo->exec("ALTER TABLE teaching_records ADD COLUMN session_id INT NULL AFTER tea_id"); } catch (Exception $e) {}
try { $pdo->exec("CREATE INDEX idx_teaching_records_session_id ON teaching_records(session_id)"); } catch (Exception $e) {}

/* ✅ teaching_sessions 表（今天這一堂） */
try {
    $pdo->exec("
      CREATE TABLE IF NOT EXISTS teaching_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tea_id INT NOT NULL,
        cour_id INT NOT NULL,
        course_ti_id INT NULL,
        session_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        status ENUM('ongoing','finished','cancelled') DEFAULT 'ongoing',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_session (tea_id, cour_id, session_date, start_time, end_time),
        INDEX idx_session_tea_date (tea_id, session_date)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {}

/* 常用用語（會以真正換行加入） */
$commonPhrases = [
  "今日複習上節重點，學習表現良好。",
  "課堂練習完成度高，請持續加油。",
  "作業繳交準時，表現值得肯定。",
  "口頭表達進步明顯，敢於舉手發問。",
  "需加強專注力，建議回家再複習15分鐘。",
  "本週重點：基礎技巧與錯誤修正。",
];

/* =========================================================
 * 工具：判斷資料表存在（course / courses 相容）
 * ========================================================= */
function tableExists(PDO $pdo, string $table): bool {
    try {
        $st = $pdo->prepare("SHOW TABLES LIKE ?");
        $st->execute([$table]);
        return (bool)$st->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}
$courseTable = tableExists($pdo, 'course') ? 'course' : (tableExists($pdo, 'courses') ? 'courses' : 'course');

/* =========================================================
 * ✅ 核心 A：找出「目前正在上課」的課（依 course_time）
 * 條件：tea_id + 今天 + start<=now<=end
 * ========================================================= */
function findOngoingCourse(PDO $pdo, int $teaId, string $courseTable): ?array {
    $today = date('Y-m-d');
    $now   = date('H:i:s');

    $sql = "
      SELECT
        ct.course_ti_id,
        ct.cour_id,
        c.cour_name,
        ct.course_ti_date,
        ct.course_ti_start_time,
        ct.course_ti_end_time
      FROM course_time ct
      JOIN {$courseTable} c ON c.cour_id = ct.cour_id
      WHERE ct.tea_id = :tea_id
        AND ct.course_ti_date = :today
        AND ct.course_ti_start_time <= :now
        AND ct.course_ti_end_time >= :now
      ORDER BY ct.course_ti_start_time DESC
      LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([
        ':tea_id' => $teaId,
        ':today'  => $today,
        ':now'    => $now
    ]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/* =========================================================
 * ✅ 核心 A：取得/建立「今天這一堂」session_id
 * UNIQUE：(tea_id, cour_id, session_date, start_time, end_time)
 * ========================================================= */
function getOrCreateSessionId(PDO $pdo, int $teaId, array $courseRow): int {
    $courId   = (int)$courseRow['cour_id'];
    $tiId     = isset($courseRow['course_ti_id']) ? (int)$courseRow['course_ti_id'] : null;
    $date     = (string)$courseRow['course_ti_date'];
    $start    = (string)$courseRow['course_ti_start_time'];
    $end      = (string)$courseRow['course_ti_end_time'];

    $st = $pdo->prepare("
      SELECT id FROM teaching_sessions
      WHERE tea_id=? AND cour_id=? AND session_date=? AND start_time=? AND end_time=?
      LIMIT 1
    ");
    $st->execute([$teaId, $courId, $date, $start, $end]);
    $id = (int)($st->fetchColumn() ?: 0);
    if ($id) return $id;

    $ins = $pdo->prepare("
      INSERT INTO teaching_sessions (tea_id, cour_id, course_ti_id, session_date, start_time, end_time, status)
      VALUES (?,?,?,?,?,?, 'ongoing')
    ");
    $ins->execute([$teaId, $courId, $tiId, $date, $start, $end]);
    return (int)$pdo->lastInsertId();
}

/* =========================================================
 * 工具：安全上傳（圖片）
 * ========================================================= */
function saveUploadedImages(array $files, string $uploadDir): array {
    $saved = [];
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

    $allowedExt = ['jpg','jpeg','png','webp','gif'];
    $maxSize = 8 * 1024 * 1024; // 8MB/張

    for ($i=0; $i<count($files['name']); $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;

        $name = (string)$files['name'][$i];
        $tmp  = (string)$files['tmp_name'][$i];
        $size = (int)($files['size'][$i] ?? 0);

        if ($size <= 0 || $size > $maxSize) continue;

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) continue;

        $filename = uniqid('rec_', true) . '.' . $ext;
        $target = rtrim($uploadDir, '/\\') . '/' . $filename;

        if (is_uploaded_file($tmp) && move_uploaded_file($tmp, $target)) {
            $saved[] = $target; // 相對路徑
        }
    }
    return $saved;
}

/* =========================================================
 * ✅ 工具：解析前端勾選的擷取圖片 JSON（["path", ...]）
 * ========================================================= */
function parseCaptureImagesFromPost(): array {
    $raw = (string)($_POST['capture_images_json'] ?? '');
    if ($raw === '') return [];
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return [];
    $out = [];
    foreach ($decoded as $p) {
        if (is_string($p)) {
            $p = trim($p);
            if ($p !== '') $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

/* =========================================================
 * ✅ 工具：解析 AI 分析圖片 JSON（["path", ...]）
 * 這些 path 由 analysis_image_api.php 回傳
 * ========================================================= */
function parseAnalysisImagesFromPost(): array {
    $raw = (string)($_POST['analysis_images_json'] ?? '');
    if ($raw === '') return [];
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return [];
    $out = [];
    foreach ($decoded as $p) {
        if (is_string($p)) {
            $p = trim($p);
            if ($p !== '') $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

/* =========================================================
 * 刪除（加上後端時間限制保護）
 * ========================================================= */
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];

    $st = $pdo->prepare("SELECT rec_date, rec_images FROM teaching_records WHERE rec_id = ? AND tea_id = ?");
    $st->execute([$id, $teacherId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    $canDelete = $row && (is_null($editableThreshold) || $row['rec_date'] >= $editableThreshold);
    if (!$canDelete) {
        $month = $_GET['month'] ?? date("Y-m");
        echo "<script>alert('此紀錄已超過可編輯/刪除時效（{$EDIT_LIMIT_DAYS} 天）。');location.href='teaching_records.php?month="
           . htmlspecialchars($month, ENT_QUOTES) . "';</script>";
        exit;
    }

    // 只保留 capture 圖不刪（避免誤刪共享擷取）
    if (!empty($row['rec_images'])) {
        $arr = json_decode($row['rec_images'], true);
        if (is_array($arr)) {
            foreach ($arr as $p) {
                if (!is_string($p) || $p === '') continue;
                if (strpos($p, 'uploads/capture/') === 0) continue; // webcam 擷取不刪
                if (file_exists($p)) @unlink($p);
            }
        }
    }

    $pdo->prepare("DELETE FROM teaching_records WHERE rec_id = ? AND tea_id = ?")->execute([$id, $teacherId]);

    header("Location: teaching_records.php?month=" . ($_GET['month'] ?? date("Y-m")));
    exit;
}

/* =========================================================
 * 編輯（文字＋可追加多圖）— 後端時間限制保護
 * ========================================================= */
if (isset($_POST['edit_id'])) {
    $recId = (int)$_POST['edit_id'];

    $chk = $pdo->prepare("SELECT rec_date, rec_images FROM teaching_records WHERE rec_id = ? AND tea_id = ?");
    $chk->execute([$recId, $teacherId]);
    $row = $chk->fetch(PDO::FETCH_ASSOC);

    $rowDate = $row['rec_date'] ?? null;
    $canEditServer = $rowDate && (is_null($editableThreshold) || $rowDate >= $editableThreshold);
    if (!$canEditServer) {
        $month = $_GET['month'] ?? date("Y-m");
        echo "<script>alert('此紀錄已超過可編輯時效（{$EDIT_LIMIT_DAYS} 天）。');location.href='teaching_records.php?month="
           . htmlspecialchars($month, ENT_QUOTES) . "';</script>";
        exit;
    }

    $editText = (string)($_POST['edit_text'] ?? '');
    $pdo->prepare("UPDATE teaching_records SET rec_text = ? WHERE rec_id = ? AND tea_id = ?")
        ->execute([$editText, $recId, $teacherId]);

    $oldImages = [];
    if (!empty($row['rec_images'])) {
        $tmp = json_decode((string)$row['rec_images'], true);
        if (is_array($tmp)) $oldImages = $tmp;
    }

    // 追加一般上傳
    $localAdded = [];
    if (!empty($_FILES['edit_images']['name'][0])) {
        $st = $pdo->prepare("SELECT cour_id FROM teaching_records WHERE rec_id = ? AND tea_id = ?");
        $st->execute([$recId, $teacherId]);
        $courIdForEdit = (int)($st->fetchColumn() ?: 0);
        if ($courIdForEdit > 0) {
            $uploadDir = "uploads/teacher_{$teacherId}/course_{$courIdForEdit}/";
            $localAdded = saveUploadedImages($_FILES['edit_images'], $uploadDir);
        }
    }

    // ✅ 編輯時重新勾選：webcam 擷取 + AI 分析圖
    $captureSelected  = parseCaptureImagesFromPost();
    $analysisSelected = parseAnalysisImagesFromPost();

    // 舊的「非 capture」圖（避免把 capture 重複合併）
    $localOld = array_values(array_filter($oldImages, fn($p) => is_string($p) && strpos($p, 'uploads/capture/') !== 0));

    // ✅ 最終：一般圖 + 新上傳 + 擷取圖 + AI 分析圖
    $newImages = array_values(array_unique(array_merge($localOld, $localAdded, $captureSelected, $analysisSelected)));

    $pdo->prepare("UPDATE teaching_records SET rec_images = ? WHERE rec_id = ? AND tea_id = ?")
        ->execute([$newImages ? json_encode($newImages, JSON_UNESCAPED_UNICODE) : null, $recId, $teacherId]);

    header("Location: teaching_records.php?month=" . ($_GET['month'] ?? date("Y-m")));
    exit;
}

/* =========================================================
 * ✅ 新增（A：自動判斷目前上課中課程 + 綁 session_id）
 * ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cour_id'], $_POST['rec_text']) && empty($_POST['edit_id'])) {

    $cour_id_clicked = (int)$_POST['cour_id'];
    $ongoing = findOngoingCourse($pdo, (int)$teacherId, $courseTable);
    if (!$ongoing) {
        echo "<script>alert('目前沒有正在上課的課程，無法新增授課紀錄（A 模式）。');history.back();</script>";
        exit;
    }

    $cour_id  = (int)$ongoing['cour_id'];
    $rec_text = (string)($_POST['rec_text'] ?? '');
    $rec_date = date("Y-m-d");

    if ($cour_id_clicked !== $cour_id) {
        $name = (string)($ongoing['cour_name'] ?? '目前課程');
        $time = (string)($ongoing['course_ti_start_time'] ?? '') . " - " . (string)($ongoing['course_ti_end_time'] ?? '');
        echo "<script>alert('你目前正在上課的是「{$name}（{$time}）」\\n請開啟正確的課程卡片再送出。');history.back();</script>";
        exit;
    }

    $sessionId = getOrCreateSessionId($pdo, (int)$teacherId, $ongoing);

    $uploadDir = "uploads/teacher_{$teacherId}/course_{$cour_id}/";
    $images = [];
    if (!empty($_FILES['rec_images']['name'][0])) {
        $images = saveUploadedImages($_FILES['rec_images'], $uploadDir);
    }

    // ✅ webcam 擷取勾選
    $captureSelected = parseCaptureImagesFromPost();
    if ($captureSelected) {
        $images = array_values(array_unique(array_merge($images, $captureSelected)));
    }

    // ✅ AI 影像分析用圖（analysis_image_api.php 回傳路徑）
    $analysisSelected = parseAnalysisImagesFromPost();
    if ($analysisSelected) {
        $images = array_values(array_unique(array_merge($images, $analysisSelected)));
    }

    $send_scope = $_POST['send_scope'] ?? 'ALL';
    $rec_students = null;

    if ($send_scope === 'SELECTED') {
        $rawJson = (string)($_POST['student_ids_json'] ?? '');
        $decoded = $rawJson ? json_decode($rawJson, true) : null;

        if (is_array($decoded) && $decoded) {
            $clean = [];
            foreach ($decoded as $it) {
                $id = $it['id'] ?? null;
                $name = $it['name'] ?? '';
                if ($id === null || $id === '') continue;
                $clean[] = ['id' => (string)$id, 'name' => (string)$name];
            }
            if ($clean) $rec_students = json_encode($clean, JSON_UNESCAPED_UNICODE);
        }

        if ($rec_students === null) {
            echo "<script>alert('請至少選擇一位指定學生'); history.back();</script>";
            exit;
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO teaching_records (tea_id, session_id, cour_id, rec_text, rec_date, rec_images, rec_students)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $teacherId,
        $sessionId,
        $cour_id,
        $rec_text,
        $rec_date,
        $images ? json_encode($images, JSON_UNESCAPED_UNICODE) : null,
        $rec_students
    ]);

    echo "<script>alert('紀錄已新增（已包含 Webcam 擷取 / AI 影像分析圖片）'); location.href='teaching_records.php?month=" . date("Y-m") . "';</script>";
    exit;
}

/* ============================================================
   🧾 課程清單
   ============================================================ */
$stmt = $pdo->prepare("
    SELECT DISTINCT c.cour_id, c.cour_name
    FROM {$courseTable} c
    JOIN course_time ct ON c.cour_id = ct.cour_id
    WHERE ct.tea_id = ?
    ORDER BY c.cour_name ASC
");
$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ============================================================
   📅 月份 & 歷史紀錄
   ============================================================ */
$selectedMonth = $_GET['month'] ?? date("Y-m");

$monthStmt = $pdo->prepare("
    SELECT DISTINCT DATE_FORMAT(rec_date, '%Y-%m') as ym
    FROM teaching_records
    WHERE tea_id = ?
    ORDER BY ym DESC
");
$monthStmt->execute([$teacherId]);
$months = $monthStmt->fetchAll(PDO::FETCH_COLUMN);

$sqlHistory = "
    SELECT r.*, c.cour_name
    FROM teaching_records r
    JOIN {$courseTable} c ON r.cour_id = c.cour_id
    WHERE r.tea_id = ?
      AND DATE_FORMAT(r.rec_date, '%Y-%m') = ?
    ORDER BY r.rec_date DESC, r.rec_id DESC
";
$stmt = $pdo->prepare($sqlHistory);
$stmt->execute([$teacherId, $selectedMonth]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>授課紀錄管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teaching_records.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">

  <style>
    h3, h4 { font-weight: bold; color: #2c3e50; }
    #courseSearch { border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,.1); }
    .course-item .card {
      border: none; border-radius: 12px;
      box-shadow: 0 4px 10px rgba(0,0,0,.06);
      transition: transform .2s ease;
    }
    .course-item .card:hover { transform: translateY(-3px); }
    .btn-primary { background-color: #4682B4; border-color: #4682B4; }
    .btn-primary:hover { background-color: #3a6d9c; }
    .modal-content { border-radius: 12px; box-shadow: 0 6px 20px rgba(0,0,0,.15); }
    .modal-header { background:#f1f3f5; border-bottom:none; border-radius:12px 12px 0 0; }
    .modal-footer { background:#f8f9fa; border-top:none; border-radius:0 0 12px 12px; }
    .recipient-chip { background:#eef1f4; padding:.35rem .6rem; border-radius:999px; font-size:.95rem; }
    .rec-card .card-header { background: linear-gradient(180deg,#eef1f4,#e2e8f0); }
    .rec-text { white-space: pre-wrap; }

    .img-preview-grid{
      display:grid; grid-template-columns:repeat(auto-fill, minmax(120px,1fr));
      gap:.5rem;
    }
    .img-preview-grid img{
      width:100%; height:100px; object-fit:cover;
      border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.08);
    }

    .gallery-wrap { position: relative; }
    .scroll-gallery{
      display:flex; gap:.5rem;
      overflow-x:auto; scroll-snap-type:x mandatory;
      -webkit-overflow-scrolling: touch;
      padding: .25rem;
    }
    .scroll-gallery::-webkit-scrollbar{ height:8px; }
    .scroll-gallery::-webkit-scrollbar-thumb{ background: rgba(0,0,0,.2); border-radius:4px; }
    .scroll-gallery a{ flex:0 0 auto; scroll-snap-align:start; }
    .scroll-gallery img{
      width:220px; height:160px; object-fit:cover;
      border-radius:10px; box-shadow:0 2px 8px rgba(0,0,0,.1);
    }
    .gallery-btn{
      position:absolute; top:50%; transform:translateY(-50%);
      width:34px; height:34px; border:none; border-radius:50%;
      background:rgba(0,0,0,.35); color:#fff; font-size:20px; line-height:34px;
      display:flex; align-items:center; justify-content:center;
      cursor:pointer; z-index:2;
    }
    .gallery-btn:hover{ background:rgba(0,0,0,.5); }
    .gallery-btn.prev{ left:4px; }
    .gallery-btn.next{ right:4px; }

    .modal-body .form-label.fw-bold { font-weight:700 !important; color:#111827; }
    .ai-badge { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
    .ai-result { border-left: 4px solid #0d6efd; }
    .ai-suggestion { white-space: pre-wrap; line-height: 1.6; }

    .month-filter-btn{
      min-width:96px;
      border-radius:999px;
      font-weight:600;
      border:none;
      box-shadow:0 2px 8px rgba(0,0,0,.18);
      background:#ffffff;
      color:#1f2933;
    }
    .month-filter-btn:hover{ background:#e2e8f0; color:#111827; }
    .month-filter-btn.active{
      background:#4682B4;
      color:#ffffff;
      box-shadow:0 3px 10px rgba(0,0,0,.25);
    }

    .capture-thumb img{
      width:100%;
      height:110px;
      object-fit:cover;
      border-radius:10px;
    }
    .ai-img-tag {
      display:inline-flex;
      align-items:center;
      gap:.35rem;
      padding:.25rem .55rem;
      border-radius:999px;
      background:#eef2ff;
      color:#3730a3;
      font-size:.85rem;
      margin-top:.4rem;
    }
  </style>
</head>
<body class="bg-light">
<?php include 'sidebar.php'; ?>
<?php include 'navbar.php'; ?>

<div id="content" class="p-4">
  <h3 class="mb-4">📝授課紀錄</h3>

  <input id="courseSearch" type="text" class="form-control" style="max-width:300px;margin-bottom:20px;" placeholder="🔍 搜尋課程名稱...">

  <div class="row" id="courseList">
    <?php foreach ($courses as $c):
      $cid = (int)$c['cour_id'];
      $modalId = "modal{$cid}";
      $textareaId = "rec_text_{$cid}";
      $selectId = "student_select_{$cid}";
      $previewId = "preview_{$cid}";

      $aiPreviewId = "analysisImagePreview_{$cid}";
      $aiInsertSectionId = "insertAnalysisSection_{$cid}";
      $aiLoadingTextId = "loadingText_{$cid}";
      $aiProgressBarId = "progressBar_{$cid}";
    ?>
      <div class="col-md-4 course-item">
        <div class="card mb-3">
          <div class="card-body">
            <h5 class="card-title"><?= htmlspecialchars($c['cour_name']) ?></h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#<?= $modalId ?>">填寫紀錄</button>
          </div>
        </div>
      </div>

      <div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
          <div class="modal-content">
            <form method="post" enctype="multipart/form-data" class="teach-form">
              <input type="hidden" name="student_ids_json" value="">
              <!-- ✅ 新增：AI 分析圖片路徑（由 analysis_image_api.php 回傳） -->
              <input type="hidden" name="analysis_images_json" class="analysis-images-json" value="[]">

              <div class="modal-header">
                <h5 class="modal-title">填寫紀錄：<?= htmlspecialchars($c['cour_name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>

              <div class="modal-body">
                <input type="hidden" name="cour_id" value="<?= $cid ?>">

                <div class="mb-3">
                  <label class="form-label fw-bold">🤖 AI 課程分析助手</label>

                  <div class="mb-2">
                      <textarea class="form-control ai-context"
                                placeholder="請描述課程內容、學生表現、教學重點等..."
                                rows="3"></textarea>
                  </div>

                  <div class="mb-2">
                      <label class="form-label fw-bold">🖼️ 上傳課程相關圖片（選填）</label>
                      <input type="file" class="form-control ai-file"
                            accept=".jpg,.jpeg,.png,.webp,.gif"
                            data-ai-preview="<?= $aiPreviewId ?>">
                      <div class="form-text">若有上傳圖片：系統會「自動存入授課紀錄圖片」＋「送 AI 分析」</div>
                      <div class="img-preview-grid mt-2" id="<?= $aiPreviewId ?>"></div>
                      <div class="ai-img-tag d-none"><i class="fa-solid fa-image"></i><span class="ai-img-tag-text"></span></div>
                  </div>

                  <div class="btn-group" role="group">
                      <button type="button" class="btn btn-outline-primary btn-sm ai-analyze-btn" data-fast="false">
                          <i class="fas fa-robot"></i> AI 分析課程內容
                      </button>
                      <button type="button" class="btn btn-outline-success btn-sm ai-analyze-btn" data-fast="true">
                          <i class="fas fa-bolt"></i> 快速分析
                      </button>
                  </div>

                  <div class="ai-result mt-2 p-3 bg-light rounded d-none">
                      <div class="ai-loading text-center d-none">
                          <div class="spinner-border spinner-border-sm" role="status"></div>
                          <span class="ms-2" id="<?= $aiLoadingTextId ?>">AI 正在分析課程內容...</span>
                          <div class="progress mt-2 d-none" id="<?= $aiProgressBarId ?>" style="height: 6px;">
                              <div class="progress-bar progress-bar-striped progress-bar-animated"
                                  role="progressbar" style="width: 0%"></div>
                          </div>
                      </div>
                      <div class="ai-content"></div>

                      <div class="mt-3 text-center d-none" id="<?= $aiInsertSectionId ?>">
                          <button type="button" class="btn btn-success btn-sm insert-analysis-btn">
                              <i class="fas fa-plus"></i> 插入分析結果到授課內容
                          </button>
                      </div>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold">👥 發送對象</label>

                  <div class="form-check">
                    <input class="form-check-input scope-radio" type="radio"
                           name="send_scope" value="ALL"
                           id="scope_all_<?= $cid ?>" checked
                           data-select="<?= $selectId ?>">
                    <label class="form-check-label" for="scope_all_<?= $cid ?>">發送給<b>全體學生</b></label>
                  </div>

                  <div class="form-check">
                    <input class="form-check-input scope-radio" type="radio"
                           name="send_scope" value="SELECTED"
                           id="scope_selected_<?= $cid ?>"
                           data-select="<?= $selectId ?>"
                           data-course="<?= $cid ?>">
                    <label class="form-check-label" for="scope_selected_<?= $cid ?>">指定學生（下拉多選）</label>
                  </div>

                  <select class="form-select mt-2 student-select d-none"
                          id="<?= $selectId ?>"
                          name="student_ids[]"
                          multiple
                          data-course="<?= $cid ?>"
                          data-placeholder="請選擇學生（可多選）">
                  </select>
                  <div class="form-text">選擇「指定學生」後會自動載入該課的學生，支援搜尋、可多選。</div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold">✅ 常用用語（勾選自動加入下方內容）</label>
                  <div class="row g-2">
                    <?php foreach ($commonPhrases as $idx => $ph): $chkId = "ph_{$cid}_{$idx}"; ?>
                      <div class="col-12 col-md-6">
                        <div class="form-check">
                          <input class="form-check-input phrase-checkbox" type="checkbox"
                                 id="<?= $chkId ?>" data-target="<?= $textareaId ?>"
                                 data-phrase="<?= htmlspecialchars($ph, ENT_QUOTES) ?>">
                          <label class="form-check-label" for="<?= $chkId ?>"><?= htmlspecialchars($ph) ?></label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold">🖊️ 授課內容</label>
                  <textarea id="<?= $textareaId ?>" name="rec_text" class="form-control" rows="5" placeholder="請輸入授課內容..." required></textarea>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold">📷 本堂課擷取圖片（勾選加入授課紀錄）</label>
                  <input type="hidden" name="capture_images_json" class="capture-images-json" value="[]">
                  <div class="text-muted small capture-hint">載入中…</div>
                  <div class="row g-2 capture-grid mt-1"></div>
                  <div class="form-text">此區會自動抓取「目前上課中」場次的擷取圖片。</div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold">🖼️ 上傳相片（可多張）</label>
                  <input type="file" name="rec_images[]" class="form-control img-multi" accept="image/*" multiple data-preview="<?= $previewId ?>">
                  <div class="img-preview-grid mt-2" id="<?= $previewId ?>"></div>
                </div>
              </div>

              <div class="modal-footer">
                <button type="submit" class="btn btn-success">送出</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <hr>
  <h4 class="mt-4">📚 歷史授課紀錄 - <?= htmlspecialchars($selectedMonth) ?> 月</h4>
  <div class="mb-3">
    <?php foreach ($months as $m): ?>
      <a href="?month=<?= htmlspecialchars($m) ?>"
         class="month-filter-btn btn btn-sm <?= $selectedMonth === $m ? 'active' : '' ?> me-2 mb-2">
        <?= htmlspecialchars($m) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="record-cards">
    <?php foreach ($records as $rec):
      $imgs = [];
      if (!empty($rec['rec_images'])) {
        $tmp = json_decode($rec['rec_images'], true);
        if (is_array($tmp)) $imgs = $tmp;
      }

      $recipientText = "全體學生";
      if (!empty($rec['rec_students'])) {
        $val = json_decode($rec['rec_students'], true);
        if (is_array($val) && $val && isset($val[0]['name'])) {
          $names = array_map(fn($x) => (string)($x['name'] ?? ''), $val);
          $names = array_values(array_filter($names, fn($n) => trim($n) !== ''));
          if ($names) $recipientText = implode("、", $names);
        } elseif (!empty($rec['rec_students'])) {
          $recipientText = "指定學生（舊格式）";
        }
      }

      $txtFixed   = str_replace('\\n', "\n", (string)$rec['rec_text']);
      $displayTxt = nl2br(htmlspecialchars($txtFixed));

      $galId = "gal_" . (int)$rec['rec_id'];
      $canEdit = is_null($editableThreshold) || $rec['rec_date'] >= $editableThreshold;

      $captureSelectedForEdit = [];
      $analysisSelectedForEdit = [];

      if (!empty($rec['rec_images'])) {
        $tmp = json_decode((string)$rec['rec_images'], true);
        if (is_array($tmp)) {
          foreach ($tmp as $p) {
            if (!is_string($p) || $p === '') continue;
            if (strpos($p, 'uploads/capture/') === 0) $captureSelectedForEdit[] = $p;
            if (strpos($p, 'uploads/analysis/') === 0) $analysisSelectedForEdit[] = $p;
          }
        }
      }
    ?>
      <div class="card rec-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
          <div class="fw-bold">
            <?= htmlspecialchars($rec['rec_date']) ?> - <?= htmlspecialchars($rec['cour_name']) ?>
            <?php if (strpos((string)$rec['rec_text'], 'AI') !== false): ?>
              <span class="badge ai-badge ms-2"><i class="fas fa-robot"></i> AI</span>
            <?php endif; ?>
          </div>
          <div class="btn-group btn-group-sm">
            <?php if ($canEdit): ?>
              <a class="btn btn-warning" href="?edit=<?= (int)$rec['rec_id'] ?>&month=<?= htmlspecialchars($selectedMonth) ?>">編輯</a>
              <a class="btn btn-danger" href="?delete=<?= (int)$rec['rec_id'] ?>&month=<?= htmlspecialchars($selectedMonth) ?>"
                 onclick="return confirm('確定刪除？此紀錄的所有相片也會一併刪除。')">刪除</a>
            <?php endif; ?>
          </div>
        </div>

        <div class="card-body">
          <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
            <span class="badge bg-secondary">對象</span>
            <span class="recipient-chip"><?= htmlspecialchars($recipientText) ?></span>
          </div>

          <div class="rec-text mb-3"><?= $displayTxt ?></div>

          <?php if (isset($_GET['edit']) && (int)$_GET['edit'] === (int)$rec['rec_id'] && $canEdit): ?>
            <form method="post" enctype="multipart/form-data" class="border rounded p-3 bg-light-subtle">
              <input type="hidden" name="edit_id" value="<?= (int)$rec['rec_id'] ?>">
              <input type="hidden" name="capture_images_json" class="capture-images-json" value='<?= htmlspecialchars(json_encode($captureSelectedForEdit, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'>
              <input type="hidden" name="analysis_images_json" class="analysis-images-json" value='<?= htmlspecialchars(json_encode($analysisSelectedForEdit, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'>

              <div class="mb-2">
                <label class="form-label fw-bold">🖊️ 編輯內容</label>
                <textarea name="edit_text" class="form-control" rows="5" required><?= htmlspecialchars($txtFixed) ?></textarea>
              </div>

              <div class="mb-2">
                <label class="form-label fw-bold">📷 本堂課擷取圖片（勾選加入授課紀錄）</label>
                <div class="text-muted small capture-hint">載入中…</div>
                <div class="row g-2 capture-grid mt-1"></div>
                <div class="form-text">編輯時可重新勾選擷取圖片（會覆蓋原本擷取圖選擇）。</div>
              </div>

              <div class="mb-2">
                <label class="form-label fw-bold">➕ 追加相片（可多張）</label>
                <input type="file" name="edit_images[]" class="form-control img-multi" accept="image/*" multiple data-preview="edit_preview_<?= (int)$rec['rec_id'] ?>">
                <div class="img-preview-grid mt-2" id="edit_preview_<?= (int)$rec['rec_id'] ?>"></div>
              </div>

              <button class="btn btn-success btn-sm">儲存</button>
              <a href="teaching_records.php?month=<?= htmlspecialchars($selectedMonth) ?>" class="btn btn-secondary btn-sm">取消</a>
            </form>
          <?php else: ?>
            <?php if ($imgs): ?>
              <div class="gallery-wrap">
                <button type="button" class="gallery-btn prev" data-target="<?= $galId ?>" aria-label="上一張">‹</button>
                <div class="scroll-gallery" id="<?= $galId ?>">
                  <?php foreach ($imgs as $p): if ($p): ?>
                    <a href="<?= htmlspecialchars($p) ?>" target="_blank" rel="noopener">
                      <img src="<?= htmlspecialchars($p) ?>" alt="rec image">
                    </a>
                  <?php endif; endforeach; ?>
                </div>
                <button type="button" class="gallery-btn next" data-target="<?= $galId ?>" aria-label="下一張">›</button>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>

<script>
/* 搜尋卡片 */
document.getElementById('courseSearch').addEventListener('input', function () {
  const keyword = this.value.toLowerCase();
  document.querySelectorAll('.course-item').forEach(function (item) {
    item.style.display = item.innerText.toLowerCase().includes(keyword) ? '' : 'none';
  });
});

/* 動態載入學生（依課程） + 下拉多選初始化 */
const studentCache = new Map();
const choicesMap   = new Map();

async function fetchStudentsByCourseId(courseId) {
  if (studentCache.has(courseId)) return studentCache.get(courseId);
  const url = `students_api.php?action=read&course_id=${encodeURIComponent(courseId)}`;
  const res = await fetch(url, { credentials: 'same-origin' });
  if (!res.ok) throw new Error('載入學生名單失敗');
  const data = await res.json();
  studentCache.set(courseId, data);
  return data;
}

function mountChoices(selectEl, items) {
  selectEl.innerHTML = '';

  if (Array.isArray(items)) {
    items.forEach(stu => {
      const opt = document.createElement('option');

      const id = stu.stu_id ?? stu.id ?? stu.mem_id ?? '';
      let displayName = stu.mem_student_name ?? stu.stu_name ?? stu.name ?? stu.mem_name ?? '';

      if (!displayName) displayName = '學生 ' + (id || '未知');
      if (stu.stu_class) displayName = stu.stu_class + ' ' + displayName;
      if (stu.stu_code)  displayName = stu.stu_code + ' ' + displayName;

      opt.value = String(id);
      opt.textContent = displayName;
      selectEl.appendChild(opt);
    });
  }

  if (!choicesMap.has(selectEl.id)) {
    const inst = new Choices(selectEl, {
      removeItemButton: true,
      placeholder: true,
      placeholderValue: selectEl.dataset.placeholder || '請選擇學生',
      searchPlaceholderValue: '搜尋學生…',
      shouldSort: false,
      itemSelectText: '點擊選取',
    });
    choicesMap.set(selectEl.id, inst);
  } else {
    const inst = choicesMap.get(selectEl.id);
    inst.clearChoices();
    inst.setChoices(Array.from(selectEl.options).map(o => ({
      value: o.value,
      label: o.textContent,
      selected: o.selected
    })));
  }
}

/* 切換 全體/指定 */
document.querySelectorAll('.scope-radio').forEach(radio => {
  radio.addEventListener('change', async (e) => {
    const selectId = e.target.getAttribute('data-select');
    const selectEl = document.getElementById(selectId);
    if (!selectEl) return;

    if (e.target.value === 'SELECTED') {
      selectEl.classList.remove('d-none');
      selectEl.disabled = false;

      if (!selectEl.dataset.loaded) {
        const courseId = selectEl.getAttribute('data-course') || e.target.getAttribute('data-course');
        try {
          const students = await fetchStudentsByCourseId(courseId);
          await mountChoices(selectEl, students);
          selectEl.dataset.loaded = '1';
        } catch (err) {
          console.error(err);
          alert('學生名單載入失敗，請關閉視窗後再試');
        }
      }
    } else {
      selectEl.classList.add('d-none');
      selectEl.disabled = true;
      if (choicesMap.has(selectId)) choicesMap.get(selectId).removeActiveItems();
    }
  });
});

/* 常用用語 */
function togglePhrase(textarea, phrase, add) {
  const val = textarea.value;
  if (add) {
    if (!val.includes(phrase)) textarea.value = (val ? (val.trimEnd() + "\n") : "") + phrase;
  } else {
    textarea.value = textarea.value.replace(phrase, "").replace(/\n{2,}/g, "\n").trimStart();
  }
}
document.querySelectorAll('.phrase-checkbox').forEach(chk => {
  chk.addEventListener('change', (e) => {
    const targetId = e.target.getAttribute('data-target');
    const phrase   = e.target.getAttribute('data-phrase') || "";
    const ta = document.getElementById(targetId);
    if (!ta || !phrase) return;
    togglePhrase(ta, phrase, e.target.checked);
  });
});

/* 多圖預覽 */
function previewFiles(input, previewId) {
  const wrap = document.getElementById(previewId);
  if (!wrap) return;
  wrap.innerHTML = "";
  Array.from(input.files || []).forEach(file => {
    if (!file.type.startsWith("image/")) return;
    const reader = new FileReader();
    reader.onload = (ev) => {
      const img = document.createElement('img');
      img.src = ev.target.result;
      wrap.appendChild(img);
    };
    reader.readAsDataURL(file);
  });
}
document.querySelectorAll('input.img-multi').forEach(inp => {
  inp.addEventListener('change', (e) => {
    const previewId = e.target.getAttribute('data-preview');
    if (previewId) previewFiles(e.target, previewId);
  });
});

/* 指定學生 -> student_ids_json */
document.querySelectorAll('form.teach-form').forEach(form => {
  form.addEventListener('submit', (e) => {
    const scope  = form.querySelector('input[name="send_scope"]:checked')?.value || 'ALL';
    const hidden = form.querySelector('input[name="student_ids_json"]');
    const select = form.querySelector('.student-select');
    if (!hidden) return;

    if (scope === 'ALL') {
      hidden.value = '';
      if (select) select.disabled = true;
      return;
    }

    if (!select) {
      e.preventDefault();
      alert('找不到學生清單，請重開視窗');
      return;
    }

    const selectedOptions = Array.from(select.selectedOptions);
    if (selectedOptions.length === 0) {
      e.preventDefault();
      alert('請至少選擇一位「指定學生」。');
      return;
    }

    const studentData = selectedOptions.map(option => ({
      id: option.value,
      name: option.textContent
    }));

    hidden.value = JSON.stringify(studentData);
  });
});

/* 圖片水平滑動控制 */
function scrollGal(id, dir = 1) {
  const el = document.getElementById(id);
  if (!el) return;
  const step = Math.max(200, Math.floor(el.clientWidth * 0.8));
  el.scrollBy({ left: dir * step, behavior: 'smooth' });
}
document.querySelectorAll('.gallery-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const id = btn.getAttribute('data-target');
    scrollGal(id, btn.classList.contains('next') ? 1 : -1);
  });
});

/* AI 圖片預覽 */
document.querySelectorAll('.ai-file').forEach(inp => {
  inp.addEventListener('change', () => {
    const modal = inp.closest('.modal');
    const previewId = inp.getAttribute('data-ai-preview');
    const preview = document.getElementById(previewId);
    if (!preview) return;
    preview.innerHTML = "";

    const tag = modal?.querySelector('.ai-img-tag');
    const tagText = modal?.querySelector('.ai-img-tag-text');
    if (tag) tag.classList.add('d-none');

    if (inp.files && inp.files[0]) {
      const reader = new FileReader();
      reader.onload = function(ev) {
        const img = document.createElement('img');
        img.src = ev.target.result;
        img.className = 'img-thumbnail';
        preview.appendChild(img);
      };
      reader.readAsDataURL(inp.files[0]);
    }
  });
});

/* ✅ 擷取圖片載入（填寫/編輯共用） */
const CAP_API = 'camera_capture_api.php';

async function fetchJson(url, options = {}) {
  const res = await fetch(url, { credentials: 'include', ...options });
  const txt = await res.text();
  try { return JSON.parse(txt); }
  catch(e){ console.error('Not JSON:', txt); return { success:false, message:'後端回傳非 JSON' }; }
}

function renderCapturePicker(container, items) {
  const grid = container.querySelector('.capture-grid');
  const hint = container.querySelector('.capture-hint');
  const hidden = container.querySelector('.capture-images-json');
  if (!grid || !hint || !hidden) return;

  grid.innerHTML = '';
  const selected = new Set(JSON.parse(hidden.value || '[]'));

  if (!items || items.length === 0) {
    hint.textContent = '本堂課尚無擷取圖片（可先到「課堂攝影擷取」頁開始擷取）';
    hidden.value = JSON.stringify([...selected]);
    return;
  }

  hint.textContent = `共 ${items.length} 張，勾選後會寫入授課紀錄`;

  items.forEach(it => {
    const path = it.file_path;
    const thumb = it.thumb_path || it.file_path;

    const col = document.createElement('div');
    col.className = 'col-6 col-md-3';

    col.innerHTML = `
      <label class="card p-1 capture-thumb" style="cursor:pointer;border-radius:12px;">
        <img src="${thumb}">
        <div class="d-flex justify-content-between align-items-center px-1 pt-1">
          <div class="text-muted" style="font-size:11px;">${(it.captured_at || '').slice(11,16)}</div>
          <input class="form-check-input" type="checkbox" value="${path}">
        </div>
      </label>
    `;

    const cb = col.querySelector('input[type="checkbox"]');
    cb.checked = selected.has(path);

    cb.addEventListener('change', () => {
      const now = new Set(JSON.parse(hidden.value || '[]'));
      if (cb.checked) now.add(path);
      else now.delete(path);
      hidden.value = JSON.stringify([...now]);
    });

    grid.appendChild(col);
  });
}

async function loadCaptureForContainer(container) {
  const courIdEl = container.querySelector('input[name="cour_id"]');
  if (!courIdEl) return;

  const courId = parseInt(courIdEl.value, 10);
  const hint = container.querySelector('.capture-hint');
  const grid = container.querySelector('.capture-grid');
  const hidden = container.querySelector('.capture-images-json');

  if (!hint || !grid || !hidden) return;

  hint.textContent = '載入中…';
  grid.innerHTML = '';

  const r1 = await fetchJson(CAP_API + '?action=resolve');
  if (!r1.success) {
    hint.textContent = r1.message || '無法取得目前課程（可能未在上課時間）';
    return;
  }

  if (parseInt(r1.course_id, 10) !== courId) {
    hint.textContent = `你目前上課中課程為「${r1.course_name}」，此課程非當前上課場次，故不載入擷取圖片。`;
    return;
  }

  const r2 = await fetchJson(CAP_API + '?action=list&session_id=' + encodeURIComponent(r1.session_id));
  if (!r2.success) {
    hint.textContent = r2.message || '載入擷取圖片失敗';
    return;
  }

  renderCapturePicker(container, r2.items || []);
}

document.querySelectorAll('.modal').forEach(modal => {
  modal.addEventListener('shown.bs.modal', function() {
    if (modal.querySelector('.capture-grid')) loadCaptureForContainer(modal);
  });
});

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form').forEach(f => {
    if (f.querySelector('.capture-grid') && f.querySelector('input[name="edit_id"]')) {
      loadCaptureForContainer(f);
    }
  });
});

/* =========================================================
 * ✅ 核心：AI 分析圖片「先存入授課紀錄」再送 AI analyze
 * - 有圖片：呼叫 analysis_image_api.php 存檔，回傳 path -> 塞入 analysis_images_json
 * - 再照原本送 learning-assistant/analyze.php
 * ========================================================= */
const AI_IMG_API = 'analysis_image_api.php';

async function uploadAiImageToRecord(modal, file, courseId) {
  const form = modal.querySelector('form');
  const hidden = form?.querySelector('.analysis-images-json');
  if (!hidden) return null;

  const fd = new FormData();
  fd.append('course_id', String(courseId));
  fd.append('file', file);

  const res = await fetch(AI_IMG_API, { method:'POST', body: fd, credentials:'same-origin' });
  const txt = await res.text();
  let out;
  try { out = JSON.parse(txt); } catch { throw new Error('AI 圖片上傳回應非 JSON'); }
  if (!out.success) throw new Error(out.message || 'AI 圖片上傳失敗');

  const arr = JSON.parse(hidden.value || '[]');
  const next = Array.from(new Set([...(Array.isArray(arr)?arr:[]), out.path]));
  hidden.value = JSON.stringify(next);

  // 小提示
  const tag = modal.querySelector('.ai-img-tag');
  const tagText = modal.querySelector('.ai-img-tag-text');
  if (tag && tagText) {
    tagText.textContent = '已加入授課紀錄圖片（AI 影像分析）';
    tag.classList.remove('d-none');
  }

  return out.path;
}

document.querySelectorAll('.ai-analyze-btn').forEach(btn => {
  btn.addEventListener('click', async function() {
    const modal = this.closest('.modal');
    if (!modal) return;

    const contextEl = modal.querySelector('.ai-context');
    const fileInput = modal.querySelector('.ai-file');
    const resultDiv = modal.querySelector('.ai-result');
    const loading = modal.querySelector('.ai-loading');
    const content = modal.querySelector('.ai-content');
    const insertBtn = modal.querySelector('.insert-analysis-btn');

    const loadingTextEl = modal.querySelector('[id^="loadingText_"]');
    const progressBar = modal.querySelector('[id^="progressBar_"]');
    const progressBarInner = progressBar ? progressBar.querySelector('.progress-bar') : null;
    const insertSection = modal.querySelector('[id^="insertAnalysisSection_"]');

    const context = (contextEl?.value || '').trim();
    const hasFile = !!(fileInput && fileInput.files && fileInput.files[0]);
    const isFast  = (this.dataset.fast === 'true');

    if (!context && !hasFile) {
      alert('請輸入課程內容描述或上傳圖片（至少擇一）');
      return;
    }

    // UI loading
    resultDiv.classList.remove('d-none');
    loading.classList.remove('d-none');
    content.innerHTML = '';
    insertSection?.classList.add('d-none');

    progressBar?.classList.remove('d-none');
    if (loadingTextEl) loadingTextEl.textContent = hasFile ? '正在上傳圖片並分析...' : 'AI 正在分析課程內容...';

    let progress = 0;
    const progressInterval = setInterval(() => {
      if (progress < 90) {
        progress += 10;
        if (progressBarInner) progressBarInner.style.width = progress + '%';
      }
    }, 500);

    try {
      const courId = parseInt(modal.querySelector('input[name="cour_id"]')?.value || '0', 10);
      if (!courId) throw new Error('缺少課程 ID');

      // ✅ 若有圖片：先存入授課紀錄（analysis_images_json）
      if (hasFile) {
        await uploadAiImageToRecord(modal, fileInput.files[0], courId);
      }

      // ✅ 再送 AI analyze（維持你原本的 analyze.php 介面）
      const formData = new FormData();
      formData.append('learning_context', context);
      formData.append('context', context);
      formData.append('text', context);
      formData.append('prompt', context);
      formData.append('fast', isFast ? '1' : '0');
      formData.append('course_id', String(courId));

      if (hasFile) {
        const f = fileInput.files[0];
        formData.append('file', f);
        formData.append('image', f);
      }

      const response = await fetch('learning-assistant/analyze.php', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
      });

      clearInterval(progressInterval);
      if (progressBarInner) progressBarInner.style.width = '100%';

      const responseText = await response.text();
      let result;
      try { result = JSON.parse(responseText); }
      catch { throw new Error('伺服器回應格式錯誤（非 JSON）'); }

      loading.classList.add('d-none');
      progressBar?.classList.add('d-none');

      if (result.status === 'success' || result.success) {
        const analysisText =
          result.analysis ||
          result.data ||
          result.report_content ||
          result.message ||
          '無分析結果';

        content.innerHTML = `
          <div class="alert alert-info">
            <h6>🤖 AI 課程分析報告：</h6>
            <div class="ai-suggestion">${analysisText}</div>
            ${hasFile ? '<div class="mt-2 text-success"><i class="fas fa-check"></i> 已將分析圖片加入授課紀錄</div>' : ''}
          </div>
        `;

        insertSection?.classList.remove('d-none');

        insertBtn.onclick = function() {
          const textarea = modal.querySelector('textarea[name="rec_text"]');
          if (!textarea) return;
          const currentText = textarea.value.trim();
          const aiAnalysis = `=== AI 課程分析 ===\n${analysisText}\n\n`;
          textarea.value = currentText ? (aiAnalysis + currentText) : aiAnalysis;
          textarea.focus();
          textarea.scrollTop = 0;
        };

      } else {
        content.innerHTML = `<div class="alert alert-danger">AI 分析失敗：${result.message || '未知錯誤'}</div>`;
      }

    } catch (error) {
      clearInterval(progressInterval);
      loading.classList.add('d-none');
      progressBar?.classList.add('d-none');
      content.innerHTML = `<div class="alert alert-danger">請求失敗：${error.message}</div>`;
      console.error(error);
    }
  });
});

document.querySelectorAll('.modal').forEach(modal => {
  modal.addEventListener('hidden.bs.modal', function() {
    const resultDiv = this.querySelector('.ai-result');
    const previewId = this.querySelector('.ai-file')?.getAttribute('data-ai-preview');
    const preview = previewId ? document.getElementById(previewId) : null;
    const fileInput = this.querySelector('.ai-file');
    const contextInput = this.querySelector('.ai-context');
    const tag = this.querySelector('.ai-img-tag');

    if (resultDiv) resultDiv.classList.add('d-none');
    if (preview) preview.innerHTML = '';
    if (fileInput) fileInput.value = '';
    if (contextInput) contextInput.value = '';
    if (tag) tag.classList.add('d-none');
  });
});
</script>
</body>
</html>
