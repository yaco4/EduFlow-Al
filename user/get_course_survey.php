<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

@ini_set('display_errors','0');
@ini_set('log_errors','1');
@ini_set('error_log', __DIR__ . '/php-error.log');

try {
    // 1) 接收前端傳來的 cart
    $raw   = file_get_contents('php://input');
    $input = json_decode($raw ?: '[]', true) ?: [];
    $cart  = $input['cart'] ?? [];

    if (!is_array($cart) || count($cart) === 0) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2) 取第一個課程作為此次問卷對象
    $first = $cart[0];
    $courId = isset($first['cour_id']) ? (int)$first['cour_id'] : 0;

    if ($courId <= 0) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once __DIR__ . '/db_connect.php';

    // 4) 找出該課程對應的問卷（surveys）
    $st = $pdo->prepare("
        SELECT sur_id
        FROM surveys
        WHERE cour_id = ?
        ORDER BY sur_time DESC
        LIMIT 1
    ");
    $st->execute([$courId]);
    $survey = $st->fetch(PDO::FETCH_ASSOC);

    if (!$survey) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $surId = (int)$survey['sur_id'];

    // 5) 撈出所有題目（questions）
    $stQ = $pdo->prepare("
        SELECT que_id, que_text, que_type
        FROM questions
        WHERE sur_id = ?
        ORDER BY que_id ASC
    ");
    $stQ->execute([$surId]);
    $questionRows = $stQ->fetchAll(PDO::FETCH_ASSOC);

    if (!$questionRows) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 題型字串映射
    $typeMap = [
        0 => 'single',
        1 => 'multiple',
        2 => 'text'
    ];

    // 6) 撈出所有題目的 options
    $questions = [];

    foreach ($questionRows as $q) {
        $qid = (int)$q['que_id'];

        // 撈 options
        $stO = $pdo->prepare("
            SELECT opt_id, opt_text
            FROM options
            WHERE que_id = ?
            ORDER BY opt_id ASC
        ");
        $stO->execute([$qid]);
        $optRows = $stO->fetchAll(PDO::FETCH_ASSOC);

        // 組合成單題
        $questions[] = [
            'id'        => $qid,
            'sur_id'    => $surId,
            'cour_id'   => $courId,
            'text'      => $q['que_text'],
            'type'      => $typeMap[(int)$q['que_type']] ?? 'single',
            'type_code' => (int)$q['que_type'],
            'options'   => array_map(function($opt){
                return [
                    'id'    => (int)$opt['opt_id'],
                    'label' => $opt['opt_text'],
                    'value' => $opt['opt_text'],
                ];
            }, $optRows)
        ];
    }

    // 7) 回傳 JSON
    echo json_encode(['questions' => $questions], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error'   => 'SERVER_ERROR',
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
