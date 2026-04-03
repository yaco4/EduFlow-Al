<?php
require_once __DIR__ . '/db_connect.php';

// 接收 webhook JSON
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// 檢查 transactionId
if (!isset($data['transactionId'])) {
    http_response_code(400);
    echo "缺少 transactionId";
    exit;
}

$transactionId = $data['transactionId'];

// LINE Pay 設定
$channelId = '2007823213';
$channelSecret = '216286ba5c547191c2faf092974b1a5c';

$uri = "/v3/payments/$transactionId/details";
$nonce = uniqid();
$body = ""; // GET 請求無 body

$signature = base64_encode(
    hash_hmac('sha256', $channelSecret . $uri . $body . $nonce, $channelSecret, true)
);

// 發送請求
$ch = curl_init("https://sandbox-api-pay.line.me$uri");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "X-LINE-ChannelId: $channelId",
    "X-LINE-Authorization-Nonce: $nonce",
    "X-LINE-Authorization: $signature"
]);
$response = curl_exec($ch);
curl_close($ch);

$respData = json_decode($response, true);

// 處理回應
if ($respData['returnCode'] === '0000') {
    $info = $respData['info'];
    $order_id = $info['orderId'];
    $transaction = $info['transactions'][0];
    $transaction_id = $transaction['transactionId'];
    $transaction_date = date('Y-m-d H:i:s', strtotime($transaction['transactionDate']));
    $amount = $transaction['amount'];
    $payment_method_code = $transaction['payInfo'][0]['method'] ?? '';

    $packages = $info['packages'] ?? [];
    $product_name = $packages[0]['products'][0]['name'] ?? '';

    $methodMap = [
        'CREDIT_CARD' => '信用卡',
        'LINE_PAY' => 'LINE Pay',
        'BANK_TRANSFER' => '轉帳',
    ];
    $payment_method = $methodMap[$payment_method_code] ?? $payment_method_code;

    // 避免重複寫入
    $checkSql = "SELECT 1 FROM linepay_transactions WHERE line_tra_transaction_id = ?";
    $stmtCheck = $conn->prepare($checkSql);
    $stmtCheck->bind_param("s", $transaction_id);
    $stmtCheck->execute();
    $stmtCheck->store_result();

    if ($stmtCheck->num_rows > 0) {
        echo "交易已存在，跳過寫入。";
    } else {
        // 新增資料
        $insertSql = "INSERT INTO linepay_transactions 
            (line_tra_transaction_id, line_tra_order_id, line_tra_transaction_date, line_tra_amount, line_tra_product_name, line_tra_payment_method)
            VALUES (?, ?, ?, ?, ?, ?)";
        $stmtInsert = $conn->prepare($insertSql);
        $stmtInsert->bind_param("ssssss", $transaction_id, $order_id, $transaction_date, $amount, $product_name, $payment_method);
        $stmtInsert->execute();

        echo "✅ 資料已成功寫入。";
    }
} else {
    echo "❌ 查詢失敗：" . ($respData['returnMessage'] ?? '未知錯誤');
}
?>
