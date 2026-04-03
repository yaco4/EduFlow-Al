<?php
/**
 * 同步「已繳費 + 審核通過」的訂單 → 進行中課程，寫入 member_course
 * 用法：
 *   1) 直接在瀏覽器開啟：/sync_member_course.php
 *   2) 乾跑(dry-run)：/sync_member_course.php?dry=1 只看將要異動的筆數
 *   3) CLI：php sync_member_course.php [--dry]
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

$dryRun = (isset($_GET['dry']) && $_GET['dry'] == '1') ||
          (PHP_SAPI === 'cli' && in_array('--dry', $argv ?? []));

require_once 'db_connect.php';

try {
  // ===== 小工具：檢查索引是否存在（(mem_id, cour_id) 唯一索引，利於 upsert）=====
  $hasUnique = false;
  $stmt = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'member_course'
      AND index_name = 'uniq_mem_cour'
  ");
  $stmt->execute();
  $hasUnique = ((int)$stmt->fetch()['c']) > 0;

  if (!$hasUnique) {
    // 若沒有唯一索引就補上（安全：重覆會被 try-catch 吃掉）
    try {
      $pdo->exec("ALTER TABLE member_course ADD UNIQUE KEY uniq_mem_cour (mem_id, cour_id)");
      $hasUnique = true;
    } catch (Exception $e) {
      // 沒權限或重複就略過，後面用 SELECT 檢查避免重覆
      $hasUnique = false;
    }
  }

  // ===== 取「已繳費 + 審核通過」的訂單（排除回收/刪除）=====
  $sqlOrders = "
    SELECT mem_id, mem_ord_item
    FROM member_order_records
    WHERE mem_ord_state = 0         -- 0=已繳費
      AND mem_result = 1            -- 1=審核通過
      AND COALESCE(mem_ord_item,'') <> ''
      AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
  ";
  $orders = $pdo->query($sqlOrders)->fetchAll();

  // ===== 先抓出所有「進行中」課程 ID（如果沒有 cour_state 欄位，視為全部可用）=====
  $hasCourState = false;
  $chk = $pdo->prepare("
    SELECT COUNT(*) AS c FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name='course' AND column_name='cour_state'
  ");
  $chk->execute();
  $hasCourState = ((int)$chk->fetch()['c']) > 0;

  if ($hasCourState) {
    $courseRows = $pdo->query("SELECT cour_id FROM course WHERE cour_state = 0")->fetchAll();
  } else {
    $courseRows = $pdo->query("SELECT cour_id FROM course")->fetchAll();
  }
  $ongoingCourseIds = array_column($courseRows, 'cour_id');
  $ongoingSet = array_fill_keys(array_map('intval', $ongoingCourseIds), true);

  // ===== 解析 mem_ord_item 抓課程ID =====
  $pairs = []; // set-like: ["mem_id:cour_id" => [mem_id, cour_id]]
  foreach ($orders as $ord) {
    $memId = (int)$ord['mem_id'];
    if ($memId <= 0) continue;

    $raw = $ord['mem_ord_item'];
    $decoded = json_decode($raw, true);

    if ($decoded === null) {
      // 有些資料可能是被加了多層字串的 JSON
      $raw2 = json_decode(stripslashes($raw), true);
      if ($raw2 !== null) $decoded = $raw2;
    }
    if ($decoded === null) continue;

    foreach (extractCourseIdsFlexible($decoded) as $cid) {
      $cid = (int)$cid;
      if ($cid <= 0) continue;
      if ($hasCourState && empty($ongoingSet[$cid])) continue; // 只認進行中
      $pairs["{$memId}:{$cid}"] = [$memId, $cid];
    }
  }

  // 沒配對到任何 mem_id:course_id
  if (empty($pairs)) {
    echo json_encode([
      'success' => true,
      'dryRun'  => $dryRun,
      'inserted'=> 0,
      'updated' => 0,
      'skipped' => 0,
      'message' => '沒有可同步的 (mem_id, cour_id) 配對'
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  $toInsert = array_values($pairs);
  $inserted = 0; $updated = 0; $skipped = 0;

  if ($dryRun) {
    echo json_encode([
      'success' => true,
      'dryRun'  => true,
      'pairs'   => $toInsert,
      'count'   => count($toInsert),
      'note'    => 'dry-run 僅顯示將寫入/更新的 (mem_id, cour_id)'
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  if ($hasUnique) {
    // 走批次 UPSERT
    $values = [];
    $params = [];
    foreach ($toInsert as [$m,$c]) {
      $values[] = "(?,?,0)"; // m_cour_state = 0
      $params[] = $m; $params[] = $c;
    }
    $sql = "INSERT INTO member_course (mem_id, cour_id, m_cour_state) VALUES "
         . implode(",", $values)
         . " ON DUPLICATE KEY UPDATE m_cour_state=VALUES(m_cour_state)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    // 受影響列數會把 insert+update 都算進去，這裡再查一次區分
    // 粗略回報：全部當作成功的變更
    $changed = $stmt->rowCount();
    // 無法精準拆分，回傳在訊息中說明
    echo json_encode([
      'success' => true,
      'dryRun'  => false,
      'pairs'   => count($toInsert),
      'rows_changed' => $changed,
      'message' => '已批次 upsert 至 member_course（含新增/更新）。因 MySQL 回傳限制，rows_changed 為粗略值。',
    ], JSON_UNESCAPED_UNICODE);
    exit;

  } else {
    // 沒唯一索引，逐筆檢查
    $sel = $pdo->prepare("SELECT m_cour_id, m_cour_state FROM member_course WHERE mem_id=? AND cour_id=? LIMIT 1");
    $ins = $pdo->prepare("INSERT INTO member_course (mem_id, cour_id, m_cour_state) VALUES (?,?,0)");
    $upd = $pdo->prepare("UPDATE member_course SET m_cour_state=0 WHERE m_cour_id=?");

    foreach ($toInsert as [$m,$c]) {
      $sel->execute([$m,$c]);
      $row = $sel->fetch();
      if (!$row) {
        $ins->execute([$m,$c]);
        $inserted++;
      } else {
        $id = (int)$row['m_cour_id'];
        $state = (int)$row['m_cour_state'];
        if ($state !== 0) {
          $upd->execute([$id]);
          $updated++;
        } else {
          $skipped++;
        }
      }
    }

    echo json_encode([
      'success'  => true,
      'dryRun'   => false,
      'inserted' => $inserted,
      'updated'  => $updated,
      'skipped'  => $skipped
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

} catch (Exception $e) {
  http_response_code(500);
  echo json_encode(['success'=>false,'error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
  exit;
}

/**
 * 從 mem_ord_item 的 JSON 中「盡可能」抓出課程ID
 * 支援結構：
 *  - 單一物件或陣列
 *  - 巢狀物件/陣列
 *  - 常見鍵名：id/cour_id/course_id/cid/c_id
 *  - 若物件像購物車項目(有 name/time 等)才把 id 視為課程 id
 */
function extractCourseIdsFlexible($node) {
  $ids = [];

  $walker = function($n) use (&$ids, &$walker) {
    if (is_array($n)) {
      $looksLikeItem = isset($n['name']) || isset($n['time']) || isset($n['title']) || isset($n['course']) || isset($n['cour_name']);
      foreach ($n as $k => $v) {
        $key = is_string($k) ? strtolower($k) : $k;

        // 直接命中常見鍵名
        if (is_numeric($v)) {
          if (in_array($key, ['cour_id','course_id','cid','c_id'])) {
            $ids[] = (int)$v;
            continue;
          }
          // key==id 但要像一個項目才採用
          if ($key === 'id' && $looksLikeItem) {
            $ids[] = (int)$v;
            continue;
          }
        }

        // 繼續往下走
        if (is_array($v) || is_object($v)) $walker($v);
      }
    } elseif (is_object($n)) {
      $walker((array)$n);
    }
  };

  $walker($node);

  // 去重
  $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
  return $ids;
}
