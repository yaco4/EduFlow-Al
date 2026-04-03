<?php
session_start();
if (!isset($_SESSION['mem_id'])) {
    echo '尚未登入，請先登入';
    exit;
}
$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';

/* === 課程顏色生成函數 === */
function getCourseColor($courseName) {
    $colors = [
        ['bg' => '#FFB3BA', 'border' => '#FF6B7A', 'text' => '#8B0000'],  // 粉紅
        ['bg' => '#BAE1FF', 'border' => '#7AB8FF', 'text' => '#003D7A'],  // 天藍
        ['bg' => '#BAFFC9', 'border' => '#7AFF9A', 'text' => '#006B3D'],  // 薄荷綠
        ['bg' => '#FFD8B3', 'border' => '#FFB87A', 'text' => '#8B4513'],  // 橘色
        ['bg' => '#E0BBE4', 'border' => '#C89FD6', 'text' => '#4B0082'],  // 淡紫
        ['bg' => '#FFFFBA', 'border' => '#FFFF7A', 'text' => '#8B7500'],  // 黃色
        ['bg' => '#FFC9DE', 'border' => '#FF9AC8', 'text' => '#8B005E'],  // 桃紅
        ['bg' => '#B3F0FF', 'border' => '#7AE7FF', 'text' => '#006B8B'],  // 青色
        ['bg' => '#FFE4B3', 'border' => '#FFD07A', 'text' => '#8B6914'],  // 金黃
        ['bg' => '#D4C5F9', 'border' => '#B9A5F5', 'text' => '#3D008B'],  // 紫羅蘭
        ['bg' => '#C9FFF0', 'border' => '#9AFFE7', 'text' => '#008B7A'],  // 薄荷藍
        ['bg' => '#FFB3E6', 'border' => '#FF7AD6', 'text' => '#8B0063'],  // 洋紅
    ];
    $hash = crc32($courseName);
    $index = abs($hash) % count($colors);
    return $colors[$index];
}

/* 取得最近一次指定星期的日期（YYYY-MM-DD） */
function nextDateForWeek($week) {
    $week = (int)$week; if ($week < 1 || $week > 7) return '';
    $today = new DateTime('today');
    $current = (int)$today->format('N');
    $diff = $week - $current; if ($diff < 0) $diff += 7;
    if ($diff > 0) $today->modify("+{$diff} day");
    return $today->format('Y-m-d');
}

/* 🔹移除 emoji 及不可見字元（與訂單頁一致） */
function removeEmojiAndInvisible($str) {
    $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{2300}-\x{23FF}\x{2B50}\x{2B06}\x{2194}-\x{21AA}\x{2934}-\x{2935}\x{25A0}-\x{25FF}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{200D}\x{FE0F}\x{1F1E6}-\x{1F1FF}\x{1F191}-\x{1F251}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{3030}\x{2B05}\x{2B07}\x{2934}\x{2935}\x{2B06}\x{2194}-\x{21AA}\x{3297}\x{3299}\x{303D}\x{00A9}\x{00AE}\x{2122}\x{23F3}\x{231A}\x{231B}\x{2328}\x{23CF}\x{23ED}-\x{23EF}\x{23F1}-\x{23F2}\x{23E9}-\x{23EC}\x{23F8}-\x{23FA}\x{24C2}\x{25AA}-\x{25AB}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{2611}\x{2614}-\x{2615}\x{2648}-\x{2653}\x{267B}\x{267F}\x{2692}-\x{2697}\x{2699}\x{269B}-\x{269C}\x{26A0}-\x{26A1}\x{26AA}-\x{26AB}\x{26B0}-\x{26B1}\x{26BD}-\x{26BE}\x{26C4}-\x{26C5}\x{26C8}\x{26CE}-\x{26CF}\x{26D1}\x{26D3}-\x{26D4}\x{26E9}-\x{26EA}\x{26F0}-\x{26F5}\x{26F7}-\x{26FA}\x{26FD}\x{2702}\x{2705}\x{2708}-\x{270D}\x{270F}\x{2712}\x{2714}\x{2716}\x{271D}\x{2721}\x{2728}\x{2733}-\x{2734}\x{2744}\x{2747}\x{274C}\x{274E}\x{2753}-\x{2755}\x{2757}\x{2763}-\x{2764}\x{2795}-\x{2797}\x{27A1}\x{27B0}\x{27BF}\x{2934}-\x{2935}\x{2B05}-\x{2B07}\x{2B1B}-\x{2B1C}\x{2B50}\x{2B55}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{1F191}-\x{1F19A}\x{1F1E6}-\x{1F1FF}\x{1F201}-\x{1F202}\x{1F21A}\x{1F22F}\x{1F232}-\x{1F23A}\x{1F250}-\x{1F251}\x{1F300}-\x{1F321}\x{1F324}-\x{1F393}\x{1F396}-\x{1F397}\x{1F399}-\x{1F39B}\x{1F39E}-\x{1F3F0}\x{1F3F3}-\x{1F3F5}\x{1F3F7}-\x{1F4FD}\x{1F4FF}-\x{1F53D}\x{1F549}-\x{1F54E}\x{1F550}-\x{1F567}\x{1F56F}-\x{1F570}\x{1F573}-\x{1F579}\x{1F587}\x{1F58A}-\x{1F58D}\x{1F590}\x{1F595}-\x{1F596}\x{1F5A4}\x{1F5A5}\x{1F5A8}\x{1F5B1}-\x{1F5B2}\x{1F5BC}\x{1F5C2}-\x{1F5C4}\x{1F5D1}-\x{1F5D3}\x{1F5DC}-\x{1F5DE}\x{1F5E1}\x{1F5E3}\x{1F5E8}\x{1F5EF}\x{1F5F3}\x{1F5FA}-\x{1F64F}\x{1F680}-\x{1F6C5}\x{1F6CB}-\x{1F6D2}\x{1F6E0}-\x{1F6E5}\x{1F6E9}\x{1F6EB}-\x{1F6EC}\x{1F6F0}\x{1F6F3}-\x{1F6F8}\x{1F910}-\x{1F93A}\x{1F93C}-\x{1F93E}\x{1F940}-\x{1F945}\x{1F947}-\x{1F94C}\x{1F950}-\x{1F96B}\x{1F980}-\x{1F997}\x{1F9C0}\x{1F9D0}-\x{1F9E6}\x{1FA70}-\x{1FA73}\x{1FA78}-\x{1FA7A}\x{1FA80}-\x{1FA82}\x{1FA90}-\x{1FA95}\x{E0020}-\x{E007F}\x{E0100}-\x{E01EF}\x{200B}-\x{200D}\x{FE0E}-\x{FE0F}]/u';
    return preg_replace($regex, '', $str);
}

/* 🔹解析 mem_ord_item 的 time 字串，抓出星期 / 時段 / 地點 / 老師等 */
function parseCourseMetaFromTimeStr($timeStr) {
    $meta = [
        'period'     => '',
        'weekday'    => '',
        'weekdayInt' => 0,
        'timeLabel'  => '',
        'start'      => '',
        'end'        => '',
        'place'      => '',
        'teacher'    => '',
        'dates'      => ''
    ];
    $timeStr = trim($timeStr);
    if ($timeStr === '') return $meta;

    $pattern = '/課程期間：(?P<period>.+?)\s+上課日：(?P<weekday>.+?)\s+課程時間：(?P<time>.+?)\s+地點：(?P<place>.+?)\s+老師：(?P<teacher>.+?)\s+上課日期：(?P<dates>.+)$/u';
    if (!preg_match($pattern, $timeStr, $m)) {
        return $meta;
    }

    $meta['period']    = trim($m['period']);
    $meta['weekday']   = trim($m['weekday']);
    $meta['timeLabel'] = trim($m['time']);
    $meta['place']     = trim($m['place']);
    $meta['teacher']   = trim($m['teacher']);
    $meta['dates']     = trim($m['dates']);

    // 星期轉成數字
    $w = $meta['weekday'];
    $map = [
        1 => ['一','週一','周一','星期一','Mon','Monday'],
        2 => ['二','週二','周二','星期二','Tue','Tuesday'],
        3 => ['三','週三','周三','星期三','Wed','Wednesday'],
        4 => ['四','週四','周四','星期四','Thu','Thursday'],
        5 => ['五','週五','周五','星期五','Fri','Friday'],
        6 => ['六','週六','周六','星期六','Sat','Saturday'],
        7 => ['日','天','週日','周日','星期日','Sun','Sunday'],
    ];
    foreach ($map as $num => $keywords) {
        foreach ($keywords as $kw) {
            if (mb_strpos($w, $kw) !== false) {
                $meta['weekdayInt'] = $num;
                break 2;
            }
        }
    }

    // 課程時間 HH:MM – HH:MM
    if (preg_match('/(\d{1,2}):(\d{2})\D+(\d{1,2}):(\d{2})/u', $meta['timeLabel'], $tm)) {
        $meta['start'] = sprintf('%02d:%02d', $tm[1], $tm[2]);
        $meta['end']   = sprintf('%02d:%02d', $tm[3], $tm[4]);
    }

    return $meta;
}

/** 🌟 檢查是否為體驗課的函式（沿用你原本邏輯） */
function isTrialCourse($jsonStr, $finalAmount = null, $pdo = null) {
    $decoded = json_decode($jsonStr, true);
    if (!$decoded || !is_array($decoded)) return false;

    foreach ($decoded as $item) {
        $name = $item['name'] ?? '';
        $price = $item['price'] ?? null;
        $courseId = $item['id'] ?? null;

        if ($name && (
            strpos($name, '體驗') !== false ||
            strpos($name, '試上') !== false ||
            strpos($name, '【免費】') !== false
        )) {
            return true;
        }
        if ($price !== null && (int)$price === 0) {
            return true;
        }
        if ($courseId && $pdo) {
            try {
                $stmt = $pdo->prepare("SELECT cour_is_trial FROM course WHERE cour_id = ?");
                $stmt->execute([$courseId]);
                $result = $stmt->fetch();
                if ($result && isset($result['cour_is_trial']) && (int)$result['cour_is_trial'] === 1) {
                    return true;
                }
            } catch (Exception $e) {}
        }
    }
    if ($finalAmount !== null && (int)$finalAmount === 0) {
        return true;
    }
    return false;
}

/* 從 mem_ord_item JSON 裡抽出課程 ID（原本的） */
function extractCourseIdsFlexible($node)
{
    $ids = [];
    $walk = function ($n) use (&$ids, &$walk) {
        if (is_array($n)) {
            $looksLikeItem = isset($n['name']) || isset($n['time']);
            foreach ($n as $k => $v) {
                $key = is_string($k) ? strtolower($k) : $k;
                if (is_numeric($v)) {
                    if ($key === 'id' && $looksLikeItem) {
                        $ids[] = (int)$v;
                        continue;
                    }
                    if (
                        (is_string($key) && strpos($key, 'id') !== false &&
                            (strpos($key, 'cour') !== false || strpos($key, 'course') !== false))
                        || $key === 'cid'
                        || $key === 'c_id'
                    ) {
                        $ids[] = (int)$v;
                        continue;
                    }
                }
                $walk($v);
            }
        }
    };
    $walk($node);
    return array_values(array_unique(array_filter($ids, fn($x) => $x > 0)));
}

/* 🔹收集「每個 cour_id 對應的 mem_ord_item 上的資訊」 */
function collectOrderItemNodes($node, array &$nodes) {
    if (!is_array($node)) return;
    $looksLikeItem = isset($node['id']) || isset($node['name']) || isset($node['time']);
    if ($looksLikeItem) {
        $nodes[] = $node;
    }
    foreach ($node as $v) {
        if (is_array($v)) collectOrderItemNodes($v, $nodes);
    }
}

/* -------------------------------------------------
 * 1) 顯示來源：只從訂單決定 + 多存一份「每課程的購買資訊」
 * ------------------------------------------------- */
$courseIds       = [];
$orderStatus     = []; // cour_id => ['result'=>mem_result, 'pay'=>mem_ord_state, ...]
$orderCourseMeta = []; // cour_id => meta
$debug = isset($_GET['debug']) && $_GET['debug'] === '1';

$ordStmt = $pdo->prepare(
    "SELECT mem_ord_item, mem_result, mem_ord_state, mem_ord_datetime, mem_ord_finalamount
     FROM member_order_records
     WHERE mem_id = ?
       AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
     ORDER BY mem_ord_datetime DESC"
);
$ordStmt->execute([$mem_id]);
$orderRows = $ordStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($orderRows as $o) {
    $decoded = json_decode($o['mem_ord_item'], true);
    if (!$decoded) continue;

    $result = (int)$o['mem_result'];
    $pay    = (int)$o['mem_ord_state'];

    // 先收集每一個 item，用來抓購買時的時間 / 地點 / 老師
    $itemNodes = [];
    collectOrderItemNodes($decoded, $itemNodes);

    foreach ($itemNodes as $item) {
        $cid = isset($item['id']) ? (int)$item['id'] : 0;
        if ($cid <= 0) continue;

        if (!isset($orderCourseMeta[$cid])) {
            $timeStrRaw   = isset($item['time']) ? $item['time'] : '';
            $timeStrClean = removeEmojiAndInvisible($timeStrRaw);
            $meta         = parseCourseMetaFromTimeStr($timeStrClean);
            $meta['name'] = isset($item['name']) ? trim($item['name']) : '';
            $orderCourseMeta[$cid] = $meta;
        }
    }

    foreach (extractCourseIdsFlexible($decoded) as $cid) {
        if ($cid <= 0) continue;

        if (!isset($orderStatus[$cid])) {
            $isTrialOrder    = isTrialCourse($o['mem_ord_item'], $o['mem_ord_finalamount'], $pdo);
            $isAutoCompleted = ((int)$o['mem_ord_state'] === 0);

            if ($isTrialOrder && $isAutoCompleted) {
                $finalAmount = (int)$o['mem_ord_finalamount'];
                if ($finalAmount == 0) {
                    $orderStatus[$cid] = ['result' => 1, 'pay' => 0, 'is_trial' => true];
                } else {
                    $orderStatus[$cid] = ['result' => 1, 'pay' => (int)$o['mem_ord_state'], 'is_trial' => true];
                }
            } else {
                $orderStatus[$cid] = ['result' => $result, 'pay' => $pay];
            }
        }

        $final = (int)$o['mem_ord_finalamount'];
        $state = $pay;
        $shouldInclude = ($state === 0) || ($result === 1 && $final === 0);

        if ($shouldInclude) {
            $courseIds[] = $cid;
            if ($debug) { echo "\n"; }
        } else {
            if ($debug) { echo "\n"; }
        }
    }
}

/* -------------------------------------------------
 * 3) 退費中課程
 * ------------------------------------------------- */
$refunding = [];
$stmt = $pdo->prepare("SELECT cour_id FROM refund_request WHERE mem_id = ? AND ref_state = 1");
$stmt->execute([$mem_id]);
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $cid = (int)$r['cour_id'];
    if ($cid > 0) {
        $refunding[$cid] = true;
    }
}

/* -------------------------------------------------
 * 4) 仍然用 course_time 取得 tea_id / place_id，
 * 但「星期、時間、地點、老師顯示」優先使用訂單 mem_ord_item
 * ------------------------------------------------- */
$courseIds = array_values(array_unique(array_filter($courseIds, fn($x) => $x > 0)));
$instances = [];

if (!empty($courseIds)) {
    $placeholders = implode(',', array_fill(0, count($courseIds), '?'));

    $sql = "
        SELECT 
            x.cour_id,
            x.course_ti_week,
            x.course_ti_start_time,
            x.course_ti_end_time,
            x.tea_id,
            x.pla_id,
            c.cour_name,
            c.cour_price,
            c.cour_total_sessions,
            c.cour_content,
            COALESCE(t.tea_name, '')      AS tea_name,
            COALESCE(p.pla_pace_name, '') AS pla_pace_name
        FROM (
            SELECT 
                cour_id,
                course_ti_week,
                course_ti_start_time,
                course_ti_end_time,
                MAX(CASE WHEN tea_id IS NOT NULL AND tea_id <> 0 THEN tea_id END) AS tea_id,
                MAX(CASE WHEN pla_id IS NOT NULL AND pla_id <> 0 THEN pla_id END) AS pla_id
            FROM course_time
            WHERE cour_id IN ($placeholders)
            GROUP BY cour_id, course_ti_week, course_ti_start_time, course_ti_end_time
        ) AS x
        JOIN course c  ON x.cour_id = c.cour_id
        LEFT JOIN teacher t ON t.tea_id = x.tea_id
        LEFT JOIN place   p ON p.pla_id = x.pla_id
        ORDER BY x.course_ti_week ASC, x.course_ti_start_time ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($courseIds);
    $timeRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($timeRows as $r) {
        $cid  = (int)$r['cour_id'];

        // 訂單上的 meta（如果有）
        $meta = $orderCourseMeta[$cid] ?? null;

        // 星期
        $week = (int)$r['course_ti_week'];
        if ($meta && isset($meta['weekdayInt']) && $meta['weekdayInt'] >= 1 && $meta['weekdayInt'] <= 7) {
            $week = (int)$meta['weekdayInt'];
        }
        if ($week < 1 || $week > 7) continue;

        // 時段
        $startRaw = (string)($r['course_ti_start_time'] ?? '');
        $endRaw   = (string)($r['course_ti_end_time']   ?? '');
        $start    = $startRaw !== '' ? substr($startRaw, 0, 5) : '';
        $end      = $endRaw   !== '' ? substr($endRaw,   0, 5) : '';
        if ($meta && $meta['start'] !== '' && $meta['end'] !== '') {
            $start = $meta['start'];
            $end   = $meta['end'];
        }
        if ($start === '' || $end === '') continue;

        // 顯示名稱 / 老師 / 地點（訂單為主）
        $courseName  = $meta && $meta['name']    !== '' ? $meta['name']    : ($r['cour_name'] ?? '');
        $teacherName = $meta && $meta['teacher'] !== '' ? $meta['teacher'] : ($r['tea_name'] ?? '（無）');

        if ($meta && $meta['place'] !== '') {
            $placeName = $meta['place'];
        } else {
            $placeName = isset($r['pla_pace_name']) && $r['pla_pace_name'] !== ''
                ? trim((string)$r['pla_pace_name'])
                : '（無）';
        }
        // ✅ 把半形/全形問號全部去掉
        $placeName = preg_replace('/[?？]+/u', '', $placeName);
        $placeName = trim($placeName);

        $statusClass = 'normal';
        $statusText  = '進行中';

        if (!empty($refunding[$cid])) {
            $statusClass = 'refunding';
            $statusText  = '退費中';
        } elseif (isset($orderStatus[$cid])) {
            $os = $orderStatus[$cid];
            if (in_array($os['result'], [0, 1, 2], true) && $os['pay'] === 1) {
                $statusClass = 'gray-text white-bg';
                $statusText  = '審核通過';
            } elseif (isset($os['is_trial']) && $os['is_trial']) {
                $statusClass = 'trial';
                $statusText  = '體驗課程';
            } elseif ($os['result'] === 0) {
                $statusClass = 'pending';
                $statusText  = '審核中';
            } elseif ($os['result'] === 1 && $os['pay'] === 1) {
                $statusClass = 'pending';
                $statusText  = '審核通過(未繳)';
            } elseif ($os['result'] === 1 && $os['pay'] === 0) {
                $statusClass = 'normal';
                $statusText  = '進行中';
            }
        }

        $instances[] = [
            'cour_id'     => $cid,
            'name'        => $courseName,
            'teacher'     => $teacherName,
            'place'       => $placeName,
            'days'        => [$week],
            'start'       => $start,
            'end'         => $end,
            'statusClass' => $statusClass,
            'statusText'  => $statusText,
            'tea_id'      => $r['tea_id'] ?? '',
            'total'       => $r['cour_total_sessions'] ?? 0,
            'price'       => $r['cour_price'] ?? 0,
            'content'     => $r['cour_content'] ?? '',
        ];
    }
}

/* -------------------------------------------------
 * 5) 組成課表（✅ 08:00-17:00 會每一個小時格都顯示同一門課）
 * ------------------------------------------------- */
$weekdays = [
    1 => '星期一', 2 => '星期二', 3 => '星期三', 4 => '星期四',
    5 => '星期五', 6 => '星期六', 7 => '星期日'
];
$days      = array_values($weekdays);
$timetable = [];
$timeslots = [];
$addedCourses = []; // 追蹤 (時間區間, 星期, 課程ID) 是否已加入，避免同格重複

foreach ($instances as $it) {
    $startTime = $it['start'] ?? '00:00';
    $endTime   = $it['end']   ?? '00:00';

    list($startH, $startM) = explode(':', $startTime);
    list($endH,   $endM)   = explode(':', $endTime);

    $startHour = (int)$startH;
    $endHour   = (int)$endH;

    // 結束分鐘 > 0，就往後多佔一格（例：17:30 會佔到 18:00 那格）
    if ((int)$endM > 0) $endHour++;

    $statusClass = htmlspecialchars((string)($it['statusClass'] ?? ''), ENT_QUOTES, 'UTF-8');
    $nameSafe    = htmlspecialchars((string)($it['name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $teacherSafe = htmlspecialchars((string)($it['teacher'] ?? ''), ENT_QUOTES, 'UTF-8');
    $placeSafe   = htmlspecialchars((string)($it['place'] ?? ''), ENT_QUOTES, 'UTF-8');
    $startSafe   = htmlspecialchars((string)($it['start'] ?? ''), ENT_QUOTES, 'UTF-8');
    $endSafe     = htmlspecialchars((string)($it['end'] ?? ''), ENT_QUOTES, 'UTF-8');
    $statusText  = htmlspecialchars((string)($it['statusText'] ?? ''), ENT_QUOTES, 'UTF-8');
    $teaIdSafe   = htmlspecialchars((string)($it['tea_id'] ?? ''), ENT_QUOTES, 'UTF-8');
    $totalSafe   = htmlspecialchars((string)($it['total'] ?? ''), ENT_QUOTES, 'UTF-8');
    $priceSafe   = htmlspecialchars((string)($it['price'] ?? ''), ENT_QUOTES, 'UTF-8');
    $safeDesc    = htmlspecialchars((string)($it['content'] ?? ''), ENT_QUOTES, 'UTF-8');

    $courseColor = getCourseColor($it['name'] ?? '');
    $colorStyle      = "background:{$courseColor['bg']};border:2px solid {$courseColor['border']};padding:8px;border-radius:6px";
    $titleColorStyle = "color:{$courseColor['text']} !important;font-weight:bold;font-size:14px";

    foreach ($it['days'] as $d) {
        if ($d < 1 || $d > 7) continue;

        $actualDate = nextDateForWeek($d);

        for ($h = $startHour; $h < $endHour; $h++) {
            $timeLabel = sprintf('%02d:00 - %02d:00', $h, $h + 1);
            $uniqueKey = "{$timeLabel}-{$d}-{$it['cour_id']}";

            if (isset($addedCourses[$uniqueKey])) continue;

            $isFirstCell = ($h === $startHour);
            $content = '';

            if ($it['statusClass'] === 'pending' || $it['statusClass'] === 'refunding') {
                if ($isFirstCell) {
                    $content = "<span class='{$statusClass} course-cell'>
                        <div class='course-title'>{$nameSafe}</div>
                        <div class='course-date'><i class='bi bi-calendar-event'></i> {$actualDate}</div>
                        <div class='course-teacher'>老師：{$teacherSafe}</div>
                        <div class='course-place'>教室：{$placeSafe}</div>
                    </span>";
                } else {
                    // 非第一格也要顯示（精簡版）
                    $content = "<span class='{$statusClass} course-cell' style='{$colorStyle}'>
                        <div class='course-title' style='{$titleColorStyle}'>{$nameSafe}</div>
                    </span>";
                }
            } else {
                $weekAttr   = htmlspecialchars((string)$d, ENT_QUOTES, 'UTF-8');
                $courIdAttr = (int)$it['cour_id'];
                $memIdAttr  = (int)$GLOBALS['mem_id'];

                if ($isFirstCell) {
                    $content = "<a href='#' class='course-cell course-link' style='{$colorStyle}'
                        data-id='{$courIdAttr}'
                        data-tea-id='{$teaIdSafe}'
                        data-name='{$nameSafe}'
                        data-mem-id='{$memIdAttr}'
                        data-place='{$placeSafe}'
                        data-teacher='{$teacherSafe}'
                        data-week='{$weekAttr}'
                        data-date='{$actualDate}'
                        data-start='{$startSafe}'
                        data-end='{$endSafe}'
                        data-total='{$totalSafe}'
                        data-desc='{$safeDesc}'
                        data-price='{$priceSafe}'
                        data-status='{$statusText}'>
                            <div class='course-title' style='{$titleColorStyle}'>{$nameSafe}</div>
                            <div class='course-date' style='color:#333;font-size:12px'><i class='bi bi-calendar-event'></i> {$actualDate}</div>
                            <div class='course-teacher' style='color:#333;font-size:12px'>老師：{$teacherSafe}</div>
                            <div class='course-place' style='color:#333;font-size:12px'>教室：{$placeSafe}</div>
                        </a>";
                } else {
                    // 非第一格也要顯示（精簡版、仍可點擊開 Modal）
                    $content = "<a href='#' class='course-cell course-link' style='{$colorStyle}'
                        data-id='{$courIdAttr}'
                        data-tea-id='{$teaIdSafe}'
                        data-name='{$nameSafe}'
                        data-mem-id='{$memIdAttr}'
                        data-place='{$placeSafe}'
                        data-teacher='{$teacherSafe}'
                        data-week='{$weekAttr}'
                        data-date='{$actualDate}'
                        data-start='{$startSafe}'
                        data-end='{$endSafe}'
                        data-total='{$totalSafe}'
                        data-desc='{$safeDesc}'
                        data-price='{$priceSafe}'
                        data-status='{$statusText}'>
                            <div class='course-title' style='{$titleColorStyle}'>{$nameSafe}</div>
                        </a>";
                }
            }

            if (isset($timetable[$timeLabel][$d])) {
                $timetable[$timeLabel][$d] .= $content;
            } else {
                $timetable[$timeLabel][$d] = $content;
            }

            $timeslots[$timeLabel] = true;
            $addedCourses[$uniqueKey] = true;
        }
    }
}

/** 用開始時間排序 timeLabel */
function labelToMinutesPair($label)
{
    if (preg_match(
        '/^\s*([0-2]?\d):(\d{2})\s*[-－–—~〜到至]\s*([0-2]?\d):(\d{2})/u',
        $label,
        $m
    )) {
        $start = ((int)$m[1]) * 60 + (int)$m[2];
        $end   = ((int)$m[3]) * 60 + (int)$m[4];
        return [$start, $end];
    }
    if (preg_match('/^(\d{2}):(\d{2})\s*-\s*(\d{2}):(\d{2})$/', $label, $m)) {
        $start = ((int)$m[1]) * 60 + (int)$m[2];
        $end   = ((int)$m[3]) * 60 + (int)$m[4];
        return [$start, $end];
    }
    return [PHP_INT_MAX, PHP_INT_MAX];
}

/* ✅ 固定顯示 08:00 ~ 19:00 的時間列（沒課也會顯示 '-'） */
$minHour = 8;
$maxHour = 19;

$sortedTimes = [];
for ($hour = $minHour; $hour < $maxHour; $hour++) {
    $sortedTimes[] = sprintf('%02d:00 - %02d:00', $hour, $hour + 1);
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>我的課表</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="myc.css">
</head>
<body class="p-4 courses-page">
    <?php include 'navbar.php'; ?>
    <div class="timetable-wrapper">
        <a href="my_course_cards.php" class="btn btn-outline-success card-switch-button">
            <i class="bi bi-grid-3x3-gap"></i> 課程卡片版本
        </a>

        <h2>我的課表</h2>
        <table class="timetable-table">
            <colgroup>
                <col style="width: 90px;">
                <col span="7">
            </colgroup>

            <thead>
                <tr>
                    <th>時間</th>
                    <?php foreach ($days as $d): ?>
                        <th><?= $d ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php if ($sortedTimes): ?>
                    <?php foreach ($sortedTimes as $time): ?>
                        <tr>
                            <td class="time-cell"><?= htmlspecialchars($time, ENT_QUOTES, 'UTF-8') ?></td>
                            <?php for ($i = 1; $i <= 7; $i++): ?>
                                <td><?= isset($timetable[$time][$i]) && $timetable[$time][$i] !== '' ? $timetable[$time][$i] : '-' ?></td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted">目前沒有可顯示的課程</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="modal fade" id="courseModal" tabindex="-1" aria-labelledby="courseModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="courseModalLabel">課程操作</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                    </div>
                    <div class="modal-body">
                        <p id="modalCourseName"></p>
                        <p><strong>價格：</strong> <span id="modalCoursePrice"></span></p>
                        <p><strong>地點：</strong> <span id="modalCoursePlace"></span></p>
                        <p><strong>老師：</strong> <span id="modalCourseTeacher"></span></p>
                        <p><strong>上課日期：</strong> <span id="modalCourseWeek"></span></p>
                        <p><strong>上課時間：</strong> <span id="modalCourseStart"></span> ~ <span id="modalCourseEnd"></span></p>
                        <p><strong>總堂數：</strong> <span id="modalCourseTotal"></span></p>
                        <p><strong>課程簡介：</strong> <span id="modalCourseDesc"></span></p>
                        <p><strong>狀態：</strong> <span id="modalCourseStatus"></span></p>

                        <div class="d-flex gap-2">
                            <button class="btn btn-danger" id="refundBtn">退費</button>
                            <button type="button" class="btn btn-primary" onclick="window.location.href='change_course.php'">
                                換課
                            </button>
                            <button type="button" class="btn btn-success" onclick="window.location.href='leave_application.php'">
                                請假
                            </button>
                            <button class="btn btn-secondary" id="recordBtn">授課紀錄</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="confirmRefundModal" tabindex="-1" aria-labelledby="confirmRefundLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content text-center">
                    <div class="modal-header">
                        <h5 class="modal-title" id="confirmRefundLabel">確認退費申請</h5>
                    </div>
                    <div class="modal-body">
                        確定要申請此課程的退費嗎？
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-danger" id="confirmRefundBtn">是，繼續退費</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="refundModal" tabindex="-1" aria-labelledby="refundModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <form id="refundForm" method="post" action="submit_refund.php">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="refundModalLabel">課程退費申請</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="cour_id" id="refundCourId">
                            <input type="hidden" name="mem_id" id="refundMemId">
                            <input type="hidden" name="ref_actual_amount" id="refundAmount">

                            <p><strong>課程名稱：</strong> <span id="modalCourseNames"></span></p>
                            <p><strong>課程價格：</strong> $<span id="refundCoursePrice"></span></p>
                            <p><strong>總堂數：</strong> <span id="modalTotalSessions"></span> 堂</p>
                            <p><strong>已上堂數：</strong> <span id="modalAttended"></span> 堂</p>
                            <p><strong>剩餘堂數：</strong> <span id="modalRemaining"></span> 堂</p>
                            <p><strong>手續費(5%)：</strong> $<span id="modalFee"></span></p>
                            <p><strong>實際退費金額：</strong> $<span id="modalRefundAmount"></span></p>

                            <div class="mb-3">
                                <label for="refBankAccount" class="form-label"><strong>退費銀行帳號：</strong></label>
                                <input type="text" class="form-control"
                                       id="refBankAccount" name="ref_bank_account"
                                       placeholder="例如：004-123456789"
                                       required pattern="^\d{3}-\d{8,14}$" maxlength="20" inputmode="numeric">
                                <div class="form-text">格式：銀行代碼 (3碼) - 銀行帳號 (8~14碼)，例如：004-123456789</div>
                            </div>

                            <div class="mb-3">
                                <label for="refReason" class="form-label"><strong>退費原因：</strong></label>
                                <textarea class="form-control" id="refReason" name="ref_reason" rows="3"
                                          placeholder="請簡述退費原因..." required></textarea>
                            </div>

                            <div class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" id="agreeRefund" required>
                                <label class="form-check-label" for="agreeRefund">
                                    我同意上述金額並申請退費
                                </label>
                            </div>

                            <p class="mt-3 fw-bold">有問題嗎？請點擊右下角的課程客服小助手 🙋‍♀️</p>
                        </div>

                        <div class="modal-footer">
                            <button type="submit" class="btn btn-danger">提交申請</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="refundResponseModal" tabindex="-1" aria-labelledby="refundResponseModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="refundResponseModalLabel">退費申請結果</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="location.reload()"></button>
                    </div>
                    <div class="modal-body">
                        <p id="refundResponseMessage"></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="location.reload()">關閉</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="recordModal" tabindex="-1" aria-labelledby="recordModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="recordModalLabel">授課紀錄</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                    </div>
                    <div class="modal-body" id="recordModalBody">
                        載入中...
                    </div>
                </div>
            </div>
        </div>

        <?php // include 'footer.php'; ?>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
    const state = {
        courId: null,
        teaId:  null,
        memId:  <?= (int)$mem_id ?>
    };

    const weekMap = {1:'星期一',2:'星期二',3:'星期三',4:'星期四',5:'星期五',6:'星期六',7:'星期日'};

    document.addEventListener('click', (e) => {
        const link = e.target.closest('.course-link');
        if (!link) return;
        e.preventDefault();

        const d = link.dataset;
        state.courId = d.id || null;
        state.teaId  = d.teaId || null;
        state.memId  = d.memId || state.memId;

        const weekTextRaw = String(d.week || '')
            .split(',').map(s => weekMap[s.trim()] || s).join('、');
        const datePart = d.date ? d.date : '';
        const weekText = datePart ? `${datePart} (${weekTextRaw})` : weekTextRaw;

        document.getElementById('modalCourseName').textContent     = `課程名稱：${d.name || ''}`;
        document.getElementById('modalCoursePrice').textContent    = `NT$ ${d.price || 0}`;
        document.getElementById('modalCoursePlace').textContent    = d.place || '';
        document.getElementById('modalCourseTeacher').textContent  = d.teacher || '';
        document.getElementById('modalCourseWeek').textContent     = weekText;
        document.getElementById('modalCourseStart').textContent    = d.start || '';
        document.getElementById('modalCourseEnd').textContent      = d.end || '';
        document.getElementById('modalCourseTotal').textContent    = `${d.total || 0} 堂`;
        document.getElementById('modalCourseDesc').innerHTML       = (d.desc || '').replace(/\n/g, '<br>');
        document.getElementById('modalCourseStatus').textContent   = d.status || '';

        bootstrap.Modal.getOrCreateInstance('#courseModal').show();
    });

    // 授課紀錄
    document.getElementById('recordBtn')?.addEventListener('click', () => {
        if (!state.courId || !state.teaId) return alert('請先點選一門課程');

        document.getElementById('recordModalBody').innerHTML = '載入中...';
        bootstrap.Modal.getOrCreateInstance('#recordModal').show();

        fetch(`get_course_records.php?cour_id=${state.courId}&tea_id=${state.teaId}`)
            .then(response => {
                if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                return response.text();
            })
            .then(html => {
                document.getElementById('recordModalBody').innerHTML = html;
            })
            .catch(error => {
                console.error('Fetch error:', error);
                document.getElementById('recordModalBody').innerHTML = '載入授課紀錄失敗，請稍後再試。';
            });
    });

    // 退費流程：點擊 退費 -> 彈出確認 Modal
    document.getElementById('refundBtn')?.addEventListener('click', () => {
        if (!state.courId) return alert('請先點選一門課程');
        bootstrap.Modal.getOrCreateInstance('#confirmRefundModal').show();
    });

    // 退費流程：確認 Modal -> 彈出申請 Modal (需計算金額)
    document.getElementById('confirmRefundBtn')?.addEventListener('click', () => {
        if (!state.courId) return;

        bootstrap.Modal.getInstance('#confirmRefundModal').hide();

        // ⚠️ 這裡仍是你原本的模擬計算（實務請改成打 API / DB 查）
        const courseName = document.getElementById('modalCourseName').textContent.replace('課程名稱：', '');
        const coursePrice = parseInt(document.getElementById('modalCoursePrice').textContent.replace('NT$ ', '')) || 0;
        const totalSessions = parseInt(document.getElementById('modalCourseTotal').textContent.replace(' 堂', '')) || 10;

        const attendedSessions = Math.floor(Math.random() * totalSessions);
        const remainingSessions = totalSessions - attendedSessions;

        const pricePerSession = coursePrice / totalSessions;
        let refundAmountBeforeFee = remainingSessions * pricePerSession;

        if (attendedSessions === 0) {
            refundAmountBeforeFee = coursePrice;
        }

        const feeRate = 0.05;
        const fee = Math.round(refundAmountBeforeFee * feeRate);
        const actualRefundAmount = Math.max(0, Math.round(refundAmountBeforeFee - fee));

        document.getElementById('refundCourId').value = state.courId;
        document.getElementById('refundMemId').value = state.memId;
        document.getElementById('refundAmount').value = actualRefundAmount;
        document.getElementById('modalCourseNames').textContent = courseName;
        document.getElementById('refundCoursePrice').textContent = coursePrice;
        document.getElementById('modalTotalSessions').textContent = totalSessions;
        document.getElementById('modalAttended').textContent = attendedSessions;
        document.getElementById('modalRemaining').textContent = remainingSessions;
        document.getElementById('modalFee').textContent = fee;
        document.getElementById('modalRefundAmount').textContent = actualRefundAmount;
        document.getElementById('agreeRefund').checked = false;

        bootstrap.Modal.getOrCreateInstance('#refundModal').show();
    });

    // 退費表單提交 (Fetch 非跳轉)
    document.getElementById('refundForm')?.addEventListener('submit', function(e) {
        e.preventDefault();

        const form = e.target;
        const formData = new FormData(form);

        fetch(form.action, { method: 'POST', body: formData })
        .then(response => response.json())
        .then(data => {
            bootstrap.Modal.getInstance('#refundModal').hide();

            const messageElement = document.getElementById('refundResponseMessage');
            if (data.success) {
                messageElement.innerHTML = `✅ ${data.message || '退費申請已成功提交，請等待審核。'}`;
            } else {
                messageElement.innerHTML = `❌ ${data.message || '退費申請提交失敗。'}`;
            }
            bootstrap.Modal.getOrCreateInstance('#refundResponseModal').show();
        })
        .catch(error => {
            console.error('Refund submission error:', error);
            bootstrap.Modal.getInstance('#refundModal').hide();
            document.getElementById('refundResponseMessage').innerHTML = `發生錯誤，請檢查網路連線或聯繫客服。`;
            bootstrap.Modal.getOrCreateInstance('#refundResponseModal').show();
        });
    });

})();
</script>
<script>
  window.cbConfig = {
    chatId: "a102e9ef-822f-4927-a92b-c25d830b3e94",
    debug: false
  };
</script>
<script src="https://app.chatbit.co/embed.min.js" defer></script>

</body>
</html>
