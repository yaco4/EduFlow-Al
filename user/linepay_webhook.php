<?php
require __DIR__ . '/vendor/autoload.php';

use Google\Client as Google_Client;
use Google\Service\Sheets as Google_Service_Sheets;
use Google\Service\Sheets\ValueRange as Google_Service_Sheets_ValueRange;

date_default_timezone_set('Asia/Taipei');

/* ----------------------------
   0. 環境變數設定
-----------------------------*/
$env = getenv('LINEPAY_ENV') ?: 'sandbox'; // sandbox / production
$channelId = getenv('LINEPAY_CHANNEL_ID') ?: '2007823213';
$channelSecret = getenv('LINEPAY_CHANNEL_SECRET') ?: '216286ba5c547191c2faf092974b1a5c';
$spreadsheetId = getenv('LINEPAY_SHEET_ID') ?: '1l1z2SjSnskJXuVajnDhv88tYJ_-gByecKOvAvzSS2DU';
$caCert = getenv('LINEPAY_CA_CERT') ?: 'C:/wamp64/www/0928/user/certs/cacert.pem';

// 日誌檔案按月滾動
$logFile = __DIR__ . "/log_linepay_" . date('Ym') . ".txt";

/* ----------------------------
   1. 取得 Webhook 原始資料
-----------------------------*/
$raw = file_get_contents("php://input");
file_put_contents($logFile, "====== Webhook Received @ ".date('Y-m-d H:i:s')." ======\n".$raw."\n\n", FILE_APPEND);

if (empty($raw)) {
    http_response_code(400);
    exit("empty webhook");
}

$data = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    file_put_contents($logFile, "JSON Decode Error: ".json_last_error_msg()."\n\n", FILE_APPEND);
    http_response_code(400);
    exit("invalid JSON");
}

file_put_contents($logFile, "Parsed JSON:\n".print_r($data,true)."\n", FILE_APPEND);

/* ----------------------------
   2. 取得 transactionId
-----------------------------*/
$transactionId =
    $data['transactionId'] ??
    ($data['info']['transactionId'] ?? null) ??
    ($data['event']['transactionId'] ?? null) ??
    ($data['events'][0]['transactionId'] ?? null) ??
    '';

if (!$transactionId) {
    http_response_code(400);
    exit("transactionId missing");
}

/* ----------------------------
   3. LINE Pay v3 查詢交易
-----------------------------*/
$baseUrl = $env === 'production' 
           ? "https://api-pay.line.me" 
           : "https://sandbox-api-pay.line.me";

$apiUrl = "/v3/payments/{$transactionId}/details";
$fullUrl = $baseUrl . $apiUrl;

// HMAC-SHA256 簽章
$nonce = uniqid();
$signatureData = $channelSecret . $apiUrl . $nonce;
$signature = base64_encode(hash_hmac("sha256", $signatureData, $channelSecret, true));

$headers = [
    "Content-Type: application/json",
    "X-LINE-ChannelId: {$channelId}",
    "X-LINE-Authorization: HmacSHA256={$signature}",
    "X-LINE-Nonce: {$nonce}"
];

$ch = curl_init($fullUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_CAINFO, $caCert);

$response = curl_exec($ch);
if ($response === false) {
    $err = curl_error($ch);
    curl_close($ch);
    file_put_contents($logFile, "LINE Pay Request Error: $err\n\n", FILE_APPEND);
    http_response_code(500);
    exit("LINE Pay error");
}
curl_close($ch);

$details = json_decode($response, true);
file_put_contents($logFile, "LINE Pay API Response:\n".print_r($details,true)."\n", FILE_APPEND);

/* ----------------------------
   4. 解析交易內容
-----------------------------*/
$info = $details['info'] ?? [];
$orderId = $info['orderId'] ?? '';
$transactionTimeRaw = $info['transactionDate'] ?? '';
$transactionTime = $transactionTimeRaw ? date('Y-m-d H:i:s', strtotime($transactionTimeRaw)) : date('Y-m-d H:i:s');

$payInfo = $info['payInfo'][0] ?? [];
$packages = $info['packages'][0]['products'][0] ?? [];

$amount = intval($payInfo['amount'] ?? 0);
$paymentMethod = $payInfo['method'] ?? '';
$productName = $packages['name'] ?? '';
$status = $info['payStatus'] ?? '';

/* ----------------------------
   5. 寫入 Google Sheets
-----------------------------*/
$client = new Google_Client();
$client->setAuthConfig(__DIR__ . '/credentials.json');
$client->addScope(Google_Service_Sheets::SPREADSHEETS);
$service = new Google_Service_Sheets($client);

// 避免重複寫入
$existing = $service->spreadsheets_values->get($spreadsheetId, 'LINE pay!A2:A')->getValues();
foreach ($existing as $row) {
    if (isset($row[0]) && $row[0] === $transactionId) {
        file_put_contents($logFile, "Duplicate transaction, skip: $transactionId\n\n", FILE_APPEND);
        http_response_code(200);
        exit("OK");
    }
}

// 新增資料
$values = [[
    $transactionId,
    $orderId,
    $transactionTime,
    $amount,
    $productName,
    $paymentMethod,
    $status
]];

$body = new Google_Service_Sheets_ValueRange(['values' => $values]);
$params = ['valueInputOption' => 'USER_ENTERED'];

try {
    $service->spreadsheets_values->append($spreadsheetId, 'LINE pay!A2', $body, $params);
    file_put_contents($logFile, "Write Success: $transactionId\n\n", FILE_APPEND);
} catch(Exception $e) {
    file_put_contents($logFile, "Google Sheets Error: ".$e->getMessage()."\n\n", FILE_APPEND);
    http_response_code(500);
    exit("sheet error");
}

/* ----------------------------
   6. 回應 LINE Pay
-----------------------------*/
http_response_code(200);
exit("OK");
