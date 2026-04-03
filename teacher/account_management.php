<?php
session_start();

// 檢查是否是 AJAX 請求
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
  strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// 檢查登入狀態
$teacherUsername = $_SESSION['username'] ?? '';
if (!$teacherUsername) {
  if ($isAjax) {
    header('HTTP/1.1 401 Unauthorized');
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => '未登入或會話已過期']);
    exit;
  } else {
    header('Location: login.php');
    exit;
  }
}

// 資料庫連線
require_once 'db_connect.php';

// 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // 更新個人資料
  if (isset($_POST['update_profile'])) {
    try {
      $stmt = $pdo->prepare('UPDATE teacher SET 
                                 tea_name = ?,
                                 tea_contact_number = ?,
                                 tea_gender = ?,
                                 tea_line_id = ?
                                 WHERE tea_account_number = ?');

      $stmt->execute([
        $_POST['name'],
        $_POST['contact_number'],
        $_POST['gender'],
        $_POST['line_id'],
        $teacherUsername
      ]);

      if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => '個人資料已更新']);
        exit;
      } else {
        $profileMessage = '個人資料已更新';
        $profileMessageType = 'success';
      }
    } catch (PDOException $e) {
      if ($isAjax) {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '更新失敗: ' . $e->getMessage()]);
        exit;
      } else {
        $profileMessage = '更新失敗: ' . $e->getMessage();
        $profileMessageType = 'danger';
      }
    }
  }

  // 更新密碼
  if (isset($_POST['update_password'])) {
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];

    if ($newPassword !== $confirmPassword) {
      if ($isAjax) {
        header('HTTP/1.1 400 Bad Request');
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '兩次輸入的密碼不一致']);
        exit;
      } else {
        $passwordMessage = '兩次輸入的密碼不一致';
        $passwordMessageType = 'danger';
      }
    } else {
      try {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE teacher SET 
                                      tea_password = ?
                                      WHERE tea_account_number = ?');

        $stmt->execute([$hashedPassword, $teacherUsername]);

        if ($isAjax) {
          header('Content-Type: application/json');
          echo json_encode(['success' => true, 'message' => '密碼已更新']);
          exit;
        } else {
          $passwordMessage = '密碼已更新';
          $passwordMessageType = 'success';
        }
      } catch (PDOException $e) {
        if ($isAjax) {
          header('HTTP/1.1 500 Internal Server Error');
          header('Content-Type: application/json');
          echo json_encode(['success' => false, 'message' => '密碼更新失敗: ' . $e->getMessage()]);
          exit;
        } else {
          $passwordMessage = '密碼更新失敗: ' . $e->getMessage();
          $passwordMessageType = 'danger';
        }
      }
    }
  }
}

// 獲取老師當前資料
$teacherData = [];
try {
  $stmt = $pdo->prepare('SELECT 
                          tea_id,
                          tea_account_number, 
                          tea_name, 
                          tea_contact_number, 
                          tea_gender,
                          tea_line_id, 
                          tea_joining_date, 
                          tea_resignation_date,
                          tea_state
                          FROM teacher 
                          WHERE tea_account_number = ?');
  $stmt->execute([$teacherUsername]);
  $teacherData = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$teacherData) {
    die("找不到該老師的資料");
  }
} catch (PDOException $e) {
  die("無法獲取老師資料: " . $e->getMessage());
}

// 性別選項
$genderOptions = [
  0 => '男',
  1 => '女',
  2 => '其他'
];
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>老師帳號管理</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">

  <style>
    .password-container {
      position: relative;
    }

    .toggle-password {
      z-index: 10;
    }

    .form-control[readonly] {
      background-color: #f8f9fa;
      opacity: 1;
    }

    .nav-tabs .nav-link.active {
      font-weight: bold;
      border-bottom: 3px solid #0d6efd;
    }

    .tab-content {
      padding: 20px 0;
    }

    .toast-container {
      position: fixed;
      top: 20px;
      right: 20px;
      z-index: 1100;
    }
  </style>
</head>

<body class="bg-light">
  <?php include 'sidebar.php'; ?>

  <!-- 這裡不要再用 container-fluid / row / col，直接用共用CSS的 #content -->
  <main id="content" class="px-md-4 py-4">
    <?php include 'navbar.php'; ?>

    <!-- 內層要置中、控制寬度就用 container，不會跟 #content 打架 -->
    <div class="container-xl">
      <h2 class="mt-3">👤 帳戶管理</h2>
        <!-- 分頁導航 -->
        <ul class="nav nav-tabs" id="myTab" role="tablist">
          <li class="nav-item" role="presentation">
            <!-- 預設激活「個人資料」按鈕 -->
            <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab" aria-selected="true">
              <i class="fas fa-user me-1"></i>個人資料
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <!-- 「修改密碼」按鈕預設不激活 -->
            <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button" role="tab">
              <i class="fas fa-key me-1"></i>修改密碼
            </button>
          </li>
        </ul>

         <div class="tab-content" id="myTabContent">
          <!-- 個人資料頁面 -->
          <div class="tab-pane fade show active" id="profile" role="tabpanel">
            <div class="card shadow-sm mt-3">
              <div class="card-body">
                <?php if (isset($profileMessage)): ?>
                  <div class="alert alert-<?= htmlspecialchars($profileMessageType) ?>"><?= htmlspecialchars($profileMessage) ?></div>
                <?php endif ?>

                <form method="post" id="profileForm">
                  <input type="hidden" name="update_profile" value="1">
                  <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">老師帳號</label>
                    <div class="col-sm-9">
                      <input type="text" readonly class="form-control" value="<?= htmlspecialchars($teacherData['tea_account_number'] ?? '') ?>">
                      <small class="text-muted">帳號不可修改</small>
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label for="name" class="col-sm-3 col-form-label">老師姓名</label>
                    <div class="col-sm-9">
                      <input type="text" name="name" id="name" class="form-control"
                        value="<?= htmlspecialchars($teacherData['tea_name'] ?? '') ?>" required>
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label for="contact_number" class="col-sm-3 col-form-label">聯絡電話</label>
                    <div class="col-sm-9">
                      <input type="tel" name="contact_number" id="contact_number" class="form-control"
                        value="<?= htmlspecialchars($teacherData['tea_contact_number'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label for="gender" class="col-sm-3 col-form-label">性別</label>
                    <div class="col-sm-9">
                      <select name="gender" id="gender" class="form-select">
                        <?php foreach ($genderOptions as $value => $label): ?>
                          <option value="<?= $value ?>" <?= ($teacherData['tea_gender'] ?? 0) == $value ? 'selected' : '' ?>>
                            <?= $label ?>
                          </option>
                        <?php endforeach ?>
                      </select>
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label for="line_id" class="col-sm-3 col-form-label">LINE ID</label>
                    <div class="col-sm-9">
                      <input type="text" name="line_id" id="line_id" class="form-control"
                        value="<?= htmlspecialchars($teacherData['tea_line_id'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">入職日期</label>
                    <div class="col-sm-9">
                      <input type="date" readonly class="form-control"
                        value="<?= htmlspecialchars($teacherData['tea_joining_date'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">離職日期</label>
                    <div class="col-sm-9">
                      <input type="date" readonly class="form-control"
                        value="<?= htmlspecialchars($teacherData['tea_resignation_date'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="row mt-4">
                    <div class="col-sm-9 offset-sm-3">
                      <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-1"></i>更新資料
                      </button>
                    </div>
                  </div>
                </form>
              </div>
            </div>
          </div>

          <!-- 修改密碼頁面 -->
          <div class="tab-pane fade" id="password" role="tabpanel">
            <div class="card shadow-sm mt-3">
              <div class="card-body">
                <?php if (isset($passwordMessage)): ?>
                  <div class="alert alert-<?= htmlspecialchars($passwordMessageType) ?>"><?= htmlspecialchars($passwordMessage) ?></div>
                <?php endif ?>

                <form method="post" id="passwordForm">
                  <input type="hidden" name="update_password" value="1">
                  <div class="mb-3 row">
                    <label class="col-sm-3 col-form-label">帳號</label>
                    <div class="col-sm-9">
                      <input type="text" readonly class="form-control-plaintext fw-bold" value="<?= htmlspecialchars($teacherUsername) ?>">
                    </div>
                  </div>
                  <div class="mb-3 row">
                    <label for="new_password" class="col-sm-3 col-form-label">新密碼</label>
                    <div class="col-sm-9">
                      <div class="password-container position-relative">
                        <input type="password" name="new_password" id="new_password" class="form-control" required>
                        <i class="fas fa-eye toggle-password position-absolute end-0 top-50 translate-middle-y me-2" style="cursor: pointer;" onclick="togglePassword('new_password')"></i>
                      </div>
                      <small class="text-muted">密碼長度至少8個字元，包含大寫字母和數字</small>
                    </div>
                  </div>
                  <div class="mb-3 row">
                    <label for="confirm_password" class="col-sm-3 col-form-label">確認密碼</label>
                    <div class="col-sm-9">
                      <div class="password-container position-relative">
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control" required>
                        <i class="fas fa-eye toggle-password position-absolute end-0 top-50 translate-middle-y me-2" style="cursor: pointer;" onclick="togglePassword('confirm_password')"></i>
                      </div>
                    </div>
                  </div>
                  <div class="row">
                    <div class="col-sm-9 offset-sm-3">
                      <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-key me-1"></i>更新密碼
                      </button>
                    </div>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </main>
 
  

  <!-- Toast 通知容器 -->
  <div class="toast-container">
    <div id="profileToast" class="toast align-items-center text-white bg-success" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body">
          <i class="fas fa-check-circle me-2"></i>
          <span id="profileToastMessage">個人資料已更新</span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
    <div id="passwordToast" class="toast align-items-center text-white bg-success" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body">
          <i class="fas fa-check-circle me-2"></i>
          <span id="passwordToastMessage">密碼已更新</span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  </div>

  <?php include 'footer.php'; ?> <!-- 頁尾 -->


  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="account_management.js"></script>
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

    // 根據URL參數自動切換分頁
    document.addEventListener('DOMContentLoaded', function() {
      const urlParams = new URLSearchParams(window.location.search);
      const activeTab = urlParams.get('tab');
      if (activeTab) {
        const tab = document.querySelector(`.nav-link[data-bs-target="#${activeTab}"]`);
        if (tab) {
          new bootstrap.Tab(tab).show();
        }
      }

      // 初始化 Toast
      const profileToast = new bootstrap.Toast(document.getElementById('profileToast'));
      const passwordToast = new bootstrap.Toast(document.getElementById('passwordToast'));
    });
  </script>
</body>

</html>