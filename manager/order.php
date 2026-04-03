<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>訂單紀錄</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
  <style>
    body {
      background-color: #e9f0e5;
      font-family: "Noto Sans TC", sans-serif;
    }
    .custom-table {
      width: 100%;
      border-collapse: collapse;
      background-color: transparent;
    }
    .custom-table th,
    .custom-table td {
      border: 1px solid #ccc;
      padding: 8px 10px;
      text-align: center;
      vertical-align: middle;
    }
    .custom-table th {
      background-color: #6c757d;
      color: #fff;
      font-weight: bold;
      white-space: nowrap;
    }
    .custom-table tbody tr:nth-child(even) {
      background-color: #f1f5ef;
    }
    .custom-table tbody tr:hover {
      background-color: #d6e3c8;
    }
    .search-bar {
      margin-bottom: 20px;
    }
  </style>
</head>

<body>
  <div class="container py-4">
    <div class="card shadow">
      <div class="card-body">
        <h3 class="mb-3">訂單紀錄</h3>
        <input type="text" id="searchInput" class="form-control search-bar" placeholder="搜尋訂單資料...">
        <div class="table-responsive">
          <table class="custom-table" id="orderTable">
            <thead>
              <tr>
                <th>訂單時間</th>
                <th>訂單編號</th>
                <th>學生姓名</th>
                <th>課程</th>
                <th>應付金額</th>
                <th>付款狀態</th>
                <th>審核狀態</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <script>
    const apiURL = "get_orders.php";

    async function fetchOrderData() {
      try {
        const res = await fetch(apiURL);
        if (!res.ok) throw new Error("讀取失敗");
        const data = await res.json();

        const tbody = $("#orderTable tbody");
        tbody.empty();

        data.forEach(order => {
          tbody.append(`
            <tr>
              <td>${order.mem_ord_datetime}</td>
              <td>${order.mem_ord_id}</td>
              <td>${order.mem_student_name}</td>
              <td style="text-align:left;">${order.courses}</td>
              <td>${order.mem_ord_finalamount}</td>
              <td>${order.mem_ord_state}</td>
              <td>${order.mem_result}</td>
            </tr>
          `);
        });
      } catch (err) {
        console.error("載入失敗:", err);
      }
    }

    $(document).on("input", "#searchInput", function () {
      const keyword = $(this).val().toLowerCase();
      $("#orderTable tbody tr").filter(function () {
        $(this).toggle($(this).text().toLowerCase().indexOf(keyword) > -1);
      });
    });

    fetchOrderData();
  </script>
</body>
</html>
