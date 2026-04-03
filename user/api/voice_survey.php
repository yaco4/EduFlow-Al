<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

@ini_set('display_errors','0');
@ini_set('log_errors','1');
@ini_set('error_log', __DIR__ . '/php-error.log');

try {
    $raw   = file_get_contents('php://input');
    $input = json_decode($raw ?: '[]', true) ?: [];

    $cart = $input['cart'] ?? [];

    if (!is_array($cart) || count($cart) === 0) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 先取第一個課程
    $firstCourse = $cart[0] ?? [];
    $courId      = intval($firstCourse['cour_id'] ?? 0);
    $courseName  = trim((string)($firstCourse['name'] ?? ''));

    require_once __DIR__ . '/../db_connect.php';

    // 若前端沒帶 cour_id，嘗試用課程名稱反查 cour_id
    if ($courId <= 0 && $courseName !== '') {
        $st = $pdo->prepare("SELECT cour_id FROM course WHERE cour_name = ? LIMIT 1");
        $st->execute([$courseName]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $courId = (int)$row['cour_id'];
        }
    }

    if ($courId <= 0) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 若沒有課程名稱，順便補上
    if ($courseName === '') {
        $st = $pdo->prepare("SELECT cour_name FROM course WHERE cour_id = ? LIMIT 1");
        $st->execute([$courId]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $courseName = (string)$row['cour_name'];
        }
    }

    // 1) 先找這門課對應的問卷（取最新一份）
    $st = $pdo->prepare("
        SELECT sur_id
        FROM surveys
        WHERE cour_id = ?
        ORDER BY sur_time DESC
        LIMIT 1
    ");
    $st->execute([$courId]);
    $surRow = $st->fetch(PDO::FETCH_ASSOC);

    if (!$surRow) {
        // 沒有設定問卷
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $surId = (int)$surRow['sur_id'];

    // 2) 從 questions 撈出此問卷的所有題目
    $stQ = $pdo->prepare("
        SELECT que_id, que_text, que_type
        FROM questions
        WHERE sur_id = ?
        ORDER BY que_id ASC
    ");
    $stQ->execute([$surId]);
    $rows = $stQ->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        echo json_encode(['questions' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 題型對照：0=single, 1=multiple, 2=text
    $typeMap = [
        0 => 'single',
        1 => 'multiple',
        2 => 'text'
    ];

    $questions = [];

    foreach ($rows as $row) {
        $queId    = (int)$row['que_id'];
        $queText  = (string)$row['que_text'];
        $typeCode = (int)$row['que_type'];
        $typeStr  = $typeMap[$typeCode] ?? 'single';

        // 3) 撈這一題的所有選項（若是 text 題型，通常不會有選項，查到空陣列也沒關係）
        $stOpt = $pdo->prepare("
            SELECT opt_id, opt_text
            FROM options
            WHERE que_id = ?
            ORDER BY opt_id ASC
        ");
        $stOpt->execute([$queId]);
        $optRows = $stOpt->fetchAll(PDO::FETCH_ASSOC);

        $options = [];
        foreach ($optRows as $opt) {
            $options[] = [
                'id'    => (int)$opt['opt_id'],
                'label' => (string)$opt['opt_text'],
                'value' => (string)$opt['opt_text'],
            ];
        }

        $questions[] = [
            'id'           => $queId,
            'sur_id'       => $surId,
            'cour_id'      => $courId,
            'course_name'  => $courseName,
            'text'         => $queText,
            'type'         => $typeStr,   // single / multiple / text
            'type_code'    => $typeCode,  // 0 / 1 / 2
            'options'      => $options,   // text 題可能是空陣列
        ];
    }

    echo json_encode(['questions' => $questions], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error'   => 'SERVER_ERROR',
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
