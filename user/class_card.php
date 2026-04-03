<?php
/* ======================
   課程卡片列表：class_card.php（收藏功能整合版）
   ====================== */
if (!isset($conn)) {
  require_once __DIR__ . '/db_connect.php';
}

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
$is_logged_in = isset($_SESSION['mem_id']) || isset($_SESSION['login']);

$mem_id = 0;
if (!empty($_SESSION['mem_id'])) {
  $mem_id = (int)$_SESSION['mem_id'];
} elseif (!empty($_SESSION['login']) && is_array($_SESSION['login']) && !empty($_SESSION['login']['mem_id'])) {
  $mem_id = (int)$_SESSION['login']['mem_id'];
}

/* 取課程 + 時段 + 老師 + 地點（即使沒有時段也顯示課程） + 上課人數 */
$sql = "
  SELECT 
    c.*,
    ct.course_ti_id, ct.course_ti_date, ct.course_ti_week,
    ct.course_ti_start_time, ct.course_ti_end_time,
    ct.pla_id,
    t.tea_id, t.tea_name,
    p.pla_pace_name AS place_name,
    (SELECT COUNT(DISTINCT mem_id) FROM (
      SELECT mc.mem_id 
      FROM member_course mc 
      WHERE mc.cour_id = c.cour_id
      UNION
      SELECT mor.mem_id
      FROM member_order_records mor
      WHERE mor.mem_result = 1
        AND (mor.deleted_at IS NULL OR mor.deleted_at = '0000-00-00 00:00:00')
        AND JSON_SEARCH(mor.mem_ord_item, 'one', c.cour_id, NULL, '$[*].id') IS NOT NULL
    ) AS enrolled) AS enrolled_count
  FROM course c
  LEFT JOIN course_time ct 
    ON c.cour_id = ct.cour_id
   AND CONCAT(ct.course_ti_date, ' ', ct.course_ti_start_time) > NOW()
  LEFT JOIN teacher t ON ct.tea_id = t.tea_id
  LEFT JOIN place   p ON ct.pla_id = p.pla_id
  WHERE c.cour_state = 0
  ORDER BY c.cour_id, ct.course_ti_id
";

$result = $conn->query($sql);

/* 以 cour_id 分組 */
$courses = [];
while ($row = $result->fetch_assoc()) {
  $cid = $row['cour_id'];
  if (!isset($courses[$cid])) {
    $row['cour_image'] = !empty($row['cour_image']) ? $row['cour_image'] : 'default.jpg';
    $courses[$cid]['info']  = $row;
    $courses[$cid]['times'] = [];
  }
  if (!empty($row['course_ti_id'])) {
    $courses[$cid]['times'][] = $row;
  }
}
$result->free();

/* 合併連續時段（同老師、同場地、同起訖時間、id連續）——供列表選擇用 */
function groupTimeRanges($times) {
  if (empty($times)) return [];
  $groups = [];
  $cur = null;

  foreach ($times as $row) {
    if ($cur === null) {
      $cur = [
        'start_id' => $row['course_ti_id'],
        'end_id'   => $row['course_ti_id'],
        'start_date' => $row['course_ti_date'],
        'end_date'   => $row['course_ti_date'],
        'pla_id'   => $row['pla_id'],
        'tea_id'   => $row['tea_id'],
        'course_ti_start_time' => $row['course_ti_start_time'],
        'course_ti_end_time'   => $row['course_ti_end_time'],
        'tea_name' => $row['tea_name'],
        'week'     => $row['course_ti_week'],
        'items'    => [$row],
      ];
    } elseif (
      $row['pla_id'] == $cur['pla_id'] &&
      $row['tea_id'] == $cur['tea_id'] &&
      $row['course_ti_start_time'] == $cur['course_ti_start_time'] &&
      $row['course_ti_end_time']   == $cur['course_ti_end_time'] &&
      intval($row['course_ti_id']) === intval($cur['end_id']) + 1
    ) {
      $cur['end_id']   = $row['course_ti_id'];
      $cur['end_date'] = $row['course_ti_date'];
      $cur['items'][]  = $row;
    } else {
      $groups[] = $cur;
      $cur = [
        'start_id' => $row['course_ti_id'],
        'end_id'   => $row['course_ti_id'],
        'start_date' => $row['course_ti_date'],
        'end_date'   => $row['course_ti_date'],
        'pla_id'   => $row['pla_id'],
        'tea_id'   => $row['tea_id'],
        'course_ti_start_time' => $row['course_ti_start_time'],
        'course_ti_end_time'   => $row['course_ti_end_time'],
        'tea_name' => $row['tea_name'],
        'week'     => $row['course_ti_week'],
        'items'    => [$row],
      ];
    }
  }

  if ($cur) $groups[] = $cur;
  return $groups;
}

/* 圖片路徑 */
function buildImagePath($courImage) {
  $name = trim($courImage ?: 'default.jpg');
  $name = preg_replace('~^/?images/~', '', $name);

  $imgSrc = '../user/images/default.jpg';

  if (!empty($name) && $name !== 'default.jpg') {
    $filename = basename($name);

    $managerPath = '../manager/images/' . $filename;
    $physicalPath = __DIR__ . '/../manager/images/' . $filename;

    if (file_exists($physicalPath)) {
      $imgSrc = $managerPath;
    } else {
      $userPath = 'images/' . $filename;
      $userPhysicalPath = __DIR__ . '/images/' . $filename;

      if (file_exists($userPhysicalPath)) {
        $imgSrc = $userPath;
      }
    }
  }

  return $imgSrc;
}

/* ✅ 讀取「已收藏課程清單」用來初始化愛心狀態 */
$favoritedCourseIds = [];
if ($mem_id > 0) {
  // 若表不存在也不報錯，保持空陣列
  $conn->query("
    CREATE TABLE IF NOT EXISTS `member_favorites` (
      `fav_id` INT NOT NULL AUTO_INCREMENT,
      `mem_id` INT NOT NULL,
      `cour_id` INT NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`fav_id`),
      UNIQUE KEY `uq_mem_cour` (`mem_id`,`cour_id`),
      KEY `idx_mem_id` (`mem_id`),
      KEY `idx_cour_id` (`cour_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ");

  $stmtFav = $conn->prepare("SELECT cour_id FROM member_favorites WHERE mem_id=?");
  if ($stmtFav) {
    $stmtFav->bind_param("i", $mem_id);
    $stmtFav->execute();
    $rsFav = $stmtFav->get_result();
    while ($r = $rsFav->fetch_assoc()) {
      $favoritedCourseIds[(int)$r['cour_id']] = true;
    }
    $stmtFav->close();
  }
}

/* 統計：可報名/尚未開放 數量 & 給前端的資料表（Modal 需要） */
$openCount = 0; $closedCount = 0;
$clientCourses = [];
foreach ($courses as $cid => $c) {
  $info  = $c['info'];
  $times = $c['times'];
  $rangeGroups = groupTimeRanges($times);
  $hasOpen = count($rangeGroups) > 0;
  $hasOpen ? $openCount++ : $closedCount++;

  $earliestDate = null;
  $earliestStartTime = null;
  $earliestDateTime = null;
  foreach ($times as $t) {
    if (!empty($t['course_ti_date'])) {
      if ($earliestDate === null || $t['course_ti_date'] < $earliestDate) {
        $earliestDate = $t['course_ti_date'];
        $earliestStartTime = $t['course_ti_start_time'] ?? null;
        if ($earliestDate && $earliestStartTime) {
          $earliestDateTime = $earliestDate . ' ' . $earliestStartTime;
        }
      }
    }
  }

  $filteredTimes = $times;

  $clientCourses[$cid] = [
    'cour_id' => $cid,
    'name' => $info['cour_name'] ?? '',
    'price' => intval($info['cour_price'] ?? 0),
    'total_sessions' => intval($info['cour_total_sessions'] ?? 0),
    'total_people' => intval($info['cour_total_people'] ?? 0),
    'content' => $info['cour_content'] ?? '',
    'requirements' => $info['cour_requirements'] ?? '',
    'state' => intval($info['cour_state'] ?? 0),
    'trial_remind' => intval($info['cour_trial_remind'] ?? 0),
    'is_trial' => intval($info['cour_is_trial'] ?? 0),
    'related_course_id' => isset($info['cour_related_course_id']) ? intval($info['cour_related_course_id']) : null,
    'image' => buildImagePath($info['cour_image'] ?? ''),
    'earliest_date' => $earliestDate,
    'earliest_start_time' => $earliestStartTime,
    'earliest_datetime' => $earliestDateTime,
    'times' => array_map(function($t){
      return [
        'id'      => isset($t['course_ti_id']) ? intval($t['course_ti_id']) : null,
        'date'    => $t['course_ti_date'],
        'week'    => $t['course_ti_week'],
        'start'   => $t['course_ti_start_time'],
        'end'     => $t['course_ti_end_time'],
        'place'   => ($t['place_name'] ?? '') !== '' ? $t['place_name'] : '未設定',
        'teacher' => $t['tea_name'] ?? '未指定',
        'raw'     => $t,
      ];
    }, $filteredTimes)
  ];
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
.course-card { border: none; border-radius: 14px; overflow: hidden; background:#fff; box-shadow:0 8px 18px rgba(0,0,0,.06); }
.course-card .card-img-top { height:210px; object-fit:cover; }
.course-card .card-title { font-weight:700; margin-bottom:.4rem; }
.course-desc { color:#555; font-size:.95rem; line-height:1.5; max-height:90px; overflow:auto; }
.price { color:#b3261e; font-weight:700; margin:.4rem 0 .25rem; }
.pill-note { background:#fff1c7; color:#6b5c3b; border-radius:12px; padding:.55rem .8rem; font-size:.92rem; border:1px solid rgba(0,0,0,.05); }
.btn-disabled-like { background:#bfc3ce; color:#fff; border:none; }
.btn-disabled-like:disabled { opacity:1; }
.section-wrap { background:#d8caca2b; padding:18px; border-radius:12px; }
.filter-bar { display:flex; gap:.5rem; align-items:center; margin-bottom:1rem; flex-wrap: wrap;}
.filter-bar .btn { border-radius:999px; }
.filter-bar .btn.active { box-shadow:0 0 0 .2rem rgba(13,110,253,.15); }
.badge-round { border-radius:999px; }
.detail-kv { background:#04c0df; color:#fff; border-top-left-radius: .5rem; border-top-right-radius:.5rem; padding:.75rem 1rem; font-weight:700; }
.detail-row { border:1px solid #e5e7eb; border-top:0; padding:.6rem .8rem; background:#fff; }
.detail-label { color:#6b7280; margin-right:.5rem; }

/* --- 課程時間：卡片式資訊區塊 --- */
.time-cards-wrap { padding:.5rem .75rem .75rem; background:#fff; }
.time-card { border:1px solid #e5e7eb; border-radius:12px; padding:14px 16px; background:#f9fafb; margin-bottom:12px; }
.time-card h6 { font-weight:700; font-size:1rem; margin:0 0 .25rem; }
.time-meta { display:grid; grid-template-columns: 1fr; gap:.35rem; margin-top:.35rem; }
.time-meta .rowline{ display:flex; align-items:flex-start; gap:.5rem; line-height:1.4; }
.time-meta .label { color:#6b7280; min-width:6em; }
.time-dates { margin-top:.6rem; color:#374151; }
.time-dates .ttl { color:#6b7280; margin-bottom:.25rem; }
@media (min-width:576px){ .time-meta { grid-template-columns: 1fr 1fr; } }

/* ✅ 收藏按鈕：右上角 */
.course-media { position: relative; }
.fav-btn{
  position:absolute;
  right:10px;
  top:10px;
  width:42px;
  height:42px;
  border-radius:999px;
  border:1px solid rgba(0,0,0,.08);
  background: rgba(255,255,255,.92);
  display:grid;
  place-items:center;
  cursor:pointer;
  box-shadow: 0 10px 20px rgba(0,0,0,.10);
  transition: transform .15s ease;
}
.fav-btn:hover{ transform: scale(1.04); }
.fav-btn i{ font-size:18px; color:#6b7280; }
.fav-btn.is-fav i{ color:#e11d48; }
</style>

<div class="filter-bar">
  <button type="button" class="btn btn-outline-secondary active" data-filter="all">
    全部 <span class="badge text-bg-secondary badge-round ms-1"><?= $openCount + $closedCount ?></span>
  </button>
  <button type="button" class="btn btn-outline-primary" data-filter="open">
    可報名 <span class="badge text-bg-primary badge-round ms-1"><?= $openCount ?></span>
  </button>
  <button type="button" class="btn btn-outline-dark" data-filter="closed">
    尚未開放 <span class="badge text-bg-dark badge-round ms-1"><?= $closedCount ?></span>
  </button>
</div>

<div class="row g-4" id="courseGrid">
<?php foreach ($courses as $cour_id => $data): ?>
  <?php
    $info        = $data['info'];
    $times       = $data['times'];
    $imagePath   = buildImagePath($info['cour_image']);
    $selectRangeId = "select-range-" . $cour_id;
    $selectTimeId  = "select-time-" . $cour_id;
    $rangeGroups   = groupTimeRanges($times);
    $hasOpenSlots  = count($rangeGroups) > 0;

    /* 每個時段人數（你原本邏輯保留） */
    $enrollmentData = [];
    $orderSql = "SELECT mem_id, mem_ord_item 
                 FROM member_order_records 
                 WHERE (
                          mem_ord_state = 0
                       OR (mem_result = 1 AND mem_ord_finalamount = 0)
                       )
                   AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')";
    $orderResult = $conn->query($orderSql);

    $timeSlotMembers = [];
    foreach ($times as $t) {
      $tiId = $t['course_ti_id'];
      if ($tiId) $timeSlotMembers[$tiId] = [];
    }

    while ($order = $orderResult->fetch_assoc()) {
      $memId = $order['mem_id'];
      $items = json_decode($order['mem_ord_item'], true);
      if (!is_array($items)) continue;

      foreach ($items as $item) {
        $itemCourId = $item['id'] ?? $item['cour_id'] ?? null;
        if ($itemCourId != $cour_id) continue;

        $timeStr = $item['time'] ?? '';
        $matches = [];
        if (preg_match('/(\d{4}-\d{2}-\d{2})(?:\s*~\s*(\d{4}-\d{2}-\d{2}))?/', $timeStr, $matches)) {
          $startDate = new DateTime($matches[1]);
          $endDate   = isset($matches[2]) ? new DateTime($matches[2]) : $startDate;

          foreach ($times as $t) {
            $tiId = $t['course_ti_id'];
            $tiDate = new DateTime($t['course_ti_date']);
            $tiStart = substr($t['course_ti_start_time'], 0, 5);
            $tiEnd   = substr($t['course_ti_end_time'], 0, 5);

            if ($tiDate >= $startDate && $tiDate <= $endDate) {
              if (strpos($timeStr, $tiStart) !== false && strpos($timeStr, $tiEnd) !== false) {
                if (!in_array($memId, $timeSlotMembers[$tiId] ?? [], true)) {
                  $timeSlotMembers[$tiId][] = $memId;
                }
              }
            }
          }
        }
      }
    }
    $orderResult->free();

    foreach ($timeSlotMembers as $tiId => $members) {
      $enrollmentData[$tiId] = count($members);
    }

    $rangeJson  = htmlspecialchars(json_encode($rangeGroups), ENT_QUOTES, 'UTF-8');
    $enrollJson = htmlspecialchars(json_encode($enrollmentData), ENT_QUOTES, 'UTF-8');

    $isFav = isset($favoritedCourseIds[(int)$cour_id]);
  ?>

  <div class="col-12 col-md-6 col-lg-4 course-item" data-open="<?= $hasOpenSlots ? '1' : '0' ?>">
    <div class="card course-card h-100">
      <div class="course-media">
        <img src="<?= htmlspecialchars($imagePath) ?>" class="card-img-top"
             alt="<?= htmlspecialchars($info['cour_name']) ?>"
             onerror="this.onerror=null;this.src='images/default.jpg';">

        <!-- ✅ 收藏 icon -->
        <button type="button"
                class="fav-btn <?= $isFav ? 'is-fav' : '' ?>"
                aria-label="收藏課程"
                title="<?= $isFav ? '取消收藏' : '加入收藏' ?>"
                onclick="toggleFavorite(<?= (int)$cour_id ?>, this)">
          <i class="<?= $isFav ? 'fa-solid fa-heart' : 'fa-regular fa-heart' ?>"></i>
        </button>
      </div>

      <div class="card-body d-flex flex-column">
        <h5 class="card-title"><?= htmlspecialchars($info['cour_name']) ?></h5>
        <div class="course-desc mb-2"><?= nl2br(htmlspecialchars($info['cour_content'])) ?></div>
        <div class="price">價格：<?= intval($info['cour_price']) ?> 元</div>
        <div class="enrollment-count-dynamic" id="enrollment-<?= $cour_id ?>" style="color: #dc3545; font-weight: bold; margin-top: 8px; min-height: 24px;">
        </div>

        <?php if (!$hasOpenSlots): ?>
          <div class="pill-note my-2">尚未開放選擇時段，敬請期待。</div>
          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="openCourseDetail(<?= $cour_id ?>)">查看</button>
            <button class="btn btn-disabled-like" disabled>暫不可報名</button>
          </div>
        <?php else: ?>
          <div class="section-wrap mt-2">
            <label class="form-label mb-1" for="<?= $selectRangeId ?>">選擇日期區間與老師</label>
            <select class="form-select mb-2"
                    id="<?= $selectRangeId ?>"
                    onchange="updateTimeSelect('<?= $selectRangeId ?>','<?= $selectTimeId ?>', <?= $rangeJson ?>, <?= $enrollJson ?>, <?= $cour_id ?>)">
              <option value="">請選擇日期區間與老師</option>
              <?php foreach ($rangeGroups as $idx => $group):
                $teachers = [];
                foreach ($group['items'] as $it) {
                  $key = isset($it['tea_id']) && $it['tea_id'] !== null ? (string)$it['tea_id'] : ($it['tea_name'] ?? '');
                  if (!isset($teachers[$key])) $teachers[$key] = $it['tea_name'] ?? '未指定';
                }
                foreach ($teachers as $tkey => $tname):
              ?>
                <option value="<?= htmlspecialchars($idx . '|' . rawurlencode($tkey)) ?>" data-group="<?= $idx ?>" data-tea="<?= htmlspecialchars($tkey) ?>">
                  <?= htmlspecialchars($group['start_date']) ?><?= ($group['start_date'] != $group['end_date']) ? (' ~ ' . htmlspecialchars($group['end_date'])) : '' ?>
                  (<?= htmlspecialchars($tname) ?>)
                </option>
              <?php endforeach; endforeach; ?>
            </select>

            <label class="form-label mb-1" for="<?= $selectTimeId ?>">選擇時間</label>
            <select class="form-select" id="<?= $selectTimeId ?>" disabled>
              <option value="">請先選擇日期區間與老師</option>
            </select>

            <div class="mt-3 d-flex gap-2">
              <button class="btn btn-outline-secondary" onclick="openCourseDetail(<?= $cour_id ?>)">查看</button>
              <button class="btn btn-primary" id="btn-add-<?= $cour_id ?>"
                      onclick='selectCourse("<?= $selectTimeId ?>", <?= htmlspecialchars(json_encode($times), ENT_QUOTES, "UTF-8") ?>, "<?= htmlspecialchars($imagePath, ENT_QUOTES) ?>")'>
                加入購物車
              </button>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- 課程詳細 Modal（你原本保留不動） -->
<div class="modal fade" id="courseDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="detail-kv">課程詳細資訊</div>
      <div class="p-3">
        <div class="detail-row"><span class="detail-label">課程名稱：</span><span id="d_name"></span></div>
        <div class="detail-row"><span class="detail-label">價格：</span><span id="d_price"></span></div>
        <div class="detail-row"><span class="detail-label">總堂數：</span><span id="d_total_sessions"></span></div>
        <div class="detail-row"><span class="detail-label">人數上限：</span><span id="d_total_people"></span></div>
        <div class="detail-row detail-body">
          <div class="detail-label">課程介紹：</div>
          <div id="d_content"></div>
        </div>
        <div class="detail-row detail-body">
          <div class="detail-label">需求或條件：</div>
          <div id="d_requirements"></div>
        </div>

        <div class="detail-row detail-body">
          <div class="detail-label">課程堂次主題：</div>
          <div id="d_sessions"><div class="text-muted">載入中...</div></div>
        </div>

        <div class="detail-row">
          <div class="detail-label">課程時間：</div>
          <div id="d_times_cards" class="time-cards-wrap"></div>
        </div>

        <div class="p-3 text-end">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
/* ---- 前端資料 ---- */
const COURSES_DATA = <?= json_encode($clientCourses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const IS_LOGGED_IN = <?= $is_logged_in ? 'true' : 'false' ?>;

/* ✅ 收藏 API 路徑（與此檔同層：favorite_api.php） */
const FAVORITE_API = 'favorite_api.php';

/* ---- 共同工具 ---- */
const WEEK_MAP = {'1':'一','2':'二','3':'三','4':'四','5':'五','6':'六','7':'日'};
function trimSec(t){ return (t || '').replace(/:00$/, ''); }
function ymdToYMD(ymd){ return (ymd||'').replace(/-/g,'/'); }

/* ✅ 若你有 navbar_modal.php 的 #loginModal，這裡會自動叫出來 */
function showLoginModalIfAny(){
  const modalEl = document.getElementById('loginModal');
  if (!modalEl) return false;
  if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).show();
  else modalEl.style.display = 'block';
  return true;
}

/* ✅ 收藏按鈕 UI */
function setFavUI(btn, isFav){
  if (!btn) return;
  btn.classList.toggle('is-fav', !!isFav);
  btn.title = isFav ? '取消收藏' : '加入收藏';
  const icon = btn.querySelector('i');
  if (icon) {
    icon.className = isFav ? 'fa-solid fa-heart' : 'fa-regular fa-heart';
  }
}

/* ✅ 收藏切換（成功後同步更新右上小視窗的收藏數字 #miniFavCount） */
async function toggleFavorite(courId, btn){
  if (!IS_LOGGED_IN) {
    if (!showLoginModalIfAny()) alert('請先登入會員以使用收藏功能。');
    return;
  }

  if (btn) btn.disabled = true;

  try{
    const r = await fetch(FAVORITE_API, {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ action:'toggle', cour_id: courId })
    });

    if (r.status === 401) {
      if (!showLoginModalIfAny()) alert('請先登入會員以使用收藏功能。');
      return;
    }

    const data = await r.json();
    if (!data || data.success !== true) {
      alert((data && data.message) ? data.message : '收藏失敗');
      return;
    }

    setFavUI(btn, !!data.favorited);

    /* ✅ 即時更新小視窗「收藏課程」數字 */
    const favEl = document.getElementById('miniFavCount');
    if (favEl && typeof data.fav_count !== 'undefined') {
      favEl.textContent = String(data.fav_count);
    }

  } catch(e){
    console.error(e);
    alert('系統錯誤，請稍後再試');
  } finally {
    if (btn) btn.disabled = false;
  }
}

/* ---- 篩選切換 ---- */
(function initFilter(){
  const buttons = document.querySelectorAll('.filter-bar [data-filter]');
  const items   = document.querySelectorAll('#courseGrid .course-item');
  function applyFilter(type){
    items.forEach(el => {
      const isOpen = el.getAttribute('data-open') === '1';
      let show = true;
      if (type === 'open')   show = isOpen;
      if (type === 'closed') show = !isOpen;
      el.classList.toggle('d-none', !show);
    });
  }
  buttons.forEach(btn => {
    btn.addEventListener('click', () => {
      buttons.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      applyFilter(btn.getAttribute('data-filter'));
    });
  });
})();

/* ---- 依「日期區間+老師」選項填入時間選單 ---- */
function updateTimeSelect(rangeSelectId, timeSelectId, rangeGroups, enrollmentData, courId) {
  var sel = document.getElementById(rangeSelectId);
  var val = sel ? sel.value : '';
  var timeSelect = document.getElementById(timeSelectId);
  var enrollDiv = document.getElementById('enrollment-' + courId);
  timeSelect.innerHTML = '';
  if (!val) {
    timeSelect.disabled = true;
    var opt = document.createElement('option'); opt.value = ''; opt.textContent = '請先選擇日期區間與老師'; timeSelect.appendChild(opt);
    if (enrollDiv) enrollDiv.innerHTML = '';
    return;
  }

  var parts = val.split('|');
  var gidx = parts[0];
  var tkey = parts.slice(1).join('|');
  try { tkey = decodeURIComponent(tkey); } catch(e){}

  var items = (rangeGroups[gidx] && rangeGroups[gidx].items) ? rangeGroups[gidx].items : [];
  var uniqueTimes = {};
  items.forEach(function(option) {
    var optTid = (option.tea_id !== undefined && option.tea_id !== null) ? String(option.tea_id) : String(option.tea_name || '');
    if (String(optTid) !== String(tkey)) return;
    var key = option.course_ti_start_time + '-' + option.course_ti_end_time;
    if (!uniqueTimes[key]) uniqueTimes[key] = option;
  });

  var keys = Object.keys(uniqueTimes);
  if (!keys.length) {
    timeSelect.disabled = true;
    var opt = document.createElement('option'); opt.value = ''; opt.textContent = '無可選時段'; timeSelect.appendChild(opt);
    return;
  }

  timeSelect.disabled = false;
  var emptyOpt = document.createElement('option');
  emptyOpt.value = '';
  emptyOpt.textContent = '請選擇時間';
  timeSelect.appendChild(emptyOpt);

  var totalEnrolled = 0;
  keys.forEach(function(k){
    var option = uniqueTimes[k];
    var weekText = WEEK_MAP[option.course_ti_week] || '';
    var start = (option.course_ti_start_time || '').slice(0,5);
    var end = (option.course_ti_end_time || '').slice(0,5);
    var opt = document.createElement('option');
    opt.value = option.course_ti_id;
    opt.textContent = weekText + ' ' + start + '–' + end;
    timeSelect.appendChild(opt);

    if (enrollmentData && enrollmentData[option.course_ti_id]) {
      totalEnrolled += enrollmentData[option.course_ti_id];
    }
  });

  if (enrollDiv) {
    enrollDiv.innerHTML = '目前上課人數：<span style="font-size:18px">' + totalEnrolled + '</span> 人';
  }
}

/* ---- 加入購物車（你原本保留） ---- */
function selectCourse(selectTimeId, groupData, imagePath) {
  const timeSelect = document.getElementById(selectTimeId);
  if (!timeSelect || timeSelect.value === '') {
    alert('請先選擇日期區間與時間！');
    return;
  }

  const selectedId = timeSelect.value;

  let flat = [];
  if (Array.isArray(groupData)) {
    groupData.forEach(g => {
      if (g && Array.isArray(g.items)) g.items.forEach(it => flat.push(it));
      else if (g && g.course_ti_id) flat.push(g);
    });
  }

  const selected = flat.find(c => String(c.course_ti_id) === String(selectedId));
  if (!selected) {
    alert('找不到所選課程時段，請重新選擇。');
    return;
  }

  const courId = selected.cour_id || null;

  if (courId && window.memId) {
    const courseTiId = selected.course_ti_id || '';
    const checkUrl =
      'check_course_can_add.php?cour_id=' + courId +
      '&mem_id=' + window.memId +
      (courseTiId ? '&course_ti_id=' + courseTiId : '');

    fetch(checkUrl)
      .then(r => r.json())
      .then(data => {
        if (!data || data.allowed !== true) {
          alert(data && data.reason ? data.reason : '目前不可加入購物車');
          return;
        }

        addItem(
          selected.cour_name || '',
          selected.cour_price || 0,
          imagePath,
          courId,
          null
        );
      })
      .catch(err => {
        console.error('檢查失敗:', err);
        alert('系統錯誤，請稍後再試。');
      });

    return;
  }

  alert('資料不完整，無法加入購物車');
}

function addItem(name, price, imagePath, courseId, earliestDate) {
  if (!IS_LOGGED_IN) {
    if (!showLoginModalIfAny()) alert('請先登入會員以加入購物車。');
    return;
  }
  console.log("新增課程：", name, price, imagePath);
  alert(`已將課程「${name}」(${price} 元) 加入購物車！`);
}

/* ---- 詳情 Modal（你原本保留） ---- */
function groupTimesForCards(times){
  if(!Array.isArray(times) || !times.length) return [];
  const bucket = {};
  times.forEach(t=>{
    const key = [t.teacher||'未指定', t.place||'未設定', (t.start||'').slice(0,5), (t.end||'').slice(0,5)].join('|');
    if(!bucket[key]){
      bucket[key] = { teacher: t.teacher||'未指定', place: t.place||'未設定', start:(t.start||'').slice(0,5), end:(t.end||'').slice(0,5), dates:[] };
    }
    bucket[key].dates.push({ id:t.id, date:t.date });
  });
  return Object.values(bucket).map(g=>{
    g.dates.sort((a,b)=> (a.id||0)-(b.id||0));
    const periodText = g.dates.length>1 ? `${ymdToYMD(g.dates[0].date)} ~ ${ymdToYMD(g.dates[g.dates.length-1].date)}` : ymdToYMD(g.dates[0].date);
    const dateListArr = g.dates.map(d=>{
      const dt = new Date(d.date);
      const w = dt.getDay()===0?7:dt.getDay();
      return `${ymdToYMD(d.date)}(${WEEK_MAP[String(w)]||''})`;
    });
    return { period:periodText, weekday:'', count:g.dates.length, time:`${g.start} ~ ${g.end}`, place:g.place, teacher:g.teacher, dateList:dateListArr.join('、') };
  });
}
function renderTimeCards(groups){
  if(!groups.length) return '<div class="text-muted">尚未設定課程堂數</div>';
  return groups.map(g=>`
    <div class="time-card">
      <div class="time-meta">
        <div class="rowline"><span class="label">🕓 課程期間</span><span>${g.period}</span></div>
        <div class="rowline"><span class="label">⏰ 課程時間</span><span>${g.time}</span></div>
        <div class="rowline"><span class="label">🏫 地點</span><span>${g.place}</span></div>
        <div class="rowline"><span class="label">👩‍🏫 老師</span><span>${g.teacher}</span></div>
      </div>
      <div class="time-dates">
        <div class="ttl">上課日期：</div>
        <div>${g.dateList}</div>
      </div>
    </div>
  `).join('');
}

function openCourseDetail(courId){
  const data = COURSES_DATA[courId];
  if (!data) return;

  document.getElementById('d_name').textContent = data.name || '';
  document.getElementById('d_price').textContent = 'NT$ ' + (data.price || 0);
  document.getElementById('d_total_sessions').textContent = (data.total_sessions || 0) + ' 堂';
  document.getElementById('d_total_people').textContent = (data.total_people || 0) + ' 人';
  document.getElementById('d_content').innerHTML = (data.content || '—').replace(/\n/g, '<br>');
  document.getElementById('d_requirements').innerHTML = (data.requirements || '—').replace(/\n/g, '<br>');

  const wrap = document.getElementById('d_times_cards');
  const groups = groupTimesForCards(data.times || []);
  wrap.innerHTML = renderTimeCards(groups);

  var modalEl = document.getElementById('courseDetailModal');
  var sessWrap = modalEl ? modalEl.querySelector('#d_sessions') : null;
  if (sessWrap) {
    sessWrap.innerHTML = '<div class="text-muted">載入中...</div>';
    fetch('get_course_sessions.php?cour_id=' + encodeURIComponent(courId))
      .then(r => r.json())
      .then(list => {
        if (list && list.error) { sessWrap.innerHTML = `<div class="text-danger">${list.error}</div>`; return; }
        if (list && list.empty) { sessWrap.innerHTML = `<div class="text-muted">${list.msg || '尚無課程堂次資料'}</div>`; return; }
        if (!Array.isArray(list) || !list.length) { sessWrap.innerHTML = '<div class="text-muted">尚無課程堂次資料</div>'; return; }
        function escapeHTML(str) {
          return String(str).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m] || m));
        }
        sessWrap.innerHTML = list.map(row =>
          `<div class="mb-2"><strong>第 ${escapeHTML(row.cour_sess_session_number)} 堂課：</strong>${escapeHTML(row.cour_sess_topic)}<br><span class="text-muted">內容：${escapeHTML(row.cour_sess_content || '')}</span></div>`
        ).join('');
      })
      .catch(() => { sessWrap.innerHTML = '<div class="text-danger">載入失敗，請稍後再試</div>'; });
  }

  var modal = (window.bootstrap && bootstrap.Modal)
    ? bootstrap.Modal.getOrCreateInstance(modalEl)
    : new (function(){ this.show = ()=> modalEl.style.display='block'; this.hide = ()=> modalEl.style.display='none'; })();
  modal.show();
}
</script>

<?php
$modalPath = __DIR__ . '/navbar_modal.php';
if (file_exists($modalPath)) {
  include_once $modalPath;
}
?>
