<?php
session_start();
// 確認是否為管理員登入
// 這裡應該有您的管理員驗證邏輯
$is_admin = true; // 假設已驗證為管理員

if (!$is_admin) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/db_connect.php';

// 檢查password_reset_requests表是否存在，並在一開始就創建
$table_check = $conn->query("SHOW TABLES LIKE 'password_reset_requests'");
if ($table_check->num_rows == 0) {
    // 表不存在，創建表
    $create_table_sql = "CREATE TABLE `password_reset_requests` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `requested_at` datetime NOT NULL,
      `processed_at` datetime DEFAULT NULL,
      `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
      PRIMARY KEY (`id`),
      KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    if ($conn->query($create_table_sql) === TRUE) {
        error_log("成功創建password_reset_requests表");
    } else {
        error_log("創建表失敗: " . $conn->error);
        $error = "系統錯誤：密碼重設請求表不存在且無法創建";
    }
}

// 引入PHPMailer類別
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// 載入Composer自動載入程式 (如果有使用Composer)
// require 'vendor/autoload.php';

// 如果沒有使用Composer，則直接引入檔案
require 'PHPMailer/PHPMailer/src/Exception.php';
require 'PHPMailer/PHPMailer/src/PHPMailer.php';
require 'PHPMailer/PHPMailer/src/SMTP.php';


// 管理員郵箱 - 這是接收通知的郵箱
$admin_email = "admin@example.com"; // 請修改為實際管理員郵箱

// 接收重設密碼的請求並發送通知給管理員
$message = '';
$error = '';

if (isset($_POST['request_reset']) && isset($_POST['user_id'])) {
    $user_id = intval($_POST['user_id']);
    
    // 獲取用戶資訊
    $user_stmt = $conn->prepare("SELECT mem_account_number, mem_student_name, mem_parent_name FROM member WHERE mem_id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    
    if ($user_result->num_rows > 0) {
        $user_row = $user_result->fetch_assoc();
        $account = $user_row['mem_account_number'];
        $name = !empty($user_row['mem_student_name']) ? $user_row['mem_student_name'] : $user_row['mem_parent_name'];
        
        // 檢查是否已有待處理的請求
        $check_stmt = $conn->prepare("SELECT id FROM password_reset_requests WHERE user_id = ? AND status = 'pending'");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $error = "該用戶已有待處理的密碼重設請求";
        } else {
            // 創建重設請求記錄
            $insert_stmt = $conn->prepare("INSERT INTO password_reset_requests (user_id, requested_at, status) VALUES (?, NOW(), 'pending')");
            $insert_stmt->bind_param("i", $user_id);
            
            // 記錄SQL語句執行情況
            error_log("嘗試插入password_reset_requests記錄，用戶ID: " . $user_id);
            
            if (!$insert_stmt->execute()) {
                $error = "建立重設請求記錄失敗: " . $conn->error . " (錯誤碼: " . $conn->errno . ")";
                error_log("INSERT到password_reset_requests失敗: " . $conn->error);
            } else {
                $request_id = $conn->insert_id;
                error_log("成功插入password_reset_requests記錄，ID: " . $request_id);
                $message = "已成功創建密碼重設請求";
                
                try {
                    // 建立PHPMailer物件
                    $mail = new PHPMailer(true);
                    
                    // 除錯設定 (開發時使用，生產環境可設為0)
                    $mail->SMTPDebug = 0; // 設為較低的調試級別，避免頁面太雜亂
                    $mail->Debugoutput = 'error_log'; // 將調試輸出寫入錯誤日誌而非頁面
                    
                    // 伺服器設定
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com'; // 請修改為您的SMTP伺服器
                    $mail->SMTPAuth   = true;
                    $mail->Username   = '123Testhhh@gmail.com'; // 請修改為您的郵箱
                    $mail->Password   = 'xzpx aewr cagf aswl'; // 請修改為您的密碼
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // 或 ENCRYPTION_SMTPS
                    $mail->Port       = 587; // 使用TLS通常是587，使用SSL通常是465
                    $mail->CharSet    = 'UTF-8'; // 確保中文正確顯示
                    
                    // 寄件人和收件人設定
                    $mail->setFrom('123Testhhh@gmail.com', '密碼重設系統'); // 請修改為您的郵箱和名稱
                    $mail->addAddress($admin_email); // 管理員郵箱
                    
                    // 郵件內容
                    $mail->isHTML(true);
                    $mail->Subject = "密碼重設請求通知 - $account";
                    
                    // 準備郵件內容
                    $reset_url = "http://" . $_SERVER['HTTP_HOST'] . "/user/admin_reset_password.php?request_id=" . $request_id;
                    
                    $body = "
                    <h3>收到密碼重設請求</h3>
                    <p>系統收到以下用戶的密碼重設請求：</p>
                    <ul>
                        <li><strong>帳號:</strong> $account</li>
                        <li><strong>姓名:</strong> $name</li>
                        <li><strong>請求時間:</strong> " . date('Y-m-d H:i:s') . "</li>
                    </ul>
                    <p>請點擊以下連結處理此請求：</p>
                    <p><a href='$reset_url'>$reset_url</a></p>
                    <p>或登入管理系統處理此請求。</p>
                    ";
                    
                    $mail->Body = $body;
                    $mail->AltBody = strip_tags(str_replace("<br>", "\n", $body));
                    
                    // 發送郵件
                    if (!$mail->send()) {
                        // 即使郵件發送失敗，也不刪除請求記錄
                        error_log("郵件發送失敗: " . $mail->ErrorInfo);
                        $message .= "，但郵件通知發送失敗。請手動處理此請求。";
                    } else {
                        $message .= "，並已發送郵件通知給管理員。";
                        error_log("成功發送重設密碼郵件通知");
                    }
                } catch (Exception $e) {
                    error_log("發送郵件時發生例外: " . $e->getMessage());
                    $message .= "，但郵件通知發送失敗。請手動處理此請求。";
                    // 不刪除請求記錄
                }
            }
        }
    } else {
        $error = "找不到用戶資訊";
    }
}

// 處理顯示郵件輸入表單的請求
$show_email_form = false;
$request_data = null;

if (isset($_POST['show_email_form']) && isset($_POST['request_id'])) {
    $request_id = intval($_POST['request_id']);
    
    // 獲取請求信息
    $request_stmt = $conn->prepare("SELECT r.user_id, m.mem_account_number, m.mem_student_name, m.mem_parent_name 
                                   FROM password_reset_requests r 
                                   JOIN member m ON r.user_id = m.mem_id 
                                   WHERE r.id = ? AND r.status = 'pending'");
    $request_stmt->bind_param("i", $request_id);
    $request_stmt->execute();
    $request_result = $request_stmt->get_result();
    
    if ($request_result->num_rows > 0) {
        $show_email_form = true;
        $request_data = $request_result->fetch_assoc();
    } else {
        $error = "找不到有效的密碼重設請求";
    }
}

// 處理管理員重設密碼的請求
if (isset($_POST['reset_password']) && isset($_POST['request_id']) && isset($_POST['user_email'])) {
    $request_id = intval($_POST['request_id']);
    $user_email = trim($_POST['user_email']);
    
    // 驗證郵件地址
    if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        $error = "請輸入有效的電子郵件地址";
    } else {
        // 獲取請求信息
        $request_stmt = $conn->prepare("SELECT r.user_id, m.mem_account_number, m.mem_student_name, m.mem_parent_name
                                       FROM password_reset_requests r 
                                       JOIN member m ON r.user_id = m.mem_id 
                                       WHERE r.id = ? AND r.status = 'pending'");
        $request_stmt->bind_param("i", $request_id);
        $request_stmt->execute();
        $request_result = $request_stmt->get_result();
        
        if ($request_result->num_rows > 0) {
            $request_row = $request_result->fetch_assoc();
            $user_id = $request_row['user_id'];
            $account = $request_row['mem_account_number'];
            $name = !empty($request_row['mem_student_name']) ? $request_row['mem_student_name'] : $request_row['mem_parent_name'];
            
            // 預設密碼
            $default_password = "000";
            // 對預設密碼進行雜湊處理
            $hashed_password = password_hash($default_password, PASSWORD_DEFAULT);
            
            // 更新用戶密碼
            $update_stmt = $conn->prepare("UPDATE member SET mem_password = ? WHERE mem_id = ?");
            $update_stmt->bind_param("si", $hashed_password, $user_id);
            
            if ($update_stmt->execute()) {
                // 更新請求狀態
                $status_stmt = $conn->prepare("UPDATE password_reset_requests SET status = 'completed', processed_at = NOW() WHERE id = ?");
                $status_stmt->bind_param("i", $request_id);
                $status_stmt->execute();
                
                $message = "成功重設用戶 $account 的密碼為預設密碼 '$default_password'";
                
                // 向用戶發送密碼重設通知郵件
                try {
                    // 建立PHPMailer物件
                    $mail = new PHPMailer(true);
                    
                    // 除錯設定
                    $mail->SMTPDebug = 0;
                    $mail->Debugoutput = 'error_log';
                    
                    // 伺服器設定
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = '123Testhhh@gmail.com';
                    $mail->Password   = 'xzpx aewr cagf aswl';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;
                    $mail->CharSet    = 'UTF-8';
                    
                    // 寄件人和收件人設定
                    $mail->setFrom('123Testhhh@gmail.com', '系統管理員');
                    $mail->addAddress($user_email, $name); // 使用用戶提供的郵箱
                    
                    // 郵件內容
                    $mail->isHTML(true);
                    $mail->Subject = "您的密碼已被重設";
                    
                    // 準備郵件內容
                    $body = "
                    <h3>密碼重設通知</h3>
                    <p>親愛的 $name,</p>
                    <p>您的帳號 ($account) 密碼已被重設為預設密碼: <strong>$default_password</strong></p>
                    <p>請盡快登入系統並修改您的密碼。</p>
                    <p>如果您沒有要求重設密碼，請立即聯繫管理員。</p>
                    <p>此致,<br>系統管理團隊</p>
                    ";
                    
                    $mail->Body = $body;
                    $mail->AltBody = strip_tags(str_replace("<br>", "\n", $body));
                    
                    // 發送郵件
                    if (!$mail->send()) {
                        error_log("發送密碼重設通知郵件給用戶失敗: " . $mail->ErrorInfo);
                        $message .= "，但通知郵件發送給用戶失敗。";
                    } else {
                        $message .= "，並已發送通知郵件給用戶 ($user_email)。";
                        error_log("成功發送密碼重設通知郵件給用戶");
                    }
                } catch (Exception $e) {
                    error_log("發送郵件給用戶時發生例外: " . $e->getMessage());
                    $message .= "，但通知郵件發送給用戶失敗。";
                }
            } else {
                $error = "重設密碼失敗: " . $conn->error;
            }
        } else {
            $error = "找不到有效的密碼重設請求";
        }
    }
}

// 獲取所有待處理的密碼重設請求
$requests_sql = "SELECT r.*, m.mem_account_number, m.mem_student_name, m.mem_parent_name 
                FROM password_reset_requests r 
                JOIN member m ON r.user_id = m.mem_id 
                WHERE r.status = 'pending' 
                ORDER BY r.requested_at DESC";
$requests_result = $conn->query($requests_sql);

// 添加偵錯訊息
if (!$requests_result) {
    error_log("待處理請求查詢失敗: " . $conn->error);
    $error = "查詢待處理請求失敗: " . $conn->error;
}

// 檢查是否有待處理的請求
$pending_count = ($requests_result) ? $requests_result->num_rows : 0;
error_log("待處理的請求數量: " . $pending_count);

// 獲取所有用戶
$users_sql = "SELECT mem_id, mem_account_number, mem_student_name, mem_parent_name 
             FROM member 
             ORDER BY mem_account_number";
$users_result = $conn->query($users_sql);

// 添加偵錯訊息
if (!$users_result) {
    error_log("用戶查詢失敗: " . $conn->error);
    $error = "查詢用戶失敗: " . $conn->error;
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理員 - 密碼重設系統</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h2 class="mb-4">密碼重設管理系統</h2>
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- 顯示郵件輸入表單 -->
        <?php if ($show_email_form): ?>
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h4>請輸入用戶電子郵件地址</h4>
                </div>
                <div class="card-body">
                    <p>您正在重設用戶 <strong><?php echo htmlspecialchars($request_data['mem_account_number']); ?> (<?php echo htmlspecialchars(!empty($request_data['mem_student_name']) ? $request_data['mem_student_name'] : $request_data['mem_parent_name']); ?>)</strong> 的密碼。</p>
                    <p>請輸入用戶的電子郵件地址，以便發送重設通知：</p>
                    
                    <form method="post" class="mt-3">
                        <input type="hidden" name="request_id" value="<?php echo intval($_POST['request_id']); ?>">
                        <div class="mb-3">
                            <label for="user_email" class="form-label">電子郵件地址：</label>
                            <input type="email" class="form-control" id="user_email" name="user_email" required>
                        </div>
                        <button type="submit" name="reset_password" class="btn btn-warning" onclick="return confirm('確定要將此用戶密碼重設為預設密碼「000」嗎?');">
                            確認重設密碼並發送通知
                        </button>
                        <a href="admin_send_reset.php" class="btn btn-secondary">取消</a>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- 待處理的密碼重設請求 -->
        <div class="card mb-4">
            <div class="card-header bg-warning text-white">
                <h4>待處理的密碼重設請求</h4>
            </div>
            <div class="card-body">
                <?php if ($requests_result && $requests_result->num_rows > 0): ?>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>帳號</th>
                                <th>姓名</th>
                                <th>請求時間</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // 重置結果集指標
                            $requests_result->data_seek(0);
                            while ($row = $requests_result->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['mem_account_number']); ?></td>
                                    <td>
                                        <?php 
                                        $name = !empty($row['mem_student_name']) ? $row['mem_student_name'] : $row['mem_parent_name'];
                                        echo htmlspecialchars($name); 
                                        ?>
                                    </td>
                                    <td><?php echo $row['requested_at']; ?></td>
                                    <td>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="request_id" value="<?php echo $row['id']; ?>">
                                            <button type="submit" name="show_email_form" class="btn btn-warning btn-sm">
                                                重設密碼
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>目前沒有待處理的密碼重設請求。</p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- 發起密碼重設請求 -->
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4>發起密碼重設請求</h4>
            </div>
            <div class="card-body">
                <p>選擇用戶並發送重設請求通知給管理員：</p>
                
                <?php if ($users_result && $users_result->num_rows > 0): ?>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>帳號</th>
                                <th>姓名</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // 重置結果集指標
                            $users_result->data_seek(0);
                            while ($row = $users_result->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['mem_account_number']); ?></td>
                                    <td>
                                        <?php 
                                        $name = !empty($row['mem_student_name']) ? $row['mem_student_name'] : $row['mem_parent_name'];
                                        echo htmlspecialchars($name); 
                                        ?>
                                    </td>
                                    <td>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="user_id" value="<?php echo $row['mem_id']; ?>">
                                            <button type="submit" name="request_reset" class="btn btn-primary btn-sm">
                                                發送重設請求
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>沒有找到用戶。</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    // 當頁面載入完成後，自動重新整理一次，確保所有資料都顯示
    document.addEventListener('DOMContentLoaded', function() {
        <?php if ((isset($_POST['request_reset']) || isset($_POST['reset_password'])) && !$show_email_form): ?>
        // 如果是提交表單後且不是顯示郵件表單，設定短暫延遲後重新整理
        setTimeout(function() {
            window.location.reload();
        }, 1000);
        <?php endif; ?>
    });
    </script>
</body>
</html>

<?php
?>