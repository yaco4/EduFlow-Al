<?php
if (session_status() === PHP_SESSION_NONE) session_start();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>轉帳付款</title>

  <!-- 必要依賴：Bootstrap 與 Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <!-- 本頁樣式（不改 navbar 樣式） -->
  <link rel="stylesheet" href="/0928/user/pay.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="pay-page">
  <div class="container">
    <h1>轉帳付款資訊</h1>

    <!-- 轉帳圖片 -->
    <img
      src="images/QR Code.jpg"
      alt="轉帳 QR Code"
      class="transfer-image"
      id="transferImage"
    />

    <!-- 銀行帳號 -->
    <div class="account" id="accountNumber">
      銀行帳號：(822)123456789012
    </div>

    <div class="btn-group">
      <!-- 下載圖片 -->
      <button class="download-btn" onclick="downloadImage()">下載圖片</button>
      <!-- 返回 -->
      <a href="my_orders.php" class="btn back-btn">返回</a>
    </div>
  </div>
</main>

<?php include __DIR__ . '/footer.php'; ?>

<!-- Bootstrap JS（啟用折疊/下拉等） -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function downloadImage() {
  const imgSrc = document.getElementById("transferImage").src;
  const link = document.createElement("a");
  link.href = imgSrc;
  link.download = "transfer.jpg";
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}
</script>
</body>
</html>
