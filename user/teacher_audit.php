<?php
require_once __DIR__ . '/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (isset($input['orderId']) && isset($input['state'])) {
        $orderId = $conn->real_escape_string($input['orderId']);
        $state = $conn->real_escape_string($input['state']);

        $updateSql = "UPDATE member_order_records SET mem_ord_state = '$state' WHERE mem_ord_id = '$orderId'";
        $conn->query($updateSql);
    }

    exit;
}

$sql = "SELECT mem_ord_id, mem_ord_name, mem_ord_email, mem_ord_item,mem_ord_datetime, mem_ord_state FROM member_order_records ORDER BY mem_ord_id DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>訂單確認</title>
  <style>
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #999; padding: 8px; text-align: center; }
    button { margin: 2px; padding: 6px 12px; }
  </style>
</head>
<body>
  <h2>訂單確認表</h2>
  <table>
    <tr>
      <th>訂單編號</th>
      <th>姓名</th>
      <th>Email</th>
      <th>商品資訊</th>
      <th>訂購時間</th>
      <th>狀態</th>
      <th>操作</th>
    </tr>

    <?php while($row = $result->fetch_assoc()): ?>
      <tr>
        <td><?= $row['mem_ord_id'] ?></td>
        <td><?= $row['mem_ord_name'] ?></td>
        <td><?= $row['mem_ord_email'] ?></td>
        <td><?= $row['mem_ord_item'] ?></td>
        <td><?= $row['mem_ord_datetime'] ?></td>
        <td id="status-<?= $row['mem_ord_id'] ?>">
          <?= $row['mem_ord_state'] ? htmlspecialchars($row['mem_ord_state']) : '待處理' ?>
        </td>
        <td>
        <?php $orderData = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>
        <button onclick="handleAccept('<?= $row['mem_ord_id'] ?>')">同意</button>
        <button onclick="handleExchange('<?= $row['mem_ord_id'] ?>')">換課</button>
        <button onclick="openMemberInfo('<?= $row['mem_ord_id'] ?>')">會員資料</button>
        <button onclick="openQuestionnaire('<?= $row['mem_ord_id'] ?>')">問卷資料</button>
        </td>
      </tr>

    <?php endwhile; ?>
  </table>

  <script>
const webhookUrl = 'https://hook.us2.make.com/iqtl8s5s891jfkl7pajer5zjhiojiaun'; // 換成你的

function handleAccept(orderId) {
  if (!confirm('確定要同意此訂單嗎？')) return;

  fetch('send_full_order.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ orderId: orderId, action: 'accept' })
  })
  .then(res => res.json())
  .then(res => {
    if (res.success) {
      alert('已成功通知用戶付款');
      updateStatusCell(orderId, '已通過');
      disableButtons(orderId);
    } else {
      alert('送出資料失敗：' + res.message);
    }
  })
  .catch(err => {
    alert('請求發生錯誤：' + err);
  });
}

function handleExchange(orderId) {
  const reason = prompt('請輸入換課原因：');
  if (!reason) return;

  fetch('send_full_order.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ orderId: orderId, action: 'exchange', reason: reason })
  })
  .then(res => res.json())
  .then(res => {
    if (res.success) {
      alert('已成功通知用戶換課');
      updateStatusCell(orderId, `🔄 已換課：${reason}`);
      disableButtons(orderId);
      updateOrderStateInDB(orderId, `已換課：${reason}`);
    } else {
      alert('換課處理失敗：' + res.message);
    }
  })
  .catch(err => {
    alert('請求發生錯誤：' + err);
  });
}

function openMemberInfo(orderId) {
  window.open(`member_info.php?orderId=${orderId}`, '_blank', 'width=600,height=500');
}

function openQuestionnaire(orderId) {
  window.open(`questionnaire_info.php?orderId=${orderId}`, '_blank', 'width=600,height=600');
}

// 更新狀態欄位
function updateStatusCell(orderId, text) {
  const statusCell = document.getElementById(`status-${orderId}`);
  if (statusCell) statusCell.textContent = text;
}

// 移除按鈕
function disableButtons(orderId) {
  const rows = document.querySelectorAll("table tr");
  rows.forEach(row => {
    const idCell = row.cells[0];
    if (idCell && idCell.textContent === orderId) {
      const buttonCell = row.cells[6]; // 操作欄為第7欄
      buttonCell.innerHTML = ''; // 清除按鈕
    }
  });
}


function updateOrderStateInDB(orderId, state) {
  fetch(window.location.href, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ orderId, state })
  });
}
file_put_contents('log.txt', json_encode($input) . PHP_EOL, FILE_APPEND); // 輸出至 log.txt


</script>

</body>
</html>
