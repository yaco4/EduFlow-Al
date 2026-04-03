<?php
session_start();
date_default_timezone_set('Asia/Taipei');
require_once __DIR__ . '/db_connect.php';

if (!isset($_SESSION["login"])) { header("Location: login.php"); exit(); }
$mem_id = (int)($_SESSION["login"]["mem_id"] ?? 0);
if ($mem_id <= 0) { header("Location: login.php"); exit(); }

$start_date    = $_GET["start_date"] ?? '';
$end_date      = $_GET["end_date"] ?? '';
$filter_course = $_GET["cour_id"] ?? '';
$export_csv    = isset($_GET["export_csv"]);

/* ========= 課程清單 ========= */
$courses = [];
$cour_sql = "
  SELECT DISTINCT c.cour_id, c.cour_name
  FROM student_attendance sa
  JOIN course c ON sa.cour_id = c.cour_id
  WHERE sa.mem_id = ?
";
$stmt = $conn->prepare($cour_sql);
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $courses[] = $row;
$stmt->close();

/* ========= 老師/地點快取 ========= */
function get_extra_info_map($conn) {
  static $teachers = null;
  static $places = null;

  if ($teachers === null) {
    $teachers = [];
    $r = $conn->query("SELECT tea_id, tea_name FROM teacher");
    if ($r) while ($row = $r->fetch_assoc()) $teachers[(int)$row['tea_id']] = $row['tea_name'];
  }
  if ($places === null) {
    $places = [];
    $r = $conn->query("SELECT pla_id, pla_pace_name FROM place");
    if ($r) while ($row = $r->fetch_assoc()) $places[(int)$row['pla_id']] = $row['pla_pace_name'];
  }
  return ['teachers'=>$teachers, 'places'=>$places];
}
$map = get_extra_info_map($conn);
$teachers = $map['teachers'];
$places   = $map['places'];

function clip_text(string $s, int $max = 46): string {
  $s = trim($s);
  if ($s === '') return '';
  $s = preg_replace("/\s+/u", " ", $s);
  if (mb_strlen($s, 'UTF-8') <= $max) return $s;
  return mb_substr($s, 0, $max, 'UTF-8') . '…';
}

function parse_images(?string $raw): array {
  $raw = trim((string)$raw);
  if ($raw === '') return [];

  // JSON
  if ((str_starts_with($raw,'[') && str_ends_with($raw,']')) || (str_starts_with($raw,'{') && str_ends_with($raw,'}'))) {
    $j = json_decode($raw, true);
    if (is_array($j)) {
      $out = [];
      foreach ($j as $v) if (is_string($v) && trim($v) !== '') $out[] = trim($v);
      return array_values(array_unique($out));
    }
  }

  // 逗號/換行
  $raw = str_replace(["\r\n","\r"], "\n", $raw);
  $parts = preg_split("/[,\n]+/u", $raw) ?: [];
  $out = [];
  foreach ($parts as $p) {
    $p = trim($p);
    if ($p !== '') $out[] = $p;
  }
  return array_values(array_unique($out));
}

/* ========= 取排課 + 簽到 + 授課紀錄 ========= */
$sql_types  = "ii";
$sql_params = [$mem_id, $mem_id];

$main_sql = "
  SELECT
    ct.course_ti_date,
    ct.course_ti_start_time,
    ct.course_ti_end_time,
    ct.course_ti_id,
    ct.course_ti_week,
    ct.cour_id,
    ct.tea_id,
    ct.pla_id,
    c.cour_name,
    sa.stu_att_sign_in_time,
    tr.rec_text   AS teaching_text,
    tr.rec_images AS teaching_images
  FROM course_time ct
  JOIN course c ON ct.cour_id = c.cour_id
  LEFT JOIN student_attendance sa
    ON sa.cour_id = ct.cour_id
    AND sa.mem_id = ?
    AND DATE(sa.stu_att_sign_in_time) = ct.course_ti_date
  LEFT JOIN teaching_records tr
    ON tr.cour_id = ct.cour_id
    AND tr.rec_date = ct.course_ti_date
    AND tr.tea_id = ct.tea_id
  WHERE ct.cour_id IN (SELECT DISTINCT cour_id FROM student_attendance WHERE mem_id = ?)
";

if ($start_date) { $main_sql .= " AND ct.course_ti_date >= ?"; $sql_types .= "s"; $sql_params[] = $start_date; }
if ($end_date)   { $main_sql .= " AND ct.course_ti_date <= ?"; $sql_types .= "s"; $sql_params[] = $end_date; }
if ($filter_course) { $main_sql .= " AND ct.cour_id = ?"; $sql_types .= "i"; $sql_params[] = (int)$filter_course; }

$main_sql .= " ORDER BY ct.cour_id DESC, ct.course_ti_date ASC, ct.course_ti_start_time ASC, ct.course_ti_id ASC";

$stmt = $conn->prepare($main_sql);
$stmt->bind_param($sql_types, ...$sql_params);
$stmt->execute();
$raw_records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ========= 分組 + 統計 ========= */
$weekday_map = [1=>'一',2=>'二',3=>'三',4=>'四',5=>'五',6=>'六',7=>'日'];
$stat_data = ['出席'=>0, '遲到'=>0, '缺席'=>0];

$grouped_attendance = [];
$current_group = null;
$group_key = '';

foreach ($raw_records as $row) {
  $cour_id = (int)$row['cour_id'];
  $tea_id  = (int)$row['tea_id'];
  $pla_id  = (int)$row['pla_id'];
  $date = $row['course_ti_date'];
  $st   = $row['course_ti_start_time'];
  $et   = $row['course_ti_end_time'];

  $start_ts = strtotime($date.' '.$st);
  $now_ts = time();
  $is_future = ($start_ts > $now_ts);

  $new_key = $cour_id.'-'.$tea_id.'-'.$pla_id.'-'.$st.'-'.$et;
  if ($new_key !== $group_key) {
    if ($current_group !== null) $grouped_attendance[] = $current_group;
    $group_key = $new_key;
    $current_group = [
      'cour_id'=>$cour_id,
      'cour_name'=>$row['cour_name'],
      'start_time'=>$st,
      'end_time'=>$et,
      'teacher'=>$teachers[$tea_id] ?? '未知老師',
      'place'=>$places[$pla_id] ?? '未知地點',
      'dates'=>[],
      'records'=>[],
    ];
  }

  if (!isset($current_group['dates'][$date])) {
    $current_group['dates'][$date] = ['date'=>$date, 'week'=>(int)$row['course_ti_week']];
  }

  $sign_in_full = $row['stu_att_sign_in_time'] ?? '';
  $status = '未開始';
  $status_ui = '尚未到上課時間';
  $check_in_display = '尚未到上課時間';

  if (!$is_future) {
    if (empty($sign_in_full)) {
      $status = '缺席';
      $status_ui = '缺席';
      $check_in_display = '未簽到';
      $stat_data['缺席']++;
    } else {
      $threshold_ts = $start_ts + (15*60);
      $sign_ts = strtotime($sign_in_full);
      $check_in_display = date('H:i:s', $sign_ts);
      if ($sign_ts <= $threshold_ts) {
        $status = '出席';
        $status_ui = '完成';
        $stat_data['出席']++;
      } else {
        $status = '遲到';
        $status_ui = '完成';
        $stat_data['遲到']++;
      }
    }
  }

  $teaching_text = trim((string)($row['teaching_text'] ?? ''));
  $images = parse_images($row['teaching_images'] ?? '');

  $current_group['records'][] = [
    'date'=>$date,
    'week'=>(int)$row['course_ti_week'],
    'start_time'=>$st,
    'end_time'=>$et,
    'is_future'=>$is_future,
    'check_in'=>$check_in_display,
    'status'=>$status,
    'status_ui'=>$status_ui,
    'teaching_text'=>$teaching_text,
    'images'=>$images,
  ];
}
if ($current_group !== null) $grouped_attendance[] = $current_group;

/* ========= 摘要 + 堂次 ========= */
foreach ($grouped_attendance as $i => $g) {
  $all_dates = array_values($g['dates']);
  usort($all_dates, fn($a,$b)=>strcmp($a['date'],$b['date']));
  $first = $all_dates[0]['date'] ?? null;
  $last  = end($all_dates)['date'] ?? null;

  $grouped_attendance[$i]['period'] = ($first && $last)
    ? date('Y/m/d', strtotime($first)).' – '.date('Y/m/d', strtotime($last))
    : 'N/A';

  $weeks = array_unique(array_column($all_dates, 'week'));
  sort($weeks);
  $weeks_str = '每週'.implode('、', array_map(fn($w)=>$weekday_map[$w] ?? (string)$w, $weeks));
  $grouped_attendance[$i]['class_info'] = $weeks_str.'，共 '.count($all_dates).' 堂';

  usort($grouped_attendance[$i]['records'], fn($a,$b)=>strcmp($a['date'],$b['date']));
  foreach ($grouped_attendance[$i]['records'] as $idx => $rec) {
    $grouped_attendance[$i]['records'][$idx]['lesson_no'] = $idx + 1;
  }
}

/* ========= CSV ========= */
if ($export_csv) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=attendance_export.csv');
  $out = fopen("php://output","w");
  fwrite($out, chr(239).chr(187).chr(191));
  fputcsv($out, ['課程名稱','堂次','日期','上課時間','下課時間','簽到時間','狀態','授課紀錄']);
  foreach ($grouped_attendance as $g) {
    foreach ($g['records'] as $r) {
      if ($r['is_future']) continue;
      fputcsv($out, [
        $g['cour_name'],
        '第'.$r['lesson_no'].'堂',
        $r['date'],
        date('H:i', strtotime($r['start_time'])),
        date('H:i', strtotime($r['end_time'])),
        $r['check_in'],
        $r['status'],
        $r['teaching_text'],
      ]);
    }
  }
  fclose($out);
  exit();
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>到課紀錄</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>

  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="attendance_record.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<!-- ✅ Hero：置中、無背景框 -->
<div class="ar-hero">
  <div class="ar-hero-inner">
    <div class="ar-title">
      <i class="bi bi-check2-circle"></i>
      <div>
        <div class="h1">到課紀錄</div>
        <div class="h2">查詢、匯出或查看每堂課的授課紀錄與圖片</div>
      </div>
    </div>
  </div>
</div>

<div class="container ar-shell">

  <!-- 篩選 -->
  <div class="ar-card ar-card--filter">
    <form method="get" class="ar-filter">
      <div class="ar-field">
        <div class="lbl">起始日</div>
        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
      </div>

      <div class="ar-field">
        <div class="lbl">結束日</div>
        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
      </div>

      <div class="ar-field">
        <div class="lbl">課程</div>
        <select name="cour_id">
          <option value="">全部課程</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= (int)$c['cour_id'] ?>" <?= ((string)$filter_course === (string)$c['cour_id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($c['cour_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="ar-actions">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-search"></i> 查詢
        </button>
        <button type="submit" name="export_csv" value="1" class="btn btn-outline-success">
          <i class="bi bi-download"></i> 匯出 CSV
        </button>
      </div>
    </form>
  </div>

  <!-- 統計 -->
  <div class="ar-card ar-card--stats">
    <div class="ar-card-hd">
      <div class="ar-card-title">
        <i class="bi bi-bar-chart-line"></i> 統計結果
      </div>
      <div class="ar-card-sub">（僅統計已到上課時間的堂次）</div>
    </div>

    <div class="ar-stats">
      <div class="ar-stat ok">
        <div class="k">出席</div>
        <div class="v"><?= (int)$stat_data['出席'] ?></div>
      </div>
      <div class="ar-stat late">
        <div class="k">遲到</div>
        <div class="v"><?= (int)$stat_data['遲到'] ?></div>
      </div>
      <div class="ar-stat absent">
        <div class="k">缺席</div>
        <div class="v"><?= (int)$stat_data['缺席'] ?></div>
      </div>
    </div>
  </div>

  <?php if (empty($grouped_attendance)): ?>
    <div class="alert alert-info text-center mt-4">
      <i class="bi bi-info-circle"></i> 查無符合條件的課程紀錄。
    </div>
  <?php else: ?>

    <?php foreach ($grouped_attendance as $group): ?>
      <?php
        $collapseId = 'col_' . md5($group['cour_id'].$group['start_time'].$group['end_time'].$group['teacher'].$group['place']);
      ?>
      <section class="ar-course">
        <div class="ar-card ar-card--course">

          <div class="ar-course-head">
            <div class="ar-course-name">
              <?= htmlspecialchars($group['cour_name']) ?>
              <span class="ar-course-range"><?= htmlspecialchars(str_replace(' – ', ' ～ ', $group['period'])) ?></span>
            </div>

            <button class="btn ar-pill" type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#<?= $collapseId ?>"
                    aria-expanded="true">
              <i class="bi bi-sliders2"></i> 展開/收合
            </button>
          </div>

          <div class="ar-course-meta">
            <div class="m"><i class="bi bi-calendar2-week"></i> 上課日：<?= htmlspecialchars($group['class_info']) ?></div>
            <div class="m"><i class="bi bi-clock"></i> 課程時間：<?= date('H:i', strtotime($group['start_time'])) ?> – <?= date('H:i', strtotime($group['end_time'])) ?></div>
            <div class="m"><i class="bi bi-geo-alt"></i> 地點：<?= htmlspecialchars($group['place']) ?></div>
            <div class="m"><i class="bi bi-person-video3"></i> 老師：<?= htmlspecialchars($group['teacher']) ?></div>
          </div>

          <div class="collapse show" id="<?= $collapseId ?>">
            <div class="ar-table-wrap">
              <table class="table ar-table mb-0">
                <thead>
                  <tr>
                    <th style="width: 26%;">周次</th>
                    <th>授課紀錄</th>
                    <th style="width: 18%;">簽到時間</th>
                    <th style="width: 18%;">狀態</th>
                  </tr>
                </thead>
                <tbody>

                <?php foreach ($group['records'] as $r): ?>
                  <?php
                    $weekday = $weekday_map[$r['week']] ?? '';
                    $lessonText = '第'.$r['lesson_no'].'堂（'.$r['date'].'）';

                    $statusClass = 'upcoming';
                    $icon = 'hourglass-split';
                    if ($r['status'] === '缺席') { $statusClass='absent'; $icon='x-circle-fill'; }
                    elseif ($r['status'] === '遲到') { $statusClass='late'; $icon='exclamation-circle-fill'; }
                    elseif ($r['status'] === '出席') { $statusClass='ok'; $icon='check-circle-fill'; }

                    $fullText  = $r['teaching_text'] ?? '';
                    $shortText = clip_text($fullText, 46);
                    $imgCount  = is_array($r['images']) ? count($r['images']) : 0;

                    $modalId = 'recModal_' . md5($group['cour_id'].'|'.$group['teacher'].'|'.$r['date'].'|'.$r['lesson_no']);
                    $carouselId = 'car_' . $modalId;
                  ?>
                  <tr class="<?= $r['is_future'] ? 'row-upcoming' : '' ?>">
                    <td class="text-start">
                      <div class="ar-week">
                        <div class="t1"><?= htmlspecialchars($lessonText) ?></div>
                        <div class="t2">（<?= htmlspecialchars($weekday) ?>）</div>
                      </div>
                    </td>

                    <td class="text-start">
                      <?php if (trim($fullText) === '' && $imgCount === 0): ?>
                        <span class="ar-empty">尚未填寫</span>
                      <?php else: ?>
                        <button type="button"
                                class="ar-open"
                                data-bs-toggle="modal"
                                data-bs-target="#<?= $modalId ?>">
                          <div class="ar-open-main">
                            <?= htmlspecialchars($shortText !== '' ? $shortText : '查看授課紀錄') ?>
                          </div>
                          <div class="ar-open-sub">
                            <i class="bi bi-box-arrow-up-right"></i>
                            查看全文
                            <?php if ($imgCount > 0): ?>
                              <span class="ar-badge"><?= $imgCount ?> 張照片</span>
                            <?php endif; ?>
                          </div>
                        </button>
                      <?php endif; ?>
                    </td>

                    <td><?= htmlspecialchars($r['check_in']) ?></td>

                    <td>
                      <div class="ar-status <?= $statusClass ?>">
                        <i class="bi bi-<?= $icon ?>"></i>
                        <span><?= htmlspecialchars($r['status_ui']) ?></span>

                        <?php if ($r['status'] === '缺席'): ?>
                          <a href="#" class="ar-makeup"
                             data-date="<?= htmlspecialchars($r['date']) ?>"
                             data-cour="<?= htmlspecialchars($group['cour_name']) ?>">
                            進行預約補課
                          </a>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>

                  <!-- Modal：全文 + 圖片輪播 -->
                  <?php if (trim($fullText) !== '' || $imgCount > 0): ?>
                  <div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable">
                      <div class="modal-content ar-modal">

                        <div class="modal-header">
                          <div class="ar-modal-title">
                            <div class="a"><?= htmlspecialchars($group['cour_name']) ?></div>
                            <div class="b">
                              <?= htmlspecialchars('第'.$r['lesson_no'].'堂 · '.$r['date'].'（'.$weekday.'）') ?>
                              <span class="dot">•</span><?= htmlspecialchars($group['teacher']) ?>
                              <span class="dot">•</span><?= htmlspecialchars($group['place']) ?>
                            </div>
                          </div>
                          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">

                          <?php if ($imgCount > 0): ?>
                            <div id="<?= $carouselId ?>" class="carousel slide ar-carousel" data-bs-ride="carousel">
                              <div class="carousel-inner">
                                <?php foreach ($r['images'] as $idx => $imgPath): ?>
                                  <div class="carousel-item <?= $idx===0 ? 'active':'' ?>">
                                    <img src="<?= htmlspecialchars($imgPath) ?>" class="d-block w-100 ar-img" alt="rec">
                                  </div>
                                <?php endforeach; ?>
                              </div>

                              <?php if ($imgCount > 1): ?>
                                <button class="carousel-control-prev" type="button" data-bs-target="#<?= $carouselId ?>" data-bs-slide="prev">
                                  <span class="carousel-control-prev-icon"></span>
                                  <span class="visually-hidden">Previous</span>
                                </button>
                                <button class="carousel-control-next" type="button" data-bs-target="#<?= $carouselId ?>" data-bs-slide="next">
                                  <span class="carousel-control-next-icon"></span>
                                  <span class="visually-hidden">Next</span>
                                </button>
                              <?php endif; ?>
                            </div>
                          <?php endif; ?>

                          <div class="ar-block">
                            <div class="hd"><i class="bi bi-journal-text"></i> 授課紀錄</div>
                            <?php if (trim($fullText) === ''): ?>
                              <div class="empty">此堂尚未填寫授課紀錄。</div>
                            <?php else: ?>
                              <div class="txt"><?= nl2br(htmlspecialchars($fullText)) ?></div>
                            <?php endif; ?>
                          </div>

                        </div>

                        <div class="modal-footer">
                          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
                        </div>

                      </div>
                    </div>
                  </div>
                  <?php endif; ?>

                <?php endforeach; ?>

                </tbody>
              </table>
            </div>
          </div>

        </div>
      </section>
    <?php endforeach; ?>

  <?php endif; ?>
</div>

<?php include 'footer.php'; ?>

<script>
document.addEventListener('click', function(e){
  const btn = e.target.closest('.ar-makeup');
  if(!btn) return;
  e.preventDefault();
  const cour = btn.dataset.cour || '';
  const date = btn.dataset.date || '';
  alert(`補課預約（示意）\n課程：${cour}\n缺席日期：${date}`);
});
</script>

</body>
</html>
