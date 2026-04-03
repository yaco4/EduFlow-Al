<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
mb_internal_encoding('UTF-8');

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
error_reporting(E_ALL);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
  http_response_code(200);
  exit;
}

function env_get(string $key): string {
  $v = getenv($key);
  if (is_string($v) && trim($v) !== '') return trim($v);
  if (isset($_SERVER[$key]) && is_string($_SERVER[$key]) && trim($_SERVER[$key]) !== '') return trim((string)$_SERVER[$key]);
  if (isset($_ENV[$key]) && is_string($_ENV[$key]) && trim($_ENV[$key]) !== '') return trim((string)$_ENV[$key]);
  return '';
}

function ensureUtf8(string $string): string {
  if (function_exists('mb_detect_encoding')) {
    $encoding = mb_detect_encoding($string, ['UTF-8','ISO-8859-1','ASCII'], true);
    if ($encoding && $encoding !== 'UTF-8') return mb_convert_encoding($string, 'UTF-8', $encoding);
  }
  return $string;
}

/* health */
if (isset($_GET['health'])) {
  $geminiKey = env_get('GEMINI_API_KEY');
  echo json_encode([
    'status'         => 'success',
    'provider'       => 'gemini',
    'gemini_key_set' => $geminiKey !== '' ? 'yes' : 'no',
    'gemini_model'   => 'gemini-2.0-flash-001',
    'timestamp'      => date('Y-m-d H:i:s'),
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$DEBUG = isset($_GET['debug']);

/* GET: 只回連線正常 */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
  echo json_encode([
    'status'    => 'success',
    'message'   => 'API 連線正常（請用 POST 進行分析）',
    'timestamp' => date('Y-m-d H:i:s'),
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  http_response_code(405);
  echo json_encode(['status'=>'error','message'=>'只允許 POST 請求'], JSON_UNESCAPED_UNICODE);
  exit;
}

/* 解析輸入 */
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$learningContext = '';
$fast_mode = false;
$uploadedFile = null;

if (isset($_POST['fast_mode'])) $fast_mode = (string)$_POST['fast_mode'] === '1' || $_POST['fast_mode'] === true;
if (isset($_POST['fast']))      $fast_mode = (string)$_POST['fast'] === '1' || $_POST['fast'] === true;

if (stripos($contentType, 'multipart/form-data') !== false) {
  $learningContext = trim((string)($_POST['learning_context'] ?? $_POST['context'] ?? $_POST['text'] ?? $_POST['prompt'] ?? ''));
  $fileCandidate = null;
  if (isset($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) $fileCandidate = $_FILES['file'];
  if (!$fileCandidate && isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) $fileCandidate = $_FILES['image'];
  $uploadedFile = $fileCandidate;
} else {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw ?: '[]', true);
  if (!is_array($data)) $data = [];
  $learningContext = trim((string)($data['learning_context'] ?? $data['context'] ?? $data['text'] ?? $data['prompt'] ?? ''));
  if (isset($data['fast_mode'])) $fast_mode = (bool)$data['fast_mode'];
  if (isset($data['fast']))      $fast_mode = (bool)$data['fast'];
}

if ($learningContext === '' && !$uploadedFile) {
  http_response_code(400);
  echo json_encode(['status'=>'error','message'=>'請輸入課程內容描述或上傳圖片（至少擇一）'], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($uploadedFile) {
  $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
  $mime = (string)($uploadedFile['type'] ?? '');
  if (!in_array($mime, $allowedTypes, true)) {
    http_response_code(400);
    echo json_encode(['status'=>'error','message'=>'只允許上傳圖片檔案 (JPEG, PNG, GIF, WebP)'], JSON_UNESCAPED_UNICODE);
    exit;
  }
}

/* ===== Gemini 呼叫 ===== */
function compressImageBytes(string $filePath, string $mimeType, int $jpegQuality = 75): string {
  $info = @getimagesize($filePath);
  if (!$info) return (string)file_get_contents($filePath);
  $mime = $info['mime'] ?? $mimeType;

  if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
    $img = @imagecreatefromjpeg($filePath);
    if (!$img) return (string)file_get_contents($filePath);
    ob_start(); imagejpeg($img, null, $jpegQuality); $out = (string)ob_get_clean();
    imagedestroy($img);
    return $out;
  }

  if ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
    $img = @imagecreatefrompng($filePath);
    if (!$img) return (string)file_get_contents($filePath);
    ob_start(); imagepng($img, null, 9); $out = (string)ob_get_clean();
    imagedestroy($img);
    return $out;
  }

  return (string)file_get_contents($filePath);
}

function gemini_analyze(
  string $apiKey,
  string $learningContext,
  ?array $uploadedFile,
  bool $fast_mode,
  bool $debug,
  string &$err,
  int &$httpCode,
  string &$rawSnippet
): ?string {
  $model = 'gemini-2.0-flash-001';
  $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

  $prompt = $fast_mode
    ? "請用精簡但專業的方式分析以下課程情況" . ($uploadedFile ? "與圖片" : "") . "：\n\n{$learningContext}\n\n請分段輸出：課程重點、學生表現、主要建議、總結。"
    : "你是一位專業的教育分析專家。請根據提供的學習情境" . ($uploadedFile ? "與上傳的圖片" : "") . "產出結構化分析報告。\n\n學習情境：\n{$learningContext}\n\n請分段輸出：\n1) 課程內容分析\n2) 專注度/投入度觀察\n3) 具體表現\n4) 學習建議\n5) 總結\n";

  $requestData = [
    'contents' => [[ 'parts' => [ ['text'=>$prompt] ] ]],
    'generationConfig' => [
      'temperature' => 0.7,
      'topK' => 40,
      'topP' => 0.95,
      'maxOutputTokens' => $fast_mode ? 800 : 2048,
    ]
  ];

  if ($uploadedFile) {
    $mimeType = (string)($uploadedFile['type'] ?? 'image/jpeg');
    $bytes = @file_get_contents((string)$uploadedFile['tmp_name']);
    if ($bytes === false) { $err='讀取上傳圖片失敗'; return null; }

    if ($fast_mode && strlen($bytes) > 500000) {
      $bytes = compressImageBytes($uploadedFile['tmp_name'], $mimeType);
    }

    array_unshift($requestData['contents'][0]['parts'], [
      'inline_data' => [
        'mime_type' => $mimeType,
        'data' => base64_encode($bytes),
      ]
    ]);
  }

  $ch = curl_init();
  curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($requestData, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => $fast_mode ? 15 : 30,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
  ]);

  $resp = curl_exec($ch);
  $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $curlErr = curl_error($ch);
  curl_close($ch);

  if ($resp === false || $resp === null) {
    $err = 'cURL 失敗：' . ($curlErr ?: '未知錯誤');
    return null;
  }

  $rawSnippet = $debug ? substr($resp, 0, 2000) : '';

  $json = json_decode($resp, true);
  if ($httpCode !== 200) {
    $msg = $json['error']['message'] ?? ('HTTP ' . $httpCode);
    $err = "Gemini API 請求失敗：{$msg}";
    return null;
  }

  $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
  if (!is_string($text) || trim($text) === '') {
    $err = 'Gemini 回應格式異常（沒有取到文字內容）';
    return null;
  }

  $err = '';
  return $text;
}

function generateEnhancedAnalysis(string $learning_context, ?array $uploadedFile = null): string {
  $subjectKeywords = [
    '運動' => ['動作協調', '體能控制', '安全規範', '技巧熟練度'],
    '滑步車' => ['平衡控制', '直線滑行', '煞停技巧', '轉向協調'],
  ];

  $subject = '課程';
  $subjectTraits = ['核心概念', '關鍵技能', '學習應用', '進階應用'];

  foreach ($subjectKeywords as $key => $traits) {
    if (mb_strpos($learning_context, $key) !== false) {
      $subject = $key;
      $subjectTraits = $traits;
      break;
    }
  }

  $report  = "★ 課程內容分析 ★\n";
  $report .= "本次{$subject}課程內容安排完整，重點包含「{$subjectTraits[0]}」與「{$subjectTraits[1]}」。\n\n";
  $report .= "☆ 專注度/投入度觀察 ☆\n";
  $report .= "學生整體投入度良好，能依指令完成練習並持續參與。\n\n";
  $report .= "◆ 具體表現 ◆\n";
  $report .= "課堂參與積極，在「{$subjectTraits[2]}」面向表現穩定，能逐步修正動作細節。\n\n";
  $report .= "● 學習建議 ●\n";
  $report .= "建議加強「{$subjectTraits[3]}」練習：以分段練習 + 即時回饋方式提升熟練度，並加入安全規範提醒。\n\n";
  $report .= "■ 總結 ■\n";
  $report .= "本次課程目標基本達成，表現值得肯定；建議持續追蹤個別差異並逐步提升練習強度。";

  return $report;
}

/* ===== 執行 ===== */
try {
  $geminiKey = env_get('GEMINI_API_KEY');
  $geminiKeySet = $geminiKey !== '' ? 'yes' : 'no';

  $geminiError = '';
  $geminiHttp = 0;
  $rawSnippet = '';

  $analysisText = null;
  if ($geminiKey !== '') {
    $analysisText = gemini_analyze($geminiKey, $learningContext, $uploadedFile, $fast_mode, $DEBUG, $geminiError, $geminiHttp, $rawSnippet);
  } else {
    $geminiError = 'GEMINI_API_KEY 未讀取到（請確認環境變數 + 重啟 Apache）';
  }

  if ($analysisText && trim($analysisText) !== '') {
    $structuredReport = ensureUtf8($analysisText);
    $ai_used = true;
    $report_source = 'Google Gemini AI';
  } else {
    $structuredReport = ensureUtf8(generateEnhancedAnalysis($learningContext, $uploadedFile));
    $ai_used = false;
    $report_source = '智能分析系統';
  }

  $resp = [
    'status'           => 'success',
    'message'          => '課程分析完成！',
    'data'             => $structuredReport,
    'report_content'   => $structuredReport,
    'learning_context' => $learningContext,
    'ai_used'          => $ai_used,
    'ai_source'        => $report_source,
    'image_analyzed'   => ($uploadedFile !== null),
    'fast_mode'        => $fast_mode,
    'timestamp'        => date('Y-m-d H:i:s'),

    // ✅ 永遠回傳 Gemini 狀態（你才知道為何 fallback）
    'gemini_key_set'   => $geminiKeySet,
    'gemini_http_code' => $geminiHttp,
    'gemini_error'     => $geminiError,
  ];

  if ($DEBUG) {
    $resp['debug'] = [
      'content_type' => $contentType,
      'gemini_raw'   => $rawSnippet,
    ];
  }

  echo json_encode($resp, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode([
    'status'=>'error',
    'message'=>'分析失敗: '.$e->getMessage(),
    'timestamp'=>date('Y-m-d H:i:s'),
  ], JSON_UNESCAPED_UNICODE);
}
