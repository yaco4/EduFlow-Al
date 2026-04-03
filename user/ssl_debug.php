<?php
header('content-type:text/plain; charset=utf-8');

// 1) PHP實際使用的 php.ini 在哪
echo "Loaded php.ini : ", php_ini_loaded_file(), PHP_EOL;

// 2) 目前 PHP 的 CA 設定
$loc = openssl_get_cert_locations();
print_r($loc);

// 3) 你要用的 CA bundle 絕對路徑（請改成你實際放的位置）
$ca = __DIR__ . '/certs/cacert.pem';
echo "CA file exists? ", file_exists($ca) ? 'YES' : 'NO', " | readable? ", is_readable($ca) ? 'YES' : 'NO', PHP_EOL;

// 4) 測試實際連線（用跟你前往繳費同一個網域/URL）
$url = 'https://da8ea7cf4ba9.ngrok-free.app/'; // 可換成你實際要打的 HTTPS 端點
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_SSL_VERIFYPEER => true,
  CURLOPT_SSL_VERIFYHOST => 2,
  CURLOPT_CAINFO => $ca,                    // 直接在程式指定 CA
  CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
  CURLOPT_CERTINFO => true,
  CURLOPT_VERBOSE => true
]);
$resp = curl_exec($ch);
if ($resp === false) {
  echo "cURL errno: ", curl_errno($ch), PHP_EOL;
  echo "cURL error: ", curl_error($ch), PHP_EOL;
} else {
  echo "HTTP code: ", curl_getinfo($ch, CURLINFO_HTTP_CODE), PHP_EOL;
  echo "OK! TLS驗證通過。", PHP_EOL;
}
curl_close($ch);
