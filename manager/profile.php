<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "check_login.php";
require_once "db_config.php";   // 這裡要確保有建立 $conn = new mysqli(...)

if (!isset($_SESSION['man_id'])) {
    // 沒有登入的管理者，導回登入頁或結束
    header("Location: login.php");
    exit;
}

$man_id = (int)$_SESSION['man_id'];

// 取得管理者帳號與姓名
$sql = "SELECT man_name, man_account_number FROM manager WHERE man_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("SQL 準備失敗：" . $conn->error);
}

$stmt->bind_param("i", $man_id);
$stmt->execute();

$result  = $stmt->get_result();          // 這裡先拿到 mysqli_result 物件
$manager = $result->fetch_assoc();       // 再轉成關聯陣列

$stmt->close();

// 若查無資料，避免後面 undefined index
if (!$manager) {
    $manager = [
        'man_account_number' => '',
        'man_name'           => ''
    ];
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>個人帳號管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="profile.css">
</head>
<body>
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <div class="container mt-5">
    <div class="card shadow-lg profile-card">
      <div class="card-header text-center py-3">
        <h3 class="mb-0"><i class="fa-solid fa-user-gear me-2"></i>個人帳號管理</h3>
      </div>

      <div class="card-body px-5 py-4">
        <form action="update_own_password.php" method="POST" class="needs-validation" novalidate>
          
          <!-- 基本資料 -->
          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold">
                <i class="fa-solid fa-id-badge me-1"></i> 帳號
              </label>
              <input type="text" class="form-control bg-light"
                     value="<?= htmlspecialchars($manager['man_account_number']) ?>" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">
                <i class="fa-solid fa-user me-1"></i> 姓名
              </label>
              <input type="text" class="form-control bg-light"
                     value="<?= htmlspecialchars($manager['man_name']) ?>" readonly>
            </div>
          </div>

          <hr>

          <!-- 修改密碼 -->
          <h5 class="text-primary fw-bold mb-3">
            <i class="fa-solid fa-key me-1"></i>修改密碼
          </h5>

          <div class="mb-3 position-relative">
            <label class="form-label">舊密碼</label>
            <input type="password" name="old_password" id="old_password" class="form-control" required>
            <i class="fa-solid fa-eye password-toggle" onclick="togglePassword('old_password')"></i>
          </div>

          <div class="mb-4 position-relative">
            <label class="form-label">新密碼</label>
            <input type="password" name="new_password" id="new_password" class="form-control" required minlength="6">
            <i class="fa-solid fa-eye password-toggle" onclick="togglePassword('new_password')"></i>
          </div>

          <div class="text-center">
            <button type="submit" class="btn btn-success px-4">
              <i class="fa-solid fa-floppy-disk me-1"></i> 更新密碼
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePassword(id) {
  const input = document.getElementById(id);
  const icon = input.nextElementSibling;
  if (input.type === "password") {
    input.type = "text";
    icon.classList.replace("fa-eye", "fa-eye-slash");
  } else {
    input.type = "password";
    icon.classList.replace("fa-eye-slash", "fa-eye");
  }
}
</script>
</body>
</html>
