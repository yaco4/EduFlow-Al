<?php
require_once("db_connect.php");
$mysqli = $conn;
$mysqli->set_charset("utf8");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ref_id = intval($_POST['ref_id']);
    $action = $_POST['action'];

    // 設定對應狀態碼
    if ($action === 'approve') {
        $new_refund_state = 0; // 退費申請完成
        $new_course_state = 4; // 會員課程狀態：退費完成
        $reason = null;
    } elseif ($action === 'reject') {
        $new_refund_state = 2; // 退費申請失敗
        //$new_course_state = 5;  會員課程狀態：退費失敗
        $reason = $_POST['ref_reasons_for_failed'] ?? '';
    } else {
        die("無效的操作");
    }

    // 查詢 refund_request 對應的會員與課程
    $query = "SELECT mem_id, cour_id FROM refund_request WHERE ref_id = ?";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("i", $ref_id);
    $stmt->execute();
    $stmt->bind_result($mem_id, $cour_id);

    if ($stmt->fetch()) {
        $stmt->close();

        // 更新 refund_request 狀態（若駁回則也更新原因）
        if ($action === 'reject') {
            $stmt = $mysqli->prepare("UPDATE refund_request SET ref_state = ?, ref_reasons_for_failed = ? WHERE ref_id = ?");
            $stmt->bind_param("isi", $new_refund_state, $reason, $ref_id);
        } else {
            $stmt = $mysqli->prepare("UPDATE refund_request SET ref_state = ? WHERE ref_id = ?");
            $stmt->bind_param("ii", $new_refund_state, $ref_id);
        }
        $stmt->execute();
        $stmt->close();

        // 更新 member_course 狀態
        $stmt = $mysqli->prepare("UPDATE member_course SET m_cour_state = ? WHERE mem_id = ? AND cour_id = ?");
        $stmt->bind_param("iii", $new_course_state, $mem_id, $cour_id);
        $stmt->execute();
        $stmt->close();

// ✅ 根據處理狀態觸發 webhook（核准或駁回）
if (in_array($new_refund_state, [0, 2])) {
    $sql = "SELECT m.mem_account_number, m.mem_student_name, c.cour_name, r.ref_reasons_for_failed 
            FROM refund_request r
            JOIN member m ON r.mem_id = m.mem_id
            JOIN course c ON r.cour_id = c.cour_id
            WHERE r.ref_id = ?";
    
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $ref_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $data = [
            'email' => $row['mem_account_number'],
            'name' => $row['mem_student_name'],
            'course' => $row['cour_name'],
            'status' => ($new_refund_state === 0) ? 'approved' : 'rejected'
        ];
        
        // 如果是駁回，加上原因
        if ($new_refund_state === 2) {
            $data['reason'] = $row['ref_reasons_for_failed'];
        }

        $webhookUrl = 'https://hook.eu2.make.com/783cu1nyc39ptkfoi6lecwja4627i3dt'; // 你設定的 webhook URL
        $options = [
            'http' => [
                'header'  => "Content-type: application/json",
                'method'  => 'POST',
                'content' => json_encode($data),
            ],
        ];
        $context = stream_context_create($options);
        file_get_contents($webhookUrl, false, $context);
    }
}

    }}
    


header("Location: refund_requests.php");
exit();
?>
