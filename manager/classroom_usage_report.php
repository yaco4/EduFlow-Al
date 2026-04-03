<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('view_classroom_usage');
?>

<?php 
require_once("db_connect.php");

// 若尚未設定編碼，可以補上
if ($conn instanceof mysqli) {
    $conn->set_charset("utf8mb4");
}

$month = $_GET['month'] ?? date('Y-m');
$year = date('Y', strtotime($month));
$month_num = date('m', strtotime($month));
$filter_state = $_GET['state'] ?? 'all';

/* ===== 計算每個星期幾在當月出現幾次 ===== */
function countWeekdayOccurrences($year, $month) {
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $counts = array_fill(1, 7, 0);
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $weekDay = date('N', strtotime("$year-$month-$day"));
        $counts[(int)$weekDay]++;
    }
    return $counts;
}

$weekdayCounts = countWeekdayOccurrences($year, $month_num);

/* ===== 教室基本資料 ===== */
$sql_places = "SELECT pla_id, pla_pace_name, pla_state FROM place";
$res_places = $conn->query($sql_places);
$classrooms = [];

if ($res_places) {
    while ($row = $res_places->fetch_assoc()) {
        $state = (int)$row['pla_state'];

        if ($filter_state !== 'all' && (string)$state !== $filter_state) continue;

        $classrooms[$row['pla_id']] = [
            'name'       => $row['pla_pace_name'],
            'state'      => $state,
            'used_hours' => 0
        ];
    }
}

/* ===== 課程時段資料 ===== */
$sql_time = "SELECT pla_id, course_ti_week, course_ti_start_time, course_ti_end_time FROM course_time";
$res_time = $conn->query($sql_time);

if ($res_time) {
    while ($row = $res_time->fetch_assoc()) {
        $pla_id = $row['pla_id'];
        if (!isset($classrooms[$pla_id])) continue;

        $weeks = explode(',', $row['course_ti_week']);
        $start = strtotime($row['course_ti_start_time']);
        $end   = strtotime($row['course_ti_end_time']);
        $duration = max(0, ($end - $start) / 3600);  // 單次時段小時數

        foreach ($weeks as $w) {
            $weekday = (int)$w;
            $countThisMonth = isset($weekdayCounts[$weekday]) ? $weekdayCounts[$weekday] : 0;

            $classrooms[$pla_id]['used_hours'] += $duration * $countThisMonth;
        }
    }
}

/* ===== 使用率計算 ===== */
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month_num, $year);

/* ⭐ 最推薦寫法：依教室實際開放時間設定每日最大可用時數 */
// 你可以自由修改，例如 10 / 12 / 14 小時
$max_daily_hours = 12;

$max_hours_per_month = $daysInMonth * $max_daily_hours;

foreach ($classrooms as &$room) {

    /* 平均每日使用時數 */
    $room['avg_daily_hours'] = $daysInMonth > 0
        ? round($room['used_hours'] / $daysInMonth, 2)
        : 0;

    /* 使用率（加入 0～100% 限制） */
    if ($max_hours_per_month > 0) {
        $rate = ($room['used_hours'] / $max_hours_per_month) * 100;
    } else {
        $rate = 0;
    }

    $rate = min(100, max(0, $rate));
    $room['usage_rate'] = round($rate, 2);
}
unset($room);

/* ===== 排序：使用率由高到低 ===== */
// 移除箭頭函式，改成傳統匿名函式，避免 PHP 7.3 以下錯誤
usort($classrooms, function($a, $b) {
    if ($a['usage_rate'] == $b['usage_rate']) return 0;
    return ($a['usage_rate'] < $b['usage_rate']) ? 1 : -1;
});

$labels_json = json_encode(array_column($classrooms, 'name'), JSON_UNESCAPED_UNICODE);
$data_json   = json_encode(array_column($classrooms, 'usage_rate'), JSON_UNESCAPED_UNICODE);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>教室使用率明細</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="classroom_usage.css">
</head>
<body class="p-4">
  <div class="container">
    <?php include 'sidebar.php'; ?>
    <div id="content">
    <?php include 'navbar.php'; ?>

    <h2 class="mb-4">🏫 教室使用率明細（<?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?>）</h2>

    <form class="mb-3 row" method="get">
      <div class="col-md-3">
        <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-3">
        <select name="state" class="form-select">
          <option value="all" <?= $filter_state === 'all' ? 'selected' : '' ?>>全部狀態</option>
          <option value="0" <?= $filter_state === '0' ? 'selected' : '' ?>>🟢 可借用</option>
          <option value="1" <?= $filter_state === '1' ? 'selected' : '' ?>>🟡 維修中</option>
          <option value="2" <?= $filter_state === '2' ? 'selected' : '' ?>>🔴 使用中</option>
        </select>
      </div>
      <div class="col-md-3">
        <input type="text" id="searchBox" class="form-control" placeholder="🔍 搜尋教室名稱...">
      </div>
      <div class="col-md-3">
        <button class="btn btn-primary">查詢</button>
      </div>

      <!-- 第二列按鈕 -->
      <div class="w-100"></div>
      <div class="col-12">
        <div class="d-flex align-items-center gap-2 mt-2 justify-content-start flex-nowrap btn-row" style="overflow-x:auto;">
          <button class="btn btn-success" type="button" onclick="exportTable()">📥 匯出表格</button>
          <button type="button" id="showChartBtn" class="btn btn-primary">📊 使用率圖表</button>
          <button type="button" id="downloadChartBtn" class="btn btn-warning">⬇️ 下載圖表</button>
          <button type="button" id="downloadDataBtn" class="btn btn-secondary">⬇️ 匯出CSV</button>
        </div>
      </div>
    </form>

    <div class="row mt-4">

      <!-- 表格 -->
      <div id="tableCol" class="col-12 mb-3">
        <div class="card shadow-sm rounded p-3 h-100">
          <h5 class="card-title mb-3">📋 使用率明細表</h5>
          <div class="table-responsive">
            <table class="table table-bordered" id="usageTable">
              <thead class="table-dark">
                <tr>
                  <th>教室名稱</th>
                  <th>狀態</th>
                  <th>實際使用時數</th>
                  <th>理論可用時數</th>
                  <th>使用率</th>
                  <th>平均每日使用</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($classrooms as $c): ?>
                  <?php 
                    // 將 match 改成傳統 switch，提高版本相容性
                    $stateTxt = '❓ 未知';
                    switch ($c['state']) {
                        case 0:
                            $stateTxt = '🟢 可借用';
                            break;
                        case 1:
                            $stateTxt = '🟡 維修中';
                            break;
                        case 2:
                            $stateTxt = '🔴 使用中';
                            break;
                    }
                  ?>
                  <tr class="classroom-row" data-name="<?= strtolower(htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8')) ?>">
                    <td><?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $stateTxt ?></td>
                    <td><?= round($c['used_hours'], 1) ?> 小時</td>
                    <td><?= $max_hours_per_month ?> 小時</td>
                    <td><?= $c['usage_rate'] ?>%</td>
                    <td><?= $c['avg_daily_hours'] ?> 小時</td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- 圖表 -->
      <div id="chartCol" class="col-12 col-lg-6 mb-3 d-none">
        <div id="chartCard" class="card shadow-sm rounded p-3 h-100">
          <h5 class="card-title mb-3">📊 使用率圖表</h5>
          <div id="chartContainer" style="min-height:320px; display:flex; align-items:center; justify-content:center;">
            <canvas id="rateChart" height="300" style="width:100%; max-width:100%; background-color:white;"></canvas>
          </div>

          <script type="application/json" data-chart="labels"><?= $labels_json ?></script>
          <script type="application/json" data-chart="data"><?= $data_json ?></script>

        </div>
      </div>

    </div>
  </div>

  <?php include 'footer.php'; ?>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.17.0/xlsx.full.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="classroom_usage.js"></script>

</body>
</html>
