<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

/* ===============================
 * 登入檢查（統一用 username）
 * =============================== */
$teacherUsername = $_SESSION['username'] ?? '';
if (!$teacherUsername) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => '尚未登入'
    ]);
    exit;
}

/* ===============================
 * DB 連線
 * =============================== */
require_once 'db_connect.php';

/* ===============================
 * 取得老師 ID
 * =============================== */
$stmt = $pdo->prepare("
    SELECT tea_id
    FROM teacher
    WHERE tea_account_number = ?
");
$stmt->execute([$teacherUsername]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    echo json_encode([
        'success' => false,
        'message' => '找不到老師資料'
    ]);
    exit;
}

$teaId = (int)$teacher['tea_id'];

/* ===============================
 * 僅接受 POST
 * =============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => '不支援的請求方式'
    ]);
    exit;
}

$data   = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

switch ($action) {
    case 'sign_in':
        signIn($pdo, $teaId);
        break;

    case 'sign_out':
        signOut($pdo, $teaId);
        break;

    default:
        echo json_encode([
            'success' => false,
            'message' => '無效的操作'
        ]);
        break;
}

exit;


/* ======================================================
 * 函式：簽到（❗禁止重複簽到）
 * 規則：只要有一筆「尚未簽退」→ 不能再簽到
 * ====================================================== */
function signIn(PDO $pdo, int $teaId)
{
    // 檢查是否已有尚未簽退的紀錄
    $stmt = $pdo->prepare("
        SELECT tea_att_id
        FROM teacher_attendance
        WHERE tea_id = ?
          AND tea_att_sign_out_time IS NULL
        LIMIT 1
    ");
    $stmt->execute([$teaId]);

    if ($stmt->fetch()) {
        echo json_encode([
            'success' => false,
            'message' => '已有尚未簽退的簽到紀錄，請先簽退'
        ]);
        return;
    }

    // 新增簽到
    $stmt = $pdo->prepare("
        INSERT INTO teacher_attendance (tea_id, tea_att_sign_in_time)
        VALUES (?, NOW())
    ");
    $stmt->execute([$teaId]);

    echo json_encode([
        'success' => true,
        'message' => '簽到成功'
    ]);
}


/* ======================================================
 * 函式：簽退（🔥完全不看日期）
 * 規則：找最新一筆 sign_out_time IS NULL
 * ====================================================== */
function signOut(PDO $pdo, int $teaId)
{
    // 找最新一筆尚未簽退的紀錄
    $stmt = $pdo->prepare("
        SELECT tea_att_id
        FROM teacher_attendance
        WHERE tea_id = ?
          AND tea_att_sign_out_time IS NULL
        ORDER BY tea_att_sign_in_time DESC
        LIMIT 1
    ");
    $stmt->execute([$teaId]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record) {
        echo json_encode([
            'success' => false,
            'message' => '目前沒有可簽退的紀錄'
        ]);
        return;
    }

    // 更新簽退時間
    $stmt = $pdo->prepare("
        UPDATE teacher_attendance
        SET tea_att_sign_out_time = NOW()
        WHERE tea_att_id = ?
    ");
    $stmt->execute([(int)$record['tea_att_id']]);

    echo json_encode([
        'success' => true,
        'message' => '簽退成功'
    ]);
}
