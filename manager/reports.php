<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('view_reports');
?>


<!DOCTYPE html> 
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>報表管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="report.css">
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>
    <div class="container mt-4">
      <h1> <i class="fas fa-chart-bar"></i>報表管理</h1>
      
      <!-- 加入月份選擇器 -->
      <div class="mb-3 d-flex align-items-center gap-3">
        <label for="monthPicker" class="form-label mb-0">選擇月份：</label>
        <input type="month" id="monthPicker" class="form-control w-auto" />
      </div>

      <div class="report-card-container">
        <div class="report-card">
          <div class="report-title">🏫 教室使用率</div>
          <div class="report-content" id="classroom-usage">載入中...</div>
          <a href="classroom_usage_report.php" class="btn">前往</a>
        </div>
        <div class="report-card">
          <div class="report-title">🧑‍🏫 授課人數 / 收入</div>
          <div class="report-content">
            <div id="total-students">載入中...</div>
            <div id="total-income">載入中...</div>
          </div>
          <a href="course_income_report.php" class="btn">前往</a>
        </div>
        <div class="report-card">
          <div class="report-title">👩‍🏫 老師性價比報表</div>
          <ul class="report-list" id="teachers-report">
            <li>載入中...</li>
          </ul>
          <a href="teacher_value_report.php" class="btn">前往</a>
        </div>
      </div>
    </div>

    <canvas id="incomeChart" height="100"></canvas>
  </div>

  <?php include 'footer.php'; ?>

  <!-- Scripts -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="report.js"></script>
</body>
</html>
