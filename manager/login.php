<?php  
session_start();

// 如果已登入則導向 dashboard
if (isset($_SESSION["username"])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'db_connect.php'; // PDO 資料庫連線

$error = '';
$message = '';

// 登出訊息提示
if (isset($_GET['logout']) && $_GET['logout'] == 1) {
    $message = "您已成功登出。";
}

/**
 * 初始化登入者 Session 並載入權限
 */
function initialize_session($user, $pdo) {
    $_SESSION["username"] = $user['man_account_number'];
    $_SESSION["name"] = $user['man_name'];
    $_SESSION["man_id"] = $user['man_id'];
    $_SESSION["manager_id"] = $user['man_id']; // 舊程式相容
    $_SESSION["role_id"] = $user['role_id'];
    $_SESSION["login_success"] = "登入成功，歡迎您 {$user['man_name']}！";
    $_SESSION["permissions"] = [];

    if (!empty($user['role_id'])) {
        try {
            // ✅ 取得該角色擁有的所有權限 key
            $perm_stmt = $pdo->prepare("
                SELECT p.permission_key
                FROM role_permissions rp
                JOIN permissions p ON rp.permission_id = p.permission_id
                WHERE rp.role_id = ?
            ");
            $perm_stmt->execute([$user['role_id']]);
            $permissions = $perm_stmt->fetchAll(PDO::FETCH_COLUMN);
            $_SESSION["permissions"] = $permissions ?: [];
        } catch (PDOException $e) {
            $_SESSION["permissions"] = []; // 若查詢失敗則清空
        }
    }
}

/**
 * 處理登入請求
 */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');

    if ($username === '' || $password === '') {
        $error = "請輸入帳號和密碼";
    } else {
        try {
            // 查詢啟用中管理者帳號
            $stmt = $pdo->prepare("SELECT * FROM manager WHERE man_account_number = ? AND man_state = 0");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                // 支援加密與明碼
                if (password_verify($password, $user['man_password']) || $password === $user['man_password']) {
                    initialize_session($user, $pdo);
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $error = "帳號或密碼錯誤";
                }
            } else {
                $error = "帳號不存在或已被停用";
            }
        } catch (PDOException $e) {
            $error = "資料庫錯誤：" . htmlspecialchars($e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>管理者登入</title>
    <link rel="stylesheet" href="login.css">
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
        <h1>管理者登入</h1>
        <p>請輸入您的帳號與密碼以登入後台</p>
    </div>
    <div class="login-right">
        <?php if (!empty($message)) : ?>
            <p style="color: green; text-align: center;"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <?php if (!empty($error)) : ?>
            <p style="color: red; text-align: center;"><?= htmlspecialchars($error) ?></p>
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
