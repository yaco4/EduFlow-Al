<?php
session_start();

/* ===== 只從網址取得 token（user_id 改由資料庫查）===== */
$token = isset($_GET['token']) ? trim($_GET['token']) : '';

if ($token === '') {
    die('無效的密碼重設連結。');
}

require_once __DIR__ . '/db_connect.php';

$message = '';
$error   = '';

/**
 * 依 token 取得有效中的重設請求
 * 條件：reset_token = ? AND status = 'pending' AND token_expires_at > NOW()
 */
function findValidRequestByToken(mysqli $conn, string $token): ?array {
    $stmt = $conn->prepare("
        SELECT id, user_id
        FROM password_reset_requests
        WHERE reset_token = ?
          AND status = 'pending'
          AND token_expires_at > NOW()
        LIMIT 1
    ");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $row    = $result->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}

/* ===== 送出新密碼（POST）時的處理 ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password     = $_POST['new_password']     ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($new_password === '') {
        $error = '請輸入新密碼。';
    } elseif (mb_strlen($new_password) < 6) {
        $error = '新密碼長度至少需 6 碼。';
    } elseif ($new_password !== $confirm_password) {
        $error = '兩次輸入的密碼不一致。';
    } else {
        // 先找出這個 token 是否仍然有效
        $req = findValidRequestByToken($conn, $token);

        if ($req === null) {
            $error = '密碼重設連結已失效或已過期，請重新申請。';
        } else {
            $request_id = (int)$req['id'];
            $user_id    = (int)$req['user_id'];

            // 雜湊新密碼
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            // 更新會員密碼
            $upd1 = $conn->prepare("
                UPDATE member
                SET mem_password = ?
                WHERE mem_id = ?
            ");
            $upd1->bind_param("si", $hashed_password, $user_id);

            if ($upd1->execute()) {
                // 將這筆重設請求標記為 completed，避免重複使用
                $upd2 = $conn->prepare("
                    UPDATE password_reset_requests
                    SET status = 'completed', processed_at = NOW()
                    WHERE id = ?
                ");
                $upd2->bind_param("i", $request_id);
                $upd2->execute();
                $upd2->close();

                $message = '密碼已成功重設！請使用新密碼登入。';
            } else {
                $error = '密碼更新失敗，請稍後再試。';
            }
            $upd1->close();
        }
    }
}

/* ===== 首次開啟（GET）時，先檢查 token 是否有效 ===== */
$valid_token = false;

if ($message === '') { // 尚未成功重設才檢查
    $req = findValidRequestByToken($conn, $token);
    $valid_token = ($req !== null);
}

/* 安全輸出 */
function h($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>重設密碼</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            background-color: #f0e4d5;
            margin: 0;
            padding-top: 50px;
            font-family: "Noto Sans TC","Microsoft JhengHei",sans-serif;
        }
        .reset-container {
            max-width: 520px;
            margin: 0 auto;
            background: #ffffff;
            padding: 32px 36px;
            border-radius: 14px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        }
        .logo-container {
            text-align: center;
            margin-bottom: 24px;
        }
        .logo-container h2 {
            margin: 0;
            font-size: 24px;
            letter-spacing: 2px;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="reset-container">
        <div class="logo-container">
            <h2>重設您的密碼</h2>
        </div>

        <?php if ($message !== ''): ?>
            <div class="alert alert-success">
                <?php echo h($message); ?>
                <div class="text-center mt-3">
                    <a href="index.php" class="btn btn-primary">返回登入</a>
                </div>
            </div>
        <?php elseif (!$valid_token): ?>
            <div class="alert alert-danger">
                密碼重設連結已失效或已過期，請重新申請。
                <div class="text-center mt-3">
                    <a href="index.php" class="btn btn-primary">返回首頁</a>
                </div>
            </div>
        <?php else: ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?php echo h($error); ?></div>
            <?php endif; ?>

            <form method="post">
                <div class="mb-3">
                    <label for="new_password" class="form-label">新密碼（至少 6 碼）</label>
                    <input type="password"
                           class="form-control"
                           id="new_password"
                           name="new_password"
                           required
                           minlength="6">
                </div>

                <div class="mb-3">
                    <label for="confirm_password" class="form-label">確認新密碼</label>
                    <input type="password"
                           class="form-control"
                           id="confirm_password"
                           name="confirm_password"
                           required
                           minlength="6">
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">重設密碼</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
