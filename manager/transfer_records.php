<!DOCTYPE html>
<html lang="zh-TW">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>轉帳紀錄</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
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
  <div class="container mt-4">
    <div class="card shadow">
      <div class="card-body">
        <h4 class="mb-3">轉帳紀錄</h4>
        <input type="text" id="searchInput" class="form-control search-bar" placeholder="搜尋轉帳資料..." />

        <div class="table-responsive">
          <table class="custom-table" id="transferTable">
            <thead>
            <tr>
              <th>編號</th>
              <th>傳送時間</th>
              <th>用戶ID</th>
              <th>用戶名稱</th>
              <th>轉出金額</th>
              <th>交易日期</th>
            </tr>
          </thead>
          <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <script>
    async function fetchTransferRecords() {
      try {
        const response = await fetch("get_transfer.php");
        const data = await response.json();

        if (!Array.isArray(data)) {
          console.error("資料格式不正確");
          return;
        }

        const transferTable = $("#transferTable tbody");
        transferTable.empty();

        data.forEach(row => {
          const dateStr = row.tra_transaction_date
            ? new Date(row.tra_transaction_date).toLocaleDateString("zh-TW")
            : "";

          transferTable.append(`
            <tr>
              <td>${row.tra_inquiry_number }</td>
              <td>${row.tra_time}</td>
              <td>${row.tra_member_id}</td>
              <td>${row.tra_name}</td>
              <td>${row.tra_amount}</td>
              <td>${dateStr}</td>
            </tr>
          `);
        });
      } catch (error) {
        console.error("讀取錯誤:", error);
      }
    }

    // 搜尋功能
    $(document).on("input", "#searchInput", function () {
      const keyword = $(this).val().toLowerCase();
      $("#transferTable tbody tr").filter(function () {
        $(this).toggle($(this).text().toLowerCase().includes(keyword));
      });
    });

    fetchTransferRecords();
    setInterval(fetchTransferRecords, 30000); // 每 30 秒刷新一次
  </script>
</body>

</html>
