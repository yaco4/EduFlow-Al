<?php 
declare(strict_types=1);
date_default_timezone_set('Asia/Taipei');

require_once __DIR__ . '/db_connect.php';

/* === 課程顏色生成函數 === */
function getCourseColor($courseName) {
  $colors = [
    ['bg' => '#FFB3BA', 'border' => '#FF6B7A', 'text' => '#8B0000'],  // 粉紅
    ['bg' => '#BAE1FF', 'border' => '#7AB8FF', 'text' => '#003D7A'],  // 天藍
    ['bg' => '#BAFFC9', 'border' => '#7AFF9A', 'text' => '#006B3D'],  // 薄荷綠
    ['bg' => '#FFD8B3', 'border' => '#FFB87A', 'text' => '#8B4513'],  // 橘色
    ['bg' => '#E0BBE4', 'border' => '#C89FD6', 'text' => '#4B0082'],  // 淡紫
    ['bg' => '#FFFFBA', 'border' => '#FFFF7A', 'text' => '#8B7500'],  // 黃色
    ['bg' => '#FFC9DE', 'border' => '#FF9AC8', 'text' => '#8B005E'],  // 桃紅
    ['bg' => '#B3F0FF', 'border' => '#7AE7FF', 'text' => '#006B8B'],  // 青色
    ['bg' => '#FFE4B3', 'border' => '#FFD07A', 'text' => '#8B6914'],  // 金黃
    ['bg' => '#D4C5F9', 'border' => '#B9A5F5', 'text' => '#3D008B'],  // 紫羅蘭
    ['bg' => '#C9FFF0', 'border' => '#9AFFE7', 'text' => '#008B7A'],  // 薄荷藍
    ['bg' => '#FFB3E6', 'border' => '#FF7AD6', 'text' => '#8B0063'],  // 洋紅
  ];
  $hash = crc32($courseName);
  $index = abs($hash) % count($colors);
  return $colors[$index];
}

/* === 週期工具（週一起算） === */
function mondayOfWeek(string $date): string {
  $ts  = strtotime($date); if ($ts === false) $ts = time();
  $dow = (int)date('N', $ts); // 1..7
  return date('Y-m-d', strtotime('-'.($dow-1).' days', $ts));
}
function sundayOfWeek(string $monday): string {
  return date('Y-m-d', strtotime($monday.' +6 days'));
}

/* === 參數 === */
$mode = $_GET['mode'] ?? 'location';
$validModes = ['all','location','course','teacher'];
if (!in_array($mode, $validModes, true)) $mode = 'location';

$startParam = $_GET['start'] ?? date('Y-m-d');
$monday = mondayOfWeek($startParam);
$sunday = sundayOfWeek($monday);
$prevMonday = date('Y-m-d', strtotime($monday.' -7 days'));
$nextMonday = date('Y-m-d', strtotime($monday.' +7 days'));

/* === 排序 === */
switch ($mode) {
  case 'teacher': $orderBy = 't.tea_name, ct.course_ti_date, ct.course_ti_start_time'; break;
  case 'course':
  case 'all':     $orderBy = 'c.cour_name, ct.course_ti_date, ct.course_ti_start_time'; break;
  default:        $orderBy = 'p.pla_pace_name, ct.course_ti_date, ct.course_ti_start_time';
}

/* === 撈資料（本週） === */
$sql = "
SELECT
  c.cour_id, c.cour_name,
  IFNULL(p.pla_pace_name, '（未設定）') AS location,
  IFNULL(t.tea_name, '（未設定）') AS teacher,
  ct.course_ti_date, ct.course_ti_start_time, ct.course_ti_end_time
FROM course c
JOIN course_time ct ON c.cour_id = ct.cour_id
LEFT JOIN place   p ON ct.pla_id = p.pla_id
LEFT JOIN teacher t ON ct.tea_id = t.tea_id
WHERE c.cour_state = 0
  AND ct.course_ti_date BETWEEN :mon AND :sun
ORDER BY {$orderBy}";
$stmt = $pdo->prepare($sql);
$stmt->execute([':mon'=>$monday, ':sun'=>$sunday]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* === 分組 === */
$groups = [];
foreach ($rows as $r) {
  switch ($mode) {
    case 'all':
      $key = '全部';
      break;
    case 'location':
      $key = isset($r['location']) ? $r['location'] : '（未設定）';
      break;
    case 'course':
      $key = isset($r['cour_name']) ? $r['cour_name'] : '（未命名）';
      break;
    case 'teacher':
      $key = (isset($r['teacher']) && $r['teacher'] !== '（未設定）') ? $r['teacher'] . '(老師)' : '（未設定）';
      break;
    default:
      $key = '（未設定）';
  }
  $groups[$key][] = $r;
}

/* === 週標頭 === */
$weekHeader = [];
for ($i=0;$i<7;$i++){
  $d = date('Y-m-d', strtotime($monday." +{$i} days"));
  $weekHeader[$i+1] = [
    'md' => date('m-d', strtotime($d)),
    'wd' => ['一','二','三','四','五','六','日'][$i],
  ];
}
?>
<style>
  :root{
    --wk-border:#e6e7eb;
    --wk-head:#a48f83;
    --wk-cell:#fafbfc;
    --wk-text:#2b2b2b;
    --wk-muted:#7d7f85;
    --wk-btn:#fff;
    --wk-btn-border:#d7d9df;
    --wk-btn-active:#9d8189;
    --wk-btn-active-text:#fff;
    --wk-row-min: 110px; /* ★ 最小列高：內容多會自動變高 */
  }

  .wk-wrap{ padding:8px 12px 4px; }

  .wk-topbar{
    display:flex; align-items:center; justify-content:space-between; gap:12px;
    margin-bottom:8px;
  }
  .wk-range{ font-weight:800; font-size:22px; color:var(--wk-text); text-align:center; flex:1; }

  .wk-btn, .wk-mode{
    border:2px solid var(--wk-btn-border);
    background:var(--wk-btn); color:#333;
    padding:10px 16px; border-radius:14px;
    cursor:pointer; user-select:none;
    transition:background .15s, box-shadow .15s, transform .03s, border-color .15s;
    font-weight:700;
  }
  .wk-mode.active{
    background:var(--wk-btn-active);
    color:var(--wk-btn-active-text);
    border-color:var(--wk-btn-active);
    box-shadow:0 0 0 4px rgba(108, 92, 92, 0.25);
    transform: translateY(-1px);
  }

  .wk-toolbar{ display:flex; align-items:center; gap:10px; margin:10px 0 16px; flex-wrap:wrap; }

  .wk-table-wrap{ position:relative; overflow:auto; border-radius:14px; background:#fff; box-shadow:0 8px 20px rgba(0,0,0,.06); }
  table.wk-table{
    width:100%; border-collapse:separate; border-spacing:0;
    table-layout: fixed;
  }

  thead th{
    position:sticky; top:0; z-index:3;
    background:var(--wk-head); color:#fff; border:0; text-align:center;
    padding:12px 6px;
  }
  .wk-time-col{
    position:sticky; left:0; z-index:2;
    width:88px; background:#f3f4f6; color:#333; font-weight:700;
    border-right:1px solid var(--wk-border);
  }

  tbody th, tbody td{
    background:#fff; border:1px solid var(--wk-border);
    vertical-align:top; min-height:var(--wk-row-min); height:auto;
    padding:10px;
  }
  tbody tr:nth-child(odd) td{ background:var(--wk-cell); }

  .wk-time{ text-align:center; line-height:1.2; font-weight:700; }
  .wk-day{ font-weight:800; }
  .wk-date{ font-size:12px; opacity:.92; }

  .wk-cell{
    display:grid; gap:8px; align-content:flex-start;
    overflow:visible;
  }

  .wk-dash{ text-align:center; color:#bbb; padding:16px 0; }

  .wk-card{
    padding:12px 14px;
    border:1px solid #eee;
    border-radius:12px;
    background:#fff;
    box-shadow:0 1px 0 rgba(0,0,0,.05);
  }
  .wk-title{ font-weight:900; font-size:16px; color:#222; margin-bottom:4px; }
  .wk-meta{ font-size:13px; color:var(--wk-muted); }

  .wk-group-title{ text-align:center; margin:12px 0 8px; }
  .wk-group-chip{
    display:inline-block; padding:6px 12px; border-radius:10px;
    color:rgba(0, 0, 0); font-weight:900;
    letter-spacing:.02em;
  }

  @media (max-width: 992px){
    .wk-range{ font-size:20px; }
    .wk-time-col{ width:76px; }
    :root{ --wk-row-min: 100px; }
  }
</style>

<div class="wk-wrap">
  <div class="wk-topbar">
    <button type="button" class="wk-btn wk-nav"
      data-week-start="<?=htmlspecialchars($prevMonday)?>"
      onclick="window.WK_click && WK_click('nav','<?=htmlspecialchars($prevMonday)?>')">← 上一週</button>
    <div class="wk-range">週課表：<?=htmlspecialchars($monday)?> ～ <?=htmlspecialchars($sunday)?></div>
    <button type="button" class="wk-btn wk-nav"
      data-week-start="<?=htmlspecialchars($nextMonday)?>"
      onclick="window.WK_click && WK_click('nav','<?=htmlspecialchars($nextMonday)?>')">下一週 →</button>
  </div>

  <div class="wk-toolbar">
    <input type="hidden" id="wkCurrentMonday" value="<?=htmlspecialchars($monday)?>">
    <span class="text-muted">檢視：</span>
    <div class="btn-group" role="group">
      <?php $modes = ['all'=>'全部','location'=>'依地點','course'=>'依課程','teacher'=>'依老師']; ?>
      <?php foreach ($modes as $key=>$label): ?>
        <button type="button"
          class="wk-mode <?= $mode===$key?'active':''?>"
          data-mode="<?=$key?>"
          onclick="window.WK_click && WK_click('mode','<?=$key?>')"><?=$label?></button>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$groups): ?>
    <div class="alert alert-info">這一週沒有任何課程。</div>
  <?php endif; ?>

  <?php foreach ($groups as $groupLabel => $items): ?>
    <?php
      $grid = [];
      foreach ($items as $it){
        $startTime = strtotime($it['course_ti_start_time']);
        $endTime   = strtotime($it['course_ti_end_time']);
        $dayN      = (int)date('N', strtotime($it['course_ti_date']));
        
        // 將課程時間分解為1小時的時間槽
        $currentHour = (int)date('H', $startTime);
        $endHour     = (int)date('H', $endTime);
        $endMinute   = (int)date('i', $endTime);
        
        // 如果結束時間有分鐘，算入下一個小時
        if ($endMinute > 0) $endHour++;
        
        // 為每個1小時時間槽加入此課程
        for ($h = $currentHour; $h < $endHour; $h++) {
          $slotStart = sprintf('%02d:00', $h);
          $slotEnd   = sprintf('%02d:00', $h + 1);
          $slot      = "{$slotStart}<br>-<br>{$slotEnd}";
          $grid[$slot][$dayN][] = $it;
        }
      }
      uksort($grid, function($a,$b){
        return strcmp(substr($a,0,5), substr($b,0,5));
      });
    ?>
    <h3 class="wk-group-title"><span class="wk-group-chip"><?=htmlspecialchars($groupLabel)?></span></h3>

    <div class="wk-table-wrap mb-4">
      <table class="wk-table">
        <thead>
          <tr>
            <th class="wk-time-col">時間</th>
            <?php for ($d=1;$d<=7;$d++): ?>
              <th class="text-center">
                <div class="wk-day"><?=$weekHeader[$d]['wd']?></div>
                <div class="wk-date"><?=$weekHeader[$d]['md']?></div>
              </th>
            <?php endfor; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($grid as $slot => $days): ?>
            <tr>
              <th class="wk-time wk-time-col"><?=$slot?></th>
              <?php for ($d=1;$d<=7;$d++): ?>
                <td>
                  <div class="wk-cell">
                    <?php if (empty($days[$d])): ?>
                      <div class="wk-dash">—</div>
                    <?php else: foreach ($days[$d] as $c): 
                      $color = getCourseColor($c['cour_name']);
                    ?>
                      <div class="wk-card" style="background:<?=$color['bg']?>;border:2px solid <?=$color['border']?>">
                        <div class="wk-title" style="color:<?=$color['text']?> !important;font-weight:900"><?=htmlspecialchars($c['cour_name'])?></div>
                        <div class="wk-meta">老師：<?=htmlspecialchars($c['teacher'])?></div>
                        <div class="wk-meta">地點：<?=htmlspecialchars($c['location'])?></div>
                      </div>
                    <?php endforeach; endif; ?>
                  </div>
                </td>
              <?php endfor; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endforeach; ?>
</div>

<script>
/**
 * 課表按鈕共用點擊處理
 * type: 'nav' 或 'mode'
 * value: 日期(YYYY-MM-DD) 或 模式(all/location/course/teacher)
 */
function WK_click(type, value) {
  const url = new URL(window.location.href);

  if (type === 'nav') {
    // 切換一週起始日
    url.searchParams.set('start', value);
  } else if (type === 'mode') {
    // 切換檢視模式
    url.searchParams.set('mode', value);
  }

  // 保留其他既有參數
  window.location.href = url.toString();
}
</script>
