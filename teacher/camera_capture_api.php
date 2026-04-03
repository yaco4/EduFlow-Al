<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Taipei');

if (session_status() === PHP_SESSION_NONE) session_start();

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/php-error.log');

ob_start();

function jsonOut(array $arr, int $code = 200): void {
  if (!headers_sent()) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
  }
  $buf = ob_get_clean();
  if (is_string($buf) && $buf !== '') {
    error_log("[camera_capture_api] buffer before JSON: " . substr($buf, 0, 2000));
  }
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}

$teacherId = (int)($_SESSION['teacher_id'] ?? 0);
if ($teacherId <= 0) jsonOut(['success'=>false,'message'=>'未登入'], 401);

require_once __DIR__ . '/db_connect.php';
if (!isset($pdo) || !($pdo instanceof PDO)) {
  jsonOut(['success'=>false,'message'=>'db_connect.php 未提供 $pdo（PDO）'], 500);
}

function tableExists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SHOW TABLES LIKE ?");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}
$courseTable = tableExists($pdo, 'course') ? 'course' : (tableExists($pdo, 'courses') ? 'courses' : 'course');

function postInt(string $k, int $d=0): int { return isset($_POST[$k]) ? (int)$_POST[$k] : $d; }
function postFloat(string $k, float $d=0): float { return isset($_POST[$k]) ? (float)$_POST[$k] : $d; }

function ensureTeachingSessions(PDO $pdo): void {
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
}
function ensureCameraCaptures(PDO $pdo): void {
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS camera_captures (
      id INT AUTO_INCREMENT PRIMARY KEY,
      session_id INT NOT NULL,
      tea_id INT NOT NULL,
      cour_id INT NOT NULL,
      captured_at DATETIME NOT NULL,
      file_path VARCHAR(255) NOT NULL,
      thumb_path VARCHAR(255) NULL,
      width INT NULL,
      height INT NULL,
      source ENUM('webcam','video') NOT NULL DEFAULT 'webcam',
      INDEX idx_session_time (session_id, captured_at),
      INDEX idx_teacher (tea_id),
      INDEX idx_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  ");
}
function ensureVideoJobs(PDO $pdo): void {
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS video_jobs (
      id INT AUTO_INCREMENT PRIMARY KEY,
      session_id INT NOT NULL,
      tea_id INT NOT NULL,
      cour_id INT NOT NULL,
      video_path VARCHAR(255) NOT NULL,
      frame_every_sec INT NOT NULL DEFAULT 10,
      active_threshold DECIMAL(6,4) NOT NULL DEFAULT 0.0800,
      status ENUM('queued','processing','done','failed') NOT NULL DEFAULT 'queued',
      message VARCHAR(255) NULL,
      total_frames INT NOT NULL DEFAULT 0,
      processed_frames INT NOT NULL DEFAULT 0,
      progress_percent INT NOT NULL DEFAULT 0,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      INDEX idx_job_teacher (tea_id),
      INDEX idx_job_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  ");
}

/* ✅ 取得/建立 session_id（與 teaching_records.php 規則一致） */
function getOrCreateSession(PDO $pdo, int $teaId, array $row): int {
  ensureTeachingSessions($pdo);

  $courId = (int)$row['cour_id'];
  $tiId   = isset($row['course_ti_id']) ? (int)$row['course_ti_id'] : null;
  $date   = (string)$row['course_ti_date'];
  $start  = (string)$row['course_ti_start_time'];
  $end    = (string)$row['course_ti_end_time'];

  $st = $pdo->prepare("SELECT id FROM teaching_sessions WHERE tea_id=? AND cour_id=? AND session_date=? AND start_time=? AND end_time=? LIMIT 1");
  $st->execute([$teaId, $courId, $date, $start, $end]);
  $id = (int)($st->fetchColumn() ?: 0);
  if ($id) return $id;

  $ins = $pdo->prepare("INSERT INTO teaching_sessions (tea_id, cour_id, course_ti_id, session_date, start_time, end_time, status) VALUES (?,?,?,?,?,?, 'ongoing')");
  $ins->execute([$teaId, $courId, $tiId, $date, $start, $end]);
  return (int)$pdo->lastInsertId();
}

/* ✅ 找「目前正在上課」課程（給 action=resolve 用） */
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
    WHERE ct.tea_id = :tid
      AND ct.course_ti_date = :d
      AND ct.course_ti_start_time <= :now
      AND ct.course_ti_end_time >= :now
    ORDER BY ct.course_ti_start_time DESC
    LIMIT 1
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':tid'=>$teaId, ':d'=>$today, ':now'=>$now]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  return $row ?: null;
}

/* ✅ Wamp64 自動找 php.exe */
function findWampPhpExe(): string {
  $root = 'C:\\wamp64\\bin\\php';
  if (!is_dir($root)) return 'php';
  $dirs = glob($root . '\\php*', GLOB_ONLYDIR);
  if (!$dirs) return 'php';
  usort($dirs, fn($a,$b)=>strcmp($b,$a));
  foreach ($dirs as $d) {
    $exe = $d . '\\php.exe';
    if (file_exists($exe)) return $exe;
  }
  return 'php';
}

/**
 * ✅ 啟動 worker：關掉 xdebug（避免你 log 一直 Failed loading xdebug）
 * ✅ stdout/stderr 導到 php-worker.log
 */
function launchWorker(int $jobId): array {
  $phpExe  = findWampPhpExe();
  $worker  = __DIR__ . DIRECTORY_SEPARATOR . 'camera_capture_worker.php';
  $logFile = __DIR__ . DIRECTORY_SEPARATOR . 'php-worker.log';

  if (!file_exists($worker)) return [false, "worker not found: {$worker}"];

  if (stripos(PHP_OS, 'WIN') === 0) {
    $cmd = 'start /B "" ' .
      escapeshellarg($phpExe) .
      ' -d zend_extension= -d xdebug.mode=off ' .
      escapeshellarg($worker) . ' ' .
      escapeshellarg((string)$jobId) .
      ' >> ' . escapeshellarg($logFile) . ' 2>&1';

    @pclose(@popen($cmd, 'r'));
    return [true, $cmd];
  }

  $cmd = escapeshellarg($phpExe) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg((string)$jobId) . ' > /dev/null 2>&1 &';
  if (function_exists('exec')) { @exec($cmd); return [true, $cmd]; }
  if (function_exists('shell_exec')) { @shell_exec($cmd); return [true, $cmd]; }
  return [false, 'exec/shell_exec not available'];
}

/* =============== 新增：縮圖（可用就產生，不可用就略過） =============== */
function canUseGd(): bool {
  return extension_loaded('gd') && function_exists('imagecreatefromjpeg') && function_exists('imagecreatetruecolor');
}

function makeJpegThumb(string $srcAbs, string $destAbs, int $maxW = 480, int $maxH = 360, int $quality = 82): bool {
  if (!canUseGd()) return false;

  $info = @getimagesize($srcAbs);
  if (!$info || empty($info[0]) || empty($info[1])) return false;
  [$w, $h] = [$info[0], $info[1]];
  if ($w <= 0 || $h <= 0) return false;

  $mime = $info['mime'] ?? '';
  if ($mime === 'image/jpeg') {
    $src = @imagecreatefromjpeg($srcAbs);
  } elseif ($mime === 'image/png') {
    $src = @imagecreatefrompng($srcAbs);
  } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
    $src = @imagecreatefromwebp($srcAbs);
  } else {
    return false;
  }
  if (!$src) return false;

  $ratio = min($maxW / $w, $maxH / $h, 1.0);
  $tw = max(1, (int)floor($w * $ratio));
  $th = max(1, (int)floor($h * $ratio));

  $dst = imagecreatetruecolor($tw, $th);
  if (!$dst) { imagedestroy($src); return false; }

  $white = imagecolorallocate($dst, 255, 255, 255);
  imagefilledrectangle($dst, 0, 0, $tw, $th, $white);

  if (!imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h)) {
    imagedestroy($src); imagedestroy($dst);
    return false;
  }

  $ok = @imagejpeg($dst, $destAbs, max(40, min(95, $quality)));

  imagedestroy($src);
  imagedestroy($dst);

  return (bool)$ok;
}

$action = (string)($_GET['action'] ?? '');

try {
  /* =========================================================
   * ✅ NEW：給 teaching_records.php 用的 resolve
   * - 找到「目前正在上課」課程
   * - 取得/建立 session_id
   * - 回傳：course_id / course_name / session_id / start_time / end_time
   * ========================================================= */
  if ($action === 'resolve') {
    $ongoing = findOngoingCourse($pdo, $teacherId, $courseTable);
    if (!$ongoing) {
      jsonOut(['success'=>false,'message'=>'目前未在上課時間或找不到 course_time 場次'], 200);
    }

    $sessionId = getOrCreateSession($pdo, $teacherId, $ongoing);

    jsonOut([
      'success'      => true,
      'session_id'   => $sessionId,
      'course_id'    => (int)$ongoing['cour_id'],
      'course_name'  => (string)$ongoing['cour_name'],
      'start_time'   => (string)$ongoing['course_ti_start_time'],
      'end_time'     => (string)$ongoing['course_ti_end_time'],
      'session_date' => (string)$ongoing['course_ti_date'],
    ]);
  }

  if ($action === 'list_course_times') {
    $date = (string)($_GET['date'] ?? date('Y-m-d'));
    $sql = "
      SELECT ct.course_ti_id, ct.cour_id, c.cour_name, ct.course_ti_date, ct.course_ti_start_time, ct.course_ti_end_time
      FROM course_time ct
      JOIN {$courseTable} c ON c.cour_id = ct.cour_id
      WHERE ct.tea_id = :tid AND ct.course_ti_date = :d
      ORDER BY ct.course_ti_start_time ASC
    ";
    $st = $pdo->prepare($sql);
    $st->execute([':tid'=>$teacherId, ':d'=>$date]);
    jsonOut(['success'=>true,'date'=>$date,'items'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
  }

  if ($action === 'select_session') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonOut(['success'=>false,'message'=>'Method not allowed'], 405);

    $courseTiId = postInt('course_ti_id', 0);
    if ($courseTiId <= 0) jsonOut(['success'=>false,'message'=>'缺少 course_ti_id'], 400);

    $sql = "
      SELECT ct.course_ti_id, ct.cour_id, ct.course_ti_date, ct.course_ti_start_time, ct.course_ti_end_time
      FROM course_time ct
      WHERE ct.course_ti_id=:ti AND ct.tea_id=:tid
      LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([':ti'=>$courseTiId, ':tid'=>$teacherId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) jsonOut(['success'=>false,'message'=>'找不到該課程時段或無權限'], 404);

    $st2 = $pdo->prepare("SELECT cour_name FROM {$courseTable} WHERE cour_id=? LIMIT 1");
    $st2->execute([(int)$row['cour_id']]);
    $courseName = (string)($st2->fetchColumn() ?: '');

    $row['cour_name'] = $courseName;
    $sessionId = getOrCreateSession($pdo, $teacherId, $row);

    jsonOut([
      'success'=>true,
      'session_id'=>$sessionId,
      'course_id'=>(int)$row['cour_id'],
      'course_name'=>$courseName,
      'start_time'=>(string)$row['course_ti_start_time'],
      'end_time'=>(string)$row['course_ti_end_time'],
      'date'=>(string)$row['course_ti_date']
    ]);
  }

  if ($action === 'list') {
    ensureCameraCaptures($pdo);

    $sessionId = (int)($_GET['session_id'] ?? 0);
    if ($sessionId <= 0) jsonOut(['success'=>false,'message'=>'缺少 session_id'], 400);

    ensureTeachingSessions($pdo);
    $st = $pdo->prepare("SELECT id FROM teaching_sessions WHERE id=? AND tea_id=? LIMIT 1");
    $st->execute([$sessionId, $teacherId]);
    if (!$st->fetchColumn()) jsonOut(['success'=>false,'message'=>'無權限或 session 不存在'], 403);

    $st = $pdo->prepare("
      SELECT id, captured_at, file_path, thumb_path, source
      FROM camera_captures
      WHERE session_id=?
      ORDER BY captured_at DESC
      LIMIT 300
    ");
    $st->execute([$sessionId]);
    $items = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // ✅ 保底：thumb_path 沒有就用 file_path（前端縮圖不會破）
    foreach ($items as &$it) {
      $fp = (string)($it['file_path'] ?? '');
      $tp = (string)($it['thumb_path'] ?? '');
      $it['file_path']  = str_replace('\\', '/', $fp);
      $it['thumb_path'] = str_replace('\\', '/', ($tp !== '' ? $tp : $fp));
    }
    unset($it);

    jsonOut(['success'=>true,'items'=>$items]);
  }

  /* ✅ Webcam 即時擷取上傳 */
  if ($action === 'webcam_capture') {
    ensureTeachingSessions($pdo);
    ensureCameraCaptures($pdo);

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
      jsonOut(['success'=>false,'message'=>'Method not allowed'], 405);
    }

    $sessionId = postInt('session_id', 0);
    if ($sessionId <= 0) jsonOut(['success'=>false,'message'=>'缺少 session_id'], 400);

    $st = $pdo->prepare("SELECT id, cour_id FROM teaching_sessions WHERE id=? AND tea_id=? LIMIT 1");
    $st->execute([$sessionId, $teacherId]);
    $sess = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sess) jsonOut(['success'=>false,'message'=>'無權限或 session 不存在'], 403);
    $courId = (int)$sess['cour_id'];

    if (!isset($_FILES['image'])) jsonOut(['success'=>false,'message'=>'未收到 image'], 400);
    $err = (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
      jsonOut(['success'=>false,'message'=>'圖片上傳錯誤','debug'=>['error_code'=>$err]], 400);
    }

    $tmp = (string)($_FILES['image']['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) jsonOut(['success'=>false,'message'=>'image tmp 無效'], 400);

    $origName = (string)($_FILES['image']['name'] ?? 'webcam.jpg');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
    $mime = $finfo ? (string)@finfo_file($finfo, $tmp) : '';
    if ($finfo) @finfo_close($finfo);

    $allow = [
      'image/jpeg' => 'jpg',
      'image/png'  => 'png',
      'image/webp' => 'webp',
    ];

    $pickedExt = '';
    if (isset($allow[$mime])) {
      $pickedExt = $allow[$mime];
    } elseif (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
      $pickedExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    } else {
      jsonOut(['success'=>false,'message'=>'不支援的圖片格式','debug'=>['mime'=>$mime,'ext'=>$ext]], 415);
    }

    $baseDir = __DIR__ . "/uploads/capture/teacher_{$teacherId}/session_{$sessionId}";
    $imgDir  = $baseDir . "/images";
    $thDir   = $baseDir . "/thumbs";

    if (!is_dir($imgDir) && !mkdir($imgDir, 0777, true)) jsonOut(['success'=>false,'message'=>'建立 images 資料夾失敗'], 500);
    if (!is_dir($thDir) && !mkdir($thDir, 0777, true)) jsonOut(['success'=>false,'message'=>'建立 thumbs 資料夾失敗'], 500);

    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $pickedExt;
    $abs  = $imgDir . '/' . $name;

    if (!move_uploaded_file($tmp, $abs)) jsonOut(['success'=>false,'message'=>'圖片存檔失敗'], 500);

    $fileRel = "uploads/capture/teacher_{$teacherId}/session_{$sessionId}/images/{$name}";

    $w = null; $h = null;
    $gi = @getimagesize($abs);
    if (is_array($gi) && isset($gi[0], $gi[1])) { $w = (int)$gi[0]; $h = (int)$gi[1]; }

    $thumbRel = null;
    $thumbAbs = $thDir . '/t_' . preg_replace('/\.(jpg|png|webp)$/i', '.jpg', $name);
    if (makeJpegThumb($abs, $thumbAbs, 480, 360, 82)) {
      $thumbRel = "uploads/capture/teacher_{$teacherId}/session_{$sessionId}/thumbs/" . basename($thumbAbs);
    }

    $now = date('Y-m-d H:i:s');
    $ins = $pdo->prepare("
      INSERT INTO camera_captures (session_id, tea_id, cour_id, captured_at, file_path, thumb_path, width, height, source)
      VALUES (?,?,?,?,?,?,?,?, 'webcam')
    ");
    $ins->execute([
      $sessionId,
      $teacherId,
      $courId,
      $now,
      $fileRel,
      $thumbRel,
      $w,
      $h
    ]);

    jsonOut([
      'success'=>true,
      'id'=>(int)$pdo->lastInsertId(),
      'session_id'=>$sessionId,
      'file_path'=>str_replace('\\','/',$fileRel),
      'thumb_path'=>str_replace('\\','/',($thumbRel !== null && $thumbRel !== '' ? $thumbRel : $fileRel)),
      'width'=>$w,
      'height'=>$h,
      'captured_at'=>$now,
      'source'=>'webcam'
    ]);
  }

  if ($action === 'video_enqueue') {
    ensureVideoJobs($pdo);
    ensureTeachingSessions($pdo);

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonOut(['success'=>false,'message'=>'Method not allowed'], 405);

    $sessionId = postInt('session_id', 0);
    if ($sessionId <= 0) jsonOut(['success'=>false,'message'=>'缺少 session_id'], 400);

    $st = $pdo->prepare("SELECT id, cour_id FROM teaching_sessions WHERE id=? AND tea_id=? LIMIT 1");
    $st->execute([$sessionId, $teacherId]);
    $sess = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sess) jsonOut(['success'=>false,'message'=>'無權限或 session 不存在'], 403);
    $courId = (int)$sess['cour_id'];

    if (!isset($_FILES['video'])) jsonOut(['success'=>false,'message'=>'未收到 video'], 400);
    $err = (int)($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) jsonOut(['success'=>false,'message'=>'影片上傳錯誤','debug'=>['error_code'=>$err]], 400);

    $frameEverySec = max(1, min(60, postInt('frame_every_sec', 10)));
    $activeThreshold = max(0.0, min(1.0, postFloat('active_threshold', 0.08)));

    $tmp = (string)$_FILES['video']['tmp_name'];
    $origName = (string)($_FILES['video']['name'] ?? 'video.mp4');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '') $ext = 'mp4';

    $baseDir  = __DIR__ . "/uploads/capture/teacher_{$teacherId}/session_{$sessionId}";
    $videoDir = $baseDir . "/videos";
    if (!is_dir($videoDir) && !mkdir($videoDir, 0777, true)) jsonOut(['success'=>false,'message'=>'建立影片資料夾失敗'], 500);

    $videoName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $videoAbs  = $videoDir . '/' . $videoName;
    if (!move_uploaded_file($tmp, $videoAbs)) jsonOut(['success'=>false,'message'=>'影片存檔失敗'], 500);

    $videoRel = "uploads/capture/teacher_{$teacherId}/session_{$sessionId}/videos/{$videoName}";

    $ins = $pdo->prepare("
      INSERT INTO video_jobs (session_id, tea_id, cour_id, video_path, frame_every_sec, active_threshold, status, message)
      VALUES (?,?,?,?,?,?, 'queued', 'queued')
    ");
    $ins->execute([$sessionId, $teacherId, $courId, $videoRel, $frameEverySec, $activeThreshold]);
    $jobId = (int)$pdo->lastInsertId();

    [$launched, $launchCmd] = launchWorker($jobId);

    $pdo->prepare("UPDATE video_jobs SET status=?, message=? WHERE id=?")
        ->execute([$launched ? 'processing' : 'queued', $launched ? 'processing' : 'queued (launch failed)', $jobId]);

    jsonOut(['success'=>true,'job_id'=>$jobId,'launched'=>$launched,'launch_cmd'=>$launchCmd]);
  }

  if ($action === 'job_status') {
    ensureVideoJobs($pdo);

    $jobId = (int)($_GET['job_id'] ?? 0);
    if ($jobId <= 0) jsonOut(['success'=>false,'message'=>'缺少 job_id'], 400);

    $st = $pdo->prepare("SELECT * FROM video_jobs WHERE id=? AND tea_id=? LIMIT 1");
    $st->execute([$jobId, $teacherId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) jsonOut(['success'=>false,'message'=>'job 不存在或無權限'], 404);

    jsonOut([
      'success'=>true,
      'job_id'=>(int)$row['id'],
      'status'=>$row['status'],
      'message'=>$row['message'],
      'total_frames'=>(int)$row['total_frames'],
      'processed_frames'=>(int)$row['processed_frames'],
      'progress_percent'=>(int)$row['progress_percent'],
      'updated_at'=>$row['updated_at']
    ]);
  }

  jsonOut(['success'=>false,'message'=>'unknown action'], 400);

} catch (Throwable $e) {
  error_log("[camera_capture_api] ".$e->getMessage()."\n".$e->getTraceAsString());
  jsonOut(['success'=>false,'message'=>'API 錯誤：'.$e->getMessage()], 500);
}
