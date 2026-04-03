<?php
// students.php
session_start();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>學生名單</title>

  <!-- CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teacher.css">
</head>

<body>
  <!-- 側邊欄 -->
  <?php include 'sidebar.php'; ?>

  <!-- 主內容 -->
  <div id="content" class="container-fluid">
    <?php include 'navbar.php'; ?> 

    <h2 class="mt-3">📋 學生名單</h2>

    <!-- 搜尋 -->
    <input
      type="text"
      id="search-student"
      class="form-control"
      style="max-width: 300px; margin-bottom: 12px;"
      placeholder="🔍 搜尋學生(姓名 / 家長 / 電話)…">

    <!-- 第一步：選擇課程（只看課名） -->
    <div class="mb-3">
      <label class="form-label fw-bold">📚 選擇課程：</label>
      <div id="course-name-row" class="d-flex flex-wrap gap-2">
        <!-- 所有課程 -->
        <button
          type="button"
          class="course-name-btn student-class-btn active"
          data-cour-id="">
          所有課程
        </button>
        <!-- 其他課程按鈕由 JS 動態產生 -->
      </div>
    </div>

    <!-- 第二步：選擇該課程的時段區間（下拉選單） -->
    <div class="mb-3">
      <label for="time-range" class="form-label fw-bold">⏰ 選擇課程時段：</label>
      <select id="time-range" class="form-select" style="max-width: 420px;" disabled>
        <option value="">全部時段</option>
      </select>
    
    </div>

    <!-- 學生表格 -->
    <div class="table-responsive table-container">
      <table class="table table-striped align-middle">
        <thead>
          <tr>
            <th>學生姓名</th>
            <th>性別</th>
            <th>家長姓名</th>
            <th>聯絡電話</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody id="student-body">
          <tr>
            <td colspan="5" class="text-center">載入中...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <?php include 'footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="students.js"></script>
</body>
</html>
