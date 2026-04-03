<?php 
session_start();
if (!isset($_SESSION['mem_id'])) { echo '尚未登入，請先登入'; exit; }
$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';


/* =========================================================
 * 舊的 time 解析（目前只保留備用）
 * ========================================================= */
function parseTimeFromString($timeStr) {
  $result = [];
  if (!is_string($timeStr)) return $result;
  $weekMap = ['一'=>1,'二'=>2,'三'=>3,'四'=>4,'五'=>5,'六'=>6,'日'=>7];
  $clean = preg_replace('/[\x{1F000}-\x{1FFFF}]/u', '', $timeStr);
  if (preg_match('/每週([一二三四五六日])/', $clean, $m)) {
    if (isset($weekMap[$m[1]])) $result['week'] = $weekMap[$m[1]];
  }
  if (preg_match('/(\d{1,2}:\d{2})\s*[–—\-～~]\s*(\d{1,2}:\d{2})/', $clean, $m)) {
    $result['start'] = str_pad(explode(':', $m[1])[0], 2, '0', STR_PAD_LEFT) . ':' . explode(':', $m[1])[1];
    $result['end']   = str_pad(explode(':', $m[2])[0], 2, '0', STR_PAD_LEFT) . ':' . explode(':', $m[2])[1];
  }
  return $result;
}

function parsePeriodDates($timeStr, $week) {
  $dates = [];
  if (!is_string($timeStr) || !$week) return $dates;
  $clean = preg_replace('/[\x{1F000}-\x{1F000}-\x{1FFFF}]/u', '', $timeStr);
  $clean = preg_replace('/[\r\n\t]+/', ' ', $clean);
  $clean = preg_replace('/\s+/', ' ', $clean);
  if (preg_match('/上課日期\s*：\s*(.+)$/u', $clean, $mDates)) {
    $list = $mDates[1];
    if (preg_match_all('/(\d{4})\/(\d{1,2})\/(\d{1,2})/', $list, $mm, PREG_SET_ORDER)) {
      foreach ($mm as $d) {
        $y = (int)$d[1]; $m = (int)$d[2]; $day = (int)$d[3];
        $dates[] = sprintf('%04d-%02d-%02d', $y, $m, $day);
      }
      if (!empty($dates)) {
        $dates = array_values(array_unique($dates));
        sort($dates);
        return $dates;
      }
    }
  }
  if (preg_match('/(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})\s*[–—\-～~]\s*(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $clean, $m)) {
    try {
      $start = new DateTime($m[1].'-'.str_pad($m[2],2,'0',STR_PAD_LEFT).'-'.str_pad($m[3],2,'0',STR_PAD_LEFT));
      $end = new DateTime($m[4].'-'.str_pad($m[5],2,'0',STR_PAD_LEFT).'-'.str_pad($m[6],2,'0',STR_PAD_LEFT));
      $current = clone $start;
      $targetWeek = (int)$week;
      while ((int)$current->format('N') !== $targetWeek && $current <= $end) {
        $current->modify('+1 day');
      }
      while ($current <= $end) {
        $dates[] = $current->format('Y-m-d');
        $current->modify('+7 days');
      }
    } catch (Exception $e) {}
  }
  return $dates;
}

/* 提取課程 ID（共用） */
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

/* =========================================================
 * 與課表共用的工具
 * ========================================================= */
function removeEmojiAndInvisible($str) {
    $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{2300}-\x{23FF}\x{2B50}\x{2B06}\x{2194}-\x{21AA}\x{2934}-\x{2935}\x{25A0}-\x{25FF}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{200D}\x{FE0F}\x{1F1E6}-\x{1F1FF}\x{1F191}-\x{1F251}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{3030}\x{2B05}\x{2B07}\x{2934}\x{2935}\x{2B06}\x{2194}-\x{21AA}\x{3297}\x{3299}\x{303D}\x{00A9}\x{00AE}\x{2122}\x{23F3}\x{231A}\x{231B}\x{2328}\x{23CF}\x{23ED}-\x{23EF}\x{23F1}-\x{23F2}\x{23E9}-\x{23EC}\x{23F8}-\x{23FA}\x{24C2}\x{25AA}-\x{25AB}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{2611}\x{2614}-\x{2615}\x{2648}-\x{2653}\x{267B}\x{267F}\x{2692}-\x{2697}\x{2699}\x{269B}-\x{269C}\x{26A0}-\x{26A1}\x{26AA}-\x{26AB}\x{26B0}-\x{26B1}\x{26BD}-\x{26BE}\x{26C4}-\x{26C5}\x{26C8}\x{26CE}-\x{26CF}\x{26D1}\x{26D3}-\x{26D4}\x{26E9}-\x{26EA}\x{26F0}-\x{26F5}\x{26F7}-\x{26FA}\x{26FD}\x{2702}\x{2705}\x{2708}-\x{270D}\x{270F}\x{2712}\x{2714}\x{2716}\x{271D}\x{2721}\x{2728}\x{2733}-\x{2734}\x{2744}\x{2747}\x{274C}\x{274E}\x{2753}-\x{2755}\x{2757}\x{2763}-\x{2764}\x{2795}-\x{2797}\x{27A1}\x{27B0}\x{27BF}\x{2934}-\x{2935}\x{2B05}-\x{2B07}\x{2B1B}-\x{2B1C}\x{2B50}\x{2B55}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{1F191}-\x{1F19A}\x{1F1E6}-\x{1F1FF}\x{1F201}-\x{1F202}\x{1F21A}\x{1F22F}\x{1F232}-\x{1F23A}\x{1F250}-\x{1F251}\x{1F300}-\x{1F321}\x{1F324}-\x{1F393}\x{1F396}-\x{1F397}\x{1F399}-\x{1F39B}\x{1F39E}-\x{1F3F0}\x{1F3F3}-\x{1F3F5}\x{1F3F7}-\x{1F4FD}\x{1F4FF}-\x{1F53D}\x{1F549}-\x{1F54E}\x{1F550}-\x{1F567}\x{1F56F}-\x{1F570}\x{1F573}-\x{1F579}\x{1F587}\x{1F58A}-\x{1F58D}\x{1F590}\x{1F595}-\x{1F596}\x{1F5A4}\x{1F5A5}\x{1F5A8}\x{1F5B1}-\x{1F5B2}\x{1F5BC}\x{1F5C2}-\x{1F5C4}\x{1F5D1}-\x{1F5D3}\x{1F5DC}-\x{1F5DE}\x{1F5E1}\x{1F5E3}\x{1F5E8}\x{1F5EF}\x{1F5F3}\x{1F5FA}-\x{1F64F}\x{1F680}-\x{1F6C5}\x{1F6CB}-\x{1F6D2}\x{1F6E0}-\x{1F6E5}\x{1F6E9}\x{1F6EB}-\x{1F6EC}\x{1F6F0}\x{1F6F3}-\x{1F6F8}\x{1F910}-\x{1F93A}\x{1F93C}-\x{1F93E}\x{1F940}-\x{1F945}\x{1F947}-\x{1F94C}\x{1F950}-\x{1F96B}\x{1F980}-\x{1F997}\x{1F9C0}\x{1F9D0}-\x{1F9E6}\x{1FA70}-\x{1FA73}\x{1FA78}-\x{1FA7A}\x{1FA80}-\x{1FA82}\x{1FA90}-\x{1FA95}\x{E0020}-\x{E007F}\x{E0100}-\x{E01EF}\x{200B}-\x{200D}\x{FE0E}-\x{FE0F}]/u';
    return preg_replace($regex, '', $str);
}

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

    if (preg_match('/(\d{1,2}):(\d{2})\D+(\d{1,2}):(\d{2})/u', $meta['timeLabel'], $tm)) {
        $meta['start'] = sprintf('%02d:%02d', $tm[1], $tm[2]);
        $meta['end']   = sprintf('%02d:%02d', $tm[3], $tm[4]);
    }

    return $meta;
}

/* ✅ 從 meta['dates'] 解析出所有 YYYY-MM-DD */
function parseDatesFromMetaDates($datesStr) {
    $dates = [];
    if (!is_string($datesStr) || $datesStr === '') return $dates;
    if (preg_match_all('/(\d{4})\/(\d{1,2})\/(\d{1,2})/', $datesStr, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $d) {
            $y = (int)$d[1]; $m = (int)$d[2]; $day = (int)$d[3];
            $dates[] = sprintf('%04d-%02d-%02d', $y, $m, $day);
        }
        $dates = array_values(array_unique($dates));
        sort($dates);
    }
    return $dates;
}

/**
 * ✅ 日期顯示：同一年只顯示第一個年，後面只顯示 MM-DD；跨年則重新顯示 YYYY-MM-DD
 * 例：2025-11-24、12-01、12-08、...、2026-01-05、01-12
 */
function formatDatesCompact(array $dates, string $sep = '、'): string {
    $dates = array_values(array_unique(array_filter($dates)));
    sort($dates);

    $out = [];
    $prevY = null;

    foreach ($dates as $d) {
        $d = str_replace('/', '-', trim($d));
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        if (!$dt) continue;

        $y  = $dt->format('Y');
        $md = $dt->format('m-d');

        if ($prevY === null || $y !== $prevY) {
            $out[] = $dt->format('Y-m-d');
            $prevY = $y;
        } else {
            $out[] = $md;
        }
    }

    return implode($sep, $out);
}

/** 體驗課判斷 */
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

function collectOrderItemNodes($node, array &$nodes) {
    if (!is_array($node)) return;
    $looksLikeItem = isset($node['id']) || isset($node['name']) || isset($node['time']);
    if ($looksLikeItem) $nodes[] = $node;
    foreach ($node as $v) {
        if (is_array($v)) collectOrderItemNodes($v, $nodes);
    }
}

/* 課程顏色（目前沒用到，先保留） */
function getCourseColor($courseName) {
  $colors = [
    ['bg' => '#FFB3BA', 'border' => '#FF6B7A', 'text' => '#8B0000'],
    ['bg' => '#BAE1FF', 'border' => '#7AB8FF', 'text' => '#003D7A'],
    ['bg' => '#BAFFC9', 'border' => '#7AFF9A', 'text' => '#006B3D'],
    ['bg' => '#FFD8B3', 'border' => '#FFB87A', 'text' => '#8B4513'],
    ['bg' => '#E0BBE4', 'border' => '#C89FD6', 'text' => '#4B0082'],
    ['bg' => '#FFFFBA', 'border' => '#FFFF7A', 'text' => '#8B7500'],
    ['bg' => '#FFC9DE', 'border' => '#FF9AC8', 'text' => '#8B005E'],
    ['bg' => '#B3F0FF', 'border' => '#7AE7FF', 'text' => '#006B8B'],
    ['bg' => '#FFE4B3', 'border' => '#FFD07A', 'text' => '#8B6914'],
    ['bg' => '#D4C5F9', 'border' => '#B9A5F5', 'text' => '#3D008B'],
    ['bg' => '#C9FFF0', 'border' => '#9AFFE7', 'text' => '#008B7A'],
    ['bg' => '#FFB3E6', 'border' => '#FF7AD6', 'text' => '#8B0063'],
  ];
  $hash = crc32($courseName);
  $index = abs($hash) % count($colors);
  return $colors[$index];
}

/* 最近一次指定星期 */
function nextDateForWeek($week) {
  $week = (int)$week; if ($week < 1 || $week > 7) return '';
  $today = new DateTime('today');
  $current = (int)$today->format('N');
  $diff = $week - $current; if ($diff < 0) $diff += 7;
  if ($diff > 0) $today->modify("+{$diff} day");
  return $today->format('Y-m-d');
}

/* -------------------------------------------------
 * 1) 從訂單決定可顯示的課程（與課表一致）
 * ------------------------------------------------- */
$courseIds        = [];
$orderStatus      = [];
$orderCourseMeta  = [];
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
            if ($debug) {
                echo "<!-- include cour_id=$cid (state=$state, result=$result, final=$final) -->\n";
            }
        } else {
            if ($debug) {
                echo "<!-- exclude cour_id=$cid (state=$state, result=$result, final=$final) -->\n";
            }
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
    if ($cid > 0) $refunding[$cid] = true;
}

/* -------------------------------------------------
 * 4) 從 course_time 取得時間與老師 / 教室，
 *    顯示仍以訂單 meta 為主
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

        $meta = $orderCourseMeta[$cid] ?? null;

        $week = (int)$r['course_ti_week'];
        if ($meta && isset($meta['weekdayInt']) && $meta['weekdayInt'] >= 1 && $meta['weekdayInt'] <= 7) {
            $week = (int)$meta['weekdayInt'];
        }
        if ($week < 1 || $week > 7) continue;

        $startRaw = (string)($r['course_ti_start_time'] ?? '');
        $endRaw   = (string)($r['course_ti_end_time']   ?? '');
        $start    = $startRaw !== '' ? substr($startRaw, 0, 5) : '';
        $end      = $endRaw   !== '' ? substr($endRaw,   0, 5) : '';
        if ($meta && $meta['start'] !== '' && $meta['end'] !== '') {
            $start = $meta['start'];
            $end   = $meta['end'];
        }
        if ($start === '' || $end === '') continue;

        $courseName  = $meta && $meta['name']    !== '' ? $meta['name']    : ($r['cour_name'] ?? '');
        $teacherName = $meta && $meta['teacher'] !== '' ? $meta['teacher'] : ($r['tea_name'] ?? '（無）');

        if ($meta && $meta['place'] !== '') {
            $placeName = $meta['place'];
        } else {
            $placeName = isset($r['pla_pace_name']) && $r['pla_pace_name'] !== ''
                ? trim((string)$r['pla_pace_name'])
                : '（無）';
        }
        $placeName = preg_replace('/[?？]+/u', '', $placeName);
        $placeName = trim($placeName);

        $statusClass = 'normal';
        $statusText  = '進行中';

        if (!empty($refunding[$cid])) {
            $statusClass = 'refunding';
            $statusText  = '退費中';
        } elseif (isset($orderStatus[$cid])) {
            $os = $orderStatus[$cid];
            if (isset($os['is_trial']) && $os['is_trial']) {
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
 * ★ 合併同一 cour_id：每門課只產生一張卡片
 * ------------------------------------------------- */
if (!empty($instances)) {
    $merged = [];
    foreach ($instances as $it) {
        $cid = (int)$it['cour_id'];
        if (!isset($merged[$cid])) {
            $merged[$cid] = $it;
        } else {
            $merged[$cid]['days'] = array_values(array_unique(array_merge($merged[$cid]['days'], $it['days'])));
            if ($it['start'] !== '' && ($merged[$cid]['start'] === '' || $it['start'] < $merged[$cid]['start'])) {
                $merged[$cid]['start'] = $it['start'];
            }
            if ($it['end'] !== '' && ($merged[$cid]['end'] === '' || $it['end'] > $merged[$cid]['end'])) {
                $merged[$cid]['end'] = $it['end'];
            }
        }
    }
    $instances = array_values($merged);
}

/* -------------------------------------------------
 * 5) instances → 卡片資料：展開「全部上課日期」
 * ------------------------------------------------- */
$weeknames = [
    1=>'星期一',2=>'星期二',3=>'星期三',4=>'星期四',
    5=>'星期五',6=>'星期六',7=>'星期日'
];

function stateFromStatusClass($cls) {
    if ($cls === 'refunding') return 3;
    if ($cls === 'pending')   return 1;
    return 0;
}

$cards = [];
$today = date('Y-m-d');

foreach ($instances as $it) {
    $cid = (int)$it['cour_id'];
    $meta = $orderCourseMeta[$cid] ?? null;

    $allDates = [];
    if ($meta && !empty($meta['dates'])) {
        $allDates = parseDatesFromMetaDates($meta['dates']);
    }
    if (empty($allDates)) {
        $firstWeek = $it['days'][0] ?? null;
        if ($firstWeek) {
            $nd = nextDateForWeek($firstWeek);
            if ($nd) $allDates[] = $nd;
        }
    }

    $displayDate = '';
    if (!empty($allDates)) {
        $upcoming = array_values(array_filter($allDates, fn($d) => $d >= $today));
        if (!empty($upcoming)) {
            $displayDate = $upcoming[0];
        } else {
            $displayDate = end($allDates);
        }
    }

    $cards[] = [
        'state'              => stateFromStatusClass($it['statusClass']),
        'cour_id'            => $cid,
        'cour_name'          => $it['name'],
        'days'               => $it['days'],
        'start'              => $it['start'],
        'end'                => $it['end'],
        'date'               => $displayDate,
        'all_dates'          => $allDates,
        'tea_name'           => $it['teacher'],
        'pla_pace_name'      => $it['place'],
        'cour_total_sessions'=> $it['total'],
        'status_text'        => $it['statusText'],
        'status_class'       => $it['statusClass'],
        'refunding'          => ($it['statusClass']==='refunding')
    ];
}

/* 分組顯示 */
$state_labels = [
    0 => ['text'=>'進行中',   'icon'=>'bi-circle-fill text-success'],
    1 => ['text'=>'審核中',   'icon'=>'bi-hourglass-split text-warning'],
    3 => ['text'=>'退費/停課', 'icon'=>'bi-x-circle-fill text-danger'],
];

$grouped = [];
foreach ($cards as $c) {
    $grouped[$c['state']][] = $c;
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>我的課程</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="my_course_cards.css">
</head>
<body class="p-4 courses-page">
<?php include 'navbar.php'; ?>

<div class="container" style="margin-top:100px;">
  <a href="my_courses.php" class="btn btn-outline-success card-switch-button mb-3">
    <i class="bi bi-calendar-week"></i> 課表版本
  </a>

  <div class="d-flex align-items-center flex-wrap mb-4">
    <h2 class="mb-0 me-3">我的課程</h2>
    <div class="input-group position-relative" style="width:220px;">
      <span class="input-group-text"><i class="bi bi-search"></i></span>
      <input type="text" id="courseSearch" class="form-control" placeholder="搜尋課程">
      <button id="clearSearch" class="btn position-absolute end-0 top-0 bottom-0 px-2 d-none" type="button" style="z-index:5;">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
  </div>

  <?php foreach ($state_labels as $state => $info): ?>
    <?php if (!empty($grouped[$state])): ?>
      <h4 class="mt-5 state-title"><i class="bi <?= $info['icon'] ?>"></i> <?= $info['text'] ?></h4>
      <div class="row g-4 course-row" data-state="<?= $state ?>">
        <?php foreach ($grouped[$state] as $c): ?>
          <?php
            $title = htmlspecialchars($c['cour_name']);
            if ($c['refunding']) $title .= '（退費審核中）';
            $weekText = implode('、', array_map(fn($d)=>$weeknames[$d]??'未知', $c['days']));
            $firstWeek = $c['days'][0] ?? null;
            $nextDate  = $c['date'] ?: ($firstWeek ? nextDateForWeek($firstWeek) : '');
            $allDatesArr = $c['all_dates'] ?? ($nextDate ? [$nextDate] : []);

            $allDatesStr = formatDatesCompact($allDatesArr, '、');
            $btnDisabled = $c['refunding'] ? 'disabled' : '';
          ?>
          <div class="col-md-6 col-lg-4">
            <div class="card course-card p-3<?= $c['refunding'] ? ' refund-pending' : '' ?>">
              <h5 class="card-title"><?= $title ?></h5>

              <p class="card-text mb-1">
                <i class="bi bi-calendar-event"></i>
                <?= $nextDate ? htmlspecialchars($nextDate) . ' ' : '' ?><?= $weekText ?> / <?= htmlspecialchars($c['start']) ?> - <?= htmlspecialchars($c['end']) ?>
              </p>
              <p class="card-text mb-1">
                <i class="bi bi-calendar3"></i>
                全部上課日期：<?= htmlspecialchars($allDatesStr) ?>
              </p>
              <p class="card-text mb-1"><i class="bi bi-person"></i> 老師：<?= htmlspecialchars($c['tea_name']) ?></p>
              <p class="card-text mb-1"><i class="bi bi-geo-alt"></i> 教室：<?= htmlspecialchars($c['pla_pace_name']) ?></p>
              <p class="card-text"><i class="bi bi-info-circle"></i> 狀態：<?= htmlspecialchars($c['status_text']) ?></p>

              <div class="d-flex justify-content-end gap-3 mt-2">
                <button class="btn btn-outline-primary btn-detail"
                  data-bs-toggle="modal"
                  data-bs-target="#courseDetailModal"
                  data-coursename="<?= htmlspecialchars($c['cour_name']) ?>"
                  data-week="<?= htmlspecialchars($weekText) ?>"
                  data-time="<?= htmlspecialchars($c['start']) ?> - <?= htmlspecialchars($c['end']) ?>"
                  data-teacher="<?= htmlspecialchars($c['tea_name']) ?>"
                  data-place="<?= htmlspecialchars($c['pla_pace_name']) ?>"
                  data-sessions="<?= htmlspecialchars($c['cour_total_sessions']) ?>"
                  data-date="<?= htmlspecialchars($nextDate) ?>"
                  data-alldates="<?= htmlspecialchars($allDatesStr) ?>">
                  詳細說明
                </button>

                <button class="btn btn-primary btn-change-course"
                  data-cour-id="<?= (int)$c['cour_id'] ?>" <?= $btnDisabled ?>>
                  換課
                </button>

                <button class="btn btn-refund"
                  data-cour-id="<?= (int)$c['cour_id'] ?>"
                  data-mem-id="<?= (int)$mem_id ?>"
                  data-course-name="<?= htmlspecialchars($c['cour_name']) ?>"
                  <?= $btnDisabled ?>>
                  退費
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>

  <p id="noResult" class="text-muted mt-4" style="display:none;">找不到符合條件的課程。</p>
</div>

<!-- 詳細資訊 Modal -->
<div class="modal fade" id="courseDetailModal" tabindex="-1" aria-labelledby="courseDetailModalLabel" aria-hidden="true">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="courseDetailModalLabel">課程詳細資訊</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
    </div>
    <div class="modal-body">
      <p><strong>課程名稱：</strong> <span id="modalCourseName"></span></p>
      <p><strong>上課日期：</strong> <span id="modalDate"></span></p>
      <p><strong>上課星期：</strong> <span id="modalWeek"></span></p>
      <p><strong>上課時間：</strong> <span id="modalTime"></span></p>
      <p><strong>老師：</strong> <span id="modalTeacher"></span></p>
      <p><strong>地點：</strong> <span id="modalPlace"></span></p>
      <p><strong>總堂數：</strong> <span id="modalSessions"></span></p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
    </div>
  </div></div>
</div>

<!-- 退費相關 Modal -->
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
          <p><strong>課程價格：</strong> $<span id="modalCoursePrice"></span></p>
          <p><strong>總堂數：</strong> <span id="modalTotalSessions"></span> 堂</p>
          <p><strong>已上堂數：</strong> <span id="modalAttended"></span> 堂</p>
          <p><strong>剩餘堂數：</strong> <span id="modalRemaining"></span> 堂</p>
          <p><strong>手續費(5%)：</strong> $<span id="modalFee"></span></p>
          <p><strong>實際退費金額：</strong> $<span id="modalRefundAmount"></span></p>

          <div class="mb-3">
            <label for="refBankAccount" class="form-label"><strong>退費銀行帳號：</strong></label>
            <input type="text"
                   class="form-control"
                   id="refBankAccount"
                   name="ref_bank_account"
                   placeholder="例如：004-123456789"
                   required
                   pattern="^\d{3}-\d{8,14}$"
                   maxlength="20"
                   inputmode="numeric">
            <div class="form-text">格式：銀行代碼 (3碼) - 銀行帳號 (8~14碼)，例如：004-123456789</div>
          </div>

          <div class="mb-3">
            <label for="refReason" class="form-label"><strong>退費原因：</strong></label>
            <textarea class="form-control" id="refReason" name="ref_reason" rows="3" placeholder="請簡述退費原因..." required></textarea>
          </div>

          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" id="agreeRefund" required>
            <label class="form-check-label" for="agreeRefund">
              我同意上述金額並申請退費
            </label>
          </div>
          <p style="font-weight: bold;">
            有問題嗎？請點擊右下角的課程客服小助手 🙋‍♀️
          </p>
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
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉" onclick="location.reload()"></button>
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

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
<script src="course_cards.js"></script>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // 搜尋
  const searchInput = document.getElementById('courseSearch');
  const clearBtn = document.getElementById('clearSearch');
  const rows = document.querySelectorAll('.course-row');
  const noResult = document.getElementById('noResult');

  function filterCards() {
    const kw = (searchInput?.value || '').trim().toLowerCase();
    let any = false;

    rows.forEach(row => {
      let shownInRow = 0;
      row.querySelectorAll('.course-card').forEach(card => {
        const text = (card.innerText || '').toLowerCase();
        const match = !kw || text.includes(kw);
        card.style.display = match ? '' : 'none';
        if (match) shownInRow++;
      });
      row.style.display = shownInRow ? '' : 'none';
      if (shownInRow) any = true;
    });

    if (noResult) noResult.style.display = any ? 'none' : '';
    if (clearBtn) clearBtn.classList.toggle('d-none', !kw);
  }

  if (searchInput) searchInput.addEventListener('input', filterCards);
  if (clearBtn) clearBtn.addEventListener('click', () => { 
    if (searchInput) searchInput.value = ''; 
    filterCards(); 
  });

  // 詳細資訊 Modal
  const detailModalEl = document.getElementById('courseDetailModal');
  if (detailModalEl) {
    detailModalEl.addEventListener('show.bs.modal', e => {
      const btn = e.relatedTarget;
      if (!btn) return;

      const setText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val || '';
      };

      setText('modalCourseName', btn.dataset.coursename || '');
      setText('modalDate',      btn.dataset.alldates || btn.dataset.date || '');
      setText('modalWeek',      btn.dataset.week || '');
      setText('modalTime',      btn.dataset.time || '');
      setText('modalTeacher',   btn.dataset.teacher || '');
      setText('modalPlace',     btn.dataset.place || '');
      setText('modalSessions',  btn.dataset.sessions || '');
    });
  }
});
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
