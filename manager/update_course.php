<?php
// update_course.php
header("Content-Type: application/json; charset=UTF-8");

// Debug（上線可關）
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 讓 mysqli 丟例外，方便用 try/catch 控制交易
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('無效的請求方式');
    }

    /* ===== DB 連線 ===== */
    require_once('db_connect.php');
    $conn->set_charset("utf8mb4");

    /* ===== 讀取表單欄位（與前端對齊） ===== */
    $cour_id             = intval($_POST['cour_id'] ?? 0);
    $cour_name           = trim((string)($_POST['cour_name'] ?? ''));
    $cour_price          = floatval($_POST['cour_price'] ?? 0);              // 允許 0
    $cour_total_sessions = max(1, intval($_POST['cour_total_sessions'] ?? 0));
    $cour_total_people   = intval($_POST['cour_total_people'] ?? 0);
    $cour_content        = trim((string)($_POST['cour_content'] ?? ''));
    $cour_requirements   = trim((string)($_POST['cour_requirements'] ?? ''));
    $cour_state          = intval($_POST['cour_state'] ?? 0);                // 0/1/2
    $cour_trial_remind   = intval($_POST['cour_trial_remind'] ?? 0);         // 0=要提醒, 1=不提醒
    
    // 新增體驗課相關欄位
    $cour_is_trial       = (int)($_POST['cour_is_trial'] ?? 0);
    $cour_related_course_id = !empty($_POST['cour_related_course_id']) ? (int)$_POST['cour_related_course_id'] : null;

    // 基本驗證（與前端一致）
    $errs = [];
    if ($cour_id <= 0)                           $errs[] = '缺少或錯誤的 cour_id';
    if ($cour_name === '')                       $errs[] = '請輸入課程名稱';
    if ($cour_price < 0)                         $errs[] = '價格必須 >= 0';
    if ($cour_total_sessions < 1)                $errs[] = '總堂數需 >= 1';
    if ($cour_total_people < 1)                  $errs[] = '人數上限需 >= 1';
    if ($cour_content === '')                    $errs[] = '課程簡介必填';
    if ($cour_requirements === '')               $errs[] = '課程條件必填';
    if (!in_array($cour_state, [0,1,2], true))   $errs[] = '課程狀態值不正確';
    if (!in_array($cour_trial_remind, [0,1], true)) $errs[] = '體驗課提醒值不正確';
    if ($errs) { throw new Exception(implode('；', $errs)); }

    /* ===== 圖片處理（可選；未上傳沿用原圖） ===== */
    $cour_image_name = null;
    if (!empty($_FILES['cour_image']['name']) && $_FILES['cour_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['cour_image']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('圖片上傳失敗（錯誤碼 '.$_FILES['cour_image']['error'].'）');
        }
        $ext = strtolower(pathinfo($_FILES['cour_image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','gif'], true)) {
            throw new Exception('圖片格式僅支援 JPG/PNG/GIF');
        }
        if ($_FILES['cour_image']['size'] > 2*1024*1024) {
            throw new Exception('圖片不可超過 2MB');
        }
        $cour_image_name = 'course_'.$cour_id.'_'.date('YmdHis').'_'.mt_rand(1000,9999).'.'.$ext;
        $upload_dir = __DIR__.'/images/';
        if (!is_dir($upload_dir)) { @mkdir($upload_dir, 0775, true); }
        if (!move_uploaded_file($_FILES['cour_image']['tmp_name'], $upload_dir.$cour_image_name)) {
            throw new Exception('圖片保存失敗');
        }
    } else {
        // 沒上傳新圖 → 取現有檔名沿用
        $stmt = $conn->prepare("SELECT cour_image FROM course WHERE cour_id=?");
        $stmt->bind_param("i", $cour_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $cour_image_name = ($res && $row = $res->fetch_assoc()) ? ($row['cour_image'] ?? null) : null;
        $stmt->close();
    }

    /* ===== 解析逐堂 JSON ===== */
    $sessions_raw = $_POST['sessions'] ?? '[]';
    $sessions = json_decode($sessions_raw, true);
    if (!is_array($sessions)) {
        throw new Exception('逐堂課資料 JSON 解析失敗');
    }

    // 正常化逐堂資料
    $normalized = [];
    foreach ($sessions as $idx => $s) {
        $no   = intval($s['cour_sess_session_number'] ?? $s['session_number'] ?? ($idx + 1));
        if ($no < 1) $no = $idx + 1;

        $topic = trim((string)($s['cour_sess_topic']   ?? $s['topic']   ?? ''));
        $cont  = trim((string)($s['cour_sess_content'] ?? $s['content'] ?? ''));

        // DB：1=提醒, 0=不提醒
        if (isset($s['cour_sess_remind'])) {
            $rem = intval($s['cour_sess_remind']) === 1 ? 1 : 0;
        } else {
            $rem = intval($s['remind'] ?? 0) === 1 ? 1 : 0;
        }

        $msg = trim((string)($s['cour_sess_remind_message'] ?? $s['remindMsg'] ?? ''));

        // 只有要求提醒(=1) 才強制需要提醒訊息
        if ($rem === 1 && $msg === '') {
            throw new Exception("第 {$no} 堂：請填寫提醒訊息");
        }

        $normalized[] = [
            'no'    => $no,
            'topic' => $topic,
            'cont'  => $cont,
            'rem'   => $rem,
            'msg'   => $msg
        ];
    }

    // 依總堂數只取前 N 筆，避免超出
    if (count($normalized) > $cour_total_sessions) {
        $normalized = array_slice($normalized, 0, $cour_total_sessions);
    }
    // 若不足也沒關係（允許空堂）；若你要強制一致，可改為丟錯

    /* ===== 交易開始 ===== */
    $conn->begin_transaction();

    // 1) 更新 course 主檔
    $sql = "UPDATE course SET 
                cour_name=?, 
                cour_price=?, 
                cour_total_sessions=?, 
                cour_total_people=?, 
                cour_content=?, 
                cour_requirements=?, 
                cour_state=?, 
                cour_trial_remind=?, 
                cour_is_trial=?,
                cour_related_course_id=?,
                cour_image=?
            WHERE cour_id=?";
    $stmt = $conn->prepare($sql);

    // 型別字串：s d i i s s i i i i s i (12個參數)
    $stmt->bind_param(
        "sdiissiiiisi",
        $cour_name,            // s
        $cour_price,           // d  
        $cour_total_sessions,  // i
        $cour_total_people,    // i
        $cour_content,         // s
        $cour_requirements,    // s
        $cour_state,           // i
        $cour_trial_remind,    // i
        $cour_is_trial,        // i
        $cour_related_course_id, // i (可為 null)
        $cour_image_name,      // s
        $cour_id               // i
    );
    $stmt->execute();
    $stmt->close();

    // 2) 逐堂內容：先刪後插（最穩）
    $stmtDel = $conn->prepare("DELETE FROM course_sessions WHERE cour_id=?");
    $stmtDel->bind_param("i", $cour_id);
    $stmtDel->execute();
    $stmtDel->close();

    if (!empty($normalized)) {
        $stmtIns = $conn->prepare("
            INSERT INTO course_sessions
            (cour_id, cour_sess_session_number, cour_sess_topic, cour_sess_content, cour_sess_remind, cour_sess_remind_message)
            VALUES (?,?,?,?,?,?)
        ");
        foreach ($normalized as $row) {
            $no = $row['no'];
            $t  = $row['topic'];
            $c  = $row['cont'];
            $r  = $row['rem'];
            $m  = $row['msg'];
            $stmtIns->bind_param("iissis", $cour_id, $no, $t, $c, $r, $m);
            $stmtIns->execute();
        }
        $stmtIns->close();
    }

    $conn->commit();

    echo json_encode([
        "success" => true,
        "message" => "課程與逐堂內容已更新",
        "data"    => [
            "cour_id"        => $cour_id,
            "image_updated"  => !empty($_FILES['cour_image']['name']),
            "sessions_saved" => count($normalized)
        ]
    ], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;

} catch (Throwable $e) {
    // 若已連線且交易中 → 回滾
    if (isset($conn) && $conn instanceof mysqli) {
        try { $conn->rollback(); } catch (Throwable $ee) {}
        try { $conn->close(); } catch (Throwable $ee) {}
    }
    http_response_code(200); // 仍回 200 但 success=false，前端好處理
    echo json_encode([
        "success" => false,
        "message" => "更新失敗：" . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
