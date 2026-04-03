<?php
declare(strict_types=1);

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/php-worker.log');

date_default_timezone_set('Asia/Taipei');

if (php_sapi_name() !== 'cli') exit;
@set_time_limit(0);

$jobId = (int)($argv[1] ?? 0);
if ($jobId <= 0) exit;

require_once __DIR__ . '/db_connect.php';
if (!isset($pdo) || !($pdo instanceof PDO)) exit;

function logw(string $msg): void {
  error_log("[worker] " . date('Y-m-d H:i:s') . " " . $msg);
}

function gdAvailable(): bool { return extension_loaded('gd'); }

function findFfmpegExe(): string {
  // project local first (最穩)
  $local = __DIR__ . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'ffmpeg' . DIRECTORY_SEPARATOR . 'ffmpeg.exe';
  if (file_exists($local)) return $local;

  // where ffmpeg
  if (stripos(PHP_OS, 'WIN') === 0 && function_exists('exec')) {
    $lines = [];
    $code = 0;
    @exec('where ffmpeg 2>&1', $lines, $code);
    if ($code === 0 && !empty($lines) && file_exists($lines[0])) return $lines[0];
  }

  $candidates = [
    'C:\\ffmpeg\\bin\\ffmpeg.exe',
    'C:\\Program Files\\ffmpeg\\bin\\ffmpeg.exe',
    'C:\\Program Files (x86)\\ffmpeg\\bin\\ffmpeg.exe',
  ];
  foreach ($candidates as $p) if (file_exists($p)) return $p;

  return 'ffmpeg';
}

function makeThumbJpg(string $srcAbs, string $thumbAbs, int $maxW = 320): bool {
  if (!gdAvailable()) return false;
  $info = @getimagesize($srcAbs);
  if (!$info) return false;

  $src = @imagecreatefromjpeg($srcAbs);
  if (!$src) return false;

  $w = imagesx($src); $h = imagesy($src);
  $nw = $maxW;
  $nh = (int)round($maxW * ($h / max(1,$w)));

  $dst = imagecreatetruecolor($nw, $nh);
  imagecopyresampled($dst, $src, 0,0, 0,0, $nw,$nh, $w,$h);

  $ok = imagejpeg($dst, $thumbAbs, 82);
  imagedestroy($dst);
  imagedestroy($src);
  return $ok;
}

function motionScoreBetweenJpg(string $aAbs, string $bAbs, int $down = 96, int $noiseFloor = 6): float {
  if (!gdAvailable()) return 0.0;
  $a = @imagecreatefromjpeg($aAbs);
  $b = @imagecreatefromjpeg($bAbs);
  if (!$a || !$b) return 0.0;

  $aw = imagesx($a); $ah = imagesy($a);
  $sw = $down;
  $sh = (int)round($down * ($ah / max(1,$aw)));

  $da = imagecreatetruecolor($sw, $sh);
  $db = imagecreatetruecolor($sw, $sh);

  imagecopyresampled($da, $a, 0,0, 0,0, $sw,$sh, $aw,$ah);
  imagecopyresampled($db, $b, 0,0, 0,0, $sw,$sh, imagesx($b), imagesy($b));

  $sum = 0.0;
  $n = $sw * $sh;

  for ($y=0; $y<$sh; $y++){
    for ($x=0; $x<$sw; $x++){
      $ca = imagecolorat($da, $x, $y);
      $cb = imagecolorat($db, $x, $y);
      $ra = ($ca >> 16) & 0xFF; $ga = ($ca >> 8) & 0xFF; $ba = $ca & 0xFF;
      $rb = ($cb >> 16) & 0xFF; $gb = ($cb >> 8) & 0xFF; $bb = $cb & 0xFF;
      $ya = (int)($ra*0.2126 + $ga*0.7152 + $ba*0.0722);
      $yb = (int)($rb*0.2126 + $gb*0.7152 + $bb*0.0722);
      $d = abs($ya - $yb);
      if ($d > $noiseFloor) $sum += $d;
    }
  }

  imagedestroy($da); imagedestroy($db);
  imagedestroy($a);  imagedestroy($b);

  $mean = $n > 0 ? ($sum / $n) : 0.0;
  return min(1.0, $mean / 40.0);
}

/**
 * ✅ 最終穩定抽幀：
 * - 不使用 %d 序列 pattern（避免 Windows cmd 展開）
 * - 使用 -strftime 1 產生唯一檔名 frame_<unixsec>.jpg
 * - Windows cmd 會展開 %，所以把 % 變成 %%（只對輸出檔名做）
 * - 同時加 format=yuvj420p 解 MJPEG/YUV
 */
function runFfmpegExtractFramesUnique(string $ffmpegExe, string $videoAbs, string $outDirAbs, int $everySec): array {
  $fps = '1/' . max(1, $everySec);
  $vf  = "fps={$fps},format=yuvj420p";

  // 使用 strftime 的 %s（秒時間戳）→ 但 Windows cmd 會吃 %，所以要變成 %%s
  $outName = "frame_%s.jpg";
  if (stripos(PHP_OS, 'WIN') === 0) {
    $outName = str_replace('%', '%%', $outName); // frame_%%s.jpg
  }
  $outPath = $outDirAbs . DIRECTORY_SEPARATOR . $outName;

  $cmd = escapeshellarg($ffmpegExe)
       . ' -nostdin -hide_banner -loglevel error -y'
       . ' -i ' . escapeshellarg($videoAbs)
       . ' -vf ' . escapeshellarg($vf)
       . ' -q:v 3'
       . ' -strftime 1 '
       . escapeshellarg($outPath);

  $lines = [];
  $code = 0;
  @exec($cmd . " 2>&1", $lines, $code);
  $out = implode("\n", $lines);

  return [$code === 0, $cmd, $out];
}

/* ===== load job ===== */
$st = $pdo->prepare("SELECT * FROM video_jobs WHERE id=? LIMIT 1");
$st->execute([$jobId]);
$job = $st->fetch(PDO::FETCH_ASSOC);
if (!$job) { logw("job not found: {$jobId}"); exit; }

$sessionId = (int)$job['session_id'];
$teaId = (int)$job['tea_id'];
$courId = (int)$job['cour_id'];
$videoRel = (string)$job['video_path'];
$everySec = max(1, (int)$job['frame_every_sec']);
$activeThreshold = (float)$job['active_threshold'];

$videoAbs = __DIR__ . DIRECTORY_SEPARATOR . $videoRel;
logw("start job={$jobId}, video={$videoAbs}");

if (!is_file($videoAbs)) {
  $pdo->prepare("UPDATE video_jobs SET status='failed', message=?, progress_percent=0 WHERE id=?")
      ->execute(['video missing', $jobId]);
  logw("video missing");
  exit;
}

if (!gdAvailable()) {
  $pdo->prepare("UPDATE video_jobs SET status='failed', message=?, progress_percent=0 WHERE id=?")
      ->execute(['GD not enabled', $jobId]);
  logw("GD not enabled");
  exit;
}

$ffmpeg = findFfmpegExe();
logw("ffmpeg exe={$ffmpeg}");
if ($ffmpeg === 'ffmpeg') {
  $msg = '找不到 ffmpeg.exe（請放到 teacher/bin/ffmpeg/ffmpeg.exe）';
  $pdo->prepare("UPDATE video_jobs SET status='failed', message=?, progress_percent=0 WHERE id=?")
      ->execute([$msg, $jobId]);
  logw($msg);
  exit;
}

/* dirs */
$baseDir  = __DIR__ . "/uploads/capture/teacher_{$teaId}/session_{$sessionId}";
$frameDir = $baseDir . "/_video_frames_tmp";
$thumbDir = $baseDir . "/thumbs";

@mkdir($baseDir, 0777, true);
@mkdir($frameDir, 0777, true);
@mkdir($thumbDir, 0777, true);

// 清掉舊 frames
foreach (glob($frameDir . "/frame_*.jpg") ?: [] as $old) @unlink($old);

$pdo->prepare("UPDATE video_jobs SET status='processing', message=?, progress_percent=1 WHERE id=?")
    ->execute(['extracting frames', $jobId]);

/* ffmpeg */
[$ok, $cmd, $out] = runFfmpegExtractFramesUnique($ffmpeg, $videoAbs, $frameDir, $everySec);
logw("ffmpeg cmd={$cmd}");

if (!$ok) {
  $msg = "ffmpeg failed: " . $out;
  $pdo->prepare("UPDATE video_jobs SET status='failed', message=?, progress_percent=0 WHERE id=?")
      ->execute([substr($msg, 0, 250), $jobId]);
  logw($msg);
  exit;
}

// 找到 frames
$frames = glob($frameDir . "/frame_*.jpg");
sort($frames, SORT_NATURAL);
$total = count($frames);
logw("frames total={$total}");

if ($total <= 0) {
  $pdo->prepare("UPDATE video_jobs SET status='failed', message=?, progress_percent=0 WHERE id=?")
      ->execute(['no frames output', $jobId]);
  logw("no frames output; ffmpeg_out=" . substr($out, 0, 500));
  exit;
}

$pdo->prepare("UPDATE video_jobs SET total_frames=?, processed_frames=0, progress_percent=5, message=? WHERE id=?")
    ->execute([$total, 'writing to db', $jobId]);

/* ensure tables */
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
    source ENUM('webcam','video') NOT NULL DEFAULT 'webcam'
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");
$pdo->exec("
  CREATE TABLE IF NOT EXISTS camera_capture_metrics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    capture_id INT NOT NULL,
    session_id INT NOT NULL,
    tea_id INT NOT NULL,
    cour_id INT NOT NULL,
    captured_at DATETIME NOT NULL,
    motion_score DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
    active TINYINT(1) NOT NULL DEFAULT 0
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$insertCap = $pdo->prepare("
  INSERT INTO camera_captures (session_id, tea_id, cour_id, captured_at, file_path, thumb_path, width, height, source)
  VALUES (?,?,?,?,?,?,?,?, 'video')
");
$insertMet = $pdo->prepare("
  INSERT INTO camera_capture_metrics (capture_id, session_id, tea_id, cour_id, captured_at, motion_score, active)
  VALUES (?,?,?,?,?,?,?)
");

/* write frames */
$prevAbs = null;
$processed = 0;

foreach ($frames as $idx => $frameAbs) {
  $info = @getimagesize($frameAbs);
  if (!$info) continue;
  [$w,$h] = $info;

  $fname = basename($frameAbs);
  $destAbs = $baseDir . '/' . ('vid_' . $fname);
  @rename($frameAbs, $destAbs);

  $relPath = "uploads/capture/teacher_{$teaId}/session_{$sessionId}/" . ('vid_' . $fname);

  $thumbRel = null;
  $thumbName = 'th_vid_' . $fname;
  $thumbAbs  = $thumbDir . '/' . $thumbName;
  if (@makeThumbJpg($destAbs, $thumbAbs, 320)) {
    $thumbRel = "uploads/capture/teacher_{$teaId}/session_{$sessionId}/thumbs/{$thumbName}";
  }

  $capTime = date('Y-m-d H:i:s', time() + ($idx * $everySec));

  $motion = 0.0;
  if ($prevAbs && is_file($prevAbs)) $motion = motionScoreBetweenJpg($prevAbs, $destAbs, 96, 6);
  $active = ($motion >= $activeThreshold) ? 1 : 0;

  $insertCap->execute([$sessionId, $teaId, $courId, $capTime, $relPath, $thumbRel, (int)$w, (int)$h]);
  $captureId = (int)$pdo->lastInsertId();
  $insertMet->execute([$captureId, $sessionId, $teaId, $courId, $capTime, (float)$motion, (int)$active]);

  $processed++;

  if ($processed % 5 === 0 || $processed === $total) {
    $pct = 5 + (int)floor(($processed / max(1,$total)) * 95);
    $pdo->prepare("UPDATE video_jobs SET processed_frames=?, progress_percent=?, message=? WHERE id=?")
        ->execute([$processed, min(99,$pct), "processing {$processed}/{$total}", $jobId]);
  }

  $prevAbs = $destAbs;
}

// cleanup
foreach (glob($frameDir . "/*") as $f) @unlink($f);
@rmdir($frameDir);

$pdo->prepare("UPDATE video_jobs SET status='done', message=?, progress_percent=100, processed_frames=?, total_frames=? WHERE id=?")
    ->execute(['done', $processed, $total, $jobId]);

logw("done job={$jobId}, frames={$processed}/{$total}");
exit;
