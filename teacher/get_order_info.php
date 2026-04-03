<?php
require_once 'db_connect.php';
$conn->set_charset("utf8");

$orderId = $_GET['order_id'] ?? '';
$data = [];

if (!$orderId) {
    header('Content-Type: application/json');
    echo json_encode(['error' => '缺少 order_id']);
    exit;
}

$stmt = $conn->prepare("
    SELECT mor.*, m.mem_parent_name, m.mem_account_number, m.mem_date_of_birth
    FROM member_order_records mor
    JOIN member m ON mor.mem_id = m.mem_id
    WHERE mor.mem_ord_id = ?
");
if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    header('Content-Type: application/json');
    echo json_encode(['error' => '資料庫查詢失敗']);
    exit;
}

$stmt->bind_param("s", $orderId);
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();

if (!$data) {
    header('Content-Type: application/json');
    echo json_encode(['error' => '找不到訂單資料']);
    exit;
}

// ✅ 確保 mem_ord_passing_time 欄位存在並格式化（如需要）
if (!empty($data['mem_ord_passing_time'])) {
    $data['mem_ord_passing_time_formatted'] = date("Y-m-d H:i:s", strtotime($data['mem_ord_passing_time']));
    // ✅ 加入「繳費截止日」（+7 天）
    $data['mem_ord_payment_due'] = date("Y-m-d H:i:s", strtotime($data['mem_ord_passing_time'] . " +7 days"));
}

// 解析商品 JSON，取得課程名稱
$items = json_decode($data['mem_ord_item'], true);
$courseName = '';
if (is_array($items) && count($items) > 0 && isset($items[0]['name'])) {
    $courseName = trim($items[0]['name']);
}
$data['course_name'] = $courseName;

$courseId = null;
$courseRequirements = '';
if ($courseName) {
    $stmt2 = $conn->prepare("SELECT cour_id, cour_requirements FROM course WHERE cour_name = ?");
    if (!$stmt2) {
        error_log("Prepare failed (course): " . $conn->error);
        header('Content-Type: application/json');
        echo json_encode(['error' => '課程資料查詢失敗']);
        exit;
    }
    $stmt2->bind_param("s", $courseName);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    $courseInfo = $res2->fetch_assoc();
    if ($courseInfo) {
        $courseId = $courseInfo['cour_id'];
        $courseRequirements = $courseInfo['cour_requirements'];
    }
    $stmt2->close();
}
$data['course_requirements'] = $courseRequirements;
if (!$courseRequirements) {
    error_log("⚠️ 找不到課程條件，課程名稱：{$courseName}");
}

// 抓取問卷回答
$surveyAnswers = [];
if ($courseId) {
    $query = "
        SELECT q.que_text, sa.surv_ans_text
        FROM survey_answers sa
        JOIN questions q ON sa.que_id = q.que_id
        JOIN surveys s ON s.sur_id = q.sur_id
        WHERE sa.mem_ord_id = ? AND s.cour_id = ?
    ";
    $stmt3 = $conn->prepare($query);
    if (!$stmt3) {
        error_log("Prepare failed (survey): " . $conn->error);
        header('Content-Type: application/json');
        echo json_encode(['error' => '問卷資料查詢失敗']);
        exit;
    }
    $stmt3->bind_param("si", $orderId, $courseId);
    $stmt3->execute();
    $res3 = $stmt3->get_result();

    while ($row = $res3->fetch_assoc()) {
        $surveyAnswers[] = [
            'question' => $row['que_text'],
            'answer' => $row['surv_ans_text']
        ];
    }
    $stmt3->close();
}
$data['survey_answers'] = $surveyAnswers;

$stmt->close();

header('Content-Type: application/json');
echo json_encode($data, JSON_UNESCAPED_UNICODE);
