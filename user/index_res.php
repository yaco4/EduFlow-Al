<?php
$mem_parent_name = $_GET['mem_parent_name'];
$mem_student_name = $_GET['mem_student_name'];
$mem_contact_number = $_GET['mem_contact_number'];
$mem_gender = $_GET['mem_gender']; // 性別 0=男, 1=女
$mem_date_of_birth = $_GET['mem_date_of_birth'];
$mem_account_number = $_GET['mem_account_number'];
$mem_password = $_GET['mem_password'];
$mem_password2 = $_GET['mem_password2'];
$mem_registration_date = date("Y-m-d");

// ✅ 確保性別轉成正確的整數（防止型態錯亂）
$mem_gender = intval($mem_gender);
if (!in_array($mem_gender, [0, 1, 2])) {
    $mem_gender = 0; // 若傳入非預期值，預設為男
}

if (empty($mem_password) || empty($mem_password2)) {
    echo "<script>alert('請輸入密碼！');</script>";
} elseif ($mem_password !== $mem_password2) {
    echo "<script>alert('密碼不一致');</script>";
} else {
    try {
        require_once __DIR__ . '/db_connect.php';

        // 檢查帳號是否重複
        $check_account = $pdo->prepare('SELECT COUNT(*) FROM member WHERE mem_account_number = :mem_account_number');
        $check_account->execute([':mem_account_number' => $mem_account_number]);
        if ($check_account->fetchColumn() > 0) {
            echo "<script>alert('此帳號已存在，請重新輸入！'); window.history.back();</script>";
            exit();
        }

        // 密碼加密
        $mem_password_hashed = password_hash($mem_password, PASSWORD_DEFAULT);

        // ✅ 刪除掉 mem_ID_card 欄位
        $stmt = $pdo->prepare('
            INSERT INTO member 
            (mem_student_name, mem_parent_name, mem_contact_number, mem_gender, mem_date_of_birth, 
             mem_account_number, mem_password, mem_registration_date) 
            VALUES 
            (:mem_student_name, :mem_parent_name, :mem_contact_number, :mem_gender, :mem_date_of_birth, 
             :mem_account_number, :mem_password, :mem_registration_date)
        ');
        $insertdata = [
            ':mem_student_name' => $mem_student_name,
            ':mem_parent_name' => $mem_parent_name,
            ':mem_contact_number' => $mem_contact_number,
            ':mem_gender' => $mem_gender,
            ':mem_date_of_birth' => $mem_date_of_birth,
            ':mem_account_number' => $mem_account_number,
            ':mem_password' => $mem_password_hashed,
            ':mem_registration_date' => $mem_registration_date
        ];

        if ($stmt->execute($insertdata)) {
            $mem_id = $pdo->lastInsertId();

            // ✅ 贈送首次註冊優惠券
            $now = new DateTime('now', new DateTimeZone('Asia/Taipei'));
            $start = $now->format('Y-m-d 00:00:00');
            $end = $now->modify('+30 days')->format('Y-m-d 23:59:59');
            $coupon_code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));

            $insert_coupon = $pdo->prepare('
                INSERT INTO coupon 
                (coup_name, coup_random_number, coup_description, coup_discount_type, coup_discount_value, coup_effective_time, coup_expiration_time, coup_state)
                VALUES 
                ("首次註冊禮", :code, "歡迎加入！註冊 30 天內可折抵 NT$100", "fixed", 100, :start_time, :end_time, 0)
            ');
            $insert_coupon->execute([
                ':code' => $coupon_code,
                ':start_time' => $start,
                ':end_time' => $end
            ]);
            $coupon_id = $pdo->lastInsertId();

            $insert_usage = $pdo->prepare('
                INSERT INTO coupon_usage (mem_id, coup_id, usage_status)
                VALUES (:mem_id, :coup_id, 0)
            ');
            $insert_usage->execute([
                ':mem_id' => $mem_id,
                ':coup_id' => $coupon_id
            ]);

            // 🎂 檢查生日券發放
            $birthMonth = (new DateTime($mem_date_of_birth))->format('n');
            $nowMonth = (new DateTime())->format('n');

            if ($birthMonth == $nowMonth) {
                $startDate = date('Y-m-01 00:00:00');
                $couponStmt = $pdo->prepare("
                    SELECT coup_id 
                    FROM coupon 
                    WHERE coup_name = CONCAT(YEAR(NOW()), '年', :month, '月生日禮') 
                      AND coup_effective_time = :startDate
                ");
                $couponStmt->execute([
                    ':month' => $nowMonth,
                    ':startDate' => $startDate
                ]);
                $couponRow = $couponStmt->fetch(PDO::FETCH_ASSOC);

                if ($couponRow) {
                    $birthday_coup_id = $couponRow['coup_id'];
                    $checkUsage = $pdo->prepare("SELECT COUNT(*) FROM coupon_usage WHERE mem_id = :mem_id AND coup_id = :coup_id");
                    $checkUsage->execute([
                        ':mem_id' => $mem_id,
                        ':coup_id' => $birthday_coup_id
                    ]);

                    if ($checkUsage->fetchColumn() == 0) {
                        $giveBirthday = $pdo->prepare("
                            INSERT INTO coupon_usage (mem_id, coup_id, usage_status)
                            VALUES (:mem_id, :coup_id, 0)
                        ");
                        $giveBirthday->execute([
                            ':mem_id' => $mem_id,
                            ':coup_id' => $birthday_coup_id
                        ]);
                    }
                }
            }

            echo "<script>alert('註冊成功！已發送註冊禮優惠券'); window.location.href='index.php';</script>";
        } else {
            echo "<script>alert('註冊失敗，請稍後再試！');</script>";
        }
    } catch (PDOException $e) {
        echo "<script>alert('資料庫錯誤：" . $e->getMessage() . "');</script>";
    }
}
?>
