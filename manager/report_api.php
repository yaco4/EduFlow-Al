<?php
// report_api.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db_config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // ===== 連線 =====
    if (!isset($conn) || !($conn instanceof mysqli)) {
        $conn = $conn;
        $conn->set_charset('utf8mb4');
    }

    // ===== 參數與期間 =====
    $selected_month = $_GET['month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $selected_month)) {
        throw new Exception('month 參數格式需為 YYYY-MM');
    }
    $start_date = $selected_month . '-01 00:00:00';
    $end_date   = date('Y-m-t 23:59:59', strtotime($selected_month . '-01'));

    $out = [
        'ok'               => true,
        'classroom_status' => ['0' => 0, '1' => 0, '2' => 0],
        'total_students'   => 0,
        'total_income'     => 0,
        'teachers'         => [],
        'errors'           => []
    ];

    // ===== 1) 教室狀態 =====
    try {
        $sql = "SELECT p.pla_state AS state, COUNT(*) AS cnt
                FROM place p
                GROUP BY p.pla_state";
        $res = $conn->query($sql);
        $status = ['0' => 0, '1' => 0, '2' => 0];
        while ($r = $res->fetch_assoc()) {
            $k = (string)($r['state'] ?? '');
            if (array_key_exists($k, $status)) $status[$k] = (int)$r['cnt'];
        }
        $out['classroom_status'] = $status;
    } catch (Throwable $e) {
        $out['errors'][] = 'classroom_status: ' . $e->getMessage();
    }

    // ===== 2) 授課人數（重複計算） =====
    try {
        $sql = "SELECT COUNT(mc.mem_id) AS total_students
                FROM member_course mc
                JOIN course c ON c.cour_id = mc.cour_id
                WHERE mc.m_cour_state IN (0,1,2)
                  AND c.cour_state = 0";
        $res = $conn->query($sql);
        $row = $res->fetch_assoc();
        $out['total_students'] = (int)($row['total_students'] ?? 0);
    } catch (Throwable $e) {
        $out['errors'][] = 'total_students: ' . $e->getMessage();
    }

    // ===== 3) 總收入（收入-退費；限月份） =====
    try {
        // 收入
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(CAST(cf.cas_amount AS SIGNED)), 0) AS income
            FROM cash_flow cf
            JOIN course c ON c.cour_id = cf.cour_id AND c.cour_state = 0
            WHERE cf.cas_cash_flow_type = 0
              AND cf.cas_state IN (0,1)
              AND cf.cas_transaction_date_and_time BETWEEN ? AND ?
        ");
        $stmt->bind_param('ss', $start_date, $end_date);
        $stmt->execute();
        $income = (int)($stmt->get_result()->fetch_assoc()['income'] ?? 0);

        // 退費
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(rr.ref_actual_amount), 0) AS refund
            FROM refund_request rr
            JOIN course c ON c.cour_id = rr.cour_id AND c.cour_state = 0
            WHERE rr.ref_state = 0
              AND rr.ref_date BETWEEN ? AND ?
        ");
        $stmt->bind_param('ss', $start_date, $end_date);
        $stmt->execute();
        $refund = (float)($stmt->get_result()->fetch_assoc()['refund'] ?? 0);

        $out['total_income'] = (int)round($income - $refund);
    } catch (Throwable $e) {
        $out['errors'][] = 'total_income: ' . $e->getMessage();
    }

    // ===== 4) 老師性價比（以 course_time 連 teacher，不假設 course 有 tea_id） =====
    try {
        $resT = $conn->query("SELECT t.tea_id, t.tea_name, t.tea_state FROM teacher t");
        $teachers = [];

        while ($t = $resT->fetch_assoc()) {
            if ((int)$t['tea_state'] !== 0) continue; // 僅計啟用

            $tea_id   = (int)$t['tea_id'];
            $tea_name = (string)$t['tea_name'];

            // 老師的有效課程（透過 course_time → course）
            $stmt = $conn->prepare("
                SELECT DISTINCT ct.cour_id
                FROM course_time ct
                JOIN course c ON c.cour_id = ct.cour_id
                WHERE ct.tea_id = ?
                  AND c.cour_state = 0
            ");
            $stmt->bind_param('i', $tea_id);
            $stmt->execute();
            $rs = $stmt->get_result();

            $cour_ids = [];
            while ($r = $rs->fetch_assoc()) $cour_ids[] = (int)$r['cour_id'];

            if (empty($cour_ids)) {
                $teachers[] = ['name'=>$tea_name, 'student_count'=>0, 'value_score'=>0.0];
                continue;
            }

            // 生成 IN 子句與型別字串
            $inClause = implode(',', array_fill(0, count($cour_ids), '?'));
            $types    = str_repeat('i', count($cour_ids));

            // 學生數（重複計算）
            $sqlStu = "SELECT COUNT(mc.mem_id) AS cnt
                       FROM member_course mc
                       WHERE mc.cour_id IN ($inClause)
                         AND mc.m_cour_state IN (0,1,2)";
            $stmt = $conn->prepare($sqlStu);
            $stmt->bind_param($types, ...$cour_ids);
            $stmt->execute();
            $student_count = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);

            // 收入（月份）—— 參數先合併再展開，避免 “positional after unpacking”
            $sqlIncome = "SELECT COALESCE(SUM(CAST(cf.cas_amount AS SIGNED)), 0) AS income
                          FROM cash_flow cf
                          WHERE cf.cour_id IN ($inClause)
                            AND cf.cas_cash_flow_type = 0
                            AND cf.cas_state IN (0,1)
                            AND cf.cas_transaction_date_and_time BETWEEN ? AND ?";
            $stmt = $conn->prepare($sqlIncome);
            $params = array_merge($cour_ids, [$start_date, $end_date]);
            $stmt->bind_param($types . 'ss', ...$params);
            $stmt->execute();
            $income = (float)($stmt->get_result()->fetch_assoc()['income'] ?? 0);

            // 退費（月份）
            $sqlRefund = "SELECT COALESCE(SUM(rr.ref_actual_amount), 0) AS refund
                          FROM refund_request rr
                          WHERE rr.cour_id IN ($inClause)
                            AND rr.ref_state = 0
                            AND rr.ref_date BETWEEN ? AND ?";
            $stmt = $conn->prepare($sqlRefund);
            $params = array_merge($cour_ids, [$start_date, $end_date]);
            $stmt->bind_param($types . 'ss', ...$params);
            $stmt->execute();
            $refund = (float)($stmt->get_result()->fetch_assoc()['refund'] ?? 0);

            // 授課時數（分鐘→小時）
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, ct.course_ti_start_time, ct.course_ti_end_time)), 0) AS minutes
                FROM course_time ct
                WHERE ct.tea_id = ?
            ");
            $stmt->bind_param('i', $tea_id);
            $stmt->execute();
            $minutes = (float)($stmt->get_result()->fetch_assoc()['minutes'] ?? 0);
            $hours   = $minutes / 60.0;

            $value_score = ($hours > 0) ? round(($income - $refund) / $hours, 2) : 0.0;

            $teachers[] = [
                'name'          => $tea_name,
                'student_count' => $student_count,
                'value_score'   => $value_score
            ];
        }

        // 排序（先人數，後性價比）
        usort($teachers, function ($a, $b) {
            if ($a['student_count'] === $b['student_count']) {
                return $b['value_score'] <=> $a['value_score'];
            }
            return $b['student_count'] <=> $a['student_count'];
        });
        // 若只要前三名：$teachers = array_slice($teachers, 0, 3);

        $out['teachers'] = $teachers;
    } catch (Throwable $e) {
        $out['errors'][] = 'teachers: ' . $e->getMessage();
    }

    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
