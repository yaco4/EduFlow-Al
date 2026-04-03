<?php 
session_start();
if (!isset($_SESSION['mem_id'])) {
    header("Location: login.php");
    exit;
}

$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';

/* ✅ 自動更新過期狀態 */
$conn->query("
    UPDATE coupon 
    SET coup_state = 1 
    WHERE coup_expiration_time < NOW() 
    AND (coup_state = 0 OR coup_state IS NULL)
");

$conn->query("
    UPDATE coupon_usage cu
    JOIN coupon c ON cu.coup_id = c.coup_id
    SET cu.usage_status = 2
    WHERE c.coup_expiration_time < NOW()
    AND (c.coup_state = 1 OR c.coup_state IS NULL)
    AND cu.usage_status = 0
");

/* ✅ 三種狀態的查詢 */
function getCoupons($conn, $mem_id, $status) {
    $sql = "
        SELECT c.*, u.usage_status
        FROM coupon_usage u
        JOIN coupon c ON u.coup_id = c.coup_id
        WHERE u.mem_id = ?
          AND u.usage_status = ?
        ORDER BY c.coup_expiration_time ASC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $mem_id, $status);
    $stmt->execute();
    return $stmt->get_result();
}

$unused = getCoupons($conn, $mem_id, 0); // 未使用
$used = getCoupons($conn, $mem_id, 1);   // 已使用
$expired = getCoupons($conn, $mem_id, 2); // 已過期
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>我的優惠券</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    .coupon-card {
        border: 2px dashed #20c997;
        border-radius: 12px;
        background-color: #f8f9fa;
        transition: transform 0.2s ease;
    }
    .coupon-card:hover { transform: translateY(-4px); }
    .coupon-title { font-size: 1.3rem; font-weight: 700; color: #0d6efd; }
    .badge-code {
        font-family: monospace;
        font-size: 0.9rem;
        border: 1px solid #ccc;
        background-color: #fff;
    }
  </style>
</head>

<body>
<?php include 'navbar.php'; ?>

<div class="container mt-5 pt-4">
  <h2 class="mb-4"><i class="bi bi-ticket-perforated-fill"></i> 我的優惠券</h2>

  <!-- Nav Tabs -->
  <ul class="nav nav-tabs mb-3" id="couponTab" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="unused-tab" data-bs-toggle="tab" data-bs-target="#unused" type="button" role="tab">未使用</button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="used-tab" data-bs-toggle="tab" data-bs-target="#used" type="button" role="tab">已使用</button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="expired-tab" data-bs-toggle="tab" data-bs-target="#expired" type="button" role="tab">已過期</button>
    </li>
  </ul>

  <div class="tab-content" id="couponTabContent">

    <!-- 未使用 -->
    <div class="tab-pane fade show active" id="unused" role="tabpanel" aria-labelledby="unused-tab">
      <?php if ($unused->num_rows === 0): ?>
        <div class="alert alert-info text-center">目前沒有未使用的優惠券。</div>
      <?php else: ?>
        <div class="row g-4">
          <?php while ($c = $unused->fetch_assoc()): ?>
            <div class="col-md-6 col-lg-4">
              <div class="coupon-card p-4 h-100 shadow-sm">
                <div class="coupon-title mb-2"><?= htmlspecialchars($c['coup_name']) ?></div>
                <div class="coupon-description"><?= htmlspecialchars($c['coup_description']) ?></div>
                <div class="coupon-meta mt-3">
                  <i class="bi bi-calendar-event"></i> 有效期限：<br>
                  <?= date('Y-m-d', strtotime($c['coup_effective_time'])) ?> ~ <?= date('Y-m-d', strtotime($c['coup_expiration_time'])) ?>
                </div>
                <div class="mt-2">
                  <i class="bi bi-percent"></i> 折扣：
                  <strong>
                    <?= $c['coup_discount_type'] === 'percent'
                        ? $c['coup_discount_value'] . '%'
                        : 'NT$' . number_format($c['coup_discount_value'], 0) ?>
                  </strong>
                </div>
                <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                  <span class="badge bg-success">未使用</span>
                  <span class="badge bg-light text-dark badge-code">優惠碼：<?= htmlspecialchars($c['coup_random_number']) ?></span>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- 已使用 -->
    <div class="tab-pane fade" id="used" role="tabpanel" aria-labelledby="used-tab">
      <?php if ($used->num_rows === 0): ?>
        <div class="alert alert-info text-center">目前沒有已使用的優惠券。</div>
      <?php else: ?>
        <div class="row g-4">
          <?php while ($c = $used->fetch_assoc()): ?>
            <div class="col-md-6 col-lg-4">
              <div class="coupon-card p-4 h-100 shadow-sm opacity-75">
                <div class="coupon-title mb-2"><?= htmlspecialchars($c['coup_name']) ?></div>
                <div class="coupon-description"><?= htmlspecialchars($c['coup_description']) ?></div>
                <div class="coupon-meta mt-3">
                  <i class="bi bi-calendar-event"></i> 使用期限：<br>
                  <?= date('Y-m-d', strtotime($c['coup_effective_time'])) ?> ~ <?= date('Y-m-d', strtotime($c['coup_expiration_time'])) ?>
                </div>
                <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                  <span class="badge bg-secondary">已使用</span>
                  <span class="badge bg-light text-dark badge-code">優惠碼：<?= htmlspecialchars($c['coup_random_number']) ?></span>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- 已過期 -->
    <div class="tab-pane fade" id="expired" role="tabpanel" aria-labelledby="expired-tab">
      <?php if ($expired->num_rows === 0): ?>
        <div class="alert alert-info text-center">目前沒有已過期的優惠券。</div>
      <?php else: ?>
        <div class="row g-4">
          <?php while ($c = $expired->fetch_assoc()): ?>
            <div class="col-md-6 col-lg-4">
              <div class="coupon-card p-4 h-100 shadow-sm bg-light text-muted">
                <div class="coupon-title mb-2"><?= htmlspecialchars($c['coup_name']) ?></div>
                <div class="coupon-description"><?= htmlspecialchars($c['coup_description']) ?></div>
                <div class="coupon-meta mt-3">
                  <i class="bi bi-calendar-x"></i> 已於 <?= date('Y-m-d', strtotime($c['coup_expiration_time'])) ?> 過期
                </div>
                <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                  <span class="badge bg-danger">已過期</span>
                  <span class="badge bg-light text-dark badge-code">優惠碼：<?= htmlspecialchars($c['coup_random_number']) ?></span>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
