<?php
declare(strict_types=1);
session_start();
header('Content-Type: text/html; charset=utf-8');

/* 公開上傳根目錄（依你的專案） */
const UPLOAD_BASE_URL = '/teacher_0624_j/uploads';

/* 1) 登入與參數 */
if (!isset($_SESSION['mem_id'])) {
  http_response_code(401);
  echo '<div class="text-danger">尚未登入，請先登入</div>';
  exit;
}
$memId  = (int)$_SESSION['mem_id'];
$courId = isset($_GET['cour_id']) ? (int)$_GET['cour_id'] : 0;
$teaId  = isset($_GET['tea_id'])  ? (int)$_GET['tea_id']  : 0;

if ($courId <= 0) {
  http_response_code(400);
  echo '<div class="text-danger">缺少或不合法的課程 ID</div>';
  exit;
}

require_once __DIR__ . '/db_connect.php';

try {
} catch (Throwable $e) {
  http_response_code(500);
  echo '<div class="text-danger">資料庫連線失敗</div>';
  exit;
}

/* 3) 小工具 */
function val(array $row, array $keys, $default = null) {
  foreach ($keys as $k) if (array_key_exists($k, $row)) return $row[$k];
  return $default;
}
function column_exists(PDO $pdo, string $table, string $col): bool {
  try {
    $q = $pdo->query("DESCRIBE `$table`");
    while ($r = $q->fetch(PDO::FETCH_ASSOC)) if (($r['Field'] ?? null) === $col) return true;
  } catch (Throwable $e) {}
  return false;
}
function table_exists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SHOW TABLES LIKE ?");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}
function firstNonEmpty(array $row, array $keys): ?string {
  foreach ($keys as $k) if (array_key_exists($k, $row)) {
    $v = trim((string)$row[$k]); if ($v !== '') return $v;
  }
  return null;
}

/* 4) 收件對象解析（ALL / 空 / NULL = 全體） */
function parseRecipients($raw) : array {
  if ($raw === null) return ['__ALL__'];
  if (is_string($raw)) {
    $s = trim($raw);
    $dequoted = trim($s, "\"'");
    if ($dequoted === '' || preg_match('/^(ALL|all|全體|全部)$/u', $dequoted)) return ['__ALL__'];
    if ($s !== '' && ($s[0] === '[' || $s[0] === '{')) {
      $decoded = json_decode($s, true);
      if (json_last_error() === JSON_ERROR_NONE) {
        $list = normalizeRecipients($decoded);
        return (!$list || in_array('__ALL__', $list, true)) ? ['__ALL__'] : $list;
      }
    }
    $parts = preg_split('/[,\s;]+/u', $s, -1, PREG_SPLIT_NO_EMPTY);
    $mapped = array_map(function ($x) {
      $x = trim($x, "\"'");
      return preg_match('/^(ALL|all|全體|全部)$/u', $x) ? '__ALL__' : $x;
    }, $parts);
    $mapped = array_values(array_unique($mapped));
    return $mapped ?: ['__ALL__'];
  }
  $list = normalizeRecipients($raw);
  return $list ?: ['__ALL__'];
}
function normalizeRecipients($data) : array {
  $out = [];
  $push = function($v) use (&$out) {
    if ($v === null || $v === '') return;
    $v = trim((string)$v, "\"'");
    if (preg_match('/^(ALL|all|全體|全部)$/u', $v)) { $out[] = '__ALL__'; return; }
    $out[] = (string)$v;
  };
  if (is_array($data)) {
    $isAssoc = array_keys($data) !== range(0, count($data)-1);
    if (!$isAssoc) {
      foreach ($data as $item) {
        if (is_scalar($item)) { $push($item); continue; }
        if (is_array($item)) {
          foreach (['mem_id','stu_id','id','student_id','mem','stu'] as $k) {
            if (isset($item[$k]) && $item[$k] !== '') { $push($item[$k]); break; }
          }
        }
      }
    } else {
      foreach (['mem_id','stu_id','id','student_id','mem','stu'] as $k) {
        if (isset($data[$k]) && $data[$k] !== '') { $push($data[$k]); }
      }
    }
  } elseif (is_object($data)) {
    foreach (['mem_id','stu_id','id','student_id','mem','stu'] as $k) {
      if (isset($data->$k) && $data->$k !== '') { $push($data->$k); }
    }
  }
  if (in_array('__ALL__', $out, true)) return ['__ALL__'];
  return array_values(array_unique($out));
}

/* 5) 找可能對應的 stu_id（沒有相關表也可運作） */
function candidateStuIds(PDO $pdo, int $memId): array {
  $ids=[]; $cands=[
    ['student','stu_id','mem_id'], ['students','stu_id','mem_id'],
    ['student_profile','stu_id','mem_id'], ['member_student_map','stu_id','mem_id'],
  ];
  foreach ($cands as [$t,$col,$rel]) {
    try {
      if (!table_exists($pdo,$t)) continue;
      $q=$pdo->prepare("SELECT $col sid FROM $t WHERE $rel=?"); $q->execute([$memId]);
      while($r=$q->fetch()) { $sid=(int)($r['sid']??0); if($sid>0) $ids[]=$sid; }
    } catch(Throwable $e){}
  }
  return array_values(array_unique($ids));
}

/* 6) 是否可見：全體 or 命中 mem_id / 任一 stu_id */
function isVisibleForMember(array $row, int $memId, array $stuIds): bool {
  $recipients = parseRecipients(val($row, ['rec_students'], null));
  if (in_array('__ALL__', $recipients, true)) return true;
  if (in_array((string)$memId, $recipients, true)) return true;
  foreach ($stuIds as $sid) if (in_array((string)$sid, $recipients, true)) return true;
  return false;
}

/* 7) 圖片路徑正規化 */
function resolve_image_url(string $raw, array $row): ?string {
  $u = trim(html_entity_decode($raw, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'));
  if ($u==='') return null;
  $u = str_replace('\\', '/', $u);
  $u = preg_replace('#^(?:\./)+#', '', $u);
  if (preg_match('#^https?://#i', $u)) return $u;
  if (preg_match('#^/?teacher_0624_j/uploads/#i', $u)) return '/'.ltrim($u,'/');
  if (preg_match('#^/?uploads/#i', $u)) {
    return rtrim(UPLOAD_BASE_URL,'/') . '/' . ltrim($u, "/\\uploads/");
  }
  $filename = basename($u);
  $tea  = (int)($row['tea_id']  ?? 0);
  $cour = (int)($row['cour_id'] ?? 0);
  $base = rtrim(UPLOAD_BASE_URL, '/');
  $candidates = [];
  if ($tea>0 && $cour>0) {
    $candidates[] = "{$base}/teacher_{$tea}/course_{$cour}/{$filename}";
    $candidates[] = "{$base}/teachers/{$tea}/course_{$cour}/{$filename}";
  }
  if ($cour>0) $candidates[] = "{$base}/course_{$cour}/{$filename}";
  $candidates[] = "{$base}/{$filename}";
  $docroot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
  foreach ($candidates as $cand) {
    if ($docroot !== '') {
      $fs = $docroot . str_replace('/', DIRECTORY_SEPARATOR, $cand);
      if (is_file($fs)) return $cand;
    }
  }
  return $candidates[0];
}
function extract_image_list($raw, array $row): array {
  $out = [];
  if ($raw === null) return $out;
  if (is_string($raw)) {
    $t = trim($raw);
    if ($t === '') return $out;
    $decoded = json_decode($t, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
      $t2 = trim($t, "[] \t\n\r\0\x0B");
      $t2 = str_replace(['\\"','"'], '', $t2);
      $t2 = str_replace('\\', '/', $t2);
      $arr = preg_split('/[,\s;]+/u', $t2, -1, PREG_SPLIT_NO_EMPTY);
    } else {
      $arr = is_array($decoded) ? $decoded : [];
    }
  } elseif (is_array($raw)) {
    $arr = $raw;
  } else {
    $arr = [];
  }
  foreach ($arr as $it) {
    if (is_string($it)) {
      $u = resolve_image_url($it, $row); if ($u) $out[] = $u;
    } elseif (is_array($it)) {
      $cand = $it['url'] ?? ($it['path'] ?? ($it['filename'] ?? ''));
      if ($cand !== '') { $u = resolve_image_url((string)$cand, $row); if ($u) $out[] = $u; }
    }
  }
  return array_values(array_unique($out));
}

/* 8) 取得姓名映射（用於顯示「發送對象」） */
function get_name_map(PDO $pdo, array $ids, array $specs): array {
  $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
  if (!$ids) return [];
  $map = [];
  static $descCache = [];
  foreach ($specs as $sp) {
    [$table, $idCol, $nameCols] = [$sp['table'], $sp['id'], $sp['names']];
    if (!table_exists($pdo, $table)) continue;

    if (!isset($descCache[$table])) {
      $cols = [];
      try { $q = $pdo->query("DESCRIBE `$table`"); while($r=$q->fetch()){ $cols[] = $r['Field']; } } catch(Throwable $e){}
      $descCache[$table] = $cols;
    }
    $cols = $descCache[$table];
    if (!in_array($idCol, $cols, true)) continue;

    $nameCol = null;
    foreach ($nameCols as $c) if (in_array($c, $cols, true)) { $nameCol = $c; break; }
    if (!$nameCol) continue;

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT `$idCol` AS _id, `$nameCol` AS _name FROM `$table` WHERE `$idCol` IN ($ph)";
    try {
      $st = $pdo->prepare($sql); $st->execute($ids);
      while ($r = $st->fetch()) {
        $id = (int)$r['_id']; $name = trim((string)$r['_name']);
        if ($id && $name !== '' && !isset($map[$id])) $map[$id] = $name;
      }
    } catch (Throwable $e) {}
  }
  return $map;
}

/* 將 recipients 轉成可讀字串 */
function recipients_to_text(PDO $pdo, array $recipients): string {
  if (in_array('__ALL__', $recipients, true)) return '全體學生';

  $memIds=[]; $stuIds=[]; $plain=[];
  foreach ($recipients as $r) {
    if (preg_match('/^(?:mem|member):(\d+)$/i', $r, $m)) { $memIds[] = (int)$m[1]; continue; }
    if (preg_match('/^(?:stu|student):(\d+)$/i', $r, $m)) { $stuIds[] = (int)$m[1]; continue; }
    if (is_numeric($r)) $plain[] = (int)$r;
  }
  $all = array_values(array_unique(array_merge($plain, $memIds, $stuIds)));
  if (!$all) return '（未指定）';

  // 先找學生，再找會員
  $stuMap = get_name_map($pdo, $all, [
    ['table'=>'student',         'id'=>'stu_id', 'names'=>['stu_name','name','student_name']],
    ['table'=>'students',        'id'=>'stu_id', 'names'=>['stu_name','name']],
    ['table'=>'student_profile', 'id'=>'stu_id', 'names'=>['stu_name','name']],
  ]);
  $memMap = get_name_map($pdo, $all, [
    ['table'=>'member',  'id'=>'mem_id', 'names'=>['mem_name','name','username','nickname','realname']],
    ['table'=>'members', 'id'=>'mem_id', 'names'=>['mem_name','name','username','nickname','realname']],
    ['table'=>'users',   'id'=>'id',     'names'=>['name','username','nickname','realname']],
  ]);

  $labels = [];
  foreach ($all as $id) {
    if (isset($stuMap[$id])) { $labels[] = $stuMap[$id]; continue; }
    if (isset($memMap[$id])) { $labels[] = $memMap[$id]; continue; }
    $labels[] = "ID:{$id}";
  }

  $maxShow = 12;
  if (count($labels) > $maxShow) {
    $show = array_slice($labels, 0, $maxShow);
    return htmlspecialchars(implode('、', $show)) . " 等 " . count($labels) . " 人";
  }
  return htmlspecialchars(implode('、', $labels));
}

/* 9) 撈資料（teaching_records） */
$table = 'teaching_records';
$sql = "SELECT * FROM {$table} WHERE cour_id = :cid";
$params = [':cid' => $courId];
if ($teaId > 0 && column_exists($pdo, $table, 'tea_id')) {
  $sql .= " AND tea_id = :tid";
  $params[':tid'] = $teaId;
}
$orderBy = column_exists($pdo, $table, 'rec_date') ? 'rec_date DESC, rec_id DESC' : 'rec_id DESC';
$sql .= " ORDER BY {$orderBy}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

/* 10) 過濾可見（全體 + 指定該生） */
$stuIds  = candidateStuIds($pdo, $memId);
$visible = [];
foreach ($rows as $r) if (isVisibleForMember($r, $memId, $stuIds)) $visible[] = $r;

/* 11) 輸出（依發送對象切換底色） */
if (!$visible) { echo '<div class="text-muted">目前沒有可顯示的授課紀錄</div>'; exit; }

echo '<div class="list-group">';
foreach ($visible as $r) {
  // 日期
  $dateRaw = firstNonEmpty($r, ['rec_date']);
  $dateStr = '';
  if ($dateRaw !== null) { $ts = strtotime($dateRaw); $dateStr = $ts ? htmlspecialchars(date('Y-m-d',$ts)) : htmlspecialchars($dateRaw); }

  // 內容
  $content  = firstNonEmpty($r, ['rec_text','rec_content','content','description','text','note','notes','body']);
  $contentH = $content!==null ? nl2br(htmlspecialchars($content)) : '';

  // 發送對象
  $recipients = parseRecipients(val($r, ['rec_students'], null));
  $recvText   = recipients_to_text($pdo, $recipients);

  // ★★★ 底色 class：全體＝bg-all；指定＝bg-specific
  $bgClass = in_array('__ALL__', $recipients, true) ? 'bg-all' : 'bg-specific';

  // 圖片
  $imgs = [];
  $single = firstNonEmpty($r, ['rec_image']);
  if ($single !== null) { $u = resolve_image_url($single, $r); if ($u) $imgs[] = $u; }
  $multi = firstNonEmpty($r, ['rec_images']);
  if ($multi !== null) $imgs = array_merge($imgs, extract_image_list($multi, $r));
  $imgs = array_values(array_unique($imgs));

  // Render
  echo '<div class="list-group-item '.$bgClass.'">';
  echo '  <div class="d-flex w-100 justify-content-end">';
  if ($dateStr) echo "    <small class=\"text-muted\">{$dateStr}</small>";
  echo '  </div>';

  if ($contentH !== '') echo "  <p class=\"mb-2\" style=\"white-space:pre-wrap;\">{$contentH}</p>";

  echo '  <div class="small text-secondary mb-2">發送對象：'.$recvText.'</div>';

  if ($imgs) {
    echo '<div class="row g-2">';
    foreach ($imgs as $src) {
      $srcEsc = htmlspecialchars($src);
      echo '<div class="col-6 col-md-4 col-lg-3">';
      echo "  <img src=\"{$srcEsc}\" alt=\"授課紀錄照片\" class=\"img-fluid rounded border\" loading=\"lazy\">";
      echo '</div>';
    }
    echo '</div>';
  }
  echo '</div>';
}
echo '</div>';
