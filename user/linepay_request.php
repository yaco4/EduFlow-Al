<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/ngrok_config.php';

if (!isset($_SESSION['mem_id'])) {
    header("Location: after_login.php");
    exit;
}

$mem_id  = (int)$_SESSION['mem_id'];
$orderId = $_POST['order_id'] ?? '';

if (!$orderId) {
    echo "未提供訂單編號";
    exit;
}

require_once __DIR__ . '/db_connect.php';

$sql  = "SELECT mem_ord_finalamount FROM member_order_records WHERE mem_ord_id = ? AND mem_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $orderId, $mem_id);
$stmt->execute();
$result = $stmt->get_result();

if (!$row = $result->fetch_assoc()) {
    echo "找不到訂單或權限不足";
    exit;
}

$amount = (int)$row['mem_ord_finalamount'];

/* ===== LINE Pay 設定（Sandbox）===== */
$channelId     = '2007823213';
$channelSecret = '216286ba5c547191c2faf092974b1a5c';

$requestUri = '/v3/payments/request';

/* ===== Redirect / Notification URL（改由統一產生）===== */
$confirmUri      = ngrok_url(BASE_COURSE_SCHEDULE . '/linepay_confirm.php');
$cancelUri       = ngrok_url(BASE_COURSE_SCHEDULE . '/linepay_cancel.php');
$notificationUrl = ngrok_url(BASE_COURSE_SCHEDULE . '/linepay_webhook.php');

/* ===== 建立唯一 orderId（供之後 confirm 比對）===== */
$uniqueOrderId = $orderId . '_' . time();
$_SESSION['linepay_orderId'] = $uniqueOrderId;

/* ===== 組裝付款資料 ===== */
$data = [
    "amount" => $amount,
    "currency" => "TWD",
    "orderId" => $uniqueOrderId,
    "packages" => [[
        "id" => "package1",
        "amount" => $amount,
        "name" => "訂單商品",
        "products" => [[
            "name" => "訂單 $orderId",
            "quantity" => 1,
            "price" => $amount,
            "productImageUrl" => "https://fakeimg.pl/150x100/"
        ]]
    ]],
    "redirectUrls" => [
        "confirmUrl" => $confirmUri,
        "cancelUrl"  => $cancelUri
    ],
    "options" => [
        "notificationUrl" => $notificationUrl
    ]
];

$body  = json_encode($data, JSON_UNESCAPED_SLASHES);
$nonce = uniqid('', true);

/* ===== 簽章 ===== */
$signature = base64_encode(
    hash_hmac('sha256', $channelSecret . $requestUri . $body . $nonce, $channelSecret, true)
);

$headers = [
    "Content-Type: application/json",
    "X-LINE-ChannelId: $channelId",
    "X-LINE-Authorization-Nonce: $nonce",
    "X-LINE-Authorization: $signature"
];

/* ===== CA 憑證 ===== */
$ca = __DIR__ . '/certs/cacert.pem';
if (!is_readable($ca)) {
    die('CA 檔案不存在或不可讀：' . $ca);
}

/* ===== 送出請款 ===== */
$ch = curl_init("https://sandbox-api-pay.line.me{$requestUri}");

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $body,
    CURLOPT_HTTPHEADER     => $headers,

    // TLS 與驗證
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_CAINFO         => $ca,
    CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2,

    // 逾時
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 30,
]);

$response = curl_exec($ch);

if ($response === false) {
    die('cURL errno ' . curl_errno($ch) . ': ' . curl_error($ch));
}
;

$responseData = json_decode($response, true);

if (isset($responseData['returnCode']) && $responseData['returnCode'] === '0000') {
    // 導向 LINE Pay 付款頁
    header("Location: " . $responseData['info']['paymentUrl']['web']);
    exit;
} else {
    echo "LINE Pay 錯誤：" .
         "(" . ($responseData['returnCode'] ?? 'N/A') . ") " .
         htmlspecialchars($responseData['returnMessage'] ?? '未知錯誤', ENT_QUOTES);
    echo "<br><br>完整回應：<pre>" . htmlspecialchars($response, ENT_QUOTES) . "</pre>";
}
