<?php
// 啟動 session（避免重複）
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * 檢查使用者是否有指定權限
 * @param string $key 權限字串，如 manage_courses、view_reports
 */
function check_permission($key) {
    // 若未登入則導向登入頁
    if (empty($_SESSION['username'])) {
        header("Location: login.php");
        exit;
    }

    // 若無指定權限，顯示自訂錯誤畫面
    if (!in_array($key, $_SESSION['permissions'] ?? [])) {
        show_no_permission_page();
        exit;
    }
}

/**
 * 顯示「無權限」錯誤畫面
 */
function show_no_permission_page() {
    echo <<<HTML
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>權限不足</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      height: 100vh;
      align-items: center;
      justify-content: center;
      background-color: #f8f9fa;
    }
    .error-box {
      max-width: 500px;
      padding: 2rem;
      border: 1px solid #dee2e6;
      border-radius: 0.5rem;
      background-color: white;
      box-shadow: 0 0 10px rgba(0,0,0,0.05);
      text-align: center;
    }
  </style>
</head>
<body>
  <div class="error-box">
    <h3 class="text-danger mb-3">🚫 無權限存取</h3>
    <p>您沒有權限瀏覽這個頁面。</p>
    <a href="dashboard.php" class="btn btn-primary mt-3">返回首頁</a>
  </div>
</body>
</html>
HTML;
}
