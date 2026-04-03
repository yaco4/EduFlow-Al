<?php
session_start();

// 檢查用戶是否已登入，若未登入則重定向到首頁
if (!isset($_SESSION["login"])) {
    header("Location: index.php");
    exit();
}

// 從會話中獲取用戶資料
$user_data = $_SESSION["login"];

// 處理表單提交
$message = "";
$error = "";

require_once __DIR__ . '/db_connect.php';

// 處理資料更新
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_profile"])) {
    global $conn;
    
    // 獲取表單數據
    $student_name = $_POST["mem_student_name"];
    $parent_name = $_POST["mem_parent_name"];
    $contact_number = $_POST["mem_contact_number"];
    $gender = $_POST["mem_gender"];
    $date_of_birth = $_POST["mem_date_of_birth"];
    $mem_id = $user_data["mem_id"];
    
    // 更新資料庫
    $sql = "UPDATE member SET 
            mem_student_name = ?, 
            mem_parent_name = ?, 
            mem_contact_number = ?, 
            mem_gender = ?, 
            mem_date_of_birth = ? 
            WHERE mem_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssssi", $student_name, $parent_name, $contact_number, $gender, $date_of_birth, $mem_id);
    
    if ($stmt->execute()) {
        $message = "個人資料更新成功！";
        
        // 更新會話中的用戶資料
        $sql = "SELECT * FROM member WHERE mem_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $mem_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $_SESSION["login"] = $result->fetch_assoc();
            $user_data = $_SESSION["login"];
        }
    } else {
        $error = "更新失敗：" . $conn->error;
    }
    
    $stmt->close();
}

// 處理密碼更新 - 修改以支援加密密碼
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_password"])) {
    global $conn;
    
    // 獲取表單數據
    $current_password = $_POST["current_password"];
    $new_password = $_POST["new_password"];
    $confirm_password = $_POST["confirm_password"];
    $mem_id = $user_data["mem_id"];
    
    // 驗證當前密碼
    $sql = "SELECT mem_password FROM member WHERE mem_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $mem_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stored_password = $row["mem_password"];
        
        // 檢查當前密碼是否正確 - 使用 password_verify 來驗證
        if (!password_verify($current_password, $stored_password)) {
            $error = "當前密碼不正確";
        } 
        // 檢查新密碼與確認密碼是否匹配
        else if ($new_password !== $confirm_password) {
            $error = "新密碼與確認密碼不匹配";
        } 
        // 更新密碼 - 加密新密碼
        else {
            // 使用 PASSWORD_DEFAULT 演算法對新密碼進行雜湊加密
            $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            $sql = "UPDATE member SET mem_password = ? WHERE mem_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $hashed_new_password, $mem_id);
            
            if ($stmt->execute()) {
                $message = "密碼更新成功！";
            } else {
                $error = "密碼更新失敗：" . $conn->error;
            }
        }
    }
    
    $stmt->close();
}

// 確定當前頁籤
$active_tab = "profile";
if (isset($_GET["tab"]) && $_GET["tab"] == "password") {
    $active_tab = "password";
}
?>

<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>個人檔案 | 會員中心</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="style.css">
    <!-- 引入外部CSS檔案 -->
    <link rel="stylesheet" href="profile.css">
</head>

<body>
    <?php include 'navbar.php'; ?>


    <!-- 個人檔案內容 -->
    <section class="profile-section">
        <div class="container">
    
            <!-- 檔案頭部 -->
            <div class="profile-header text-center animate__animated animate__fadeIn">
                <div class="profile-avatar animate__animated animate__zoomIn animate__delay-1s">
                    <i class="bi bi-person"></i>
                </div>
                <h1>個人檔案管理</h1>
                <p>歡迎回來，<?php echo htmlspecialchars($user_data["mem_student_name"] ?: $user_data["mem_account_number"]); ?>！您可以在這裡管理個人資訊與安全設置</p>
            </div>

            <!-- 顯示訊息 -->
            <?php if (!empty($message)): ?>
                <div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInUp" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i> <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInUp" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- 資訊卡片 -->
            <div class="row mb-4 animate__animated animate__fadeInUp animate__delay-1s">
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-primary"><i class="bi bi-person-badge"></i></span>
                        </div>
                        <h5>會員資料</h5>
                        <p class="text-muted">查看並更新您的個人資訊</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-success"><i class="bi bi-shield-lock"></i></span>
                        </div>
                        <h5>帳號安全</h5>
                        <p class="text-muted">管理帳號密碼與安全設置</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-warning"><i class="bi bi-clock-history"></i></span>
                        </div>
                        <h5>帳號活動</h5>
                        <p class="text-muted">上次登入：<?php echo date('Y-m-d '); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- 分頁切換選單 -->
            <ul class="nav nav-tabs mb-4 animate__animated animate__fadeInUp" id="profileTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?php echo ($active_tab == 'profile') ? 'active' : ''; ?>" id="profile-tab" data-bs-toggle="tab" href="#profile-info" role="tab" aria-controls="profile-info" aria-selected="<?php echo ($active_tab == 'profile') ? 'true' : 'false'; ?>">
                        <i class="bi bi-person-fill me-2"></i>個人資料
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?php echo ($active_tab == 'password') ? 'active' : ''; ?>" id="password-tab" data-bs-toggle="tab" href="#password-info" role="tab" aria-controls="password-info" aria-selected="<?php echo ($active_tab == 'password') ? 'true' : 'false'; ?>">
                        <i class="bi bi-key-fill me-2"></i>修改密碼
                    </a>
                </li>
            </ul>
            
            <!-- 分頁內容 -->
            <div class="tab-content" id="profileTabsContent">
                <!-- 個人資料表單 -->
                <div class="tab-pane fade <?php echo ($active_tab == 'profile') ? 'show active' : ''; ?>" id="profile-info" role="tabpanel" aria-labelledby="profile-tab">
                    <div class="form-section">
                        <h3 class="section-title">基本資料</h3>
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="mem_account_number" class="form-label">使用者帳號</label>
                                    <input type="text" class="form-control" id="mem_account_number" value="<?php echo htmlspecialchars($user_data["mem_account_number"]); ?>" readonly>
                                    <small class="form-text text-muted">帳號不可修改</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="mem_student_name" class="form-label">學生姓名</label>
                                    <input type="text" class="form-control" id="mem_student_name" name="mem_student_name" value="<?php echo htmlspecialchars($user_data["mem_student_name"]); ?>">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="mem_parent_name" class="form-label">家長姓名</label>
                                    <input type="text" class="form-control" id="mem_parent_name" name="mem_parent_name" value="<?php echo htmlspecialchars($user_data["mem_parent_name"]); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="mem_contact_number" class="form-label">聯絡電話</label>
                                    <input type="text" class="form-control" id="mem_contact_number" name="mem_contact_number" value="<?php echo htmlspecialchars($user_data["mem_contact_number"]); ?>">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="mem_gender" class="form-label">性別</label>
                                    <select class="form-select" id="mem_gender" name="mem_gender">
                                        <option value="male" <?php echo ($user_data["mem_gender"] == "male") ? "selected" : ""; ?>>男</option>
                                        <option value="female" <?php echo ($user_data["mem_gender"] == "female") ? "selected" : ""; ?>>女</option>
                                        <option value="other" <?php echo ($user_data["mem_gender"] == "other") ? "selected" : ""; ?>>其他</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="mem_date_of_birth" class="form-label">出生年月日</label>
                                    <input type="date" class="form-control" id="mem_date_of_birth" name="mem_date_of_birth" value="<?php echo htmlspecialchars($user_data["mem_date_of_birth"]); ?>">
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="submit" name="update_profile" class="btn btn-primary">更新資料</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- 密碼設置表單 -->
                <div class="tab-pane fade <?php echo ($active_tab == 'password') ? 'show active' : ''; ?>" id="password-info" role="tabpanel" aria-labelledby="password-tab">
                    <div class="form-section">
                        <h3 class="section-title">修改密碼</h3>
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="current_password" class="form-label">當前密碼</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('current_password')">
                                        <i class="bi bi-eye" id="current_password_icon"></i>
                                    </button>
                                </div>
                                <small class="form-text text-muted">請輸入您目前的密碼以進行驗證</small>
                            </div>
                            
                            <div class="mb-3">
                                <label for="new_password" class="form-label">新密碼</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="new_password" name="new_password" required>
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('new_password')">
                                        <i class="bi bi-eye" id="new_password_icon"></i>
                                    </button>
                                </div>
                                <small class="form-text text-muted">建議包含數字、大小寫字母和特殊符號以提高安全性</small>
                            </div>
                            
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">確認新密碼</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('confirm_password')">
                                        <i class="bi bi-eye" id="confirm_password_icon"></i>
                                    </button>
                                </div>
                                <small class="form-text text-muted">請再次輸入新密碼以確認</small>
                            </div>
                            
                            <div class="password-strength-meter mb-3">
                                <div class="progress">
                                    <div class="progress-bar" role="progressbar" id="password-strength" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <small class="form-text" id="password-feedback">密碼強度</small>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="submit" name="update_password" class="btn btn-primary">更新密碼</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
           
        </div>
    </section>
    
    <!-- 添加自定義JavaScript -->
    <script>
    // 密碼可見性切換已改以共用的 `user/main.js` 中的實作，移除此處重複定義以避免衝突。
    // 密碼強度檢測
    document.getElementById('new_password').addEventListener('input', function() {
        const password = this.value;
        let strength = 0;
        const feedback = document.getElementById('password-feedback');
        const strengthBar = document.getElementById('password-strength');
        
        // 檢查是否有小寫字母
        if (password.match(/[a-z]+/)) {
            strength += 20;
        }
        
        // 檢查是否有大寫字母
        if (password.match(/[A-Z]+/)) {
            strength += 20;
        }
        
        // 檢查是否有數字
        if (password.match(/[0-9]+/)) {
            strength += 20;
        }
        
        // 檢查是否有特殊符號
        if (password.match(/[$@#&!]+/)) {
            strength += 20;
        }
        
        // 檢查密碼總體長度，只要有值就給一個基本分數
        if (password.length > 0) {
            strength += 20;
        }
        
        strengthBar.style.width = strength + '%';
        
        if (strength < 40) {
            strengthBar.classList.remove('bg-warning', 'bg-success');
            strengthBar.classList.add('bg-danger');
            feedback.textContent = '密碼強度: 弱';
            feedback.style.color = '#dc3545';
        } else if (strength < 80) {
            strengthBar.classList.remove('bg-danger', 'bg-success');
            strengthBar.classList.add('bg-warning');
            feedback.textContent = '密碼強度: 中';
            feedback.style.color = '#ffc107';
        } else {
            strengthBar.classList.remove('bg-danger', 'bg-warning');
            strengthBar.classList.add('bg-success');
            feedback.textContent = '密碼強度: 強';
            feedback.style.color = '#28a745';
        }
    });
    
    // 確認密碼匹配檢查
    document.getElementById('confirm_password').addEventListener('input', function() {
        const password = document.getElementById('new_password').value;
        const confirmPassword = this.value;
        
        if (password === confirmPassword) {
            this.classList.remove('is-invalid');
            this.classList.add('is-valid');
        } else {
            this.classList.remove('is-valid');
            this.classList.add('is-invalid');
        }
    });
    
    // 檢查URL參數來切換標籤
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const tab = urlParams.get('tab');
        if (tab === 'password') {
            const tabElement = document.getElementById('password-tab');
            const tabInstance = new bootstrap.Tab(tabElement);
            tabInstance.show();
        }
    });
    </script>
    <!-- 頁尾 -->
  <?php include 'footer.php'; ?>
</body>
</html>