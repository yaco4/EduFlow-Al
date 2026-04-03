
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>管理者後台</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="p.css">
</head>
<body>
  <?php include 'sidebar.php'; ?>  <!-- 側邊欄 -->
  
  <div id="content">
      <?php include 'navbar.php'; ?>  <!-- 導覽列 -->

      <?php if (!empty($login_success)): ?>
        <div class="alert alert-success text-center">
            <?= htmlspecialchars($login_success) ?>
        </div>
      <?php endif; ?>

      <!-- 這裡可以放功能按鈕或圖表... -->
  </div>

  <?php include 'footer.php'; ?>  <!-- 頁尾 -->

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
