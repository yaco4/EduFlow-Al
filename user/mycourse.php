<?php
session_start();
if (!isset($_SESSION['mem_id'])) {
    echo '尚未登入，請先登入';
    exit;
}
$mem_id = $_SESSION['mem_id'];

require_once __DIR__ . '/db_connect.php';

// 1) 先抓會員的所有 member_course 課程
$stmt = $pdo->prepare("SELECT cour_id, m_cour_state FROM member_course WHERE mem_id = ?");
$stmt->execute([$mem_id]);
$memberCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2) 從訂單解析購買的時段 (week/start/end)
$purchasedSlots = []; // cour_id => array of ['week'=>int,'start'=>"HH:MM",'end'=>"HH:MM"]
// 解析 time 字串：提取「每週X」與「HH:MM – HH:MM」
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

$ordStmt = $pdo->prepare("SELECT mem_ord_item, mem_ord_datetime FROM member_order_records WHERE mem_id=? AND (deleted_at IS NULL OR deleted_at='0000-00-00 00:00:00') ORDER BY mem_ord_datetime DESC");
$ordStmt->execute([$mem_id]);
foreach ($ordStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $items = json_decode($row['mem_ord_item'] ?? '[]', true);
    if (!is_array($items)) continue;
    
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        
        $cid = null;
        if (isset($item['cour_id'])) $cid = (int)$item['cour_id'];
        elseif (isset($item['id']))   $cid = (int)$item['id'];
        if (!$cid) continue;

        $week = null; $start=null; $end=null;
        if (isset($item['week'])) $week = (int)$item['week'];
        if (isset($item['course_ti_week'])) $week = (int)$item['course_ti_week'];
        if (isset($item['start'])) $start = substr((string)$item['start'],0,5);
        if (isset($item['course_ti_start_time'])) $start = substr((string)$item['course_ti_start_time'],0,5);
        if (isset($item['end'])) $end = substr((string)$item['end'],0,5);
        if (isset($item['course_ti_end_time'])) $end = substr((string)$item['course_ti_end_time'],0,5);

        // Fallback：從 time 字串解析
        if ((!$week || !$start || !$end) && isset($item['time'])) {
            $parsed = parseTimeFromString($item['time']);
            if (!$week && isset($parsed['week'])) $week = $parsed['week'];
            if (!$start && isset($parsed['start'])) $start = $parsed['start'];
            if (!$end && isset($parsed['end'])) $end = $parsed['end'];
        }
        if ($cid && $week && $start && $end) {
            $purchasedSlots[$cid] = $purchasedSlots[$cid] ?? [];
            $key = $week.'|'.$start.'|'.$end;
            $exists = false;
            foreach ($purchasedSlots[$cid] as $ps) { if (($ps['week'].'|'.$ps['start'].'|'.$ps['end']) === $key) { $exists=true; break; } }
            if (!$exists) $purchasedSlots[$cid][] = ['week'=>$week,'start'=>$start,'end'=>$end];
        }
    }
}

// 3) 根據 member_course 集合，查出對應 course_time（若有購買時段則只顯示購買的）
$courses = [];
foreach ($memberCourses as $mc) {
    $cid = (int)$mc['cour_id'];
    $state = (int)$mc['m_cour_state'];
    $ct = $pdo->prepare("SELECT ct.course_ti_week, ct.course_ti_start_time, ct.course_ti_end_time, t.tea_name, p.pla_pace_name, c.cour_name
                         FROM course_time ct
                         JOIN course c ON ct.cour_id = c.cour_id
                         LEFT JOIN teacher t ON ct.tea_id = t.tea_id
                         LEFT JOIN place p ON ct.pla_id = p.pla_id
                         WHERE ct.cour_id = ?");
    $ct->execute([$cid]);
    foreach ($ct->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $week = (int)$r['course_ti_week'];
        $start = substr((string)$r['course_ti_start_time'],0,5);
        $end   = substr((string)$r['course_ti_end_time'],0,5);
        if (!empty($purchasedSlots[$cid])) {
            $match=false; foreach ($purchasedSlots[$cid] as $ps) { if ($ps['week']===$week && $ps['start']===$start && $ps['end']===$end) { $match=true; break; } }
            if (!$match) continue;
        }
        // 去重鍵，避免相同週與時間重複格
        static $seenKeys = [];
        $uniqKey = $cid.'|'.$week.'|'.$start.'|'.$end;
        if (isset($seenKeys[$uniqKey])) {
            continue;
        }
        $seenKeys[$uniqKey] = true;

        $courses[] = [
            'cour_id' => $cid,
            'm_cour_state' => $state,
            'cour_name' => $r['cour_name'],
            'tea_name' => $r['tea_name'] ?? '（無）',
            'pla_pace_name' => $r['pla_pace_name'] ?? '（無）',
            'cour_week' => (string)$week,
            'cour_start_time' => $start,
            'cour_end_time' => $end,
        ];
    }
}


// 建表：$timetable[時段][星期]
$timetable = [];
$timeslots = [];
$weekMap = [
        '星期一' => 1,
        '星期二' => 2,
        '星期三' => 3,
        '星期四' => 4,
        '星期五' => 5,
        '星期六' => 6,
        '星期日' => 7
    ];

foreach ($courses as $c) {
    $timeLabel = substr($c['cour_start_time'], 0, 5) . " - " . substr($c['cour_end_time'], 0, 5);
    $daysRaw = explode(',', $c['cour_week']); // 單筆 course_time 的週（通常為單一數字）

    foreach ($daysRaw as $dayStr) {
        $day = (int)trim($dayStr); // 將 "1" 轉為整數 1

        if ($day < 1 || $day > 7) continue; // 忽略錯誤的星期

        $isPending = $c['m_cour_state'] == 1;
        $courseId = $c['cour_id'];
        $courseName = $c['cour_name'];
        $teacher = $c['tea_name'] ?? '（無）';
        $place = $c['pla_pace_name'] ?? '（無）';

        if ($isPending) {
            $content = "<span class='pending course-cell'>
                <div class='course-title'>$courseName</div>
                <div class='course-teacher'>老師：$teacher</div>
                <div class='course-place'>教室：$place</div>
            </span>";
        } else {
            $content = "<a href='#' class='course-cell course-link' data-id='$courseId' data-name='$courseName'>
                <div class='course-title'>$courseName</div>
                <div class='course-teacher'>老師：$teacher</div>
                <div class='course-place'>教室：$place</div>
            </a>";
        }

        $timetable[$timeLabel][$day] = $content;
        $timeslots[$timeLabel] = true;
    }
}

ksort($timeslots);
$days = ['星期一', '星期二', '星期三', '星期四', '星期五', '星期六', '星期日'];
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

<body class="p-4" class="courses-page">
             <?php include 'navbar.php'; ?>

    <div class="timetable-wrapper">

    <h2>我的課表</h2>

        <table class="timetable-table">
        <tr>
            <th>時間</th>
            <?php foreach ($days as $d): ?>
                <th><?= $d ?></th>
            <?php endforeach; ?>
        </tr>
        <?php foreach ($timeslots as $time => $_): ?>
            <tr>
                <td><?= $time ?></td>
                <?php for ($i = 1; $i <= 7; $i++): ?>
                    <td><?= $timetable[$time][$i] ?? '-' ?></td>
                <?php endfor; ?>
            </tr>
        <?php endforeach; ?>
    </table>

    <!-- Modal -->
    <div class="modal fade" id="courseModal" tabindex="-1" aria-labelledby="courseModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="courseModalLabel">課程操作</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                </div>
                <div class="modal-body">
                    <p id="modalCourseName"></p>
                    <div class="d-flex">
                        <button class="btn btn-danger" onclick="alert('申請退費')">退費</button>
                        <button class="btn btn-primary" onclick="alert('申請換課')">換課</button>
                        <button class="btn btn-success" onclick="alert('申請請假')">請假</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.course-link').forEach(link => {
            link.addEventListener('click', function() {
                const courseName = this.dataset.name;
                document.getElementById('modalCourseName').textContent = `課程名稱：${courseName}`;
                new bootstrap.Modal(document.getElementById('courseModal')).show();
            });
        });

    </script>
         <?php include 'footer.php'; ?>

</body>

</html>