<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('view_teacher_value');

require_once 'db_config.php'; // 應提供 $conn (mysqli)

// 1) 月份參數與期間
$selected_month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}\-(0[1-9]|1[0-2])$/', $selected_month)) {
    $selected_month = date('Y-m');
}
$start_date = $selected_month . "-01";
$end_date   = date("Y-m-t", strtotime($start_date));
$start_dt   = $start_date . " 00:00:00";
$end_dt     = $end_date   . " 23:59:59";

// 篩選：老師（可選）
$filter_teacher = isset($_GET['teacher_id']) && is_numeric($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : null;


// 2) 取得所有老師供下拉選單使用（不受篩選限制）
$all_teachers_rs = $conn->query("SELECT tea_id, tea_name FROM teacher ORDER BY tea_name");
if (!$all_teachers_rs) {
  die("讀取老師清單失敗：" . $conn->error);
}

// 2-1) 供計算報表使用的老師清單（若有 teacher_id 篩選則只取該老師）
$teacher_query = "SELECT tea_id, tea_name FROM teacher";
if ($filter_teacher) {
  $teacher_query .= " WHERE tea_id = {$filter_teacher}";
}
$teacher_query .= " ORDER BY tea_name";

$teacher_result = $conn->query($teacher_query);
if (!$teacher_result) {
  die("讀取老師清單失敗：" . $conn->error);
}

$teacher_data = [];

while ($row = $teacher_result->fetch_assoc()) {
    $tea_id   = (int)$row['tea_id'];
    $tea_name = $row['tea_name'];

    // 2-1) 取得該老師本月實際授課的課程(僅取啟用中課程)
    $cour_ids = [];
    $sql_cours = "
        SELECT DISTINCT ct.cour_id
        FROM course_time ct
        INNER JOIN course c ON c.cour_id = ct.cour_id AND c.cour_state = 0
        WHERE ct.tea_id = {$tea_id}
    ";
    $cour_rs = $conn->query($sql_cours);
    if ($cour_rs) {
        while ($c = $cour_rs->fetch_assoc()) {
            $cour_ids[] = (int)$c['cour_id'];
        }
    }

    $student_count = 0;
    $total_income  = 0.0;
    $total_refund  = 0.0;
    $total_hours   = 0.0;

    if (!empty($cour_ids)) {
        $cour_id_list = implode(',', $cour_ids);

        // 2-2) 學生數（報名人次，不去重）
        $sql_stu = "
            SELECT COUNT(mc.mem_id) AS student_count
            FROM member_course mc
            WHERE mc.cour_id IN ($cour_id_list)
              AND mc.m_cour_state IN (0,1,2)
        ";
        $res = $conn->query($sql_stu);
        if ($res) {
            $student_count = (int)($res->fetch_assoc()['student_count'] ?? 0);
        }

        // 2-3) 總收入（該月、入帳、有效狀態）
        $sql_income = "
            SELECT COALESCE(SUM(CAST(cf.cas_amount AS SIGNED)),0) AS total_income
            FROM cash_flow cf
            WHERE cf.cour_id IN ($cour_id_list)
              AND cf.cas_cash_flow_type = 0
              AND cf.cas_state IN (0,1)
              AND cf.cas_transaction_date_and_time BETWEEN '$start_dt' AND '$end_dt'
        ";
        $res = $conn->query($sql_income);
        if ($res) {
            $total_income = (float)($res->fetch_assoc()['total_income'] ?? 0);
        }

        // 2-4) 退費（該月）
        $sql_refund = "
            SELECT COALESCE(SUM(ref_actual_amount),0) AS refund
            FROM refund_request
            WHERE cour_id IN ($cour_id_list)
              AND ref_state = 0
              AND ref_date BETWEEN '$start_dt' AND '$end_dt'
        ";
        $res = $conn->query($sql_refund);
        if ($res) {
            $total_refund = (float)($res->fetch_assoc()['refund'] ?? 0);
        }
    }

    // 2-5) 授課時數（只計該月的課表時段）
    // 若 course_time.*_time 為 DATETIME，以下可直接套期間；若為 TIME 需另有日期欄位請依實際欄位更動
    $sql_min = "
        SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, ct.course_ti_start_time, ct.course_ti_end_time)),0) AS minutes
        FROM course_time ct
        INNER JOIN course c ON c.cour_id = ct.cour_id AND c.cour_state = 0
        WHERE ct.tea_id = {$tea_id}
          AND ct.course_ti_start_time BETWEEN '$start_dt' AND '$end_dt'
          AND ct.course_ti_end_time   BETWEEN '$start_dt' AND '$end_dt'
    ";
    $res = $conn->query($sql_min);
    $total_minutes = 0;
    if ($res) {
        $total_minutes = (int)($res->fetch_assoc()['minutes'] ?? 0);
    }
    $total_hours = $total_minutes / 60;

    // 2-6) 性價比（元/小時）
    $value_score = ($total_hours > 0)
        ? round(($total_income - $total_refund) / $total_hours, 2)
        : 0;

    $teacher_data[] = [
        'name'        => $tea_name,
        'students'    => $student_count,
        'income'      => round($total_income, 0),
        'refund'      => round($total_refund, 0),
        'hours'       => round($total_hours, 2),
        'value_score' => $value_score
    ];
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>老師性價比分析</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teacher_value.css" />
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <div class="container mt-4">
      <h2 class="mb-4">📈 老師性價比分析</h2>

      <form method="get" class="d-flex align-items-center gap-2 mb-3 flex-wrap">
        <input type="month" name="month" class="form-control w-auto" value="<?= htmlspecialchars($selected_month) ?>">

        <select name="teacher_id" class="form-select w-auto">
          <option value="" <?= $filter_teacher ? '' : 'selected' ?>>所有老師</option>
          <?php while ($t = $all_teachers_rs->fetch_assoc()): ?>
            <?php $tid = (int)$t['tea_id']; ?>
            <option value="<?= $tid ?>" <?= ($filter_teacher === $tid) ? 'selected' : '' ?>><?= htmlspecialchars($t['tea_name']) ?></option>
          <?php endwhile; ?>
        </select>

        <button type="submit" class="btn btn-primary">📅/🔎 篩選</button>
        <button type="button" class="btn btn-outline-primary" id="showChartBtn">📈 顯示圖表</button>
        <button type="button" class="btn btn-success" id="downloadChartBtn">⬇️ 下載圖表</button>
        <button type="button" class="btn btn-info" id="downloadDataBtn">⬇️ 匯出CSV</button>
      </form>

      <div class="row mt-4">
        <div id="tableCol" class="col-12 mb-3">
          <div class="card shadow-sm rounded p-3 h-100">
            <h5 class="card-title mb-3">📋 性價比資料表</h5>
            <div class="table-responsive">
              <table class="table table-bordered table-striped">
                <thead class="table-dark">
                  <tr>
                    <th>老師姓名</th>
                    <th>學生人數（報名人次）</th>
                    <th>總收入</th>
                    <th>退費</th>
                    <th>授課時數</th>
                    <th>性價比（元/小時）</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($teacher_data as $r): ?>
                  <tr>
                    <td><?= htmlspecialchars($r['name']) ?></td>
                    <td><?= (int)$r['students'] ?></td>
                    <td>$<?= number_format($r['income']) ?></td>
                    <td>$<?= number_format($r['refund']) ?></td>
                    <td><?= number_format($r['hours'], 2) ?> 小時</td>
                    <td><?= number_format($r['value_score'], 2) ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div id="chartCol" class="col-12 col-lg-6 mb-3 d-none">
          <div id="chartCard" class="card shadow-sm rounded p-3 h-100">
            <h5 class="card-title mb-3">📊 性價比圖表</h5>
            <div id="chartContainer" class="text-center" style="min-height:320px; display:flex; align-items:center; justify-content:center;">
              <canvas id="ratioChart" height="300" style="width:100%; max-width:100%; background-color:white;"></canvas>
            </div>
          </div>
        </div>
      </div>
    </div><br><br><br><br>
  </div>
  
  <?php include 'footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const teacherLabels  = <?= json_encode(array_column($teacher_data, 'name'), JSON_UNESCAPED_UNICODE) ?>;
    const teacherScores  = <?= json_encode(array_column($teacher_data, 'value_score')) ?>;
    const selectedMonth  = "<?= htmlspecialchars($selected_month) ?>";
  </script>
  <script src="teacher_value.js"></script>
</body>
</html>
