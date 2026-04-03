<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

@ini_set('display_errors','0');
@ini_set('log_errors','1');
@ini_set('error_log', __DIR__ . '/php-error.log');

try{
    $raw         = file_get_contents('php://input');
    $input       = json_decode($raw ?: '[]', true) ?: [];
    $keywords    = is_array($input['keywords'] ?? null) ? $input['keywords'] : [];
    $series      = (string)($input['series'] ?? '');
    $index_terms = is_array($input['index_terms'] ?? null) ? $input['index_terms'] : [];

    /* ---------- 字串正規化 ---------- */
    function normalize_str($s): string {
        $s = (string)($s ?? '');
        $s = str_replace(
            ['＋','　',' ',' ','，','。','！','？','、','－','（','）','：','；','／','・','‧'],
            ['+',' ',' ',' ', '.', '.', '!', '?', ',', '-', '(', ')', ':', ';', '/', '/', '/', '/'],
            $s
        );
        $s = preg_replace('/\bplus\b/iu', '+', $s ?? '') ?? '';
        $s = str_replace(['加','＋'], '+', $s);
        $s = preg_replace('/\byo\s*yo\b/iu', '幼幼', $s ?? '') ?? '';
        $s = mb_strtolower($s);
        $s = preg_replace('/[\s\-_.,()\\[\\]{}:;\'"~`/]/u', '', $s ?? '') ?? '';
        $s = preg_replace('/\++/u', '+', $s ?? '') ?? '';
        return $s;
    }
    function canonical_term($t): string {
        $t = normalize_str($t);
        $t = str_replace(['入門＋','入門加','入門plus'], '入門+', $t);
        $t = str_replace(['初階＋','初階加','初階plus'], '初階+', $t);
        $t = str_replace(['進階＋','進階加','進階plus'], '進階+', $t);
        return $t;
    }

    /* ---------- 課程索引詞 ---------- */
    function course_index_sets(): array {
        return [
            'ADV 滑步車系列' => [
                'adv滑步車','滑步車','滑步車課','滑步車班','adv平衡車','平衡車',
                '幼幼','入門幼幼','幼幼班','幼幼入門','yoyo','yo yo','入門(幼幼)',
                '入門','入門+','入門加','入門plus','初階','初階+','進階','進階+'
            ],
            '蛇板課程' => [
                '蛇板','蛇板課','蛇板班','蛇板入門','蛇板基礎','蛇板進階'
            ],
            '多元運動體驗課程' => [
                '多元運動','綜合運動','綜合運動基礎班','運動體驗'
            ],
            '夏令營系列' => [
                '夏令營','營隊','營期','夏令營活動'
            ],
        ];
    }
    function index_terms(): array {
        $sets = course_index_sets();
        $flat = array_keys($sets);
        foreach ($sets as $arr) $flat = array_merge($flat, $arr);
        return array_values(array_unique($flat));
    }

    /* ---------- 白名單判斷 ---------- */
    $probe     = array_filter(array_merge(index_terms(), $keywords, [$series]));
    $hasByHK   = (!empty($series) || !empty($keywords));
    $hasByWL   = false;

    foreach (array_map(fn($w)=>canonical_term($w), $probe) as $w) {
        foreach (index_terms() as $a) {
            if ($a !== '' && mb_strpos($w, canonical_term($a)) !== false) {
                $hasByWL = true; break 2;
            }
        }
    }

    if (!($hasByHK || $hasByWL)) {
        echo json_encode(['items'=>[], 'out_of_scope'=>true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once __DIR__ . '/../db_connect.php';

    /* ---------- 1) 先找出符合的課程（只抓「開課中」） ---------- */
    $whereParts = [];
    $params     = [];
    $concat     = "CONCAT_WS(' ', cour_name, cour_content, cour_requirements)";

    function add_like_clause(&$whereParts, &$params, $base, $kw, $tag){
        $whereParts[] = "($base LIKE :{$tag}1 OR $base LIKE :{$tag}2)";
        $params[":{$tag}1"] = "%{$kw}%";
        $params[":{$tag}2"] = "%{$kw}%";
    }

    if ($series !== '')
        add_like_clause($whereParts, $params, $concat, $series, 's');

    foreach (array_unique(index_terms()) as $i=>$kw)
        add_like_clause($whereParts, $params, $concat, $kw, "it$i");

    foreach (array_unique($keywords) as $i=>$kw)
        add_like_clause($whereParts, $params, $concat, $kw, "k$i");

    $whereSQL = $whereParts ? implode(' OR ', $whereParts) : '1=1';

    // ★ 只抓「開課中」課程：假設 cour_state = 0 代表開課中
    // 若你系統是 cour_state = 1 才是開課中，請改為 cour_state = 1
    $sqlCourse = "
        SELECT 
            cour_id,
            cour_name,
            cour_price,
            cour_total_sessions,
            cour_total_people,
            cour_content,
            cour_requirements,
            cour_image,
            cour_state,
            cour_trial_remind
        FROM course
        WHERE cour_state = 0
          AND ($whereSQL)
        ORDER BY cour_name
        LIMIT 50
    ";
    $st = $pdo->prepare($sqlCourse);
    $st->execute($params);
    $courses = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!$courses) {
        echo json_encode(['items'=>[], 'out_of_scope'=>false], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ---------- 2) 依 cour_id 抓 course_time + teacher ---------- */
    $courIds = array_column($courses, 'cour_id');
    $placeholders = [];
    $inParams = [];
    foreach ($courIds as $i => $cid) {
        $ph = ':cid' . $i;
        $placeholders[] = $ph;
        $inParams[$ph] = $cid;
    }
    $inList = implode(',', $placeholders);

    $sqlTime = "
        SELECT 
            ct.course_ti_id,
            ct.cour_id,
            MIN(ct.course_ti_date) AS start_date,
            MAX(ct.course_ti_date) AS end_date,
            MIN(ct.course_ti_start_time) AS start_time,
            MAX(ct.course_ti_end_time)   AS end_time,
            t.tea_name
        FROM course_time ct
        JOIN teacher t ON t.tea_id = ct.tea_id
        WHERE ct.cour_id IN ($inList)
        GROUP BY ct.cour_id, t.tea_id
        ORDER BY ct.cour_id, start_date
    ";
    $st2 = $pdo->prepare($sqlTime);
    $st2->execute($inParams);
    $rowsTime = $st2->fetchAll(PDO::FETCH_ASSOC);

    // 整理成 cour_id => schedules[]
    $mapSchedules = [];
    foreach ($rowsTime as $r) {
        $cid  = (int)$r['cour_id'];
        $sd   = $r['start_date'];
        $ed   = $r['end_date'];
        $sttm = substr((string)$r['start_time'], 0, 5);
        $edtm = substr((string)$r['end_time'],   0, 5);
        $teacher = $r['tea_name'];

        $label = $sd . '～' . $ed . ' (' . $teacher . ')';

        $mapSchedules[$cid][] = [
            'course_ti_id' => (int)$r['course_ti_id'],
            'start_date'   => $sd,
            'end_date'     => $ed,
            'start_time'   => $sttm,
            'end_time'     => $edtm,
            'teacher'      => $teacher,
            'label'        => $label,
        ];
    }

    // 把 schedules 塞回課程
    foreach ($courses as &$c) {
        $id = (int)$c['cour_id'];
        $c['schedules'] = $mapSchedules[$id] ?? [];
    }
    unset($c);

    /* ---------- 3) 只保留「目前仍在開課期間」的課程 ---------- */
    $today = date('Y-m-d');
    $activeCourses = [];

    foreach ($courses as $c) {
        $schedules = $c['schedules'] ?? [];
        $hasActive = false;

        // 只要有一個時段的 end_date >= 今天，就視為「開課中 / 尚未結束」
        foreach ($schedules as $sch) {
            if (!empty($sch['end_date']) && $sch['end_date'] >= $today) {
                $hasActive = true;
                break;
            }
        }

        if ($hasActive) {
            $activeCourses[] = $c;
        }
    }

    // 如果全部篩掉，仍然正常回傳，只是 items 為空陣列
    echo json_encode([
        'items'       => $activeCourses,
        'out_of_scope'=> false
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error'   => 'SERVER_ERROR',
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
