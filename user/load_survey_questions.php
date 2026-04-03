<?php
header('Content-Type: application/json');

require_once __DIR__ . '/db_connect.php';

$data = json_decode(file_get_contents("php://input"), true);
$courseIds = $data['course_ids'] ?? [];

if (empty($courseIds) || !is_array($courseIds)) {
  echo json_encode(['success' => false, 'message' => '課程 ID 為空或格式錯誤']);
  exit;
}

// 取得課程名稱
$placeholders = implode(',', array_fill(0, count($courseIds), '?'));
$types = str_repeat('i', count($courseIds));

$stmt = $conn->prepare("SELECT cour_id, cour_name FROM course WHERE cour_id IN ($placeholders)");
$stmt->bind_param($types, ...$courseIds);
$stmt->execute();
$res = $stmt->get_result();

$courIds = [];
while ($row = $res->fetch_assoc()) {
  $courIds[$row['cour_id']] = $row['cour_name'];
}
$stmt->close();

if (empty($courIds)) {
  echo json_encode(['success' => false, 'message' => '找不到對應課程']);
  exit;
}

$surveyGrouped = []; // 用來依 survey 分組
$allQuestionIds = [];
$serial = 1; // 題目編號連號

foreach ($courIds as $cid => $courseName) {
  $stmtSurvey = $conn->prepare("SELECT sur_id FROM surveys WHERE cour_id = ? ORDER BY sur_time DESC");
  $stmtSurvey->bind_param('i', $cid);
  $stmtSurvey->execute();
  $resSurvey = $stmtSurvey->get_result();

  while ($surveyRow = $resSurvey->fetch_assoc()) {
    $sur_id = $surveyRow['sur_id'];

    $stmtQ = $conn->prepare("SELECT que_id, que_text, que_type FROM questions WHERE sur_id = ?");
    $stmtQ->bind_param('i', $sur_id);
    $stmtQ->execute();
    $resQ = $stmtQ->get_result();

    $questions = [];

    while ($q = $resQ->fetch_assoc()) {
      $questions[] = [
        'no' => $serial++,
        'question_id' => $q['que_id'],
        'question' => $q['que_text'],
        'type' => $q['que_type'],
        'options' => null
      ];
      $allQuestionIds[] = $q['que_id'];
    }

    // 只在問題不為空時加入問卷，避免空問卷重複
    if (!empty($questions)) {
      $surveyGrouped[] = [
        'cour_id' => $cid,
        'survey_id' => $sur_id,
        'questions' => $questions
      ];
    }

    $stmtQ->close();
  }

  $stmtSurvey->close();
}

if (empty($surveyGrouped)) {
  echo json_encode(['success' => false, 'message' => '該課程沒有可顯示的問卷題目']);
  exit;
}

// 一次查詢所有問題的選項
$placeholdersOpt = implode(',', array_fill(0, count($allQuestionIds), '?'));
$stmtOptAll = $conn->prepare("SELECT que_id, opt_text FROM options WHERE que_id IN ($placeholdersOpt)");
$typesOpt = str_repeat('i', count($allQuestionIds));
$stmtOptAll->bind_param($typesOpt, ...$allQuestionIds);
$stmtOptAll->execute();
$resOptAll = $stmtOptAll->get_result();

$optionsMap = [];
while ($row = $resOptAll->fetch_assoc()) {
  $optionsMap[$row['que_id']][] = $row['opt_text'];
}
$stmtOptAll->close();

// 補上每個問題的選項
foreach ($surveyGrouped as &$survey) {
  foreach ($survey['questions'] as &$q) {
    $qid = $q['question_id'];
    $q['options'] = $optionsMap[$qid] ?? null;
  }
}

echo json_encode(['success' => true, 'surveys' => $surveyGrouped]);
