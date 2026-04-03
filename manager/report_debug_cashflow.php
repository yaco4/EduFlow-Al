<?php
require_once("db_config.php");

function getSummary($conn) {
  $sql = "
    SELECT 
      cas_cash_flow_type,
      cas_state,
      COUNT(*) AS count,
      SUM(CAST(cas_amount AS UNSIGNED)) AS total
    FROM cash_flow
    GROUP BY cas_cash_flow_type, cas_state
  ";
  return $conn->query($sql);
}

function getAllCashFlow($conn) {
  return $conn->query("SELECT * FROM cash_flow ORDER BY cas_transaction_date_and_time DESC");
}

function getCurrentIncomeTotal($conn) {
  $sql = "SELECT SUM(CAST(cas_amount AS UNSIGNED)) AS total_income 
          FROM cash_flow 
          WHERE cas_cash_flow_type = 0 AND cas_state IN (0,1)";
  return $conn->query($sql)->fetch_assoc()['total_income'] ?? 0;
}

$summary = getSummary($conn);
$allData = getAllCashFlow($conn);
$currentIncome = getCurrentIncomeTotal($conn);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>金流除錯報表</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
  <div class="container mt-4">
    <h2 class="mb-4">金流除錯報表</h2>

    <div class="alert alert-info">
      ✅ <strong>目前程式計算收入金額：</strong> <?= $currentIncome ?> 元（條件為：cas_cash_flow_type=0 且 cas_state IN (0,1)）
    </div>

    <h4>金流類型與狀態統計</h4>
    <table class="table table-bordered table-sm">
      <thead class="table-secondary">
        <tr>
          <th>類型 (cas_cash_flow_type)</th>
          <th>狀態 (cas_state)</th>
          <th>筆數</th>
          <th>金額總計</th>
        </tr>
      </thead>
      <tbody>
        <?php while ($row = $summary->fetch_assoc()): ?>
          <tr>
            <td><?= $row['cas_cash_flow_type'] ?> <?= ($row['cas_cash_flow_type'] == 0) ? '（收入）' : '（支出）' ?></td>
            <td><?= $row['cas_state'] ?></td>
            <td><?= $row['count'] ?></td>
            <td><?= $row['total'] ?? 0 ?></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>

    <h4 class="mt-5">所有金流紀錄（最新在前）</h4>
    <div class="table-responsive">
      <table class="table table-striped table-bordered table-sm">
        <thead class="table-dark">
          <tr>
            <th>編號</th>
            <th>會員 ID</th>
            <th>課程 ID</th>
            <th>金流類型</th>
            <th>金額</th>
            <th>付款方式</th>
            <th>狀態</th>
            <th>時間</th>
          </tr>
        </thead>
        <tbody>
          <?php while ($row = $allData->fetch_assoc()): ?>
            <tr>
              <td><?= $row['cas_id'] ?></td>
              <td><?= $row['mem_id'] ?></td>
              <td><?= $row['cour_id'] ?></td>
              <td><?= $row['cas_cash_flow_type'] ?> <?= ($row['cas_cash_flow_type'] == 0) ? '（收入）' : '（支出）' ?></td>
              <td><?= $row['cas_amount'] ?></td>
              <td><?= $row['cas_payment_method'] ?></td>
              <td><?= $row['cas_state'] ?></td>
              <td><?= $row['cas_transaction_date_and_time'] ?></td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>
</body>
</html>
