<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_student_data');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>學生名單</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="student_course.css"> <!-- ✅ 獨立CSS -->
</head>
<body>
  <?php include 'sidebar.php'; ?> 

  <div id="content">
    <?php include 'navbar.php'; ?> 

    <div class="container-fluid mt-3">
      <h2 class="mb-4">
        <i class="fa-solid fa-user-graduate me-2"></i>學生名單
      </h2>

      <!-- 🔍 搜尋與篩選 -->
      <div class="row mb-3">
        <!-- 搜尋學生姓名 -->
        <div class="col-md-4 mb-2">
          <input type="text" id="searchInput" class="form-control" placeholder="🔍 搜尋學生姓名...">
        </div>

        <!-- 篩選課程名稱 -->
        <div class="col-md-4 mb-2">
          <select id="courseFilter" class="form-select">
            <option value="">📚 篩選課程名稱（全部）</option>
          </select>
        </div>

        <!-- 篩選課程狀態 -->
        <div class="col-md-4 mb-2">
          <select id="statusFilter" class="form-select">
            <option value="0">📘 只看開課中</option>
            <option value="1">⚠️ 停課中</option>
            <option value="2">❌ 已刪除</option>
            <option value="all">👁️ 顯示全部</option>
          </select>
        </div>
      </div>

      <!-- 學生資料表格 -->
      <div class="table-container">
        <table class="table table-hover align-middle" id="studentTable">
          <thead>
            <tr>
              <th>學生姓名</th>
              <th>家長姓名</th>
              <th>性別</th>
              <th>選課數量</th>
              <th>聯絡電話</th>
              <th style="width:60px;"></th>
            </tr>
          </thead>
          <tbody id="studentTableBody">
            <!-- JS 動態生成 -->
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php include 'footer.php'; ?>

  <!-- 🔝 回頂端按鈕 -->
  <button id="scrollTopBtn" title="回到頂端">
    <i class="fa-solid fa-arrow-up"></i>
  </button>

  <script src="student_course.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
