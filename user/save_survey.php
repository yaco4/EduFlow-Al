<?php
require_once __DIR__ . '/db_connect.php';

try {

    // 取得表單送來的課程名稱
    $courseName = $_POST['course'];
    $sur_time = date('Y-m-d H:i:s'); // 現在時間

    // 查詢對應的 cour_id
    $stmtC = $pdo->prepare("SELECT cour_id FROM course WHERE cour_name = ?");
    $stmtC->execute([$courseName]);
    $cour = $stmtC->fetch(PDO::FETCH_ASSOC);

    if (!$cour) {
        die("找不到該課程名稱對應的課程ID！");
    }

    $cour_id = $cour['cour_id'];

    // 插入 surveys 資料
    $stmt = $pdo->prepare("INSERT INTO surveys (cour_id, sur_time) VALUES (?, ?)");
    $stmt->execute([$cour_id, $sur_time]);
    $sur_id = $pdo->lastInsertId();

    // 逐題處理
    foreach ($_POST as $key => $value) {
        if (preg_match('/^question_(\d+)$/', $key, $matches)) {
            $qNum = $matches[1];
            $que_text = $value;
            $que_type = $_POST["type_$qNum"];

            // 插入問題
            $stmtQ = $pdo->prepare("INSERT INTO questions (sur_id, que_text, que_type) VALUES (?, ?, ?)");
            $stmtQ->execute([$sur_id, $que_text, $que_type]);
            $que_id = $pdo->lastInsertId();

            // 根據題型處理
            if ($que_type == '0' || $que_type == '1') {
                // 單選或多選題，存選項
                foreach ($_POST as $k => $opt_text) {
                    if (preg_match("/^option_{$qNum}_(\d+)$/", $k)) {
                        $stmtO = $pdo->prepare("INSERT INTO options (que_id, opt_text) VALUES (?, ?)");
                        $stmtO->execute([$que_id, $opt_text]);
                    }
                }
                // 處理其他選項（如果有）
                if (isset($_POST["option_{$qNum}_other"])) {
                    $stmtO = $pdo->prepare("INSERT INTO options (que_id, opt_text) VALUES (?, ?)");
                    $stmtO->execute([$que_id, $_POST["option_{$qNum}_other"]]);
                }
            } elseif ($que_type == '2') {
                // 文字題（text），通常不存選項，這裡留空
            } else {
                // 可擴充其他題型
            }
        }
    }

    // 成功後跳轉
    header("refresh:0;url=teacher_courses_res.php");
    echo "問卷已成功儲存！";

} catch (PDOException $e) {
    echo "資料庫錯誤：" . $e->getMessage();
}
?>
