<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_teacher_data');
?>

<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>資料管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <!-- 主要樣式 -->
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teachers_data_styles.css">

</head>

<body>

  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <!-- =======================
         主要內容
    ======================= -->
    <h2><i class="fas fa-chalkboard-teacher"></i>資料管理</h2>

    <div class="card-button-container">

      <div class="info-card">
        <h5>👨‍🏫 老師名單</h5>
        <p>管理所有教師的基本資料、帳號與狀態。</p>
        <a href="teachers.php" class="btn btn-success">前往</a>
      </div>

      <div class="info-card">
        <h5>🎓 學生名單</h5>
        <p>管理與瀏覽所有學生的編號及班級。</p>
        <a href="student_course_list.php" class="btn btn-success">前往</a>
      </div>

      <div class="info-card">
        <h5>👥 會員名單</h5>
        <p>管理所有會員的基本資料、帳號與狀態。</p>
        <a href="member.php" class="btn btn-success">前往</a>
      </div>

    </div>

    <?php include 'footer.php'; ?>

  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
