<?php  
session_start();
if (!isset($_SESSION['mem_id'])) {
    header("Location: after_login.php");
    exit;
}

$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';

/* 取得會員目前點數 */
$stmt = $conn->prepare("SELECT IFNULL(SUM(points_change),0) FROM points_history WHERE mem_id = ?");
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$stmt->bind_result($mem_points);
$stmt->fetch();
$stmt->close();

/* 取得會員已擁有的優惠券數量 */
$stmt = $conn->prepare("SELECT COUNT(*) 
                          FROM coupon_usage cu
                          JOIN coupon c ON cu.coup_id = c.coup_id
                          WHERE cu.mem_id = ? AND cu.usage_status = 0");
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$stmt->bind_result($owned_coupons);
$stmt->fetch();
$stmt->close();

/* 取得點數歷史紀錄 */
$stmt = $conn->prepare("SELECT points_change, reason, created_at 
                          FROM points_history 
                          WHERE mem_id = ? 
                          ORDER BY created_at DESC");
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$result = $stmt->get_result();
$history = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* 可兌換項目 */
$result = $conn->query("SELECT * FROM redeem_items ORDER BY created_at DESC");
$redeem_items = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>我的點數</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>

<body class="bg-light">
<?php include 'navbar.php'; ?>
<div class="container mt-5 pt-4">

<div class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2><i class="bi bi-stars"></i> 我的點數</h2>
    <span class="badge bg-info text-dark fs-6">
      已擁有 <?= $owned_coupons ?> 張優惠券
    </span>
  </div>

  <!-- Nav Tabs -->
  <ul class="nav nav-tabs mb-3" id="pointsTab" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="mypoints-tab" data-bs-toggle="tab" data-bs-target="#mypoints" type="button" role="tab">我的點數</button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="redeem-tab" data-bs-toggle="tab" data-bs-target="#redeem" type="button" role="tab">點數兌換區</button>
    </li>
  </ul>

  <!-- Tab Content -->
  <div class="tab-content" id="pointsTabContent">

    <!-- 我的點數 -->
    <div class="tab-pane fade show active" id="mypoints" role="tabpanel" aria-labelledby="mypoints-tab">
      <div class="card mb-4 shadow-sm">
        <div class="card-body text-center">
          <h3 class="text-primary"><?= $mem_points ?> 點</h3>
          <p class="mb-0">可用點數</p>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title">點數歷史紀錄</h5>
          <div class="table-responsive">
            <table class="table table-striped align-middle">
              <thead>
                <tr>
                  <th>日期</th>
                  <th>變動</th>
                  <th>原因</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($history)): ?>
                  <tr><td colspan="3" class="text-center text-muted">尚無紀錄</td></tr>
                <?php else: ?>
                  <?php foreach ($history as $row): ?>
                    <tr>
                      <td><?= $row['created_at'] ?></td>
                      <td class="<?= $row['points_change'] > 0 ? 'text-success' : 'text-danger' ?>">
                        <?= $row['points_change'] > 0 ? '+' : '' ?><?= $row['points_change'] ?>
                      </td>
                      <td><?= htmlspecialchars($row['reason']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- 點數兌換區 -->
    <div class="tab-pane fade" id="redeem" role="tabpanel" aria-labelledby="redeem-tab">
      <div class="row g-4">
        <?php foreach ($redeem_items as $item): ?>
          <?php $can_redeem = ($mem_points >= $item['item_points_required']); ?>
          <div class="col-md-4">
            <div class="card shadow-sm h-100">
              <?php if ($item['item_image']): ?>
                <img src="<?= htmlspecialchars($item['item_image']) ?>" class="card-img-top" alt="item">
              <?php endif; ?>
              <div class="card-body text-center">
                <h5 class="card-title"><?= htmlspecialchars($item['item_name']) ?></h5>
                <p class="card-text">需要 <strong><?= $item['item_points_required'] ?> 點</strong></p>
                <button 
                  type="button" 
                  class="btn w-100 <?= $can_redeem ? 'btn-outline-success' : 'btn-secondary' ?>" 
                  onclick="<?= $can_redeem ? "redeem({$item['item_id']})" : 'return false;' ?>" 
                  <?= $can_redeem ? '' : 'disabled' ?>>
                  <?= $can_redeem ? '兌換' : '點數不足' ?>
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="mt-3 text-muted text-center">兌換後將自動扣除點數。</p>
    </div>

  </div>
</div>

<?php include 'footer.php'; ?>

<script>
function redeem(itemId) {
    if (!confirm("確定要兌換嗎？")) return;

    fetch("redeem_points.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "item_id=" + itemId
    })
    .then(res => res.json())
    .then(data => {
        alert(data.message);
        if (data.status === "success") {
            location.reload();
        }
    })
    .catch(err => {
        alert("發生錯誤：" + err);
    });
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
