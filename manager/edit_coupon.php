<?php
require_once "db_connect.php";
if (session_status() === PHP_SESSION_NONE) session_start();

$coupon_id = $_GET['id'] ?? null;
if (!$coupon_id) die("缺少優惠券 ID");

// ✅ 更新處理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = intval($_POST['id']);
  $name = trim($_POST['name']);
  $type = trim($_POST['type']);
  $discount = (float)$_POST['discount'];
  $start = trim($_POST['start']);
  $end = trim($_POST['end']);
  $desc = trim($_POST['desc']);

  if ($name==='' || $desc==='' || $start==='' || $end==='') {
    echo "<script>alert('請完整填寫所有欄位');history.back();</script>"; exit;
  }

  $stmt = $conn->prepare("
    UPDATE coupon 
    SET coup_name=?, coup_description=?, coup_discount_type=?, coup_discount_value=?, coup_effective_time=?, coup_expiration_time=?
    WHERE coup_id=?");
  $stmt->bind_param("ssssssi", $name,$desc,$type,$discount,$start,$end,$id);
  $stmt->execute();
  $stmt->close();

  // 收回
  if (!empty($_POST['revoke'])) {
    foreach ($_POST['revoke'] as $mid) {
      $del = $conn->prepare("DELETE FROM coupon_usage WHERE coup_id=? AND mem_id=? AND usage_status=0 AND usage_used_at IS NULL");
      $del->bind_param("ii",$id,$mid);
      $del->execute();
      $del->close();
    }
  }

  // 補發
  if (!empty($_POST['grant'])) {
    foreach ($_POST['grant'] as $mid) {
      $chk = $conn->prepare("SELECT 1 FROM coupon_usage WHERE coup_id=? AND mem_id=?");
      $chk->bind_param("ii",$id,$mid);
      $chk->execute();
      $chk->store_result();
      if ($chk->num_rows === 0) {
        $ins = $conn->prepare("INSERT INTO coupon_usage (mem_id,coup_id,usage_status) VALUES (?,?,0)");
        $ins->bind_param("ii",$mid,$id);
        $ins->execute();
        $ins->close();
      }
      $chk->close();
    }
  }

  $_SESSION['coupon_message'] = 'success';
  header("Location: coupons.php");
  exit;
}

// 載入優惠券資料
$stmt = $conn->prepare("SELECT * FROM coupon WHERE coup_id=?");
$stmt->bind_param("i",$coupon_id);
$stmt->execute();
$coupon = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$coupon) die("找不到該優惠券");

// 🔹 讀取課程列表
$courses = [];
$courStmt = $conn->query("SELECT cour_id, cour_name FROM course ORDER BY cour_name ASC");
while ($row = $courStmt->fetch_assoc()) {
  $courses[] = $row;
}

// 🔹 讀取會員與課程關聯
$sql = "
  SELECT m.mem_id, m.mem_student_name, 
         c.cour_id, c.cour_name,
         CASE WHEN u.usage_id IS NULL THEN 0 ELSE 1 END AS has_coupon
  FROM member m
  LEFT JOIN member_course mc ON mc.mem_id = m.mem_id
  LEFT JOIN course c ON c.cour_id = mc.cour_id
  LEFT JOIN coupon_usage u ON m.mem_id = u.mem_id AND u.coup_id = ? AND u.usage_status = 0
  ORDER BY c.cour_name, m.mem_student_name ASC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i",$coupon_id);
$stmt->execute();
$result = $stmt->get_result();
$tempMembers = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ✅ 合併課程（防重、轉字串）
$members = [];
foreach ($tempMembers as $m) {
  $mid = $m['mem_id'];
  if (!isset($members[$mid])) {
    $members[$mid] = [
      'mem_id' => $m['mem_id'],
      'mem_student_name' => $m['mem_student_name'],
      'courses' => [],
      'course_ids' => [],
      'has_coupon' => $m['has_coupon']
    ];
  }
  if (!empty($m['cour_name'])) $members[$mid]['courses'][] = $m['cour_name'];
  if (!empty($m['cour_id'])) $members[$mid]['course_ids'][] = (string)$m['cour_id'];
}
foreach ($members as &$mem) {
  $mem['course_ids'] = array_values(array_unique($mem['course_ids']));
}
unset($mem);
$members = array_values($members);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<title>編輯優惠券</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background-color: #a5ad89; }
#content { margin-left: 250px; padding: 40px 60px; min-height: 100vh; background-color: #a5ad89; }
h1 { font-size: 1.8rem; font-weight: 700; color: #fff; padding: 12px 25px; border-radius: 8px; margin-bottom: 30px; display: inline-block; }
.form-section { background-color: #dfe4cf; border-radius: 8px; padding: 30px; margin-bottom: 40px; }
.form-label { font-weight: 600; color: #2e352a; }
.form-control, .form-select, textarea { border-radius: 6px; border: 1px solid #b8bca3; }
.accordion-button { background-color: #dfe4cf; color: #2e352a; font-weight: 600; }
.accordion-button:not(.collapsed) { background-color: #bfc7a2; }
.accordion-body { background-color: #f8f9f5; border-radius: 0 0 8px 8px; }
.scroll-box { max-height: 300px; overflow-y: auto; border: 1px solid #c5c9b2; border-radius: 6px; padding: 10px; background-color: #fff; }
.scroll-box::-webkit-scrollbar { width: 8px; }
.scroll-box::-webkit-scrollbar-thumb { background-color: #9ba68c; border-radius: 5px; }
.btn-primary { background-color: #4d5947; border: none; }
.btn-primary:hover { background-color: #3b4536; }
.btn-secondary { background-color: #868e72; border: none; }
.btn-secondary:hover { background-color: #6f765e; }
.btn-sm { padding: 3px 8px; font-size: 0.8rem; }
</style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <h1>編輯優惠券</h1>

  <form method="POST" class="row g-3 form-section">
    <input type="hidden" name="id" value="<?= htmlspecialchars($coupon['coup_id']) ?>">

    <div class="col-md-6">
      <label class="form-label">優惠券名稱</label>
      <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($coupon['coup_name']) ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label">折扣類型</label>
      <select name="type" class="form-select" required>
        <option value="fixed" <?= $coupon['coup_discount_type']==='fixed'?'selected':'' ?>>固定金額</option>
        <option value="percent" <?= $coupon['coup_discount_type']==='percent'?'selected':'' ?>>百分比</option>
      </select>
    </div>

    <div class="col-md-6">
      <label class="form-label">折扣值</label>
      <input type="number" step="0.01" name="discount" class="form-control" required value="<?= htmlspecialchars($coupon['coup_discount_value']) ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label">開始日期</label>
      <input type="datetime-local" name="start" class="form-control" required value="<?= date('Y-m-d\TH:i', strtotime($coupon['coup_effective_time'])) ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label">結束日期</label>
      <input type="datetime-local" name="end" class="form-control" required value="<?= date('Y-m-d\TH:i', strtotime($coupon['coup_expiration_time'])) ?>">
    </div>

    <!-- 🔽 課程篩選 -->
    <div class="col-12 mt-4">
      <label class="form-label fw-bold">依課程篩選學生</label>
      <div class="d-flex align-items-center gap-2">
        <select id="course-filter" class="form-select" style="max-width:300px;">
          <option value="">全部課程</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= htmlspecialchars($c['cour_id']) ?>"><?= htmlspecialchars($c['cour_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button" id="filterReset" class="btn btn-sm btn-outline-secondary">重置</button>
      </div>
    </div>

    <!-- 收回 / 補發 -->
    <div class="col-12 mt-4">
      <div class="accordion" id="couponAccordion">
        <div class="accordion-item">
          <h2 class="accordion-header" id="headingManage">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseManage">
              收回 / 補發優惠券
            </button>
          </h2>
          <div id="collapseManage" class="accordion-collapse collapse">
            <div class="accordion-body">
              <div class="row gy-4">
                <!-- 已發放 -->
                <div class="col-md-6">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">已發放會員 <span class="badge bg-secondary">可收回</span></h5>
                    <div>
                      <button type="button" class="btn btn-sm btn-outline-primary me-1" id="selectAllRevoke">全選</button>
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="clearAllRevoke">全不選</button>
                    </div>
                  </div>
                  <input type="text" class="form-control mb-2" id="search-revoke" placeholder="搜尋會員...">
                  <div id="revoke-list" class="scroll-box">
                    <?php foreach ($members as $m): if ($m['has_coupon']): ?>
                      <div class="form-check revoke-item" 
                          data-name="<?= htmlspecialchars($m['mem_student_name']) ?>" 
                          data-id="<?= $m['mem_id'] ?>"
                          data-course="<?= htmlspecialchars(implode(',', $m['course_ids'])) ?>">
                        <input class="form-check-input" type="checkbox" name="revoke[]" value="<?= $m['mem_id'] ?>" id="revoke<?= $m['mem_id'] ?>">
                        <label class="form-check-label" for="revoke<?= $m['mem_id'] ?>">
                          <?= htmlspecialchars($m['mem_student_name']) ?>（ID: <?= $m['mem_id'] ?>）
                          <?php if (!empty($m['courses'])): ?>
                            <br><small class="text-muted">課程：<?= htmlspecialchars(implode('、', $m['courses'])) ?></small>
                          <?php endif; ?>
                        </label>
                      </div>
                    <?php endif; endforeach; ?>
                  </div>
                </div>

                <!-- 未發放 -->
                <div class="col-md-6">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">尚未發放會員 <span class="badge bg-success">可補發</span></h5>
                    <div>
                      <button type="button" class="btn btn-sm btn-outline-primary me-1" id="selectAllGrant">全選</button>
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="clearAllGrant">全不選</button>
                    </div>
                  </div>
                  <input type="text" class="form-control mb-2" id="search-grant" placeholder="搜尋會員...">
                  <div id="grant-list" class="scroll-box">
                    <?php foreach ($members as $m): if (!$m['has_coupon']): ?>
                      <div class="form-check grant-item" 
                          data-name="<?= htmlspecialchars($m['mem_student_name']) ?>" 
                          data-id="<?= $m['mem_id'] ?>"
                          data-course="<?= htmlspecialchars(implode(',', $m['course_ids'])) ?>">
                        <input class="form-check-input" type="checkbox" name="grant[]" value="<?= $m['mem_id'] ?>" id="grant<?= $m['mem_id'] ?>">
                        <label class="form-check-label" for="grant<?= $m['mem_id'] ?>">
                          <?= htmlspecialchars($m['mem_student_name']) ?>（ID: <?= $m['mem_id'] ?>）
                          <?php if (!empty($m['courses'])): ?>
                            <br><small class="text-muted">課程：<?= htmlspecialchars(implode('、', $m['courses'])) ?></small>
                          <?php endif; ?>
                        </label>
                      </div>
                    <?php endif; endforeach; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- 描述 -->
    <div class="col-12 mt-4">
      <label class="form-label">描述</label>
      <textarea name="desc" class="form-control" rows="4" required><?= htmlspecialchars($coupon['coup_description']) ?></textarea>
    </div>

    <div class="col-12 mt-3 text-center">
      <button class="btn btn-primary px-4">更新</button>
      <a href="coupons.php" class="btn btn-secondary px-4">取消</a>
    </div>
  </form>

  <?php include 'footer.php'; ?>
</div>

<script>
// 搜尋功能
function setupSearch(inputId, listClass) {
  const input = document.getElementById(inputId);
  if (!input) return;
  input.addEventListener('input', function() {
    const keyword = this.value.toLowerCase();
    document.querySelectorAll('.' + listClass + '-item').forEach(item => {
      const name = item.dataset.name.toLowerCase();
      const id = item.dataset.id.toLowerCase();
      item.style.display = (name.includes(keyword) || id.includes(keyword)) ? 'block' : 'none';
    });
  });
}
setupSearch('search-revoke','revoke');
setupSearch('search-grant','grant');

// 全選功能
document.getElementById('selectAllRevoke').onclick = ()=>document.querySelectorAll('#revoke-list input').forEach(cb=>cb.checked=true);
document.getElementById('clearAllRevoke').onclick = ()=>document.querySelectorAll('#revoke-list input').forEach(cb=>cb.checked=false);
document.getElementById('selectAllGrant').onclick = ()=>document.querySelectorAll('#grant-list input').forEach(cb=>cb.checked=true);
document.getElementById('clearAllGrant').onclick = ()=>document.querySelectorAll('#grant-list input').forEach(cb=>cb.checked=false);

// ✅ 多課程篩選修正版
document.getElementById('course-filter').addEventListener('change', function() {
  const selectedCourse = this.value?.trim();
  document.querySelectorAll('.grant-item, .revoke-item').forEach(item => {
    const courseIds = (item.dataset.course || "")
      .split(",")
      .map(id => id.trim())
      .filter(id => id !== "");
    const match = !selectedCourse || courseIds.includes(selectedCourse);
    item.style.display = match ? 'block' : 'none';
  });
});

// 重置課程篩選
document.getElementById('filterReset').addEventListener('click', function() {
  document.getElementById('course-filter').value = '';
  document.querySelectorAll('.grant-item, .revoke-item').forEach(item => item.style.display = 'block');
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
