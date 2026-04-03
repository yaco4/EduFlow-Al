<?php
// 設定時區爲台灣
date_default_timezone_set('Asia/Taipei');

require_once __DIR__ . '/db_connect.php';

$transactionId = $_GET['transactionId'] ?? '';
$orderId = $_GET['orderId'] ?? '';

if (!$transactionId || !$orderId) {
    exit("缺少參數");
}

// 拆出原始訂單 ID（排除時間戳）
$originalOrderId = explode('_', $orderId)[0];

// 查詢該筆訂單金額
$sql = "SELECT mem_ord_finalamount FROM member_order_records WHERE mem_ord_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $originalOrderId);
$stmt->execute();
$result = $stmt->get_result();

if (!$row = $result->fetch_assoc()) {
    exit("找不到該訂單金額");
}

$amount = (int)$row['mem_ord_finalamount'];

// LINE Pay Confirm API
$channelId     = '2007823213';
$channelSecret = '216286ba5c547191c2faf092974b1a5c';

$requestUri = "/v3/payments/$transactionId/confirm";
$endpoint   = "https://sandbox-api-pay.line.me{$requestUri}";

$data  = ["amount" => $amount, "currency" => "TWD"];
$body  = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$nonce = uniqid();

// 簽章
$signature = base64_encode(
  hash_hmac('sha256', $channelSecret . $requestUri . $body . $nonce, $channelSecret, true)
);

$headers = [
  "Content-Type: application/json",
  "X-LINE-ChannelId: $channelId",
  "X-LINE-Authorization-Nonce: $nonce",
  "X-LINE-Authorization: $signature",
];

// ✅ 一定要帶跟 request 同一份 CA
$ca = 'C:/wamp64/www/0928/cacert.pem';
if (!is_readable($ca)) {
  exit('CA 檔案不存在或不可讀：' . $ca);
}

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => $body,
  CURLOPT_HTTPHEADER     => $headers,

  // TLS 與驗證（與 request 保持一致）
  CURLOPT_SSL_VERIFYPEER => true,
  CURLOPT_SSL_VERIFYHOST => 2,
  CURLOPT_CAINFO         => $ca,
  CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2,

  // （建議）逾時
  CURLOPT_CONNECTTIMEOUT => 10,
  CURLOPT_TIMEOUT        => 30,
]);

$response = curl_exec($ch);

// 加上錯誤偵測，避免只出現「未知錯誤」
if ($response === false) {
  $errNo  = curl_errno($ch);
  $errMsg = curl_error($ch);
  exit("cURL 連線失敗（$errNo）：$errMsg");
}

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

// 若非 200，直接印出原始回應幫你除錯
if ($httpCode !== 200) {
  exit("HTTP $httpCode：$response");
}

$responseData = json_decode($response, true);


?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8" />
    <title>付款結果</title>
    <style>
        body {
            background-color: #f2f2f2;
            font-family: "Segoe UI", "微軟正黑體", sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .result-box {
            background-color: #fff;
            padding: 40px 30px;
            border-radius: 16px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            text-align: center;
            max-width: 500px;
        }
        .result-box h1 {
            font-size: 28px;
            margin-bottom: 15px;
        }
        .result-box p {
            font-size: 18px;
            color: #444;
        }
        .success {
            color: #2ecc71;
        }
        .fail {
            color: #e74c3c;
        }
        .btn {
            display: inline-block;
            margin-top: 25px;
            background-color: #2ecc71;
            color: #fff;
            padding: 10px 20px;
            text-decoration: none;
            border-radius: 8px;
            font-size: 16px;
        }
        .btn:hover {
            background-color: #27ae60;
        }
    </style>
</head>
<body>
    <div class="result-box">
<?php if (!empty($responseData['returnCode']) && $responseData['returnCode'] === '0000'): ?>
    <?php
    // 取得 transactionDate 並判斷是否為有效的 unix timestamp
    $transactionTimestamp = $responseData['info']['transactionDate'] ?? 0;
    if (is_numeric($transactionTimestamp) && $transactionTimestamp > 0) {
        $transactionDate = date('Y-m-d H:i:s', (int)$transactionTimestamp);
    } else {
        $transactionDate = date('Y-m-d H:i:s'); // 使用現在時間作為替代
    }

    $productName = "訂單 $originalOrderId";
    $paymentMethod = $responseData['info']['payType'] ?? '';
    $status = 'SUCCESS';

    $insert = $conn->prepare("INSERT INTO linepay_transactions 
    (line_tra_transaction_id, line_tra_order_id, line_tra_transaction_date, line_tra_amount, line_tra_product_name, line_tra_payment_method, line_tra_status) 
    VALUES (?, ?, ?, ?, ?, ?, ?)");
    $insert->bind_param("sssssss", $transactionId, $originalOrderId, $transactionDate, $amount, $productName, $paymentMethod, $status);

    if (!$insert->execute()) {
        echo '<p style="color:red;">寫入交易紀錄失敗：' . htmlspecialchars($conn->error) . '</p>';
    } else {
        // ✅ 插入成功後，撈回最新交易金額做檢查
        $checkSql = "SELECT line_tra_amount 
                    FROM linepay_transactions 
                    WHERE line_tra_order_id = ? 
                    ORDER BY line_tra_id DESC LIMIT 1";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("s", $originalOrderId);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $checkRow = $checkResult->fetch_assoc();
        $checkStmt->close();

        if ($checkRow && (int)$checkRow['line_tra_amount'] === (int)$amount) {
            $update = $conn->prepare("UPDATE member_order_records 
                SET mem_ord_state = 0 
                WHERE mem_ord_id = ? AND mem_ord_state = 1");
            $update->bind_param("s", $originalOrderId);
            if (!$update->execute()) {
                echo '<p style="color:red;">更新訂單狀態失敗：' . htmlspecialchars($conn->error) . '</p>';
            } else {
                // ✅ 訂單狀態更新成功 → 檢查是否為體驗課並發送email
                $orderSql = "SELECT mem_id, mem_ord_finalamount, mem_ord_item, mem_result 
                            FROM member_order_records 
                            WHERE mem_ord_id = ?";
                $stmt = $conn->prepare($orderSql);
                $stmt->bind_param("s", $originalOrderId);
                $stmt->execute();
                $result = $stmt->get_result();
                $order = $result->fetch_assoc();
                $stmt->close();

                if ($order) {
                    $mem_id = $order['mem_id'];
                    $final_amount = $order['mem_ord_finalamount'];

                    // 🌟 檢查是否為已審核通過的體驗課
                    $isTrialOrder = false;
                    $orderItems = json_decode($order['mem_ord_item'], true);
                    if (is_array($orderItems)) {
                        foreach ($orderItems as $item) {
                            if (isset($item['isTrialCourse']) && $item['isTrialCourse']) {
                                $isTrialOrder = true;
                                break;
                            }
                        }
                    }

                    // 🌟 如果是體驗課且已審核通過，發送付款完成email
                    if ($isTrialOrder && $order['mem_result'] == 1) {
                        try {
                            error_log("體驗課付款完成: 訂單{$originalOrderId}, 準備發送email");
                            
                            // 🌟 查詢完整會員資料
                            $memberQuery = "SELECT mem_parent_name, mem_account_number FROM member WHERE mem_id = ?";
                            $memberStmt = $conn->prepare($memberQuery);
                            $memberStmt->bind_param("i", $mem_id);
                            $memberStmt->execute();
                            $memberResult = $memberStmt->get_result();
                            $memberData = $memberResult->fetch_assoc();
                            $memberStmt->close();
                            
                            if (!$memberData) {
                                throw new Exception("找不到會員資料: {$mem_id}");
                            }
                            
                            $memberEmail = $memberData['mem_account_number'];
                            $memberName = $memberData['mem_parent_name'];
                            
                            // 🌟 驗證email格式
                            if (!filter_var($memberEmail, FILTER_VALIDATE_EMAIL)) {
                                throw new Exception("無效的Email地址: {$memberEmail}");
                            }
                            
                            // 🌟 解析課程資訊
                            $orderItems = json_decode($order['mem_ord_item'], true);
                            $courseName = '未知課程';
                            if (is_array($orderItems) && !empty($orderItems)) {
                                $courseName = $orderItems[0]['name'] ?? '未知課程';
                            }
                            
                            // 🌟 構建Make.com標準格式的webhook數據
                            $webhookData = [
                                'trigger_type' => 'trial_course_payment_completed',
                                'order_data' => [
                                    'order_id' => $originalOrderId,
                                    'member_id' => $mem_id,
                                    'member_name' => $memberName,
                                    'member_email' => $memberEmail,
                                    'course_name' => $courseName,
                                    'amount' => $final_amount,
                                    'status' => 'payment_completed',
                                    'payment_datetime' => date('Y-m-d H:i:s'),
                                    'is_trial' => true,
                                    'needs_payment' => false
                                ],
                                'email_data' => [
                                    'recipient_email' => $memberEmail,
                                    'recipient_name' => $memberName,
                                    'subject' => '體驗課程付款完成確認',
                                    'template_type' => 'trial_course_payment_completed',
                                    'variables' => [
                                        'member_name' => $memberName,
                                        'course_name' => $courseName,
                                        'order_id' => $originalOrderId,
                                        'amount' => $final_amount,
                                        'payment_time' => date('Y-m-d H:i:s')
                                    ]
                                ]
                            ];
                            
                            $webhookUrl = 'https://hook.us2.make.com/cfd101lecg5d74lfqjoyc7j5to3ke3p7';
                            $webhookJson = json_encode($webhookData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                            
                            error_log("體驗課付款完成email數據:\n" . $webhookJson);
                            
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, $webhookUrl);
                            curl_setopt($ch, CURLOPT_POST, true);
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $webhookJson);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                                'Content-Type: application/json; charset=utf-8',
                                'Accept: application/json',
                                'User-Agent: TrialCourse-EmailSystem/1.0'
                            ]);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                            
                            $result = curl_exec($ch);
                            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                            $curlError = curl_error($ch);
                            
                            if ($curlError) {
                                error_log("❌ 體驗課付款完成email發送cURL錯誤: {$curlError}");
                            } else {
                                error_log("✅ 體驗課付款完成email發送完成:");
                                error_log("  HTTP狀態: {$httpCode}");
                                error_log("  響應內容: " . ($result ?: '(空響應)'));
                                error_log("  收件者: {$memberEmail}");
                                error_log("  課程: {$courseName}");
                            }
                            
                        } catch (Exception $emailError) {
                            error_log("❌ 體驗課付款完成email發送失敗: " . $emailError->getMessage());
                            error_log("  訂單ID: {$originalOrderId}");
                        }
                    }

                    // ✅ 給會員加點數

                    // 讀取點數規則
                    $ruleResult = $conn->query("SELECT pr_base_amount, pr_points FROM points_rule LIMIT 1");
                    $rule = $ruleResult->fetch_assoc();

                    if ($rule) {
                        $earned_points = floor($final_amount / $rule['pr_base_amount']) * $rule['pr_points'];

                        if ($earned_points > 0) {
                            // 更新會員點數
                            $stmt = $conn->prepare("UPDATE member SET mem_points = mem_points + ? WHERE mem_id = ?");
                            $stmt->bind_param("ii", $earned_points, $mem_id);
                            $stmt->execute();
                            $stmt->close();

                            // 新增點數紀錄
                            $reason = "訂單 {$originalOrderId} 繳費完成獲得點數";
                            $stmt = $conn->prepare("INSERT INTO points_history (mem_id, points_change, reason, created_at) VALUES (?, ?, ?, NOW())");
                            $stmt->bind_param("iis", $mem_id, $earned_points, $reason);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }
                }
            }
        } else {
            echo '<p style="color:red;">付款金額與訂單金額不符，未更新訂單狀態。</p>';
        }
    }
    ?>
    <h1 class="success">✅ 付款成功！</h1>
    <p>訂單 <strong>#<?= htmlspecialchars($originalOrderId) ?></strong> 已確認並標記為已付款。</p>
    <p>系統將於 3 秒後跳轉至訂單頁面。</p>
    <script>
  setTimeout(function () {
    window.location.href = "order_detail.php?ord_id=<?= urlencode($originalOrderId) ?>";
  }, 3000);
</script>

<?php else: ?>
    <h1 class="fail">❌ 付款確認失敗</h1>
    <p><?= htmlspecialchars($responseData['returnMessage'] ?? '未知錯誤') ?></p>
    <a href="order_detail.php" class="btn">返回訂單頁面</a>
<?php endif; ?>
    </div>
</body>
</html>
