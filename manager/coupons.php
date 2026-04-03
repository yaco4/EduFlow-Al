<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once("check_permission.php");
check_permission('approve_resources');

require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");

// 使用專用變數名稱，避免被 include 的檔案覆蓋
$couponResult = $mysqli->query("
  SELECT 
    c.*,
    COUNT(u.usage_id) AS total_distributed,
    SUM(CASE WHEN u.usage_status = 0 THEN 1 ELSE 0 END) AS unused_count,
    SUM(CASE WHEN u.usage_status = 1 THEN 1 ELSE 0 END) AS used_count,
    SUM(CASE WHEN u.usage_status = 2 THEN 1 ELSE 0 END) AS expired_count
  FROM coupon c
  LEFT JOIN coupon_usage u ON c.coup_id = u.coup_id
  GROUP BY c.coup_id
  ORDER BY c.coup_id DESC
");

if (!$couponResult) {
    die("優惠券資料查詢失敗：" . $mysqli->error);
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>優惠券管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <link href="coupons.css" rel="stylesheet"/>
  <link href="common.css" rel="stylesheet"/>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
<?php include 'navbar.php'; ?>  

<?php
if (isset($_SESSION['coupon_message'])) {
  $map = [
    'deleted' => '優惠券已刪除',
    'success' => '優惠券更新成功',
    'created' => '優惠券新增成功'
  ];
  $k = $_SESSION['coupon_message'];
  if (isset($map[$k])) {
      echo "<script>alert('".$map[$k]."');</script>";
  }
  unset($_SESSION['coupon_message']);
}
?>

<h2 class="title"><i class="fas fa-ticket-alt"></i> 優惠券管理</h2>

<!-- 將 nav-tabs（列表/新增）與搜尋/篩選放在同一行 -->
<div class="d-flex align-items-center justify-content-between mb-3">
  <ul class="nav nav-tabs" id="couponTab" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="list-tab" data-bs-toggle="tab" data-bs-target="#list" type="button" role="tab">
        優惠券列表
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="add-tab" data-bs-toggle="tab" data-bs-target="#add" type="button" role="tab">
        新增優惠券
      </button>
    </li>
  </ul>

  <div class="d-flex align-items-center ms-3" style="gap:10px; flex:1;">
    <input type="text" id="coupon-search" class="form-control"
           placeholder="🔍 搜尋優惠券名稱 / 優惠碼"
           style="max-width:520px; flex:1;" />

    <select id="coupon-type-filter" class="form-select" style="width:180px;">
      <option value="">所有折扣類型</option>
      <option value="fixed">固定金額</option>
      <option value="percent">百分比</option>
    </select>

    <select id="coupon-period-filter" class="form-select" style="width:180px;">
      <option value="all">所有期間</option>
      <option value="active">進行中</option>
      <option value="expired">已過期</option>
    </select>
  </div>
</div>

<div class="tab-content mt-3" id="couponTabContent">
  <!-- 列表 -->
  <div class="tab-pane fade show active" id="list" role="tabpanel" aria-labelledby="list-tab">
    <div class="table-container">
      <table class="table table-striped table-hover align-middle text-center">
        <thead>
          <tr>
            <th>#</th>
            <th class="text-start">名稱</th>
            <th>優惠碼</th>
            <th>折扣類型</th>
            <th>數值</th>
            <th>發放</th>
            <th>使用</th>
            <th>未使用</th>
            <th>期間</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody>
          <?php while ($row = $couponResult->fetch_assoc()): ?>
          <tr>
            <td><?= (int)$row['coup_id'] ?></td>
            <td class="text-start"><?= htmlspecialchars($row['coup_name']) ?></td>
            <td>
              <code class="bg-light text-dark px-2 py-1 rounded">
                <?= htmlspecialchars($row['coup_random_number']) ?>
              </code>
            </td>
            <td>
              <?php if ($row['coup_discount_type'] === 'fixed'): ?>
                <span class="badge bg-success">固定金額</span>
              <?php else: ?>
                <span class="badge bg-warning text-dark">百分比</span>
              <?php endif; ?>
            </td>
            <td class="fw-bold text-dark">
              <?php
                $val = $row['coup_discount_value'];
                $displayVal = (floor($val) == $val) ? intval($val) : number_format($val, 2);
                echo ($row['coup_discount_type'] === 'fixed')
                     ? $displayVal . '元'
                     : $displayVal . '%';
              ?>
            </td>
            <td><?= (int)$row['total_distributed'] ?></td>
            <td class="fw-bold text-dark"><?= (int)$row['used_count'] ?></td>
            <td class="fw-bold text-dark"><?= (int)$row['unused_count'] ?></td>
            <td>
              <?= htmlspecialchars($row['coup_effective_time']) ?>
              ~
              <?= htmlspecialchars($row['coup_expiration_time']) ?>
            </td>
            <td>
              <a href="edit_coupon.php?id=<?= (int)$row['coup_id'] ?>"
                 class="btn btn-sm btn-warning me-1" title="編輯">
                <i class="fa fa-pen-to-square"></i>
              </a>
              <a href="delete_coupon.php?id=<?= (int)$row['coup_id'] ?>"
                 class="btn btn-sm btn-danger"
                 onclick="return confirm('確定刪除？')" title="刪除">
                <i class="fa fa-trash"></i>
              </a>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- 新增 -->
  <div class="tab-pane fade" id="add" role="tabpanel" aria-labelledby="add-tab">
    <form id="coupon-form" action="add_coupon.php" method="POST" class="form-wrapper">
      <h4 class="title" style="margin-top:0;">新增優惠券</h4>
      <input type="hidden" name="code" id="coupon-code">

      <div class="form-row">
        <label for="c-name">名稱 <span class="required">*</span></label>
        <div class="field">
          <input id="c-name" type="text" name="name" class="form-control" required>
        </div>
      </div>

      <div class="form-row">
        <label for="c-type">折扣類型 <span class="required">*</span></label>
        <div class="field">
          <select id="c-type" name="type" class="form-select" required>
            <option value="fixed">固定金額</option>
            <option value="percent">百分比</option>
          </select>
        </div>
      </div>

      <div class="form-row">
        <label for="c-value">折扣值 <span class="required">*</span></label>
        <div class="field">
          <input id="c-value" type="number" step="0.01" name="value" class="form-control" required>
        </div>
      </div>

      <!-- 發送對象 -->
      <div class="form-row">
        <label for="send-type">發送對象 <span class="required">*</span></label>
        <div class="field">
          <select id="send-type" name="send_type" class="form-select" required>
            <option value="all">全部會員</option>
            <option value="custom">指定會員</option>
            <option value="no_course">未曾購課會員</option>
            <option value="course">課程發送</option>
          </select>
          <div class="form-hint">選擇「指定會員」或「課程發送」時，請於下方挑選名單。</div>
        </div>
      </div>

      <!-- 指定會員 -->
      <div class="form-row" id="member-select" style="display:none;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
          <label>選擇會員</label>
        </div>
        <div class="mb-2">
          <input type="text" id="member-search" class="form-control" placeholder="🔍搜尋會員姓名">
        </div>
        <div class="field" id="member-checkbox-container"></div>
      </div>

      <!-- 課程選擇 -->
      <div class="form-row" id="course-select" style="display:none;">
        <label for="courses">選擇課程</label>
        <div class="field">
          <select id="courses" class="form-select">
            <option value="">請選擇課程</option>
          </select>
        </div>
      </div>

      <!-- 課程學生選擇 -->
      <div class="form-row" id="course-student-select" style="display:none;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
          <label>選擇學生（可勾選）</label>
          <div>
            <button type="button" id="select-all-students" class="btn btn-sm btn-outline-primary me-1">全選</button>
            <button type="button" id="deselect-all-students" class="btn btn-sm btn-outline-secondary">全不選</button>
          </div>
        </div>
        <div class="mb-2">
          <input type="text" id="student-search" class="form-control" placeholder="🔍 搜尋學生姓名">
        </div>
        <div class="field" id="student-checkbox-container"></div>
      </div>

      <div class="form-row">
        <label for="c-start">起始時間 <span class="required">*</span></label>
        <div class="field">
          <input id="c-start" type="datetime-local" name="start" class="form-control" required>
        </div>
      </div>

      <div class="form-row">
        <label for="c-end">到期時間 <span class="required">*</span></label>
        <div class="field">
          <input id="c-end" type="datetime-local" name="end" class="form-control" required>
        </div>
      </div>

      <div class="form-row">
        <label for="c-desc">描述 <span class="required">*</span></label>
        <div class="field">
          <textarea id="c-desc" name="desc" rows="4" class="form-control" required></textarea>
        </div>
      </div>

      <div class="form-row" style="align-items:center; gap:12px;">
        <label class="no-width"></label>
        <div class="field">
          <button type="submit" class="btn">新增</button>
          <a href="coupons.php#list" class="btn btn-secondary">取消</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="coupons.js"></script>
</div>
</body>
</html>
