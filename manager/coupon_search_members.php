<?php
// coupon_search_members.php — 使用 member(mem_id, mem_student_name, mem_account_number, mem_state)
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_OFF); // 我們自行回傳錯誤 JSON

$debug = [];
try {
    require_once('db_connect.php');
    $db = $conn;
    $db->set_charset("utf8mb4");

    // 參數
    $term      = isset($_GET['term']) ? trim($_GET['term']) : '';
    $type      = isset($_GET['type']) ? trim($_GET['type']) : '';   // grant|revoke|''
    $coupon_id = isset($_GET['coupon_id']) ? (int)$_GET['coupon_id'] : 0;
    $debug[] = ['term'=>$term,'type'=>$type,'coupon_id'=>$coupon_id];

    // 把搜尋子句統一包成函式（欄位對應你的表）
    $buildSearch = function($alias='m'){
        return "(
            {$alias}.mem_student_name LIKE CONCAT('%', ?, '%')
            OR CAST({$alias}.mem_id AS CHAR) LIKE CONCAT('%', ?, '%')
            OR {$alias}.mem_account_number LIKE CONCAT('%', ?, '%')
        )";
    };

    $params = [];
    $types  = '';
    // --- 未發放（grant）名單：排除已在 coupon_usage 的人 ---
    if ($type === 'grant' && $coupon_id > 0) {
        $sql = "
            SELECT m.mem_id, m.mem_student_name, m.mem_account_number
            FROM member m
            WHERE m.mem_state != 1
              AND NOT EXISTS (
                SELECT 1 FROM coupon_usage cu
                WHERE cu.mem_id = m.mem_id AND cu.coup_id = ?
              )
        ";
        $params[] = $coupon_id; $types .= 'i';
        if ($term !== '') {
            $sql .= " AND " . $buildSearch('m');
            array_push($params, $term, $term, $term);
            $types .= 'sss';
        }
        $sql .= " ORDER BY m.mem_id ASC LIMIT 100";

    // --- 可回收（revoke）名單：已發放、未使用 ---
    } elseif ($type === 'revoke' && $coupon_id > 0) {
        $sql = "
            SELECT m.mem_id, m.mem_student_name, m.mem_account_number
            FROM coupon_usage cu
            JOIN member m ON cu.mem_id = m.mem_id
            WHERE cu.coup_id = ?
              AND cu.usage_status = 0
              AND (cu.usage_used_at IS NULL OR cu.usage_used_at = '0000-00-00 00:00:00')
        ";
        $params[] = $coupon_id; $types .= 'i';
        if ($term !== '') {
            $sql .= " AND " . $buildSearch('m');
            array_push($params, $term, $term, $term);
            $types .= 'sss';
        }
        $sql .= " ORDER BY m.mem_id ASC LIMIT 100";

    // --- 一般搜尋：啟用中的會員 ---
    } else {
        $sql = "
            SELECT m.mem_id, m.mem_student_name, m.mem_account_number
            FROM member m
            WHERE m.mem_state != 1
        ";
        if ($term !== '') {
            $sql .= " AND " . $buildSearch('m');
            array_push($params, $term, $term, $term);
            $types .= 'sss';
        }
        $sql .= " ORDER BY m.mem_id ASC LIMIT 100";
    }

    $stmt = $db->prepare($sql);
    if (!$stmt) {
        // 將 SQL 與錯誤丟回前端方便除錯
        echo json_encode(['results'=>[], 'error'=>'Prepare failed', 'debug'=>[$sql, $db->error]], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) throw new Exception('Execute failed');

    $rs = $stmt->get_result();
    $out = [];
    while ($row = $rs->fetch_assoc()) {
        $label = sprintf('%s (ID: %s, 帳號: %s)',
            $row['mem_student_name'],
            $row['mem_id'],
            $row['mem_account_number']
        );
        $out[] = [
            'id'   => (int)$row['mem_id'],
            'text' => $label
        ];
    }

    echo json_encode(['results'=>$out, 'debug'=>$debug], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    echo json_encode(['results'=>[], 'error'=>$e->getMessage(), 'debug'=>$debug], JSON_UNESCAPED_UNICODE);
}
