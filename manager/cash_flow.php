<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>金流管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <!-- FontAwesome Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="cash_flow.css">
</head>

<body>

  <?php include 'sidebar.php'; ?> <!-- 側邊欄 -->
  <div id="content">
    <?php include 'navbar.php'; ?> <!-- 導覽列 -->

    <h2 class="mt-3"> 金流管理</h2>

    <div class="filter-buttons">
        <button data-type="all">全部</button>
        <button data-type="0">收入</button>
        <button data-type="1">支出</button>
        <button data-type="pending">待處理</button>
        <button data-type="approved">已通過</button>
        <button data-type="cancelled">已取消</button>
    </div>


    
    <table id="cashFlowTable">
    <thead>
      <tr>
        <th>金流ID</th>
        <th>會員ID</th>
        <th>課程ID</th>
        <th>繳費ID</th>
        <th>金流類型</th>
        <th>金額</th>
        <th>交易時間</th>
        <th>支付方式</th>
        <th>狀態</th>
      </tr>
    </thead>
    <tbody></tbody>
  </table>


  <?php include 'footer.php'; ?> <!-- 頁尾 -->

 
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <!-- JavaScript -->
 <script src="cash_flow.js"></script>
 
</body>
 
</html>



