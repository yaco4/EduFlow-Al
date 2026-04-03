<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('view_course_income');

require_once 'db_config.php'; // 需提供 $conn (mysqli)
$conn->set_charset("utf8mb4");

/**
 * 取得某欄位的資料型別（INFORMATION_SCHEMA）
 */
function getColumnType(mysqli $conn, string $table, string $column): ?string {
    $sql = "
        SELECT DATA_TYPE
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row['DATA_TYPE'] ?? null;
}

/**
 * 依欄位型別產生「月份區間」條件（可用於 WHERE）
 * - DATE/DATETIME/TIMESTAMP：用 BETWEEN（或 DATE() BETWEEN）
 * - INT/BIGINT：視為 Unix timestamp（秒）
 * - VARCHAR/TEXT：嘗試用 STR_TO_DATE 解析
 */
function buildDateRangeCondition(mysqli $conn, string $table, string $column, string $start_dt, string $end_dt, string $start_date, string $end_date): string {
    $type = getColumnType($conn, $table, $column);
    if (!$type) {
        // 若抓不到型別，退而求其次用 DATE() 方式（相容性較高）
        return "DATE($column) BETWEEN '$start_date' AND '$end_date'";
    }

    $type = strtolower($type);

    // 數字型：Unix timestamp（秒）
    if (in_array($type, ['int', 'bigint', 'mediumint', 'smallint', 'tinyint', 'decimal', 'float', 'double'], true)) {
        $start_ts = strtotime($start_dt);
        $end_ts   = strtotime($end_dt);
        return "$column BETWEEN $start_ts AND $end_ts";
    }

    // 日期時間型
    if (in_array($type, ['date'], true)) {
        return "$column BETWEEN '$start_date' AND '$end_date'";
    }
    if (in_array($type, ['datetime', 'timestamp'], true)) {
        return "$column BETWEEN '$start_dt' AND '$end_dt'";
    }

    // 字串型：嘗試解析（同時支援 2025-12-08 12:26:26 / 2025/12/08 12:26:26）
    if (in_array($type, ['varchar', 'char', 'text', 'mediumtext', 'longtext'], true)) {
        return "(
            STR_TO_DATE($column, '%Y-%m-%d %H:%i:%s') BETWEEN '$start_dt' AND '$end_dt'
            OR STR_TO_DATE($column, '%Y/%m/%d %H:%i:%s') BETWEEN '$start_dt' AND '$end_dt'
            OR STR_TO_DATE($column, '%Y-%m-%d') BETWEEN '$start_date' AND '$end_date'
            OR STR_TO_DATE($column, '%Y/%m/%d') BETWEEN '$start_date' AND '$end_date'
        )";
    }

    // 其它型別：保守用 DATE()
    return "DATE($column) BETWEEN '$start_date' AND '$end_date'";
}

//
// 1) 參數與期間
//
$selected_month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}\-(0[1-9]|1[0-2])$/', $selected_month)) {
    $selected_month = date('Y-m');
}
$start_date = $selected_month . "-01";
$end_date   = date("Y-m-t", strtotime($start_date));
$start_dt   = $start_date . ' 00:00:00';
$end_dt     = $end_date   . ' 23:59:59';

// 篩選：老師（可選）
$filter_teacher = isset($_GET['teacher_id']) && is_numeric($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : null;

// 篩選：課程名稱關鍵字（可選）
$filter_course_name = isset($_GET['course_name']) ? trim($_GET['course_name']) : '';


// 供下拉選單使用的老師清單
$all_teachers_rs = $conn->query("SELECT tea_id, tea_name FROM teacher ORDER BY tea_name");
if (!$all_teachers_rs) {
    die("讀取老師清單失敗：" . $conn->error);
}

// ✅ 動態建立 cash_flow 的日期條件（關鍵修正）
$cfDateCond = buildDateRangeCondition(
    $conn,
    'cash_flow',
    'cas_transaction_date_and_time',
    $start_dt,
    $end_dt,
    $start_date,
    $end_date
);

// ✅ 動態建立 refund_request 的日期條件（避免 ref_date 也是 DATE/INT/VARCHAR 時出錯）
$refDateCond = buildDateRangeCondition(
    $conn,
    'refund_request',
    'ref_date',
    $start_dt,
    $end_dt,
    $start_date,
    $end_date
);

//
// 2) 主查詢：以課程為主，老師名稱透過 course_time 映射並彙整
//
$sql = "
  SELECT 
    c.cour_id,
    c.cour_name,
    COALESCE(tt.tea_names, '(未指派)') AS tea_name,

    /* 學生數（依報名紀錄、去重） */
    (
      SELECT COUNT(DISTINCT mc.mem_id)
      FROM member_course mc
      WHERE mc.cour_id = c.cour_id
        AND mc.m_cour_state IN (0,1,2)
    ) AS student_count,

    /* 指定月份的總收入（僅入帳、有效狀態） */
    (
      SELECT COALESCE(SUM(CAST(cf.cas_amount AS SIGNED)), 0)
      FROM cash_flow cf
      WHERE cf.cour_id = c.cour_id
        AND cf.cas_cash_flow_type = 0
        AND cf.cas_state IN (0,1)
        AND $cfDateCond
    ) AS total_income

  FROM course c
  /* 以 course_time 的老師對應，可能有多位老師 -> 串成字串 */
  LEFT JOIN (
      SELECT 
        ct.cour_id,
        GROUP_CONCAT(DISTINCT t.tea_name ORDER BY t.tea_name SEPARATOR '、') AS tea_names
      FROM course_time ct
      INNER JOIN teacher t ON t.tea_id = ct.tea_id
      GROUP BY ct.cour_id
  ) tt ON tt.cour_id = c.cour_id

  WHERE c.cour_state = 0
";

// 構建 WHERE 要替換的內容（含可選的額外篩選）
$whereReplace = "WHERE c.cour_state = 0";
$extra = '';
if ($filter_teacher) {
    $extra .= " AND EXISTS (
        SELECT 1
        FROM course_time ct2
        WHERE ct2.cour_id = c.cour_id
          AND ct2.tea_id = {$filter_teacher}
    )";
}
if ($filter_course_name !== '') {
    $esc = $conn->real_escape_string($filter_course_name);
    $extra .= " AND c.cour_name LIKE '%{$esc}%'";
}

if ($extra !== '') {
    $whereReplace .= $extra;
}

$sql = str_replace("WHERE c.cour_state = 0", $whereReplace, $sql);
$sql .= "\n  ORDER BY c.cour_name";

$result = $conn->query($sql);
if (!$result) {
    die("查詢失敗：" . $conn->error . "\n\nSQL:\n" . $sql);
}

$labels = [];
$incomes = [];
$students = [];
$refunds = [];
$net_incomes = [];
$rows = [];

while ($row = $result->fetch_assoc()) {
    $cour_id = (int)$row['cour_id'];
    $label = $row['cour_name'] . '（' . $row['tea_name'] . '）';

    // ✅ 退費（指定月份、有效狀態）
    $refund_sql = "
        SELECT COALESCE(SUM(ref_actual_amount),0) AS refund
        FROM refund_request
        WHERE cour_id = $cour_id
          AND ref_state = 0
          AND $refDateCond
    ";
    $refund_rs = $conn->query($refund_sql);
    $refund_amount = 0.0;
    if ($refund_rs) {
        $refund_row = $refund_rs->fetch_assoc();
        $refund_amount = (float)($refund_row['refund'] ?? 0);
    }

    $total_income = (float)$row['total_income'];
    $net_income   = $total_income - $refund_amount;

    $labels[]      = $label;
    $incomes[]     = $total_income;
    $students[]    = (int)$row['student_count'];
    $refunds[]     = $refund_amount;
    $net_incomes[] = $net_income;

    $rows[] = array_merge($row, [
        'refund'     => $refund_amount,
        'net_income' => $net_income
    ]);
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>課程收入報表</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="common.css" />
  <link rel="stylesheet" href="course_report.css" />
</head>
<body>
  <div class="container p-4">
    <?php include 'sidebar.php'; ?>
    <div id="content">
      <?php include 'navbar.php'; ?>

      <h2 class="mb-4">📘 每門課程學生人數與收入明細</h2>

      <form method="get" class="d-flex align-items-center gap-2 mb-3 flex-wrap">
        <div class="col-md-3">
          <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($selected_month) ?>">
        </div>

        <input type="text" name="course_name" class="form-control w-auto" placeholder="課程關鍵字" value="<?= htmlspecialchars($filter_course_name) ?>">

        <select name="teacher_id" class="form-select w-auto">
          <option value="" <?= $filter_teacher ? '' : 'selected' ?>>所有老師</option>
          <?php while ($t = $all_teachers_rs->fetch_assoc()): ?>
            <?php $tid = (int)$t['tea_id']; ?>
            <option value="<?= $tid ?>" <?= ($filter_teacher === $tid) ? 'selected' : '' ?>><?= htmlspecialchars($t['tea_name']) ?></option>
          <?php endwhile; ?>
        </select>

        <button type="submit" class="btn btn-primary">📅/🔎 篩選</button>

        <div class="w-100"></div>
        <div class="d-flex align-items-center gap-2 mt-2">
          <button id="btnIncome" type="button" class="btn btn-primary">📊 課程淨收入圖表</button>
          <button id="btnStudent" type="button" class="btn btn-success">🍰 學生人數比重圖</button>
          <button id="downloadChartBtn" type="button" class="btn btn-warning">⬇️ 下載圖表</button>
          <button id="downloadCSVBtn" type="button" class="btn btn-secondary">⬇️ 匯出CSV</button>
        </div>
      </form>

      <div class="row mt-4">
        <div id="tableCol" class="col-12 mb-3">
          <div class="card shadow-sm rounded p-3 h-100">
            <h5 class="card-title mb-3">📋 課程資料表</h5>
            <div class="table-responsive">
              <table class="table table-bordered table-striped" id="dataTable">
                <thead class="table-dark">
                  <tr>
                    <th>課程名稱</th>
                    <th>授課老師</th>
                    <th>學生人數</th>
                    <th>總收入</th>
                    <th>退費</th>
                    <th>淨收入</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rows as $row): ?>
                  <tr>
                    <td><?= htmlspecialchars($row['cour_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['tea_name'] ?? '') ?></td>
                    <td><?= (int)$row['student_count'] ?></td>
                    <td>$<?= number_format((float)$row['total_income']) ?></td>
                    <td>$<?= number_format((float)$row['refund']) ?></td>
                    <td>$<?= number_format((float)$row['net_income']) ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <!-- ✅ 開發用：如果你要確認日期條件到底長什麼樣 -->
            <!-- <pre><?= htmlspecialchars("CF: $cfDateCond\nREF: $refDateCond") ?></pre> -->

          </div>
        </div>

        <div id="chartCol" class="col-12 col-lg-6 mb-3 d-none">
          <div class="card shadow-sm rounded p-3 h-100">
            <h5 class="card-title mb-3">📊 圖表</h5>

            <div id="incomeChartContainer">
              <canvas id="incomeChart"></canvas>
            </div>

            <div id="studentPieChartContainer">
              <canvas id="studentPieChart"></canvas>
            </div>
          </div>
        </div>

      </div>

    </div><br><br>
  </div>

  <?php include 'footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const labels        = <?= json_encode($labels,   JSON_UNESCAPED_UNICODE) ?>;
    const netIncomes    = <?= json_encode($net_incomes) ?>;
    const students      = <?= json_encode($students) ?>;
    const selectedMonth = "<?= htmlspecialchars($selected_month) ?>";
  </script>
  <script src="course_report.js"></script>
</body>
</html>
