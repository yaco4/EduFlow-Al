<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';   // ✅ 統一在這裡啟動 session（不要在本檔 session_start）
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/db_connect.php';

// ==================== 如未登入則轉向 ====================
if (!isset($_SESSION["login"])) {
    header("Location: index.php");
    exit;
}

// ==================== 用戶資料 ====================
$user        = $_SESSION["login"];
$mem_id      = (int)($user["mem_id"] ?? 0);
$parent_name = $user["mem_parent_name"] ?? "未登入";
$email       = $user["mem_account_number"] ?? "未登入";

// ✅ 角色判斷（若你沒有 role 欄位，會預設當會員）
$mem_role = (string)($user['mem_role'] ?? $user['role'] ?? 'member'); // 你可依實際欄位調整
$isMember = ($mem_role !== 'user'); // user 只顯示收藏；member 顯示完整小視窗

// ==================== 年齡計算 ====================
$ageText = "未提供生日";
if (!empty($user["mem_date_of_birth"])) {
    $birth   = new DateTime($user["mem_date_of_birth"]);
    $today   = new DateTime("today");
    $ageText = $birth->diff($today)->y . " 歲";
}

// 取網站名稱
$SITE_NAME = get_setting('site_name', '網站名稱');

// =======================================================
// ✅ 共用：工具函式（偵測表、跑 COUNT）
// =======================================================
function tableExists(mysqli $conn, string $table): bool {
    $dbRow = $conn->query("SELECT DATABASE() AS db");
    $db = $dbRow ? ($dbRow->fetch_assoc()['db'] ?? '') : '';
    if ($db === '') return false;

    $stmt = $conn->prepare("SELECT COUNT(*) c
                            FROM information_schema.tables
                            WHERE table_schema = ? AND table_name = ?");
    if (!$stmt) return false;

    $stmt->bind_param("ss", $db, $table);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ((int)($row['c'] ?? 0)) > 0;
}

function countBySql(mysqli $conn, string $sql, string $types = "", array $params = []): int {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;

    if ($types !== "" && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : [];
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

/** ✅ 新增：自動找表名 / 欄位名（避免你 DB 命名不同就整頁炸） */
function findFirstExistingTable(mysqli $conn, array $candidates): string {
    foreach ($candidates as $t) {
        if (tableExists($conn, $t)) return $t;
    }
    return '';
}

/**
 * ✅ 修正版：避免 Undefined array key "column_name"
 * 用 COLUMN_NAME AS col_name 固定 key
 */
function findFirstExistingColumn(mysqli $conn, string $table, array $candidates): string {
    $dbRow = $conn->query("SELECT DATABASE() AS db");
    $db = $dbRow ? ($dbRow->fetch_assoc()['db'] ?? '') : '';
    if ($db === '' || $table === '') return '';

    $stmt = $conn->prepare("SELECT COLUMN_NAME AS col_name
                            FROM information_schema.columns
                            WHERE table_schema = ? AND table_name = ?");
    if (!$stmt) return '';

    $stmt->bind_param("ss", $db, $table);
    $stmt->execute();
    $res = $stmt->get_result();

    $cols = [];
    while ($r = $res->fetch_assoc()) {
        $col = (string)($r['col_name'] ?? '');
        if ($col !== '') {
            $cols[strtolower($col)] = $col;
        }
    }
    $stmt->close();

    foreach ($candidates as $c) {
        $key = strtolower((string)$c);
        if (isset($cols[$key])) return $cols[$key];
    }
    return '';
}

// =======================================================
// ✅ 優惠券提醒（只提醒一次）
// =======================================================
$now     = date("Y-m-d H:i:s");
$next24h = date("Y-m-d H:i:s", strtotime("+24 hours"));
$alerts  = [];

// 新加入優惠券提醒
$sql_new = "SELECT cu.coup_id, c.coup_name
            FROM coupon_usage cu
            JOIN coupon c ON cu.coup_id = c.coup_id
            WHERE cu.mem_id = ?
              AND cu.usage_alert_new_shown = 0
              AND cu.usage_status = 0
              AND c.coup_expiration_time >= ?";
$stmt = $conn->prepare($sql_new);
if ($stmt) {
    $stmt->bind_param("is", $mem_id, $now);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $alerts[] = "您有新優惠券：「{$row['coup_name']}」";
        $cu_coup_id = (int)$row['coup_id'];
        $conn->query(
            "UPDATE coupon_usage
             SET usage_alert_new_shown = 1
             WHERE coup_id = {$cu_coup_id} AND mem_id = {$mem_id}"
        );
    }
    $stmt->close();
}

// 即將過期提醒（24 小時內）
$sql_expiring = "SELECT cu.coup_id, c.coup_name
                 FROM coupon_usage cu
                 JOIN coupon c ON cu.coup_id = c.coup_id
                 WHERE cu.mem_id = ?
                   AND cu.usage_alert_expiring_shown = 0
                   AND cu.usage_status = 0
                   AND c.coup_expiration_time BETWEEN ? AND ?";
$stmt = $conn->prepare($sql_expiring);
if ($stmt) {
    $stmt->bind_param("iss", $mem_id, $now, $next24h);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $alerts[] = "您的優惠券「{$row['coup_name']}」將於24小時內到期";
        $cu_coup_id = (int)$row['coup_id'];
        $conn->query(
            "UPDATE coupon_usage
             SET usage_alert_expiring_shown = 1
             WHERE coup_id = {$cu_coup_id} AND mem_id = {$mem_id}"
        );
    }
    $stmt->close();
}

// 已過期提醒（過期<=7天）
$sql_expired = "SELECT cu.coup_id, c.coup_name
                FROM coupon_usage cu
                JOIN coupon c ON cu.coup_id = c.coup_id
                WHERE cu.mem_id = ?
                  AND cu.usage_alert_expired_shown = 0
                  AND cu.usage_status = 0
                  AND c.coup_expiration_time < ?
                  AND c.coup_expiration_time >= DATE_SUB(?, INTERVAL 7 DAY)";
$stmt = $conn->prepare($sql_expired);
if ($stmt) {
    $stmt->bind_param("iss", $mem_id, $now, $now);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $alerts[] = "您的優惠券「{$row['coup_name']}」已過期";
        $cu_coup_id = (int)$row['coup_id'];
        $conn->query(
            "UPDATE coupon_usage
             SET usage_alert_expired_shown = 1
             WHERE coup_id = {$cu_coup_id} AND mem_id = {$mem_id}"
        );
    }
    $stmt->close();
}

// 儲存提醒到 session
$_SESSION['coupon_alerts'] = $alerts;


// =======================================================
// ✅ 待審核 / 未繳費：從 member_order_records 抓
// =======================================================
$pending_count = 0;
$unpaid_count  = 0;

if (tableExists($conn, 'member_order_records')) {

    // ✅ 待審核（mem_result = 0）
    $sql_pending = "SELECT COUNT(*) c
                    FROM member_order_records
                    WHERE mem_id = ?
                      AND mem_result = 0
                      AND deleted_at IS NULL";
    $pending_count = countBySql($conn, $sql_pending, "i", [$mem_id]);

    // ✅ 未繳費（審核通過但未繳費）
    $sql_unpaid = "SELECT COUNT(*) c
                   FROM member_order_records
                   WHERE mem_id = ?
                     AND mem_result = 1
                     AND mem_ord_state = 1
                     AND deleted_at IS NULL";
    $unpaid_count = countBySql($conn, $sql_unpaid, "i", [$mem_id]);
}

// ✅ 只要有未繳費訂單：登入後立刻跳
$hasUnpaidOrder = $unpaid_count > 0;


// =======================================================
// ✅ 收藏/上課中（保留已上過計算但不顯示）
// =======================================================
$fav_count       = 0;
$inclass_count   = 0;
$completed_count = 0; // 不顯示，但保留不影響

// ---- (B) 收藏課程：自動偵測常見表名 ----
// ✅ 修正重點：把 member_favorites 放進候選（你收藏用的表）
// 這樣離開頁面再回來，PHP 重新算 fav_count 也不會變 0
$favTables = [
    'member_favorites',   // ✅ 新增（最優先）
    'favorites',
    'course_favorites',
    'favorite_courses',
    'mem_favorites',
    'course_collect',
];

$favTableFound = '';
foreach ($favTables as $t) {
    if (tableExists($conn, $t)) { $favTableFound = $t; break; }
}
if ($favTableFound !== '') {
    $fav_count = countBySql($conn, "SELECT COUNT(*) c FROM {$favTableFound} WHERE mem_id = ?", "i", [$mem_id]);
} else {
    $fav_count = 0;
}

// ---- (C) 上課中 / 已上過：依你最新規則 ----
if ($isMember && tableExists($conn, 'member_order_records') && tableExists($conn, 'course')) {

    // 1) 撈出此會員「已審核 + 已繳費」的所有訂單 mem_ord_item
    $sql_items = "SELECT mem_ord_item
                  FROM member_order_records
                  WHERE mem_id = ?
                    AND mem_result = 1
                    AND mem_ord_state = 0
                    AND deleted_at IS NULL";

    $stmt = $conn->prepare($sql_items);
    if ($stmt) {
        $stmt->bind_param("i", $mem_id);
        $stmt->execute();
        $rs = $stmt->get_result();

        // 2) 從 JSON item 解析出 cour_id（去重）
        $courseIds = [];
        while ($row = $rs->fetch_assoc()) {
            $raw = (string)($row['mem_ord_item'] ?? '');
            $arr = json_decode($raw, true);

            if (is_array($arr)) {
                foreach ($arr as $it) {
                    $cid = (int)($it['id'] ?? 0);
                    if ($cid > 0) $courseIds[$cid] = true;
                }
            }
        }
        $stmt->close();

        $ids = array_keys($courseIds);

        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));

            // 上課中：只要 course.cour_state=0 就算上課中
            $sql_in = "SELECT COUNT(*) c
                       FROM course
                       WHERE cour_state = 0
                         AND cour_id IN ($placeholders)";
            $stmt2 = $conn->prepare($sql_in);
            if ($stmt2) {
                $stmt2->bind_param($types, ...$ids);
                $stmt2->execute();
                $inclass_count = (int)(($stmt2->get_result()->fetch_assoc()['c'] ?? 0));
                $stmt2->close();
            }

            // 已上過：course.cour_state<>0 且曾購買（已審核+已繳費）
            $sql_done = "SELECT COUNT(*) c
                         FROM course
                         WHERE cour_state <> 0
                           AND cour_id IN ($placeholders)";
            $stmt3 = $conn->prepare($sql_done);
            if ($stmt3) {
                $stmt3->bind_param($types, ...$ids);
                $stmt3->execute();
                $completed_count = (int)(($stmt3->get_result()->fetch_assoc()['c'] ?? 0));
                $stmt3->close();
            }
        }
    }
}

// =======================================================
// ✅ 新增：退款/退費申請中 & 本月課堂數
// =======================================================
$refund_pending_count    = 0;
$this_month_class_count  = 0;

/* ---------- (1) 退款/退費申請中 ---------- */
$refundTable = findFirstExistingTable($conn, [
    'refund_requests',
    'refund_request',
    'refunds',
    'refund_records',
    'course_refunds',
    'member_refunds',
    'refund_apply',
    'refund_apply_records'
]);

if ($refundTable !== '') {
    $colMem   = findFirstExistingColumn($conn, $refundTable, ['mem_id', 'member_id']);
    $colState = findFirstExistingColumn($conn, $refundTable, ['ref_state', 'refund_state', 'state', 'status']);
    $colDel   = findFirstExistingColumn($conn, $refundTable, ['deleted_at', 'deleted', 'is_deleted']);

    if ($colMem !== '' && $colState !== '') {
        $where = "{$colMem} = ? AND {$colState} = 0";
        if ($colDel !== '') {
            $where .= " AND ({$colDel} IS NULL OR {$colDel} = 0 OR {$colDel} = '')";
        }
        $sql_refund = "SELECT COUNT(*) c FROM {$refundTable} WHERE {$where}";
        $refund_pending_count = countBySql($conn, $sql_refund, "i", [$mem_id]);
    }
}

/* ---------- (2) 本月課堂數 ---------- */
$paidCourseIds = [];

if ($isMember && tableExists($conn, 'member_order_records')) {
    $sql_items_for_month = "SELECT mem_ord_item
                            FROM member_order_records
                            WHERE mem_id = ?
                              AND mem_result = 1
                              AND mem_ord_state = 0
                              AND deleted_at IS NULL";
    $stmtM = $conn->prepare($sql_items_for_month);
    if ($stmtM) {
        $stmtM->bind_param("i", $mem_id);
        $stmtM->execute();
        $rsM = $stmtM->get_result();
        while ($rowM = $rsM->fetch_assoc()) {
            $rawM = (string)($rowM['mem_ord_item'] ?? '');
            $arrM = json_decode($rawM, true);
            if (is_array($arrM)) {
                foreach ($arrM as $itM) {
                    $cidM = (int)($itM['id'] ?? 0);
                    if ($cidM > 0) $paidCourseIds[$cidM] = true;
                }
            }
        }
        $stmtM->close();
    }
}

$courseIdsForMonth = array_keys($paidCourseIds);

if (!empty($courseIdsForMonth)) {
    $timeTable = findFirstExistingTable($conn, [
        'course_time',
        'course_times',
        'coursetime',
        'course_schedule',
        'course_schedules',
        'class_times',
        'class_time'
    ]);

    if ($timeTable !== '') {
        $colCourId = findFirstExistingColumn($conn, $timeTable, ['cour_id', 'course_id', 'cid']);
        $colDate   = findFirstExistingColumn($conn, $timeTable, [
            'course_ti_date',
            'cour_date',
            'course_date',
            'class_date',
            'date',
            'ct_date',
            'lesson_date'
        ]);

        if ($colCourId !== '' && $colDate !== '') {
            $firstDay = date('Y-m-01');
            $lastDay  = date('Y-m-t');

            $placeholders = implode(',', array_fill(0, count($courseIdsForMonth), '?'));
            $types = str_repeat('i', count($courseIdsForMonth));

            $sql_month = "SELECT COUNT(*) c
                          FROM {$timeTable}
                          WHERE {$colCourId} IN ({$placeholders})
                            AND DATE({$colDate}) BETWEEN ? AND ?";

            $stmtT = $conn->prepare($sql_month);
            if ($stmtT) {
                $bindTypes = $types . "ss";
                $params = array_merge($courseIdsForMonth, [$firstDay, $lastDay]);
                $stmtT->bind_param($bindTypes, ...$params);
                $stmtT->execute();
                $this_month_class_count = (int)(($stmtT->get_result()->fetch_assoc()['c'] ?? 0));
                $stmtT->close();
            }
        }
    }
}

// ---- (D) 鈴鐺通知數：待審核 + 未繳費 ----
$bell_count = $pending_count + $unpaid_count;

// ---- (E) 鈴鐺提示訊息 ----
$bell_messages = [];
if ($unpaid_count > 0)  $bell_messages[] = "您有 {$unpaid_count} 筆訂單尚未繳費喔";
if ($pending_count > 0) $bell_messages[] = "您有 {$pending_count} 筆訂單正在待審核中";
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= htmlspecialchars($SITE_NAME) ?></title>

  <!-- Bootstrap & Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

  <!-- SweetAlert2 -->
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <!-- 其他靜態資源 -->
  <link rel="stylesheet" href="style.css">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

  <style>
    #qrDisplayArea { transition: all 0.3s ease; }

    /* =============================
       ✅ 右上鈴鐺 + 小視窗（浮動）
       ============================= */
    .mini-hub {
      position: fixed;
      right: 18px;
      top: 96px; /* 避開 navbar */
      z-index: 9999;
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 10px;
      user-select: none;
    }

    .mini-bell {
      position: relative;
      width: 48px;
      height: 48px;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 10px 30px rgba(0,0,0,.12);
      display: grid;
      place-items: center;
      cursor: pointer;
      border: 1px solid rgba(0,0,0,.06);
    }

    .mini-bell i { font-size: 22px; }

    .mini-bell .badge-dot {
      position: absolute;
      right: -6px;
      top: -6px;
      min-width: 22px;
      height: 22px;
      border-radius: 999px;
      background: #ffc107;
      color: #000;
      font-weight: 800;
      font-size: 12px;
      display: grid;
      place-items: center;
      border: 2px solid #fff;
      padding: 0 6px;
    }

    .mini-panel {
      width: 340px;
      background: #fff;
      border-radius: 18px;
      box-shadow: 0 12px 40px rgba(0,0,0,.14);
      border: 1px solid rgba(0,0,0,.06);
      overflow: hidden;
      transform: translateY(-4px);
      display: none;
    }

    .mini-panel.show { display: block; }

    .mini-panel .mini-header {
      padding: 12px 14px;
      background: #f7f2e7;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }

    .mini-panel .mini-header .title {
      font-weight: 800;
      letter-spacing: .5px;
    }

    .mini-panel .mini-grid {
      padding: 14px;
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 10px;
    }

    .mini-panel .mini-card {
      border: 1px solid rgba(0,0,0,.08);
      border-radius: 14px;
      padding: 10px 8px;
      text-align: center;
      background: #fff;
    }

    .mini-panel .mini-card .label {
      font-size: 13px;
      color: rgba(0,0,0,.65);
      margin-bottom: 6px;
      font-weight: 700;
    }

    .mini-panel .mini-card .num {
      font-size: 20px;
      font-weight: 900;
    }

    .mini-panel .mini-actions {
      padding: 12px 14px 14px;
      display: flex;
      gap: 10px;
      justify-content: flex-end;
    }

    .mini-toast {
      position: fixed;
      right: 88px;
      top: 108px;
      z-index: 10000;
      background: #fff3cd;
      border: 1px solid rgba(0,0,0,.08);
      border-radius: 16px;
      padding: 10px 14px;
      box-shadow: 0 10px 30px rgba(0,0,0,.12);
      display: none;
      max-width: 320px;
      line-height: 1.4;
      font-weight: 700;
    }
    .mini-toast.show { display: block; }
  </style>

  <?php require_once __DIR__ . '/ngrok_config.php'; ?>
  <script>
    window.APP_BASE_0928 = <?= json_encode(ngrok_url(BASE_0928)); ?>;
  </script>
</head>

<body class="home-page">
  <?php include 'navbar.php'; ?>

  <!-- ==================== ✅ 右上角鈴鐺 + 小視窗 ==================== -->
  <div class="mini-hub">
    <div class="mini-bell" id="miniBell" title="通知 / 快捷資訊">
      <i class="bi bi-bell-fill"></i>
      <?php if ($bell_count > 0): ?>
        <div class="badge-dot"><?= (int)$bell_count ?></div>
      <?php endif; ?>
    </div>

    <div class="mini-panel" id="miniPanel">
      <div class="mini-header">
        <div class="title"><i class="bi bi-grid-3x3-gap-fill me-2"></i>會員快捷資訊</div>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="miniCloseBtn">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="mini-grid">
        <?php if ($isMember): ?>
          <div class="mini-card">
            <div class="label">待審核</div>
            <div class="num"><?= (int)$pending_count ?></div>
          </div>
          <div class="mini-card">
            <div class="label">未繳費</div>
            <div class="num"><?= (int)$unpaid_count ?></div>
          </div>

          <div class="mini-card">
            <div class="label">收藏課程</div>
            <div class="num" id="miniFavCount"><?= (int)$fav_count ?></div>
          </div>

          <div class="mini-card">
            <div class="label">上課中</div>
            <div class="num"><?= (int)$inclass_count ?></div>
          </div>

          <div class="mini-card">
            <div class="label">退費申請中</div>
            <div class="num"><?= (int)$refund_pending_count ?></div>
          </div>
          <div class="mini-card">
            <div class="label">本月課堂數</div>
            <div class="num"><?= (int)$this_month_class_count ?></div>
          </div>

        <?php else: ?>
          <div class="mini-card" style="grid-column: 1 / -1;">
            <div class="label">收藏課程</div>
            <div class="num" id="miniFavCount"><?= (int)$fav_count ?></div>
          </div>
        <?php endif; ?>
      </div>

      <div class="mini-actions">
        <?php if ($isMember): ?>
          <a class="btn btn-sm btn-primary" href="my_orders.php"><i class="bi bi-receipt-cutoff me-1"></i>我的訂單</a>
          <a class="btn btn-sm btn-outline-primary" href="my_courses.php"><i class="bi bi-journal-check me-1"></i>我的課程</a>
        <?php else: ?>
          <a class="btn btn-sm btn-primary" href="favorites.php"><i class="bi bi-heart-fill me-1"></i>我的收藏</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="mini-toast" id="miniToast"></div>
  <!-- ==================== ✅ 右上角鈴鐺 + 小視窗 end ==================== -->

  <!-- ==================== Hero ==================== -->
  <section id="hero" class="hero d-flex align-items-center text-center">
    <div class="container">
      <p class="lead">歡迎來到 <?= htmlspecialchars($SITE_NAME) ?></p>
      <h3 class="fw-bold">搞不定？只差這一「課」！</h3>
      <a href="#about" class="btn btn-primary btn-lg mb-3">開始探索</a>

      <!-- 只保留簽到 QR Code -->
      <div class="text-center mt-3">
        <button id="qrToggleBtnSignin" class="btn btn-success" onclick="showSigninQRCode()">
          <i class="bi bi-qr-code"></i> 簽到 QR Code
        </button>
      </div>

      <div id="qrDisplayArea" style="display: none;">
        <div class="card mt-3 mx-auto shadow" style="max-width: 320px; border-radius: 16px; overflow: hidden;">
          <div class="card-header bg-success text-white position-relative text-center">
            <h6 class="mb-0">
              <i class="bi bi-qr-code"></i> <strong>簽到 QRCode</strong>
            </h6>
            <button type="button" class="btn-close position-absolute top-0 end-0 m-2" aria-label="Close" onclick="hideQRCodeArea()"></button>
          </div>
          <div class="card-body d-flex flex-column align-items-center justify-content-center" style="padding: 20px;">
            <div id="heroQrCodeContainer" class="mb-3" style="width: 180px; height: 180px;"></div>
            <button class="btn btn-sm btn-outline-secondary" onclick="refreshHeroQRCode()">
              <i class="bi bi-arrow-clockwise"></i> 重新生成
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ==================== About ==================== -->
  <section id="about" class="help-section py-5">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-6">
          <h2 class="mb-3">關於我們</h2>
          <hr class="mb-4" style="width: 50px; border: 2px solid #151313;">
          <p>我們是一個致力於推動教育創新的團隊，提供多元課程與彈性學習平台，協助學生、教師與管理者輕鬆連結與成長。</p>
          <p>無論你是學習者還是教學者，都能在這裡找到適合的工具與資源，一起打造高效與有溫度的學習環境。</p>
          <div class="btn-row mt-3">
            <a href="about.php" class="btn-custom">了解更多</a>
            <a href="https://lin.ee/t4oq0DN" target="_blank" rel="noopener" class="btn-custom btn-custom--green">加入 LINE 好友</a>
          </div>
        </div>
        <div class="col-lg-6 text-center">
          <img src="images/about.jpg" alt="示例圖片" class="about-image">
        </div>
      </div>
    </div>
  </section>

  <!-- ==================== Features ==================== -->
  <section id="features" class="py-5">
    <div class="container">
      <div class="row mb-4 d-flex align-items-center text-left">
        <div class="col-lg-6">
          <h2 class="section-title">課程介紹</h2>
          <hr class="mb-4" style="width: 50px; border: 2px solid #151313;">
          <p class="section-description">我們提供多元化的課程內容，涵蓋學術補強、技能培訓與興趣探索，滿足不同學習需求。</p>
          <p class="section-description">課程設計由專業教師團隊規劃，結合理論與實務，提升學生的學習效率與實戰能力。</p>
          <p class="section-description">無論是線上還是實體學習，皆可彈性選擇，讓學習更自由、更有效率。</p>
        </div>
      </div>

      <button id="toggleScheduleBtn" class="btn btn-primary mb-3">顯示課表</button>
      <div id="courseSchedule" style="display: none;"></div>

      <script>
        function loadCourseSchedule(url) {
          const scheduleDiv = document.getElementById('courseSchedule');
          const btn = document.getElementById('toggleScheduleBtn');

          fetch(url)
            .then(r => r.text())
            .then(html => {
              scheduleDiv.innerHTML = html;
              scheduleDiv.style.display = 'block';
              if (btn) btn.textContent = '隱藏課表';
            })
            .catch(() => {
              scheduleDiv.innerHTML = '<p style="color:red;">無法載入課表。</p>';
              scheduleDiv.style.display = 'block';
            });
        }

        document.getElementById('toggleScheduleBtn').addEventListener('click', function () {
          const scheduleDiv = document.getElementById('courseSchedule');
          const isHidden = (scheduleDiv.style.display === 'none' || scheduleDiv.style.display === '');

          if (isHidden) {
            loadCourseSchedule('course.php');
          } else {
            scheduleDiv.style.display = 'none';
            this.textContent = '顯示課表';
          }
        });

        function WK_click(type, value) {
          const scheduleDiv = document.getElementById('courseSchedule');
          if (!scheduleDiv) return;

          const currentMondayInput = scheduleDiv.querySelector('#wkCurrentMonday');
          let start = currentMondayInput ? currentMondayInput.value : '';

          const activeModeBtn = scheduleDiv.querySelector('.wk-mode.active');
          let mode = activeModeBtn ? activeModeBtn.dataset.mode : 'location';

          if (type === 'nav') {
            start = value;
          } else if (type === 'mode') {
            mode = value;
          }

          const params = new URLSearchParams();
          if (start) params.set('start', start);
          if (mode)  params.set('mode', mode);

          const url = 'course.php' + (params.toString() ? '?' + params.toString() : '');
          loadCourseSchedule(url);
        }

        window.WK_click = WK_click;
      </script>

      <?php include __DIR__ . '/class_card.php'; ?>
    </div>
  </section>

  <!-- ==================== Checkout Modal ==================== -->
  <div class="modal" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="checkoutModalLabel">購買明細</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-bold">訂單編號：</label>
            <span id="orderNumber"></span>
          </div>

          <ul id="checkoutDetails" class="list-group"></ul>

          <div class="mb-3">
            <label for="couponSelect" class="form-label">選擇優惠券</label>
            <select class="form-select" id="couponSelect" onchange="applySelectedCoupon()">
              <option value="">-- 請選擇優惠券 --</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">家長姓名</label>
            <p class="form-control-plaintext fw-bold"><?= htmlspecialchars($parent_name) ?></p>
          </div>

          <div class="mb-3">
            <label class="form-label">學生年齡</label>
            <p class="form-control-plaintext fw-bold"><?= htmlspecialchars($ageText) ?></p>
          </div>

          <div class="mb-3">
            <label class="form-label">家長 E-mail</label>
            <p class="form-control-plaintext fw-bold"><?= htmlspecialchars($email) ?></p>
          </div>

          <div class="mb-3" id="paymentMethodSection">
            <label class="form-label">選擇付款方式：<span class="text-danger">*必填</span></label>
            <div>
              <input type="radio" name="paymentMethod" value="transfer" id="paymentTransfer" /> 轉帳
              <input type="radio" name="paymentMethod" value="linepay" id="paymentLinePay" class="ms-3" /> LINE Pay
            </div>
          </div>

          <div class="mt-3 d-flex flex-column align-items-end me-3">
            <hr class="divider w-100">
            <div class="amount-list text-end">
              <div><span class="me-2">原始總金額：</span><span id="modalTotalPrice">NT$ 0</span></div>
              <div><span class="me-2">折抵金額：</span><span id="couponDiscount">NT$ 0</span></div>
              <div class="fw-bold"><span class="me-2">應付金額：</span><span id="payableAmount">NT$ 0</span></div>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
          <button type="button" class="btn btn-primary" id="showQuestionnaireBtn" onclick="confirmCheckout()">確認結帳</button>
        </div>
      </div>
    </div>
  </div>

  <!-- 問卷 Modal -->
  <div id="questionnaireModal" class="modal fade" tabindex="-1" aria-labelledby="questionnaireModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="questionnaireModalLabel">問卷調查</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="questions"></div>
        <div class="modal-footer">
          <input type="hidden" id="mem_id" value="<?= $_SESSION['mem_id'] ?? '' ?>">
          <button type="button" class="btn btn-primary" onclick="submitSurvey()">提交問卷</button>
        </div>
      </div>
    </div>
  </div>

  <!-- 訂單確認 Modal -->
  <div class="modal fade" id="orderConfirmModal" tabindex="-1" aria-labelledby="orderConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="orderConfirmModalLabel">訂單明細確認</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <ul id="confirmationDetails" class="list-group mb-3"></ul>
          <div id="confirmationTotal" class="fw-bold"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
          <button type="button" class="btn btn-primary" onclick="submitFinalOrder()">確認送出訂單與問卷</button>
        </div>
      </div>
    </div>
  </div>

  <button id="backToTop" class="back-to-top">↑</button>

  <?php
  $sql = "SELECT tea_name, tea_introduction FROM teacher WHERE tea_state = 0 LIMIT 4";
  $result = $conn->query($sql);
  ?>

  <section id="coach-section" class="help-section py-5">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-6">
          <h2 class="mb-3">老師介紹</h2>
          <hr class="mb-4 custom-hr">
          <p>我們的專業老師團隊擁有豐富經驗與熱情，歡迎您認識我們的老師！</p>
          <a href="coach.php" class="btn btn-custom mt-3">了解更多</a>
        </div>
        <div class="col-lg-6">
          <div class="image-grid">
            <?php
            $imageIndex = 1;
            if ($result && $result->num_rows > 0) {
              while ($row = $result->fetch_assoc()) {
                $imgPath = "images/c" . $imageIndex . ".jpg";
                echo '
                  <div class="image-container">
                    <img src="' . $imgPath . '" alt="老師' . $imageIndex . '" class="zoom-image">
                    <div class="overlay">' . htmlspecialchars($row['tea_name']) . '</div>
                  </div>';
                $imageIndex++;
              }
            } else {
              echo '<p>目前無可顯示的老師。</p>';
            }
            ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 聯絡我們區塊 -->
  <section id="contact-section" class="contact-section">
    <div class="container-fluid">
      <div class="row">
        <div class="col-md-6 contact-info">
          <h2>聯絡我們</h2>
          <p><strong class="bi bi-geo-alt-fill">地址</strong><br> 臺中市霧峰區吉峰東路168號</p>
          <p><strong class="bi bi-envelope-fill">電子信箱</strong><br> <a href="mailto:cyut20251202@gmail.com">cyut20251202@gmail.com</a></p>
          <p><strong class="bi bi-telephone-fill">聯絡電話</strong><br>0912345678</p>
          <div class="social-icons">
            <a href="https://www.facebook.com/" target="_blank" class="social-btn"><i class="bi bi-facebook"></i></a>
            <a href="https://www.instagram.com/" target="_blank" class="social-btn"><i class="bi bi-instagram"></i></a>
            <a href="https://www.youtube.com/" target="_blank" class="social-btn"><i class="bi bi-youtube"></i></a>
          </div>
        </div>
        <div class="col-md-6 contact-image"></div>
      </div>
    </div>
  </section>

  <?php include 'footer.php'; ?>

  <!-- ✅ 未繳費提醒 Modal（只要有未繳費就跳） -->
  <div class="modal fade" id="overdueModal" tabindex="-1" aria-labelledby="overdueModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="overdueModalLabel">付款提醒</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
        </div>
        <div class="modal-body">
          ⚠️ 您有訂單尚未完成付款，請盡快完成付款！
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">知道了</button>
          <button type="button" class="btn btn-primary" onclick="window.location.href='my_orders.php'">
            前往繳費
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- ==================== 全站 JS ==================== -->
  <script src="main.js"></script>
  <script>
    window.memId = <?= json_encode($_SESSION['login']['mem_id'] ?? null) ?>;
    window.IS_LOGGED_IN = true;
    console.log("當前登入的 memId：", window.memId);
  </script>

  <script>
    window.cbConfig = { chatId: "0b55fe9f-fbe3-4efc-b65d-d0a6abd0a1af" };
  </script>
  <script src="https://app.chatbit.co/embed.min.js" defer></script>

  <!-- 優惠券提醒 -->
  <?php if (!empty($_SESSION['coupon_alerts'])): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      Swal.fire({
        title: '優惠券提醒',
        html: <?= json_encode(implode('<br><br>', $_SESSION['coupon_alerts'])) ?>,
        icon: 'info',
        confirmButtonText: '知道了',
        customClass: { popup: 'swal2-rounded' }
      });
    });
  </script>
  <?php unset($_SESSION['coupon_alerts']); ?>
  <?php endif; ?>

  <!-- ✅ 只要有未繳費訂單：登入後立刻跳 -->
  <?php if ($hasUnpaidOrder): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const el = document.getElementById('overdueModal');
      if (!el) return;
      const modal = new bootstrap.Modal(el, { backdrop: 'static', keyboard: true });
      modal.show();
    });
  </script>
  <?php endif; ?>

  <script>
  /* ---------------------------
   *  ✅ 右上鈴鐺 + 小視窗互動
   * --------------------------- */
  (function(){
    const bell   = document.getElementById('miniBell');
    const panel  = document.getElementById('miniPanel');
    const close  = document.getElementById('miniCloseBtn');
    const toast  = document.getElementById('miniToast');

    const messages = <?= json_encode($bell_messages, JSON_UNESCAPED_UNICODE) ?>;

    function showToastOnce(){
      if (!toast) return;
      if (!messages || messages.length === 0) return;

      if (sessionStorage.getItem('miniToastShown') === '1') return;
      sessionStorage.setItem('miniToastShown', '1');

      toast.innerHTML = messages.join('<br>');
      toast.classList.add('show');

      setTimeout(() => toast.classList.remove('show'), 4500);
    }

    function togglePanel(){
      if (!panel) return;
      panel.classList.toggle('show');
    }
    function hidePanel(){
      if (!panel) return;
      panel.classList.remove('show');
    }

    bell?.addEventListener('click', (e)=>{
      e.stopPropagation();
      togglePanel();
    });
    close?.addEventListener('click', (e)=>{
      e.stopPropagation();
      hidePanel();
    });

    document.addEventListener('click', ()=>{
      hidePanel();
    });
    panel?.addEventListener('click', (e)=> e.stopPropagation());

    document.addEventListener('DOMContentLoaded', showToastOnce);
  })();
  </script>

  <script>
  /* ---------------------------
   *  只有簽到 QR Code 的功能
   * --------------------------- */
  function hideQRCodeArea() {
    document.getElementById('qrDisplayArea').style.display = 'none';
    const container = document.getElementById('heroQrCodeContainer');
    container.innerHTML = '';
  }

  function utf8_to_b64(str) {
    return btoa(unescape(encodeURIComponent(str)));
  }

  let qrCodeInstance = null;

  function showSigninQRCode() {
    const area = document.getElementById('qrDisplayArea');
    const container = document.getElementById('heroQrCodeContainer');

    area.style.display = 'block';
    container.innerHTML = '';

    const stuId   = window.memId;
    const stuName = <?= json_encode($_SESSION['login']['mem_student_name'] ?? '') ?>;

    const payload = {
      type: 'signin',
      mem_id: stuId,
      mem_student_name: stuName
    };

    const encodedData = utf8_to_b64(JSON.stringify(payload));

    qrCodeInstance = new QRCode(container, {
      text: encodedData,
      width: 180,
      height: 180,
      colorDark: "#28a745",
      colorLight: "#ffffff",
      correctLevel: QRCode.CorrectLevel.M
    });
  }

  function refreshHeroQRCode() {
    showSigninQRCode();
  }

  window.addEventListener("pageshow", e => {
    const nav = performance.getEntriesByType("navigation")[0];
    if (e.persisted || (nav && nav.type === "back_forward")) {
      location.reload();
    }
  });
  </script>

</body>
</html>
