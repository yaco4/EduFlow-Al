<?php
session_start();

// 初始化錯誤訊息
$error = '';

// 資料庫連接
require_once 'db_connect.php';



// 處理登入請求
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');

    if (empty($username) || empty($password)) {
        $error = "請輸入帳號和密碼";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM teacher WHERE tea_account_number = ? AND tea_state = 0");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if ($user) {
    // 檢查密碼 (注意: 現有資料庫中的密碼有些是明碼，有些是hash)
    if (password_verify($password, $user['tea_password'])) {
        // 密碼驗證成功
        $_SESSION["username"] = $user['tea_account_number'];
        $_SESSION["name"] = $user['tea_name'];
        $_SESSION['teacher_id'] = $user['tea_id']; // 新增這行
        header("Location: dashboard.php");
        exit();
    } elseif ($password === $user['tea_password']) {
        // 為了相容現有明碼密碼 (過渡方案)
        $_SESSION["username"] = $user['tea_account_number'];
        $_SESSION["name"] = $user['tea_name'];
        $_SESSION['teacher_id'] = $user['tea_id']; // 新增這行
        header("Location: dashboard.php");
        exit();
    } else {
        $error = "帳號或密碼錯誤";
    }
} else {
                $error = "帳號不存在或已被停用";
            }
        } catch (PDOException $e) {
            $error = "資料庫錯誤: " . $e->getMessage();
        }
    }
}

// 如果已經登入，直接跳轉
if (isset($_SESSION["username"])) {
    header("Location: dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title>教師登入</title>
    <link rel="stylesheet" href="login.css">
    <!-- 添加 Font Awesome 圖標庫 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .password-container {
            position: relative;
        }
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-left">
            <h1>教師登入</h1>
            <p>歡迎使用教師管理系統，請輸入您的帳號和密碼</p>
        </div>
        <div class="login-right">
            <?php if ($error): ?>
                <div style="color: red; text-align: center; margin-bottom: 15px;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <input type="text" name="username" placeholder="帳號" required>
                
                <div class="password-container">
                    <input type="password" name="password" id="password" placeholder="密碼" required>
                    <i class="fas fa-eye password-toggle" onclick="togglePassword('password')"></i>
                </div>
                
                <button type="submit" class="login-btn">登入</button>
            </form>
            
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
        </div>
    </div>
</body>
</html>