<?php
/* ============================================================
   course_schedule.php  —  課程行事曆（新增 / 編輯 / 刪除）
   特色：
   - 編輯範圍：只更新本堂 / 此日期之後 / 整個系列
   - 「整個系列」會鎖定系列第一堂日期為固定開始日
   - 後端 API：
       POST {"__action":"update", ...}        -> 單筆更新
       POST {"__action":"rebuild", ...}       -> 整系列重建（全部 / 未來）
       POST {"__action":"delete_scope", ...}  -> 依規則刪除（一堂 / 之後 / 全部）
   - 顏色標記：localStorage (cour_id → #HEX)
   - 內含總堂數限制（前端提示 + 後端硬限制）
   ============================================================ */

date_default_timezone_set('Asia/Taipei');
require_once('db_connect.php');

/* ---------- 共用小工具 ---------- */
function norm_time($t){
  $t = trim((string)$t);
  if (preg_match('/^\d{2}:\d{2}$/',$t)) return $t.':00';
  if (preg_match('/^\d{2}:\d{2}:\d{2}$/',$t)) return $t;
  return null;
}

/* 第 N 個星期 X（1~5 或 -1=最後一個） */
function nth_weekday_of_month($year,$month,$weekday,$nth){
  if ($nth == -1){
    $last = new DateTime("$year-$month-01");
    $last->modify('last day of this month');
    $diff = ((int)$last->format('N') - $weekday + 7) % 7;
    $last->modify("-$diff day");
    return $last->format('Y-m-d');
  }
  $first = new DateTime("$year-$month-01");
  $diff = ($weekday - (int)$first->format('N') + 7) % 7;
  $day  = 1 + $diff + 7*($nth-1);
  $d = DateTime::createFromFormat('Y-n-j', "$year-$month-$day");
  if ($d && $d->format('n') == (int)$month) return $d->format('Y-m-d');
  return null;
}

/* 產生一系列日期（依 repeat + end 條件）；$limit_by_total=最多回傳幾筆（視剩餘可排） */
function generate_occurrences($start_date, $repeat_mode, $end_type, $end_count, $end_until,
                              $custom_freq, $by_weekdays, $monthly_nth, $monthly_weekday,
                              $limit_by_total=null){
  $out = []; $maxGuard = 5000;
  $sd = new DateTime($start_date);
  $until = $end_until ? new DateTime($end_until) : null;

  $targetCount = null;
  if ($end_type === 'count' && $end_count) $targetCount = max(1,(int)$end_count);
  if ($end_type === 'db_total' && $limit_by_total!==null) $targetCount = max(0,(int)$limit_by_total);

  $push = function($d) use (&$out,$targetCount){
    if($targetCount!==null && count($out)>=$targetCount) return false;
    $out[]=$d; return true;
  };

  if ($targetCount===0) return $out;

  if ($repeat_mode==='none'){ $push($sd->format('Y-m-d')); return $out; }

  if ($repeat_mode==='daily' || ($repeat_mode==='custom' && $custom_freq==='DAILY')){
    $cur=clone $sd;
    for($i=0;$i<$maxGuard;$i++){ if($until && $cur>$until)break; if(!$push($cur->format('Y-m-d')))break; $cur->modify('+1 day'); }
    return $out;
  }

  if ($repeat_mode==='weekly' || ($repeat_mode==='custom' && $custom_freq==='WEEKLY' && empty($by_weekdays))){
    $cur=clone $sd;
    for($i=0;$i<$maxGuard;$i++){ if($until && $cur>$until)break; if(!$push($cur->format('Y-m-d')))break; $cur->modify('+1 week'); }
    return $out;
  }

  if ($repeat_mode==='weekdays'){
    $cur=clone $sd;
    for($i=0;$i<$maxGuard;$i++){
      if($until && $cur>$until)break;
      $w=(int)$cur->format('N');
      if($w>=1 && $w<=5){ if(!$push($cur->format('Y-m-d')))break; }
      $cur->modify('+1 day');
    }
    return $out;
  }

  if ($repeat_mode==='custom' && $custom_freq==='WEEKLY' && !empty($by_weekdays)){
    $want=array_map('intval',$by_weekdays);
    $cur=clone $sd;
    for($i=0;$i<$maxGuard;$i++){
      if($until && $cur>$until)break;
      if(in_array((int)$cur->format('N'),$want,true)){ if(!$push($cur->format('Y-m-d')))break; }
      $cur->modify('+1 day');
    }
    return $out;
  }

  if ($repeat_mode==='monthly_nth' || ($repeat_mode==='custom' && $custom_freq==='MONTHLY')){
    $nth=$monthly_nth ?: (int)ceil(((int)$sd->format('j'))/7);
    $w  =$monthly_weekday ?: (int)$sd->format('N');
    $y=(int)$sd->format('Y'); $m=(int)$sd->format('n');

    $firstCandidate=nth_weekday_of_month($y,$m,$w,$nth);
    $startFromThisMonth = ($firstCandidate && new DateTime($firstCandidate) >= $sd);
    $curY=$y; $curM=$startFromThisMonth?$m:$m+1;

    for($i=0;$i<$maxGuard;$i++){
      $dt=nth_weekday_of_month($curY,$curM,$w,$nth);
      if($dt){
        $d=new DateTime($dt);
        if($d>=$sd){ if($until && $d>$until)break; if(!$push($d->format('Y-m-d')))break; }
      }
      $curM++; if($curM>12){$curM=1;$curY++;}
    }
    return $out;
  }

  if ($repeat_mode==='yearly' || ($repeat_mode==='custom' && $custom_freq==='YEARLY')){
    $cur=clone $sd;
    for($i=0;$i<$maxGuard;$i++){
      if($until && $cur>$until)break;
      if(!$push($cur->format('Y-m-d')))break;
      $y=(int)$cur->format('Y')+1; $m=(int)$cur->format('n'); $d=(int)$cur->format('j');
      $next=DateTime::createFromFormat('Y-n-j',"$y-$m-$d");
      if(!$next){ $last=new DateTime("$y-$m-01"); $last->modify('last day of this month'); $next=$last; }
      $cur=$next;
    }
    return $out;
  }

  $push($sd->format('Y-m-d')); return $out;
}

/* ---------- AJAX：更新/刪除/重建 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json; charset=utf-8');
  $payload = json_decode(file_get_contents('php://input'), true) ?: [];
  $action  = $payload['__action'] ?? '';

  $mysqli = $conn;
  $mysqli->set_charset("utf8mb4");

  /* 單筆更新（本堂） */
  if ($action === 'update') {
    $id  = intval($payload['course_ti_id'] ?? 0);
    $cid = intval($payload['cour_id'] ?? 0);
    $dt  = trim($payload['course_ti_date'] ?? '');
    $st  = norm_time($payload['course_ti_start_time'] ?? '');
    $et  = norm_time($payload['course_ti_end_time']   ?? '');
    $tea_id = isset($payload['tea_id']) ? intval($payload['tea_id']) : null;
    $pla_id = isset($payload['pla_id']) ? intval($payload['pla_id']) : null;
    if ($id<=0 || $cid<=0 || !$dt || !$st || !$et) { echo json_encode(['success'=>false,'message'=>'缺少必要參數']); exit; }
    $w = intval((new DateTime($dt))->format('N'));

    // 衝突檢查：老師
    if ($tea_id) {
      $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND tea_id=? AND course_ti_id<>?");
      $q->bind_param('sssii', $dt, $st, $et, $tea_id, $id);
      $q->execute();
      $r = $q->get_result()->fetch_assoc();
      if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'老師在同一天同時段已有其他課程']); exit; }
    }
    // 衝突檢查：地點
    if ($pla_id) {
      $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND pla_id=? AND course_ti_id<>?");
      $q->bind_param('sssii', $dt, $st, $et, $pla_id, $id);
      $q->execute();
      $r = $q->get_result()->fetch_assoc();
      if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'地點在同一天同時段已有其他課程']); exit; }
    }
    // 衝突檢查：課程
    $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND cour_id=? AND course_ti_id<>?");
    $q->bind_param('sssii', $dt, $st, $et, $cid, $id);
    $q->execute();
    $r = $q->get_result()->fetch_assoc();
    if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'課程在同一天同時段已重疊']); exit; }

    $stmt = $mysqli->prepare("UPDATE course_time
                              SET cour_id=?, course_ti_date=?, course_ti_week=?, course_ti_start_time=?, course_ti_end_time=?, tea_id=?, pla_id=?
                              WHERE course_ti_id=?");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'SQL 準備失敗：'.$mysqli->error]); exit; }
    $stmt->bind_param('isissiii', $cid, $dt, $w, $st, $et, $tea_id, $pla_id, $id);
    $ok = $stmt->execute();
    echo json_encode(['success'=>$ok?true:false, 'message'=>$ok?'':'更新失敗']); exit;
  }

  /* 依規則刪除：one / future / all */
  if ($action === 'delete_scope') {
    $base_id  = intval($payload['course_ti_id'] ?? 0);
    $scope    = $payload['apply_scope'] ?? 'one';
    $orig_cid = intval($payload['orig_cour_id'] ?? 0);
    $orig_st  = norm_time($payload['orig_start_time'] ?? '');
    $orig_et  = norm_time($payload['orig_end_time'] ?? '');
    $orig_dt  = $payload['orig_date'] ?? '';

    if ($base_id<=0) { echo json_encode(['success'=>false,'message'=>'缺少 course_ti_id']); exit; }

    if ($scope === 'one') {
      $stmt = $mysqli->prepare("DELETE FROM course_time WHERE course_ti_id=?");
      $stmt->bind_param('i', $base_id);
      $stmt->execute();
      echo json_encode(['success'=>true,'deleted'=>$mysqli->affected_rows]); exit;
    }

    if ($orig_cid<=0 || !$orig_st || !$orig_et){ echo json_encode(['success'=>false,'message'=>'缺少刪除條件']); exit; }

    if ($scope === 'future'){
      if (!$orig_dt){ echo json_encode(['success'=>false,'message'=>'缺少日期']); exit; }
      $del = $mysqli->prepare("DELETE FROM course_time
                               WHERE cour_id=? AND course_ti_start_time=? AND course_ti_end_time=? AND course_ti_date>=?");
      $del->bind_param('isss', $orig_cid, $orig_st, $orig_et, $orig_dt);
      $del->execute();
      echo json_encode(['success'=>true,'deleted'=>$mysqli->affected_rows]); exit;
    }

    // all
    $del = $mysqli->prepare("DELETE FROM course_time
                             WHERE cour_id=? AND course_ti_start_time=? AND course_ti_end_time=?");
    $del->bind_param('iss', $orig_cid, $orig_st, $orig_et);
    $del->execute();
    echo json_encode(['success'=>true,'deleted'=>$mysqli->affected_rows]); exit;
  }

  /* 重建系列（依重複/結束條件 + 依剩餘可排限制） */
  if ($action === 'rebuild') {
    $base_id     = intval($payload['course_ti_id'] ?? 0);
    $apply_scope = $payload['apply_scope'] ?? 'all'; // 'all' / 'future'
    $cour_id     = intval($payload['cour_id'] ?? 0);
    $start_date  = trim($payload['start_date'] ?? '');
    $start_time  = norm_time($payload['start_time'] ?? '');
    $end_time    = norm_time($payload['end_time']   ?? '');
    $repeat_mode = $payload['repeat_mode'] ?? 'none';
    $end_type    = $payload['end_type'] ?? 'db_total';
    $end_count   = isset($payload['end_count']) ? intval($payload['end_count']) : null;
    $end_until   = $payload['end_until'] ?? null;
    $custom_freq = $payload['custom_freq'] ?? null;
    $by_weekdays = $payload['by_weekdays'] ?? [];
    $monthly_nth = isset($payload['monthly_nth']) ? intval($payload['monthly_nth']) : null;
    $monthly_wd  = isset($payload['monthly_weekday']) ? intval($payload['monthly_weekday']) : null;
    $tea_id      = isset($payload['tea_id']) ? intval($payload['tea_id']) : null;
    $pla_id      = isset($payload['pla_id']) ? intval($payload['pla_id']) : null;

    if ($cour_id<=0 || !$start_date || !$start_time || !$end_time){
      echo json_encode(['success'=>false,'message'=>'缺少必要參數']); exit;
    }

    // 找原始堂，用來定位舊系列
    $stmt0 = $mysqli->prepare("SELECT * FROM course_time WHERE course_ti_id=?");
    $stmt0->bind_param('i', $base_id);
    $stmt0->execute();
    $orig = $stmt0->get_result()->fetch_assoc();
    if (!$orig){ echo json_encode(['success'=>false,'message'=>'找不到原始堂數']); exit; }

    $orig_cid=(int)$orig['cour_id'];
    $orig_dt =$orig['course_ti_date'];
    $orig_st =$orig['course_ti_start_time'];
    $orig_et =$orig['course_ti_end_time'];

    // 先刪舊系列
    if ($apply_scope === 'future'){
      $del = $mysqli->prepare("DELETE FROM course_time
                               WHERE cour_id=? AND course_ti_start_time=? AND course_ti_end_time=? AND course_ti_date>=?");
      $del->bind_param('isss', $orig_cid, $orig_st, $orig_et, $orig_dt);
      $del->execute();
    } else { // all
      $del = $mysqli->prepare("DELETE FROM course_time
                               WHERE cour_id=? AND course_ti_start_time=? AND course_ti_end_time=?");
      $del->bind_param('iss', $orig_cid, $orig_st, $orig_et);
      $del->execute();
    }

    // 依課程剩餘可排限制
    $limit_by_total = null;
    if ($end_type === 'db_total'){
      $q = $mysqli->prepare("SELECT cour_total_sessions FROM course WHERE cour_id=?");
      $q->bind_param('i', $cour_id);
      $q->execute();
      $r = $q->get_result()->fetch_assoc();
      $total = $r ? (int)$r['cour_total_sessions'] : 0;

      $q2 = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE cour_id=?");
      $q2->bind_param('i', $cour_id);
      $q2->execute();
      $c = $q2->get_result()->fetch_assoc();
      $arranged = $c ? (int)$c['cnt'] : 0;

      $left = max(0, $total - $arranged);
      $limit_by_total = $left;
    }

    // 產生新日期
    $dates = generate_occurrences($start_date, $repeat_mode, $end_type, $end_count, $end_until,
                                  $custom_freq, $by_weekdays, $monthly_nth, $monthly_wd,
                                  $limit_by_total);

    $created=0;
    if (!empty($dates)){
      foreach ($dates as $d){
        $w=(int)(new DateTime($d))->format('N');
        // 衝突檢查：老師
        if ($tea_id) {
          $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND tea_id=?");
          $q->bind_param('sssi', $d, $start_time, $end_time, $tea_id);
          $q->execute();
          $r = $q->get_result()->fetch_assoc();
          if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'老師在 '. $d .' '. $start_time .'~'. $end_time .' 已有其他課程']); exit; }
        }
        // 衝突檢查：地點
        if ($pla_id) {
          $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND pla_id=?");
          $q->bind_param('sssi', $d, $start_time, $end_time, $pla_id);
          $q->execute();
          $r = $q->get_result()->fetch_assoc();
          if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'地點在 '. $d .' '. $start_time .'~'. $end_time .' 已有其他課程']); exit; }
        }
        // 衝突檢查：課程
        $q = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM course_time WHERE course_ti_date=? AND course_ti_start_time=? AND course_ti_end_time=? AND cour_id=?");
        $q->bind_param('sssi', $d, $start_time, $end_time, $cour_id);
        $q->execute();
        $r = $q->get_result()->fetch_assoc();
        if ($r && $r['cnt']>0) { echo json_encode(['success'=>false,'message'=>'課程在 '. $d .' '. $start_time .'~'. $end_time .' 已重疊']); exit; }

        $ins = $mysqli->prepare("INSERT INTO course_time (cour_id, course_ti_date, course_ti_week, course_ti_start_time, course_ti_end_time, tea_id, pla_id)
                                 VALUES (?,?,?,?,?,?,?)");
        $ins->bind_param('isissii', $cour_id, $d, $w, $start_time, $end_time, $tea_id, $pla_id);
        if ($ins->execute()) $created++;
      }
    }
    echo json_encode(['success'=>true,'created'=>$created]); exit;
  }

  echo json_encode(['success'=>false,'message'=>'未知的動作']); exit;
}

/* ---------- GET：輸出頁 ---------- */
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");
$courses = $mysqli->query("SELECT cour_id, cour_name FROM course WHERE cour_state=0 ORDER BY cour_name ASC");
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<title>課程行事曆</title>
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.8/locales/zh-tw.global.min.js"></script>
<link rel="stylesheet" href="course_schedule.css">
<style>
  .meta-box{background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;padding:10px 12px;margin:8px 0;font-size:14px;color:#333}
  .meta-box b{font-weight:700}
  .meta-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px}
  .meta-ok{color:#198754}
  .meta-warn{color:#dc3545}
  .meta-info{color:#0d6efd}
  .modal{display:none;position:fixed;inset:0;z-index:9999;align-items:center;justify-content:center;background:rgba(0,0,0,.35)}
  .modal-content{background:#fff;border-radius:12px;box-shadow:0 20px 60px rgba(0,0,0,.25);width:min(980px,95vw);max-height:90vh;overflow:auto;padding:16px}
  .toolbar{display:flex;justify-content:space-between;align-items:center;margin:10px 0}
  .form-row{display:flex;gap:10px;flex-wrap:wrap;margin:.5rem 0}
  .form-row>label{display:flex;flex-direction:column;gap:6px;min-width:180px;flex:1}
  .section-title{font-weight:700;margin-top:10px}
  .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:10px}
  .modal-actions button{padding:8px 14px;border-radius:8px;border:1px solid #e0e0e0;background:#f5f5f5;cursor:pointer}
  .modal-actions button#modal-save{background:#1266f1;color:#fff;border:none}
  .modal-actions .danger{background:#dc3545;color:#fff;border:none}
  .modal-actions .secondary{background:#f1f3f5;color:#333}
  .radio-group{display:flex;gap:12px;align-items:center}
  .help{color:#6c757d;font-size:.9rem}
  .color-palette{display:flex;gap:8px;flex-wrap:wrap}
  .color-pill{width:28px;height:28px;border-radius:50%;cursor:pointer;border:2px solid rgba(0,0,0,.1)}
  .pill-selected{outline:3px solid rgba(0,0,0,.2)}
  .fc-tag{display:inline-block;padding:2px 6px;border-radius:6px;font-weight:700}
</style>
</head>
<body>

<div class="toolbar">
  <div style="display:flex; gap:12px; align-items:center;">
    <label>課程篩選：
      <select id="select-course">
        <option value="">全部課程</option>
        <?php while($row = $courses->fetch_assoc()): ?>
          <option value="<?= (int)$row['cour_id'] ?>"><?= htmlspecialchars($row['cour_name']) ?></option>
        <?php endwhile; ?>
      </select>
    </label>
  </div>
  <div><button id="add-session-btn">安排課程開課時段</button></div>
</div>

<div id="calendar"></div>

<!-- 新增/編輯共用 Modal -->
<div class="modal" id="session-modal" role="dialog" aria-modal="true">
  <div class="modal-content">
    <h3 id="modal-title">安排課程開課</h3>
    <input type="hidden" id="editing-id" value="">
    <!-- 原始事件資訊（刪除/重建用） -->
    <input type="hidden" id="orig-cour-id">
    <input type="hidden" id="orig-start-time">
    <input type="hidden" id="orig-end-time">
    <input type="hidden" id="orig-date">

    <div class="form-row">
      <label>課程名稱
        <select id="modal-course">
          <option value="">請選擇課程</option>
          <?php
            $courses2 = $mysqli->query("SELECT cour_id, cour_name FROM course WHERE cour_state=0 ORDER BY cour_name ASC");
            while($row = $courses2->fetch_assoc()):
          ?>
            <option value="<?= (int)$row['cour_id'] ?>"><?= htmlspecialchars($row['cour_name']) ?></option>
          <?php endwhile; ?>
        </select>
      </label>
      <label>老師
        <select id="modal-teacher">
          <option value="">請選擇老師</option>
        </select>
      </label>
      <label>地點
        <select id="modal-location">
          <option value="">請選擇地點</option>
        </select>
      </label>
    </div>

    <!-- 課程 Meta（總堂/已排/剩餘） -->
    <div id="course-meta" class="meta-box" style="display:none;">
      <div class="meta-grid">
        <div>總堂數：<b id="meta-total">-</b> 堂</div>
        <div>已安排：<b id="meta-arranged">-</b> 堂</div>
        <div>剩餘可排：<b id="meta-left">-</b> 堂</div>
      </div>
      <div id="meta-msg" style="margin-top:6px;"></div>
    </div>

    <div class="form-row">
      <label>起始日期
        <input type="date" id="modal-start-date">
        <span class="help">第一次上課日期</span>
      </label>
      <label>開始時間
        <input type="time" id="modal-start-time">
      </label>
      <label>結束時間
        <input type="time" id="modal-end-time">
      </label>
    </div>

    <!-- 標籤顏色 -->
    <div class="section-title">標籤顏色</div>
    <div class="form-row" style="align-items:center;">
      <div class="color-palette" id="color-palette"></div>
      <div style="display:flex; gap:8px; align-items:center; margin-left:10px;">
        <span class="help">或 #HEX：</span>
        <input type="text" id="hex-color" placeholder="#1f6fb9" style="width:110px;">
      </div>
    </div>

    <!-- 重複 + 結束條件 -->
    <div id="repeat-block">
      <div class="section-title">重複</div>
      <div class="form-row">
        <label style="flex:1">
          <select id="repeat-mode">
            <option value="none">不重複</option>
            <option value="daily">每天</option>
            <option value="weekly">每週（依起始星期）</option>
            <option value="weekdays">平日（星期一至星期五）</option>
            <option value="monthly_nth">每月 第 N 個星期 X</option>
            <option value="yearly">每年（同月日）</option>
            <option value="custom">自訂…</option>
          </select>
        </label>
      </div>

      <div id="custom-panel" class="form-row" style="display:none; flex-direction:column; gap:0;">
        <div class="form-row">
          <label>頻率
            <select id="custom-freq">
              <option value="DAILY">每天</option>
              <option value="WEEKLY">每週</option>
              <option value="MONTHLY">每月（第 N 個星期 X）</option>
              <option value="YEARLY">每年（同月日）</option>
            </select>
          </label>
        </div>

        <div id="custom-weekly" class="form-row" style="display:none;">
          <label style="flex:1">選擇星期
            <div id="by-weekdays" style="display:grid; grid-template-columns:repeat(7,1fr); gap:6px;">
              <label><input type="checkbox" value="1">一</label>
              <label><input type="checkbox" value="2">二</label>
              <label><input type="checkbox" value="3">三</label>
              <label><input type="checkbox" value="4">四</label>
              <label><input type="checkbox" value="5">五</label>
              <label><input type="checkbox" value="6">六</label>
              <label><input type="checkbox" value="7">日</label>
            </div>
          </label>
        </div>

        <div id="custom-monthly" class="form-row" style="display:none;">
          <label>第 N 個
            <select id="monthly-nth">
              <option value="1">第 1 個</option>
              <option value="2">第 2 個</option>
              <option value="3">第 3 個</option>
              <option value="4">第 4 個</option>
              <option value="5">第 5 個</option>
              <option value="-1">最後一個</option>
            </select>
          </label>
          <label>星期
            <select id="monthly-weekday">
              <option value="1">一</option><option value="2">二</option><option value="3">三</option>
              <option value="4">四</option><option value="5">五</option><option value="6">六</option><option value="7">日</option>
            </select>
          </label>
        </div>
      </div>

      <div class="section-title">結束條件</div>
      <div class="form-row">
        <label>
          <select id="end-type">
            <option value="db_total">依課程總堂數</option>
            <option value="count">指定堂數</option>
            <option value="until">到某日期</option>
          </select>
        </label>
        <label id="box-end-count" style="display:none;">堂數
          <input type="number" id="end-count" min="1" value="10">
        </label>
        <label id="box-end-until" style="display:none;">截止日期
          <input type="date" id="end-until">
        </label>
      </div>
    </div>

    <!-- 🆕 編輯範圍（只在編輯模式顯示） -->
    <div id="edit-scope-block" style="display:none; margin-top:10px;">
      <div class="section-title">編輯範圍</div>
      <div class="form-row">
        <div class="radio-group">
          <label><input type="radio" name="edit-scope" value="one" checked> 只更新本堂</label>
          <label><input type="radio" name="edit-scope" value="future"> 此日期之後</label>
          <label><input type="radio" name="edit-scope" value="all"> 整個系列（共 <span id="edit-scope-total">?</span> 堂）</label>
        </div>
      </div>
      <div class="help">「整個系列」會以本系列第一堂為固定開始日期；「此日期之後」以目前這堂的日期為基準。</div>
    </div>

    <!-- 隱藏欄位：系列第一堂、目前這堂日期 -->
    <input type="hidden" id="series-start-date" value="">

    <div class="modal-actions">
      <button class="secondary" id="btn-delete" type="button" style="display:none;">刪除</button>
      <button class="secondary" id="modal-close" type="button">關閉</button>
      <button id="modal-save" type="button">儲存</button>
    </div>
    <div class="help" id="hint" style="margin-top:8px;"></div>

    <!-- 課程時間預覽 -->
    <div id="preview-times" class="meta-box" style="margin-top:12px; display:none;"></div>
  </div>
</div>

<!-- 刪除規則 Modal -->
<div class="modal" id="delete-modal" role="dialog" aria-modal="true">
  <div class="modal-content">
    <h3>選擇刪除範圍</h3>
    <div class="form-row">
      <div class="radio-group">
        <label><input type="radio" name="del-scope" value="one" checked> 本堂</label>
        <label><input type="radio" name="del-scope" value="future"> 此日期之後</label>
        <label><input type="radio" name="del-scope" value="all"> 全部</label>
      </div>
    </div>
    <div class="help">「此日期之後／全部」會依原系列（同課程＋同起訖時間）批次刪除。</div>
    <div class="modal-actions">
      <button class="secondary" id="del-cancel" type="button">取消</button>
      <button class="danger" id="del-confirm" type="button">刪除</button>
    </div>
  </div>
</div>

<script>
// ===== 主要表單欄位（最前面宣告） =====
const startDate = document.getElementById('modal-start-date');
const startTime = document.getElementById('modal-start-time');
const endTime   = document.getElementById('modal-end-time');

// ===== 小工具 =====
const $  = (id) => document.getElementById(id);
const on = (el, ev, fn) => { if (el) el.addEventListener(ev, fn); };
const show = (el, yes = true, display = 'flex') => { if (el) el.style.display = yes ? display : 'none'; };

document.addEventListener('DOMContentLoaded', function() {
  // ===== 課程時間預覽 =====
  const previewTimes = document.getElementById('preview-times');
  function updatePreviewTimes() {
    if (!previewTimes) return;
    const sd = document.getElementById('modal-start-date')?.value || '';
    const st = document.getElementById('modal-start-time')?.value || '';
    const et = document.getElementById('modal-end-time')?.value || '';
    if (!sd || !st || !et) { previewTimes.style.display='none'; previewTimes.innerHTML=''; return; }

    const repeatModeEl = document.getElementById('repeat-mode');
    const endTypeEl = document.getElementById('end-type');
    const endCountEl = document.getElementById('end-count');
    const endUntilEl = document.getElementById('end-until');
    const customFreqEl = document.getElementById('custom-freq');
    const weeklyBoxesEl = document.getElementById('by-weekdays');
    const monthlyNthEl = document.getElementById('monthly-nth');
    const monthlyWdayEl = document.getElementById('monthly-weekday');

    const repeat_mode = repeatModeEl?.value || '';
    const end_type = endTypeEl?.value || '';
    const end_count = endCountEl?.value ? parseInt(endCountEl.value,10) : null;
    const end_until = endUntilEl?.value || null;
    const by_weekdays = weeklyBoxesEl ? [...weeklyBoxesEl.querySelectorAll('input:checked')].map(cb=>parseInt(cb.value,10)) : [];
    const monthly_nth = monthlyNthEl ? parseInt(monthlyNthEl.value,10) : null;
    const monthly_weekday = monthlyWdayEl ? parseInt(monthlyWdayEl.value,10) : null;
    const custom_freq = customFreqEl?.value || '';

    let previewMode = repeat_mode;
    if (!repeat_mode || repeat_mode==='none') previewMode = 'daily';

    let limit = 10;
    const metaTotalEl = document.getElementById('meta-total');
    if (metaTotalEl && metaTotalEl.textContent && !isNaN(parseInt(metaTotalEl.textContent,10))) {
      const total = parseInt(metaTotalEl.textContent,10);
      if (total > 0) limit = total;
    }
    const dates = [];
    let d = new Date(sd+"T00:00:00");
    if (previewMode==='daily') {
      for(let i=0;i<limit;i++) { dates.push(new Date(d)); d.setDate(d.getDate()+1); }
    } else if (previewMode==='weekly' || (previewMode==='custom'&&custom_freq==='WEEKLY'&&(!by_weekdays||by_weekdays.length===0))) {
      for(let i=0;i<limit;i++) { dates.push(new Date(d)); d.setDate(d.getDate()+7); }
    } else if (previewMode==='weekdays') {
      for(let i=0;i<limit;) { const w = (d.getDay()+6)%7+1; if (w>=1&&w<=5){ dates.push(new Date(d)); i++; } d.setDate(d.getDate()+1); }
    } else if (previewMode==='custom' && custom_freq==='WEEKLY' && by_weekdays && by_weekdays.length>0) {
      for(let i=0;i<limit;) { const w=(d.getDay()+6)%7+1; if (by_weekdays.includes(w)){ dates.push(new Date(d)); i++; } d.setDate(d.getDate()+1); }
    } else {
      dates.push(new Date(sd+"T00:00:00"));
    }
    previewTimes.innerHTML = '<b>預計課程時間：</b><br>' + dates.map(dt => {
      const y = dt.getFullYear(), m = String(dt.getMonth()+1).padStart(2,'0'), da = String(dt.getDate()).padStart(2,'0');
      return `${y}-${m}-${da} ${st}~${et}`;
    }).join('<br>');
    previewTimes.style.display = 'block';
  }
  on(document.getElementById('modal-start-date'), 'input', updatePreviewTimes);
  on(document.getElementById('modal-start-time'), 'input', updatePreviewTimes);
  on(document.getElementById('modal-end-time'),   'input', updatePreviewTimes);
  on(document.getElementById('repeat-mode'), 'change', updatePreviewTimes);
  on(document.getElementById('custom-freq'), 'change', updatePreviewTimes);
  if (document.getElementById('by-weekdays')) [...document.getElementById('by-weekdays').querySelectorAll('input[type=checkbox]')].forEach(cb=>cb.addEventListener('change',updatePreviewTimes));
  on(document.getElementById('monthly-nth'), 'change', updatePreviewTimes);
  on(document.getElementById('monthly-weekday'),'change', updatePreviewTimes);

  /* ===== API ===== */
  const API_ADD  = new URL('add_course_session.php', window.location.href).href;
  const API_META = (id)=>{ const u=new URL('get_course_meta.php',window.location.href); u.searchParams.set('cour_id',id); return u.href; };
  const API_LIST = (cid)=>{ const u=new URL('get_course_schedule.php',window.location.href); if(cid) u.searchParams.set('cour_id',cid); return u.href; };
  const API_SELF = window.location.href;

  async function postJSON(url, payload){
    const res  = await fetch(url, { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(payload) });
    const text = await res.text();
    try { return JSON.parse(text); } catch(e){ throw new Error(`HTTP ${res.status}：不是 JSON 回應\n`+text.slice(0,1000)); }
  }

  /* ===== localStorage 顏色 ===== */
  const LS_KEY = 'fcCourseColorMap_v1';
  const loadColorMap = ()=>{ try{ return JSON.parse(localStorage.getItem(LS_KEY)||'{}')||{} }catch{ return {} } };
  const saveColorMap = (m)=> localStorage.setItem(LS_KEY, JSON.stringify(m));
  const defaultPalette = [
    ['Emerald Green','#2f7d5b'],['Morden Cyan','#00a3a8'],['Deep Sky Blue','#1f6fb9'],
    ['Pastel Brown','#a77d6c'],['Midnight Black','#3a3a3a'],['Apple Red','#b14949'],
    ['French Rose','#c45a8c'],['Coral Pink','#e58472'],['Bright Orange','#c46a2b'],['Soft Violet','#6a58b3']
  ];

  /* ===== FullCalendar ===== */
  function eventContentBuilder(arg){
    const map = loadColorMap();
    const courId = arg.event.extendedProps?.cour_id;
    const color = (courId && map[courId]) ? map[courId] : '#666a6e';
    const span = document.createElement('span');
    span.className = 'fc-tag';
    span.setAttribute('style', `background:${color};color:#fff;`);
    span.textContent = arg.event.title || '';
    return { domNodes: [span] };
  }

  const calendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
    locale: 'zh-tw',
    initialView: 'dayGridMonth',
    height: 'auto',
    editable: true,
    selectable: true,
    headerToolbar: { left:'prev,next today', center:'title', right:'dayGridMonth,timeGridWeek,timeGridDay' },
    displayEventTime: false,
    eventContent: eventContentBuilder,
    events: function(fetchInfo, success, failure) {
      const courId = $('select-course').value || '';
      fetch(API_LIST(courId))
        .then(r => r.text())
        .then(t => { try{ return JSON.parse(t) }catch(e){ throw new Error(t) }})
        .then(json => {
          if (!json.success) { alert(json.message || '讀取事件失敗'); return; }
          const events = json.sessions.map(s => ({
            id: String(s.course_ti_id),
            title: s.cour_name,
            start: s.course_ti_date + 'T' + s.course_ti_start_time,
            end:   s.course_ti_date + 'T' + s.course_ti_end_time,
            extendedProps: {
              cour_id: String(s.cour_id),
              course_ti_id: String(s.course_ti_id),
              tea_id: s.tea_id || '',
              pla_id: s.pla_id || ''
            }
          }));
          success(events);
        })
        .catch(err => { alert('事件讀取錯誤：\n' + err.message); failure(err); });
    },
    eventClick(info){ openEdit(info.event); },
    eventDrop: async function(info) {
      const event = info.event;
      try {
        const res = await postJSON(API_SELF, {
          __action: 'update',
          course_ti_id: parseInt(event.id, 10),
          cour_id: parseInt(event.extendedProps.cour_id, 10),
          course_ti_date: event.start.toISOString().slice(0,10),
          course_ti_start_time: event.start.toTimeString().slice(0,8),
          course_ti_end_time: event.end ? event.end.toTimeString().slice(0,8) : event.start.toTimeString().slice(0,8)
        });
        if (!res.success) { alert('移動失敗：' + (res.message || '未知錯誤')); info.revert(); }
      } catch(e) { alert('移動失敗：' + e.message); info.revert(); }
    },
    eventResize: async function(info) {
      const event = info.event;
      try {
        const res = await postJSON(API_SELF, {
          __action: 'update',
          course_ti_id: parseInt(event.id, 10),
          cour_id: parseInt(event.extendedProps.cour_id, 10),
          course_ti_date: event.start.toISOString().slice(0,10),
          course_ti_start_time: event.start.toTimeString().slice(0,8),
          course_ti_end_time: event.end ? event.end.toTimeString().slice(0,8) : event.start.toTimeString().slice(0,8)
        });
        if (!res.success) { alert('調整失敗：' + (res.message || '未知錯誤')); info.revert(); }
      } catch(e) { alert('調整失敗：' + e.message); info.revert(); }
    },
    select: function(info) {
      openCreate();
      if (startDate) startDate.value = info.startStr.slice(0,10);
      if (startTime) startTime.value = info.startStr.length > 11 ? info.startStr.slice(11,16) : '';
      if (endTime)   endTime.value   = info.endStr.length   > 11 ? info.endStr.slice(11,16)   : '';
    }
  });
  calendar.render();
  on($('select-course'), 'change', () => calendar.refetchEvents());

  /* ===== 表單 DOM ===== */
  const modal = $('session-modal');
  const modalTitle = $('modal-title');
  const delBtn   = $('btn-delete');
  const editingId= $('editing-id');

  const courseSel= $('modal-course');
  const metaBox   = $('course-meta');
  const metaTotal = $('meta-total');
  const metaArr   = $('meta-arranged');
  const metaLeft  = $('meta-left');
  const metaMsg   = $('meta-msg');

  const repeatMode   = $('repeat-mode');
  const customPanel  = $('custom-panel');
  const customFreq   = $('custom-freq');
  const customWeekly = $('custom-weekly');
  const weeklyBoxes  = $('by-weekdays');
  const customMonthly= $('custom-monthly');
  const monthlyNth   = $('monthly-nth');
  const monthlyWday  = $('monthly-weekday');

  const endType   = $('end-type');
  const boxCount  = $('box-end-count');
  const endCount  = $('end-count');
  const boxUntil  = $('box-end-until');
  const endUntil  = $('end-until');

  const origCour  = $('orig-cour-id');
  const origST    = $('orig-start-time');
  const origET    = $('orig-end-time');
  const origDate  = $('orig-date');

  const palette  = $('color-palette');
  const hexInput = $('hex-color');
  let selectedColor = '#1f6fb9';

  // 🆕 編輯範圍 UI
  const editScopeBlock = $('edit-scope-block');
  const editScopeTotal = $('edit-scope-total');
  const seriesStart    = $('series-start-date');

  let currentMeta = { total: null, arranged: 0, left: 0 };

  function renderPalette(){
    if (!palette) return;
    palette.innerHTML = '';
    defaultPalette.forEach(([name,hex])=>{
      const d = document.createElement('div');
      d.className='color-pill';
      d.style.background = hex;
      d.dataset.hex = hex;
      d.title = name;
      d.addEventListener('click', ()=>{
        selectedColor = hex;
        if (hexInput) hexInput.value='';
        [...palette.children].forEach(n=>n.classList.remove('pill-selected'));
        d.classList.add('pill-selected');
      });
      palette.appendChild(d);
    });
    palette.firstElementChild?.classList.add('pill-selected');
  }
  renderPalette();
  on(hexInput, 'input', ()=>{
    const v = hexInput.value.trim();
    if (/^#[0-9a-fA-F]{6}$/.test(v)) {
      selectedColor = v;
      if (palette) [...palette.children].forEach(n=>n.classList.remove('pill-selected'));
    }
  });

  function resetForm(){
    if (courseSel) courseSel.value = '';
    if (startDate) startDate.value = '';
    if (startTime) startTime.value = '';
    if (endTime)   endTime.value   = '';
    if (repeatMode) repeatMode.value='none';
    show(customPanel,false); show(customWeekly,false); show(customMonthly,false);
    if (weeklyBoxes) [...weeklyBoxes.querySelectorAll('input[type=checkbox]')].forEach(cb=>cb.checked=false);
    if (endType) endType.value='db_total'; show(boxCount,false); show(boxUntil,false);
    if (endCount) endCount.value=10; if (endUntil) endUntil.value='';
    selectedColor='#1f6fb9'; if (hexInput) hexInput.value=''; renderPalette();
    currentMeta = { total:null, arranged:0, left:0 };
    if (metaBox) { show(metaBox,false,'block'); metaMsg.textContent=''; }
    if (seriesStart) seriesStart.value='';
  }

  async function refreshMeta(courId){
    try{
      const meta = await (await fetch(API_META(courId))).json();
      const total = meta?.data?.cour_total_sessions ? parseInt(meta.data.cour_total_sessions,10) : 0;
      const list = await (await fetch(API_LIST(courId))).json();
      const arranged = Array.isArray(list?.sessions) ? list.sessions.length : 0;
      const left = Math.max(0, total - arranged);
      currentMeta = { total, arranged, left };

      if (metaTotal)  metaTotal.textContent = total;
      if (metaArr)    metaArr.textContent   = arranged;
      if (metaLeft)   metaLeft.textContent  = left;
      if (metaMsg){
        // 🔧 已移除堂數限制，只顯示資訊不阻擋操作
        if (left > 0) {
          metaMsg.innerHTML = `<span class="meta-ok">可再安排 ${left} 堂（已移除限制，可重複安排）</span>`;
        } else if (left === 0 && total > 0) {
          metaMsg.innerHTML = `<span class="meta-info">已安排 ${arranged} 堂（已達總堂數，但可繼續安排）</span>`;
        } else {
          metaMsg.innerHTML = `<span class="meta-info">目前已安排 ${arranged} 堂</span>`;
        }
      }
      show(metaBox,true,'block');
    }catch(e){
      console.error(e);
      show(metaBox,false);
    }
  }

  function openCreate(){
    if (editingId) editingId.value = '';
    if (modalTitle) modalTitle.textContent = '安排課程開課';
    show(delBtn,false);
    resetForm();
    show(editScopeBlock, false);  // 新增模式不顯示「編輯範圍」
    loadTeacherAndLocation();
    show(modal,true);
  }

  async function loadTeacherAndLocation(selectedTeaId = '', selectedPlaId = '') {
    const teacherSel = document.getElementById('modal-teacher');
    try {
      const res = await fetch('get_teachers.php');
      const teachers = await res.json();
      teacherSel.innerHTML = '<option value="">請選擇老師</option>';
      teachers.forEach(t => {
        if (t.tea_state === 0 || t.tea_state === '0') {
          teacherSel.innerHTML += `<option value="${t.tea_id}"${String(t.tea_id)===String(selectedTeaId)?' selected':''}>${t.tea_name}</option>`;
        }
      });
    } catch (e) { teacherSel.innerHTML = '<option value="">載入失敗</option>'; }

    const locationSel = document.getElementById('modal-location');
    try {
      const res = await fetch('get_locations.php');
      const locations = await res.json();
      locationSel.innerHTML = '<option value="">請選擇地點</option>';
      locations.forEach(l => {
        if (l.pla_state === 0 || l.pla_state === '0') {
          locationSel.innerHTML += `<option value="${l.pla_id}"${String(l.pla_id)===String(selectedPlaId)?' selected':''}>${l.pla_pace_name}</option>`;
        }
      });
    } catch (e) { locationSel.innerHTML = '<option value="">載入失敗</option>'; }
  }

  // 🆕 編輯模式：載入系列錨點 + 編輯範圍
  function openEdit(event){
    if (editingId) editingId.value = event.extendedProps.course_ti_id ? String(event.extendedProps.course_ti_id) : String(event.id);
    if (modalTitle) modalTitle.textContent = '編輯課程安排';
    show(delBtn,true);

    if (courseSel) courseSel.value = event.extendedProps.cour_id || '';
    if ($('modal-teacher')) $('modal-teacher').value = event.extendedProps.tea_id || '';
    if ($('modal-location')) $('modal-location').value = event.extendedProps.pla_id || '';

    const sd = event.start;
    if (startDate) startDate.value = sd.toISOString().slice(0,10);
    if (startTime) startTime.value = event.start.toTimeString().slice(0,5);
    if (endTime && event.end) endTime.value = event.end.toTimeString().slice(0,5);

    if (origCour) origCour.value = event.extendedProps.cour_id || '';
    if (origST)   origST.value   = event.start.toTimeString().slice(0,8);
    if (origET)   origET.value   = event.end ? event.end.toTimeString().slice(0,8) : (startTime.value + ':00');
    if (origDate) origDate.value = sd.toISOString().slice(0,10);

    try{
      const cmap = JSON.parse(localStorage.getItem('fcCourseColorMap_v1')||'{}');
      selectedColor = cmap[courseSel?.value] || '#1f6fb9';
      if (palette) {
        [...palette.children].forEach(n=>n.classList.remove('pill-selected'));
        const found = [...palette.children].find(n=>n.dataset.hex===selectedColor);
        if (found) found.classList.add('pill-selected'); else if (hexInput) hexInput.value = selectedColor;
      }
    }catch{}

    show(editScopeBlock, true, 'block');

    refreshMeta(event.extendedProps.cour_id).then(async ()=>{
      try {
        const url = new URL('get_series_anchor.php', window.location.href);
        url.searchParams.set('cour_id', event.extendedProps.cour_id);
        url.searchParams.set('start_time', origST.value);
        url.searchParams.set('end_time',   origET.value);
        const anchor = await (await fetch(url.href)).json();
        if (anchor.success) {
          const first = anchor.data?.first_date || '';
          const total = anchor.data?.total ?? currentMeta.total ?? 0;
          if (seriesStart) seriesStart.value = first || origDate.value;
          if (editScopeTotal) editScopeTotal.textContent = total;
        } else {
          if (seriesStart) seriesStart.value = origDate.value;
          if (editScopeTotal) editScopeTotal.textContent = currentMeta.total ?? '?';
        }
      } catch {
        if (seriesStart) seriesStart.value = origDate.value;
        if (editScopeTotal) editScopeTotal.textContent = currentMeta.total ?? '?';
      }

      const radios = document.querySelectorAll('input[name="edit-scope"]');
      function applyScopeUI(){
        const scope = (document.querySelector('input[name="edit-scope"]:checked')||{}).value || 'one';
        if (scope === 'one') {
          if (startDate) { startDate.disabled = false; startDate.value = origDate.value; }
        } else if (scope === 'future') {
          if (startDate) { startDate.disabled = true; startDate.value = origDate.value; }
        } else { // all
          if (startDate) { startDate.disabled = true; startDate.value = seriesStart.value || origDate.value; }
        }
      }
      radios.forEach(r => r.addEventListener('change', applyScopeUI));
      applyScopeUI();
    });

    loadTeacherAndLocation(event.extendedProps?.tea_id || '', event.extendedProps?.pla_id || '');
    show(modal,true);
  }

  on($('add-session-btn'),'click',openCreate);
  on($('modal-close'), 'click', ()=> show(modal,false));
  window.addEventListener('keydown', (e)=>{ if (e.key==='Escape'){ show(modal,false); show($('delete-modal'),false); } });

  on(courseSel,'change', async ()=>{
    const id=courseSel.value; if(!id){ show(metaBox,false,'block'); return; }
    try{
      const j=await (await fetch(API_META(id))).json();
      if(!j.success){ alert(j.message||'讀取課程資料失敗'); return; }
      if(!startTime.value) startTime.value=(j.data.cour_start_time||'').slice(0,5);
      if(!endTime.value)   endTime.value  =(j.data.cour_end_time  ||'').slice(0,5);

      const cmap = loadColorMap(); const c=cmap[id];
      if (c){
        selectedColor=c; if (hexInput) hexInput.value='';
        if (palette){
          [...palette.children].forEach(n=>n.classList.remove('pill-selected'));
          const f=[...palette.children].find(n=>n.dataset.hex===c);
          if (f) f.classList.add('pill-selected'); else if (hexInput) hexInput.value=c;
        }
      }
      await refreshMeta(id);
    }catch(e){ alert('讀取課程資料錯誤：\n'+e.message); }
  });

  function updateCustomPanel(){
    show(customPanel,  repeatMode && repeatMode.value==='custom','block');
    show(customWeekly, repeatMode && repeatMode.value==='custom' && customFreq && customFreq.value==='WEEKLY','block');
    show(customMonthly,repeatMode && repeatMode.value==='custom' && customFreq && customFreq.value==='MONTHLY','block');
  }
  on(repeatMode,'change',updateCustomPanel);
  on(customFreq,'change',updateCustomPanel);

  on(endType,'change',()=>{
    show(boxCount, endType.value==='count','block');
    show(boxUntil, endType.value==='until','block');
  });

  function jsGenerateCount(sd, repeat_mode, end_type, end_count, end_until, custom_freq, by_weekdays, monthly_nth, monthly_wd, limit_by_total){
    const out = [];
    const maxGuard = 5000;
    const start = new Date(sd+"T00:00:00");
    const until = end_until ? new Date(end_until+"T23:59:59") : null;

    let target = null;
    if (end_type==='count' && end_count) target = Math.max(1, parseInt(end_count,10));
    if (end_type==='db_total' && typeof limit_by_total==='number') target = Math.max(0, parseInt(limit_by_total,10));
    if (target===0) return 0;

    const push = (d)=>{ if (target!==null && out.length>=target) return false; out.push(d); return true; };

    function addDays(d,n){ const x=new Date(d); x.setDate(x.getDate()+n); return x; }

    if (repeat_mode==='none'){ push(start); return out.length; }
    if (repeat_mode==='daily' || (repeat_mode==='custom'&&custom_freq==='DAILY')){
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; if (!push(new Date(cur))) break; cur = addDays(cur,1); }
      return out.length;
    }
    if (repeat_mode==='weekly' || (repeat_mode==='custom'&&custom_freq==='WEEKLY'&&(!by_weekdays||by_weekdays.length===0))){
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; if (!push(new Date(cur))) break; cur = addDays(cur,7); }
      return out.length;
    }
    if (repeat_mode==='weekdays'){
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; const w=(cur.getDay()+6)%7 + 1; if (w>=1 && w<=5){ if(!push(new Date(cur))) break; } cur = addDays(cur,1); }
      return out.length;
    }
    if (repeat_mode==='custom' && custom_freq==='WEEKLY' && by_weekdays && by_weekdays.length>0){
      const want = by_weekdays.map(v=>parseInt(v,10));
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; const w=(cur.getDay()+6)%7 + 1; if (want.includes(w)){ if(!push(new Date(cur))) break; } cur = addDays(cur,1); }
      return out.length;
    }
    if (repeat_mode==='monthly_nth' || (repeat_mode==='custom' && custom_freq==='MONTHLY')){
      // 簡化：預覽不精確處理 N-th 月週，後端已正確
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; if (!push(new Date(cur))) break; cur = new Date(cur.getFullYear(), cur.getMonth()+1, cur.getDate()); }
      return out.length;
    }
    if (repeat_mode==='yearly' || (repeat_mode==='custom' && custom_freq==='YEARLY')){
      let cur = new Date(start);
      for(let i=0;i<maxGuard;i++){ if (until && cur>until) break; if (!push(new Date(cur))) break; cur = new Date(cur.getFullYear()+1, cur.getMonth(), cur.getDate()); }
      return out.length;
    }
    push(start); return out.length;
  }

  on($('modal-save'),'click', async ()=>{
    const cour_id=courseSel.value, sd=startDate.value, st=startTime.value, et=endTime.value;
    const tea_id = document.getElementById('modal-teacher').value;
    const pla_id = document.getElementById('modal-location').value;
    const editId = editingId.value.trim();

    if(!cour_id || !sd){ alert('請選擇課程與起始日期'); return; }

    // 顏色保存
    const cmap = loadColorMap(); cmap[cour_id]=selectedColor; saveColorMap(cmap);

    const payloadCommon = {
      repeat_mode: $('repeat-mode').value,
      end_type: $('end-type').value,
      end_count: $('end-count').value ? parseInt($('end-count').value,10) : null,
      end_until: $('end-until').value || null,
      by_weekdays: [...document.querySelectorAll('#by-weekdays input:checked')].map(cb=>parseInt(cb.value,10)),
      monthly_nth: $('monthly-nth') ? parseInt($('monthly-nth').value,10) : null,
      monthly_weekday: $('monthly-weekday') ? parseInt($('monthly-weekday').value,10) : null,
      custom_freq: $('custom-freq').value
    };
    if (payloadCommon.repeat_mode==='custom' && payloadCommon.custom_freq==='WEEKLY' && payloadCommon.by_weekdays.length===0){
      alert('自訂每週請至少選一個星期'); return;
    }

    // 新增
    if (!editId){
      // 讀取/更新目前 meta
      if (!currentMeta.total || String(currentMeta._cour_id)!==String(cour_id)){
        await refreshMeta(cour_id);
        currentMeta._cour_id = String(cour_id);
      }
      const limit_for_add = (payloadCommon.end_type==='db_total') ? currentMeta.left : null;
      const willCreate = jsGenerateCount(
        sd, payloadCommon.repeat_mode, payloadCommon.end_type, payloadCommon.end_count, payloadCommon.end_until,
        payloadCommon.custom_freq, payloadCommon.by_weekdays, payloadCommon.monthly_nth, payloadCommon.monthly_weekday,
        limit_for_add
      );
      // 🔓 已移除堂數限制檢查：允許重複安排課程
      // if (payloadCommon.end_type!=='db_total' && currentMeta.total!==null){
      //   if (currentMeta.arranged + willCreate > currentMeta.total){
      //     return alert(`已安排 ${currentMeta.arranged} 堂，總堂數 ${currentMeta.total} 堂，本次預計新增 ${willCreate} 堂 → 會超過上限，請調整重複/結束條件。`);
      //   }
      // }
      // if (payloadCommon.end_type==='db_total' && willCreate===0){
      //   return alert('此課程已無剩餘可排堂數。');
      // }
      try{
        const data = await postJSON(API_ADD, { cour_id, start_date:sd, start_time:st, end_time:et, tea_id: tea_id ? parseInt(tea_id,10) : null, pla_id: pla_id ? parseInt(pla_id,10) : null, ...payloadCommon });
        if (data.success) {
          alert(`✅ 已建立 ${data.created} 堂課`);
          show(modal,false); calendar.refetchEvents();
        } else { alert('❌ ' + (data.message || '建立失敗')); }
      }catch(e){ alert('❌ 連線錯誤：\n' + e.message); }
      return;
    }

    // 編輯
    const scope = (document.querySelector('input[name="edit-scope"]:checked')||{}).value || 'one';

    // 確認這筆是否存在
    let exists = false;
    try {
      const checkRes = await fetch(API_LIST(cour_id));
      const checkJson = await checkRes.json();
      if (checkJson.success && Array.isArray(checkJson.sessions)) {
        exists = checkJson.sessions.some(s => String(s.course_ti_id) === String(editId));
      }
    } catch {}

    if (scope === 'one' || !exists){
      try {
        const r = await postJSON(API_SELF, {
          __action: 'update',
          course_ti_id: parseInt(editId,10),
          cour_id: parseInt(cour_id,10),
          course_ti_date: sd,
          course_ti_start_time: st,
          course_ti_end_time: et,
          tea_id: tea_id ? parseInt(tea_id,10) : null,
          pla_id: pla_id ? parseInt(pla_id,10) : null
        });
        if (!r.success) return alert('❌ 本堂更新失敗：' + (r.message||''));;
        alert('✅ 已更新本堂'); show(modal,false); calendar.refetchEvents();
      } catch(e) { alert('❌ 連線錯誤：\n'+e.message); }
      return;
    }

    // 系列更新（future / all）
    const seriesStartDate = (scope==='all') ? (seriesStart?.value || origDate.value) : origDate.value;

    if (payloadCommon.repeat_mode==='weekly') {
      payloadCommon.by_weekdays = [];
      payloadCommon.custom_freq = null;
    }

    try{
      const r = await postJSON(API_SELF, {
        __action: 'rebuild',
        course_ti_id: parseInt(editId,10),
        apply_scope: scope, // 'future' 或 'all'
        cour_id: parseInt(cour_id,10),
        start_date: seriesStartDate,
        start_time: st,
        end_time:   et,
        tea_id: tea_id ? parseInt(tea_id,10) : null,
        pla_id: pla_id ? parseInt(pla_id,10) : null,
        ...payloadCommon
      });
      if (!r.success) return alert('❌ '+(r.message||'重建失敗'));
      alert(`✅ 已更新${scope==='all'?'整個系列':'此日期之後'}，本次新建 ${r.created||0} 堂`);
      show(modal,false); calendar.refetchEvents();
    }catch(e){ alert('❌ 連線錯誤：\n'+e.message); }
  });

  // 刪除
  const delModal = $('delete-modal');
  on($('del-cancel'),'click',()=>show(delModal,false));
  on($('del-confirm'),'click', async ()=>{
    const editId=editingId.value.trim(); if(!editId) return;
    const scope=(document.querySelector('input[name="del-scope"]:checked')||{}).value||'one';
    try{
      const r=await postJSON(API_SELF,{
        __action:'delete_scope',
        course_ti_id: parseInt(editId,10),
        apply_scope: scope,
        orig_cour_id: parseInt(origCour.value||'0',10),
        orig_start_time: origST.value,
        orig_end_time:   origET.value,
        orig_date:       origDate.value
      });
      if(!r.success) return alert('❌ '+(r.message||'刪除失敗'));
      alert(`🗑️ 已刪除 ${r.deleted||0} 堂`);
      show(delModal,false); show(modal,false); calendar.refetchEvents();
    }catch(e){ alert('❌ 連線錯誤：\n'+e.message); }
  });
  on($('btn-delete'),'click', ()=>{
    const one=document.querySelector('input[name="del-scope"][value="one"]'); if(one) one.checked=true;
    show($('delete-modal'),true);
  });
});
</script>
</body>
</html>
