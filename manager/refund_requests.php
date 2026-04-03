<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_refunds');

require_once("db_connect.php");

// 使用獨立變數名稱，避免被 sidebar / navbar 影響
$mysqli = $conn;
$mysqli->set_charset("utf8");

// 退費申請列表 SQL
$sql = "SELECT 
    r.ref_id, 
    r.ref_reason, 
    r.ref_attended_sessions, 
    r.ref_remaining_sessions,
    r.ref_fees, 
    r.ref_actual_amount,
    r.ref_bank_account,
    r.ref_date, 
    r.ref_state,
    r.ref_reasons_for_failed,
    m.mem_student_name, 
    c.cour_name, 
    c.cour_price
FROM refund_request r
JOIN member m ON r.mem_id = m.mem_id
JOIN course c ON r.cour_id = c.cour_id
ORDER BY 
  CASE r.ref_state
    WHEN 1 THEN 0   -- 處理中排最前
    WHEN 0 THEN 1   -- 已核准
    WHEN 2 THEN 2   -- 已駁回
    ELSE 3
  END,
  r.ref_date DESC";

$refundResult = $mysqli->query($sql);
if ($refundResult === false) {
    die("查詢退費資料失敗：" . $mysqli->error);
}

// 狀態文字
$statusText = [
    0 => '已核准',
    1 => '處理中',
    2 => '已駁回'
];

// 將資料依 ref_state 分組
$grouped_refunds = [
    1 => [], // 處理中
    0 => [], // 已核准
    2 => []  // 已駁回
];

if ($refundResult instanceof mysqli_result && $refundResult->num_rows > 0) {
    while ($row = $refundResult->fetch_assoc()) {
        $state = (int)$row['ref_state'];
        if (!isset($grouped_refunds[$state])) {
            $grouped_refunds[$state] = [];
        }
        $grouped_refunds[$state][] = $row;
    }
}

// 標籤 / 樣式設定
$labels = [
    1 => '處理中',
    0 => '已核准',
    2 => '已駁回'
];

$iconClasses = [
    0 => 'fas fa-check-circle me-1',
    1 => 'fas fa-hourglass-half me-1',
    2 => 'fas fa-times-circle me-1'
];
$badgeClasses = [
    0 => 'bg-success',
    1 => 'bg-warning text-dark',
    2 => 'bg-danger'
];
$collapse_ids = [
    1 => 'processingSection',
    0 => 'approvedSection',
    2 => 'rejectedSection'
];
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>退費管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="refund_requests.css">
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <!-- 頁面標題與搜尋列 -->
  <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h3 class="mb-0"><i class="fas fa-receipt me-2"></i>退費申請管理</h3>
    <div style="max-width: 250px;">
      <input type="text" class="form-control" id="refundSearch" placeholder="搜尋關鍵字...">
    </div>

    <!-- （如果之後要做狀態篩選，可在這裡放 dropdown） -->
    <ul class="dropdown-menu" aria-labelledby="statusDropdown" style="min-width: 200px;">
      <li>
        <label class="dropdown-item">
          <input class="form-check-input me-2 status-filter" type="checkbox" value="已核准" checked>
          已核准
        </label>
      </li>
      <li>
        <label class="dropdown-item">
          <input class="form-check-input me-2 status-filter" type="checkbox" value="處理中" checked>
          處理中
        </label>
      </li>
      <li>
        <label class="dropdown-item">
          <input class="form-check-input me-2 status-filter" type="checkbox" value="已駁回" checked>
          已駁回
        </label>
      </li>
    </ul>
  </div>

  <!-- 搜尋結果「查無資料」 -->
  <div id="noResultsMessage" class="text-center text-muted my-5" style="display: none;">
    <i class="fas fa-search fa-2x mb-2"></i>
    <p>查無符合的退費申請</p>
  </div>

  <?php foreach ([1, 0, 2] as $state): ?>
    <?php if (!empty($grouped_refunds[$state])): ?>
      <div class="refund-section">
        <!-- 狀態標籤 -->
        <div class="mt-4 mb-2">
          <a class="text-decoration-none toggle-collapse"
             data-bs-toggle="collapse"
             href="#<?= $collapse_ids[$state] ?>"
             role="button"
             aria-expanded="<?= $state == 1 ? 'true' : 'false' ?>"
             aria-controls="<?= $collapse_ids[$state] ?>">
            <h4 class="mb-0">
              <span class="badge <?= $badgeClasses[$state] ?> d-inline-flex align-items-center">
                <i class="<?= $iconClasses[$state] ?>"></i>
                <?= $labels[$state] ?>（<?= count($grouped_refunds[$state]) ?> 筆）
                <i class="ms-2 collapse-arrow fas <?= $state == 1 ? 'fa-chevron-down' : 'fa-chevron-right' ?>"></i>
              </span>
            </h4>
          </a>
        </div>

        <!-- 卡片區塊 -->
        <div class="collapse <?= $state == 1 ? 'show' : '' ?>" id="<?= $collapse_ids[$state] ?>">
          <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
            <?php foreach ($grouped_refunds[$state] as $row): ?>
              <div class="col refund-card" 
                   data-search-text="<?= htmlspecialchars($row['cour_name'] . ' ' . $row['mem_student_name'] . ' ' . $row['ref_reason']) ?>">
                <div class="card shadow-sm h-100">
                  <div class="card-body">
                    <h5 class="card-title"><?= htmlspecialchars($row['cour_name']) ?></h5>
                    <h6 class="card-subtitle mb-2 text-muted">
                      <?= htmlspecialchars($row['mem_student_name']) ?> · <?= htmlspecialchars($row['ref_date']) ?>
                    </h6>

                    <p class="mb-1"><strong>課程費用：</strong> $<?= (int)$row['cour_price'] ?></p>
                    <p class="mb-1">
                      <strong>上課進度：</strong>
                      <?= (int)$row['ref_attended_sessions'] ?>/<?= (int)($row['ref_attended_sessions'] + $row['ref_remaining_sessions']) ?> 節
                    </p>
                    <p class="mb-1"><strong>手續費(5%)：</strong> $<?= (int)$row['ref_fees'] ?></p>
                    <p class="mb-1">
                      <strong>應退金額：</strong>
                      <span class="text-danger">$<?= (int)$row['ref_actual_amount'] ?></span>
                    </p>
                    <p>
                      <strong>理由：</strong><br>
                      <?= nl2br(htmlspecialchars($row['ref_reason'])) ?>
                    </p>

                    <p class="mb-1">
                      <strong>狀態：</strong><?= $statusText[$row['ref_state']] ?? '' ?>
                    </p>

                    <?php if ((int)$row['ref_state'] === 2 && !empty($row['ref_reasons_for_failed'])): ?>
                      <p class="mt-2 text-danger">
                        <strong>駁回原因：</strong><br>
                        <?= nl2br(htmlspecialchars($row['ref_reasons_for_failed'])) ?>
                      </p>
                    <?php endif; ?>

                    <?php if ((int)$row['ref_state'] === 1): ?>
                      <form method="post" action="process_refund.php" class="d-flex gap-2 mt-3">
                        <input type="hidden" name="ref_id" value="<?= (int)$row['ref_id'] ?>">

                        <button type="button"
                                class="btn btn-success btn-sm flex-fill"
                                data-bs-toggle="modal"
                                data-bs-target="#approveModal"
                                data-ref-id="<?= (int)$row['ref_id'] ?>"
                                data-bank-account="<?= htmlspecialchars($row['ref_bank_account']) ?>">
                          <i class="fas fa-check-circle"></i> 核准
                        </button>

                        <button type="button"
                                class="btn btn-danger btn-sm flex-fill"
                                data-bs-toggle="modal"
                                data-bs-target="#rejectModal"
                                data-ref-id="<?= (int)$row['ref_id'] ?>">
                          <i class="fas fa-times-circle"></i> 駁回
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>

  <!-- 核准確認 Modal -->
  <div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="post" action="process_refund.php">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="approveModalLabel">確認核准退費</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
          </div>
          <div class="modal-body">
            <div id="bank-account-info" class="mb-3"></div>
            確定要核准這筆退費申請嗎？
          </div>
          <div class="modal-footer">
            <input type="hidden" name="ref_id" id="approve-ref-id">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
            <button type="submit" name="action" value="approve" class="btn btn-success">確認核准</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- 駁回原因輸入 Modal -->
  <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="post" action="process_refund.php">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="rejectModalLabel">輸入退費失敗原因</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="ref_id" id="reject-ref-id">
            <div class="mb-3">
              <label for="ref_reasons_for_failed" class="form-label">駁回原因：</label>
              <textarea class="form-control" id="ref_reasons_for_failed" name="ref_reasons_for_failed" rows="3" required></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
            <button type="submit" name="action" value="reject" class="btn btn-danger">確認駁回</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="refund_requests.js"></script>
</body>
</html>
