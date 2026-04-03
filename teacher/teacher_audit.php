<?php

require_once 'db_connect.php';
$conn->set_charset("utf8mb4"); // 支援 emoji

// 取得與處理日期篩選輸入
$startDate = $_GET['start_date'] ?? '';
$endDate   = $_GET['end_date']   ?? '';

if (preg_match('/^\d{4}-\d{2}$/', $startDate)) {
    $startDate .= "-01";
}
if (preg_match('/^\d{4}-\d{2}$/', $endDate)) {
    $endDate .= "-" . date("t", strtotime($endDate . "-01"));
}

// 建立 SQL 篩選條件
$where  = [];
$params = [];

if ($startDate) {
    $where[]  = "mor.mem_ord_datetime >= ?";
    $params[] = $startDate . " 00:00:00";
}
if ($endDate) {
    $where[]  = "mor.mem_ord_datetime <= ?";
    $params[] = $endDate . " 23:59:59";
}

// 關鍵字搜尋條件
$keyword = $_GET['keyword'] ?? '';
if (!empty($keyword)) {
    $where[] = "(
        mor.mem_ord_id LIKE ?
        OR m.mem_parent_name LIKE ?
        OR m.mem_account_number LIKE ?
        OR mor.mem_ord_item LIKE ?
        OR sa.surv_ans_text LIKE ?
    )";
    for ($i = 0; $i < 5; $i++) {
        $params[] = "%$keyword%";
    }
}

// 排除刪除的訂單
$where[] = "mor.deleted_at IS NULL";

// 產生完整 WHERE SQL 子句
$whereSql = "";
if (count($where) > 0) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

// 主查詢語句（訂單 + 家長 + 問卷）
$stmt = $conn->prepare("
  SELECT DISTINCT
    mor.mem_ord_id,
    mor.mem_ord_item,
    mor.mem_ord_datetime,
    mor.mem_ord_state,
    mor.mem_ord_note,
    mor.mem_result,
    mor.mem_ord_approved_at,
    mor.mem_ord_finalamount,
    m.mem_parent_name,
    m.mem_account_number AS mem_account,
    m.mem_date_of_birth
  FROM member_order_records mor
  JOIN member m ON mor.mem_id = m.mem_id
  LEFT JOIN survey_answers sa ON sa.mem_ord_id = mor.mem_ord_id
  $whereSql
  ORDER BY mor.mem_ord_datetime DESC
");

// 綁定參數並執行
if (count($params) > 0) {
    $types = str_repeat("s", count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$ordersResult = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 查詢所有問卷資料，並整理成多維陣列
$orderIds  = array_column($ordersResult, 'mem_ord_id');
$surveyMap = [];
if (!empty($orderIds)) {
    $inClause  = "'" . implode("','", array_map([$conn, 'real_escape_string'], $orderIds)) . "'";
    $surveyRes = $conn->query("SELECT * FROM survey_answers WHERE mem_ord_id IN ($inClause)");

    while ($row = $surveyRes->fetch_assoc()) {
        $surveyMap[$row['mem_ord_id']][$row['que_id']][] = $row;
    }
}

// 計算年齡函式
function calculateAge($birthDate) {
    if (!$birthDate) return '';
    $birth = new DateTime($birthDate);
    $today = new DateTime();
    return $birth->diff($today)->y;
}

// 🌟 檢查是否為「體驗課關鍵字」的函式（名稱判斷）
function isTrialOrder($jsonStr) {
    $arr = json_decode($jsonStr, true);
    if (!$arr || !is_array($arr)) return false;

    foreach ($arr as $item) {
        $name = $item['name'] ?? '';
        if ($name && (
            strpos($name, '體驗')  !== false ||
            strpos($name, '試上')  !== false ||
            strpos($name, '【免費】') !== false
        )) {
            return true;
        }
    }
    return false;
}

// 解析商品 JSON 函式：商品資訊顯示整合
function getProductNameAndTime($jsonStr) {
  $arr = json_decode($jsonStr, true);
  if (!$arr || !is_array($arr)) return '';
  $htmlParts = [];
  foreach ($arr as $item) {
    $name    = trim($item['name'] ?? '');
    $timeStr = trim($item['time'] ?? '');
    if ($name === '' && $timeStr === '') continue;
    $nameEsc = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

    // time 內含 HTML 標籤 → 直接輸出
    if ($timeStr !== '' && preg_match('/<[^>]+>/', $timeStr)) {
      $html  = '<div class="course-info-card">';
      if ($nameEsc !== '') $html .= '<div class="course-title">' . $nameEsc . '</div>';
      $html .= '<div class="course-raw-html">' . $timeStr . '</div>';
      $html .= '</div>';
      $htmlParts[] = $html;
      continue;
    }

    // 純文字 → 正則拆解
    $pattern = '/課程期間：(?P<period>.+?)\s+上課日：(?P<weekday>.+?)\s+課程時間：(?P<time>.+?)\s+地點：(?P<place>.+?)\s+老師：(?P<teacher>.+?)\s+上課日期：(?P<dates>.+)$/u';
    if ($timeStr && preg_match($pattern, $timeStr, $m)) {
      $html  = '<div class="course-info-card">';
      if ($nameEsc !== '') $html .= '<div class="course-title">' . $nameEsc . '</div>';
      $html .= '<ul class="course-meta-list">';
      $html .= '<li><i class="fa-regular fa-calendar-days"></i><span>課程期間：' . htmlspecialchars(trim($m['period']),  ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '<li><i class="fa-regular fa-calendar-check"></i><span>上課日：' . htmlspecialchars(trim($m['weekday']), ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '<li><i class="fa-regular fa-clock"></i><span>課程時間：' . htmlspecialchars(trim($m['time']),    ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '<li><i class="fa-solid fa-location-dot"></i><span>地點：' . htmlspecialchars(trim($m['place']),   ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '<li><i class="fa-solid fa-chalkboard-user"></i><span>老師：' . htmlspecialchars(trim($m['teacher']), ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '<li><i class="fa-regular fa-calendar"></i><span>上課日期：' . htmlspecialchars(trim($m['dates']),   ENT_QUOTES, 'UTF-8') . '</span></li>';
      $html .= '</ul>';
      $html .= '</div>';
    } else {
      $html  = '<div class="course-info-card">';
      if ($nameEsc !== '') $html .= '<div class="course-title">' . $nameEsc . '</div>';
      if ($timeStr !== '') $html .= '<div class="course-raw">' . nl2br(htmlspecialchars($timeStr, ENT_QUOTES, 'UTF-8')) . '</div>';
      $html .= '</div>';
    }
    $htmlParts[] = $html;
  }
  return implode('', $htmlParts);
}

// 撈所有問卷題目，建立題目對應陣列
$questionMap = [];
$questionRes = $conn->query("SELECT que_id, que_text FROM questions");
while ($row = $questionRes->fetch_assoc()) {
    $questionMap[(int)$row['que_id']] = $row['que_text'];
}

// 釋放第一個查詢的資源
$stmt->close();

// 查詢回收站內近 30 天刪除的訂單
$trashRes = $conn->prepare("
  SELECT mor.*, m.mem_parent_name, m.mem_account_number AS mem_account, m.mem_date_of_birth
  FROM member_order_records mor
  JOIN member m ON mor.mem_id = m.mem_id
  WHERE mor.deleted_at IS NOT NULL
    AND mor.deleted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  ORDER BY mor.deleted_at DESC
");
if (!$trashRes) {
    die("❌ SQL Prepare 錯誤：" . $conn->error);
}
$trashRes->execute();
$trashOrders = $trashRes->get_result();

// 訂單狀態分類
$passedOrders             = [];
$pendingOrders            = [];
$returnedOrders           = [];
$autoCompletedTrialOrders = [];

foreach ($ordersResult as $row) {
    // 體驗課 OR 金額 0 → 免審核區
    $isTrialCourse   = isTrialOrder($row['mem_ord_item']) || (int)$row['mem_ord_finalamount'] === 0;
    $isAutoCompleted = ((int)$row['mem_ord_state'] === 0); // 0 = 已完成

    if ($isTrialCourse && $isAutoCompleted) {
        $autoCompletedTrialOrders[] = $row;
        continue;
    }

    switch ((int)$row['mem_result']) {
        case 0: $pendingOrders[]  = $row; break;
        case 1: $passedOrders[]   = $row; break;
        case 2: $returnedOrders[] = $row; break;
        case 3:
        default:
            break;
    }
}

// 渲染一般訂單 Block
function renderOrderBlock($order, $surveyMap, $questionMap) {
    $orderId   = htmlspecialchars($order['mem_ord_id']);
    $memResult = (int)$order['mem_result'];

    // 判斷繳費期限時間基準
    if ($memResult === 1 && !empty($order['mem_ord_approved_at'])) {
        $baseDateTime = $order['mem_ord_approved_at'];
    } else {
        $baseDateTime = $order['mem_ord_datetime'];
    }
    ?>
    <div class="order-block"
         id="order-block-<?= $orderId ?>"
         data-mem-result="<?= $memResult ?>"
         data-parent-name="<?= htmlspecialchars($order['mem_parent_name']) ?>"
         data-ord-datetime="<?= htmlspecialchars($order['mem_ord_datetime']) ?>"
         data-approved-at="<?= htmlspecialchars($order['mem_ord_approved_at'] ?? '') ?>">

      <h3 onclick="toggleDetail('detail-<?= $orderId ?>')" style="cursor:pointer; color:#2980b9;">
        訂單編號: <?= $orderId ?>
      </h3>

      <div id="detail-<?= $orderId ?>" class="order-detail" style="display:none;">
        <p><strong>家長姓名：</strong><?= htmlspecialchars($order['mem_parent_name']) ?></p>
        <p><strong>會員帳號：</strong><?= htmlspecialchars($order['mem_account']) ?></p>
        <p><strong>年齡：</strong><?= calculateAge($order['mem_date_of_birth']) ?> 歲</p>
        <p><strong>商品資訊：</strong><br><?= getProductNameAndTime($order['mem_ord_item']) ?></p>
        <p><strong>訂購時間：</strong><?= htmlspecialchars($order['mem_ord_datetime']) ?></p>

        <?php if ($memResult === 1 && !empty($baseDateTime)): ?>
          <p class="payment-deadline"><strong>繳費期限：</strong>
            <?= htmlspecialchars(date("Y-m-d H:i:s", strtotime($baseDateTime . " +7 days"))) ?>
          </p>
        <?php endif; ?>

        <?php if (!empty($surveyMap[$order['mem_ord_id']])): ?>
          <h4>問卷資料</h4>
          <table>
            <thead>
              <tr>
                <th>題目內容</th>
                <th>回答內容</th>
                <th>回答時間</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($surveyMap[$order['mem_ord_id']] as $queId => $answers): ?>
                <?php foreach ($answers as $ans): ?>
                  <tr>
                    <td>
                      <?= htmlspecialchars($questionMap[(int)$ans['que_id']] ?? "（未知題目）") ?>
                      <small style="color: gray;">que_id: <?= htmlspecialchars($ans['que_id']) ?></small>
                    </td>
                    <td><?= htmlspecialchars($ans['surv_ans_text']) ?></td>
                    <td><?= htmlspecialchars($ans['surv_ans_time']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <p>此訂單尚無問卷資料。</p>
        <?php endif; ?>

        <?php if (!empty($order['mem_ord_note'])): ?>
          <div class="return-note">
            <p style="color:crimson;"><strong>退回原因：</strong><?= nl2br(htmlspecialchars($order['mem_ord_note'])) ?></p>
          </div>
        <?php endif; ?>

        <div style="margin-top: 15px;" id="btns-<?= $orderId ?>">
          <?php if ($memResult === 0): ?>
            <button onclick="approveOrder('<?= $orderId ?>')" class="btn-approve">通過</button>
            <button onclick="showCoursePopup('<?= $orderId ?>')" class="btn-suggest">建議換課</button>
            <button onclick="deleteOrder('<?= $orderId ?>')" class="btn-delete">刪除</button>
          <?php elseif ($memResult === 1): ?>
            <button onclick="revertOrder('<?= $orderId ?>')" class="btn-revert">收回</button>
            <button onclick="deleteOrder('<?= $orderId ?>')" class="btn-delete">刪除</button>
          <?php elseif ($memResult === 2): ?>
            <button onclick="revertReturnedOrder('<?= $orderId ?>')" class="btn-revert">收回</button>
            <button onclick="deleteOrder('<?= $orderId ?>')" class="btn-delete">刪除</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php
}

// 體驗 / 0 元課訂單渲染函式
function renderTrialOrderBlock($order, $surveyMap, $questionMap) {
    $orderId   = htmlspecialchars($order['mem_ord_id']);
    $memResult = (int)$order['mem_result'];
    ?>
    <div class="order-block trial-order"
         id="order-block-<?= $orderId ?>"
         data-mem-result="<?= $memResult ?>"
         data-parent-name="<?= htmlspecialchars($order['mem_parent_name']) ?>"
         data-ord-datetime="<?= htmlspecialchars($order['mem_ord_datetime']) ?>"
         style="border-left: 4px solid #f39c12; background-color: #fef9e7;">
      <h3 onclick="toggleDetail('detail-<?= $orderId ?>')" style="cursor:pointer; color:#e67e22;">
        ⚡ 體驗 / 0 元訂單編號: <?= $orderId ?>
        <span style="color: #27ae60; font-size: 0.8em;">[已自動完成]</span>
      </h3>
      <p><strong>家長姓名：</strong><?= htmlspecialchars($order['mem_parent_name']) ?></p>
      <p><strong>下單時間：</strong><?= htmlspecialchars($order['mem_ord_datetime']) ?></p>
      <p><strong>訂單金額：</strong>NT$ <?= htmlspecialchars($order['mem_ord_finalamount']) ?>
         <?= (int)$order['mem_ord_finalamount'] === 0 ? '(免費)' : '(體驗課)' ?>
      </p>

      <div id="detail-<?= $orderId ?>" style="display:none;">
        <h4>訂購內容</h4>
        <p><?= getProductNameAndTime($order['mem_ord_item']) ?></p>

        <p style="color: #27ae60; font-weight: bold;">
          ✅ 此訂單為體驗 / 0 元課程，已自動完成，學員可直接參加課程，無需老師審核。
        </p>

        <?php if (!empty($surveyMap[$order['mem_ord_id']])): ?>
          <h4>問卷資料</h4>
          <table>
            <thead>
              <tr>
                <th>題目內容</th>
                <th>回答內容</th>
                <th>回答時間</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($surveyMap[$order['mem_ord_id']] as $queId => $answers): ?>
                <?php foreach ($answers as $ans): ?>
                  <tr>
                    <td><?= htmlspecialchars($questionMap[(int)$ans['que_id']] ?? "（未知題目）") ?></td>
                    <td><?= htmlspecialchars($ans['surv_ans_text']) ?></td>
                    <td><?= htmlspecialchars($ans['surv_ans_time']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <p style="color: #7f8c8d;">無問卷資料。</p>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

// 取出所有課程名稱（給建議換課彈窗用）
$courseRes  = $conn->query("SELECT cour_name FROM course");
$courseList = [];
while ($row = $courseRes->fetch_assoc()) {
    $courseList[] = $row['cour_name'];
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>課前評估</title>
  <!-- CSS 載入順序：Bootstrap → 自訂樣式 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="teacher_audit.css">
  <link rel="stylesheet" href="common.css">
</head>
<body>

<?php include 'sidebar.php'; ?>

<div id="content">
  <?php include 'navbar.php'; ?>

  <h2 class="mt-3">📄課前評估</h2>

  <form id="filterForm" method="get" action="" class="filter-form">
    <label>關鍵字搜尋：
      <input type="text" name="keyword" autocomplete="off"
             value="<?= htmlspecialchars($_GET['keyword'] ?? '') ?>">
    </label>
    <label>開始年月：
      <input type="month" name="start_date" value="<?= htmlspecialchars(substr($startDate, 0, 7)) ?>">
    </label>
    <label>結束年月：
      <input type="month" name="end_date" value="<?= htmlspecialchars(substr($endDate, 0, 7)) ?>">
    </label>
    <button type="submit">篩選</button>
    <button type="button" onclick="location.href='<?= basename($_SERVER['PHP_SELF']) ?>'">清除篩選</button>
  </form>

  <!-- 上方膠囊切換按鈕 -->
  <div class="scroll-btns">
    <button type="button" class="tab-switch active" data-target="pendingOrdersSection">
      <i class="fa-regular fa-hourglass-half"></i> 未審核 <span class="pill" id="pending-count-pill">0</span>
    </button>
    <button type="button" class="tab-switch" data-target="passedOrdersSection">
      <i class="fa-regular fa-circle-check"></i> 已通過 <span class="pill" id="passed-count-pill">0</span>
    </button>
    <button type="button" class="tab-switch" data-target="returnedOrdersSection">
      <i class="fa-solid fa-rotate-left"></i> 退回 <span class="pill" id="returned-count-pill">0</span>
    </button>
    <button type="button" class="tab-switch" data-target="trialOrdersSection">
      <i class="fa-solid fa-graduation-cap"></i> 體驗 / 0 元課 <span class="pill" id="trial-count-pill">0</span>
    </button>
    <button type="button" class="tab-switch" data-target="trashSection">
      <i class="fa-regular fa-trash-can"></i> 回收站
    </button>
  </div>

  <!-- 未審核 -->
  <div class="orders-section tab-content" id="pendingOrdersSection">
    <div class="section-title">
      未審核訂單（<span id="pending-count">0</span> 筆）
    </div>
    <?php if (count($pendingOrders) === 0): ?>
      <p>無未審核的訂單。</p>
    <?php else: ?>
      <?php foreach ($pendingOrders as $order): ?>
        <?php renderOrderBlock($order, $surveyMap, $questionMap); ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- 已通過 -->
  <div class="orders-section tab-content" id="passedOrdersSection" style="display:none;">
    <div class="section-title">
      審核通過訂單（<span id="passed-count">0</span> 筆）
    </div>
    <?php if (count($passedOrders) === 0): ?>
      <p>無審核通過的訂單。</p>
    <?php else: ?>
      <?php foreach ($passedOrders as $order): ?>
        <?php renderOrderBlock($order, $surveyMap, $questionMap); ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- 退回 -->
  <div class="orders-section tab-content" id="returnedOrdersSection" style="display:none;">
    <div class="section-title">
      退回訂單（<span id="returned-count">0</span> 筆）
    </div>
    <?php if (count($returnedOrders) === 0): ?>
      <p>無退回的訂單。</p>
    <?php else: ?>
      <?php foreach ($returnedOrders as $order): ?>
        <?php renderOrderBlock($order, $surveyMap, $questionMap); ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- 體驗 / 0 元課（免審核） -->
  <div class="orders-section tab-content" id="trialOrdersSection" style="display:none;">
    <div class="section-title">
      體驗 / 0 元課訂單（<span id="trial-count">0</span> 筆）- 已自動完成
    </div>
    <?php if (count($autoCompletedTrialOrders) === 0): ?>
      <p>無體驗 / 0 元課訂單。</p>
    <?php else: ?>
      <?php foreach ($autoCompletedTrialOrders as $order): ?>
        <?php renderTrialOrderBlock($order, $surveyMap, $questionMap); ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- 回收站 -->
  <div class="orders-section tab-content" id="trashSection" style="display:none;">
    <div class="section-title">回收站（30天內）</div>
    <?php if ($trashOrders->num_rows === 0): ?>
      <p>目前沒有刪除的訂單。</p>
    <?php else: ?>
      <?php while ($order = $trashOrders->fetch_assoc()): ?>
        <div class="order-block" id="trash-order-<?= htmlspecialchars($order['mem_ord_id']) ?>" style="opacity: 0.6;">
          <h3>訂單編號: <?= htmlspecialchars($order['mem_ord_id']) ?></h3>
          <p><strong>家長姓名：</strong><?= htmlspecialchars($order['mem_parent_name']) ?></p>
          <p><strong>會員帳號：</strong><?= htmlspecialchars($order['mem_account']) ?></p>
          <p><strong>商品資訊：</strong><br><?= getProductNameAndTime($order['mem_ord_item']) ?></p>
          <p><strong>訂購時間：</strong><?= htmlspecialchars($order['mem_ord_datetime']) ?></p>
          <p style="color:crimson;"><strong>刪除時間：</strong><?= htmlspecialchars($order['deleted_at']) ?></p>
          <button onclick="restoreOrder('<?= $order['mem_ord_id'] ?>')" class="btn-approve">♻️ 還原</button>
        </div>
      <?php endwhile; ?>
    <?php endif; ?>
  </div>

  <!-- 建議換課 popup -->
  <div id="coursePopup" style="
    display:none;
    position:fixed;
    top:50%;
    left:50%;
    transform:translate(-50%, -50%);
    background:white;
    border:1px solid #ccc;
    padding:20px;
    z-index:9999;
    box-shadow:0 4px 8px rgba(0,0,0,0.2);
    width:300px;
    border-radius:10px;
  ">
    <h3>請選擇建議課程：</h3>
    <select id="courseSelect" style="width:100%; margin-bottom:10px;"></select>

    <label for="courseReason"><strong>退回原因：</strong></label>
    <textarea id="courseReason" placeholder="請輸入退回原因"
      style="width:100%; margin-top:5px; height:60px;"></textarea>

    <div style="margin-top:15px; text-align:right;">
      <button onclick="confirmCourseChange()" class="btn-approve">確認</button>
      <button onclick="closePopup()" class="btn-revert">取消</button>
    </div>
  </div>

</div> <!-- /#content -->

<!-- 將課程名稱丟到全域變數，給 teacher_audit.js 使用 -->
<script>
  window.courses = <?= json_encode($courseList, JSON_UNESCAPED_UNICODE) ?>;
</script>

<?php include 'footer.php'; ?>

<script src="teacher_audit.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
