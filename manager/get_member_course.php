<?php
// 請確認這一行前面沒有任何空白或 BOM
require_once 'db_config.php';

// 回傳 JSON
header('Content-Type: application/json; charset=utf-8');

// 正式機可以關掉錯誤直接輸出
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

/* ===================== 1) 資料庫連線 ===================== */

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = $conn;
    if ($conn->connect_error) {
        echo json_encode(array(
            "error" => "資料庫連線失敗: " . $conn->connect_error
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
}
$conn->set_charset("utf8");

/* ===================== 2) 查詢每位學生及其所有課程時段 ===================== */

$sql = "
SELECT DISTINCT
  m.mem_id,
  m.mem_student_name,
  m.mem_parent_name,
  m.mem_contact_number,
  m.mem_gender,
  m.mem_state
FROM member m
JOIN member_course mc ON m.mem_id = mc.mem_id
ORDER BY m.mem_id DESC
";

$result = $conn->query($sql);

if (!$result) {
    echo json_encode(array(
        "error" => "SQL 執行失敗: " . $conn->error
    ), JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

/* ===================== 3) 函式：生成 class_dates ===================== */
function buildClassDates(array $dates): string {
    $weekdayMap = [0=>'日',1=>'一',2=>'二',3=>'三',4=>'四',5=>'五',6=>'六'];
    $parsed = [];

    // 轉成 DateTime
    foreach ($dates as $d) {
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        if (!$dt) continue;
        $parsed[] = $dt;
    }
    if (empty($parsed)) return '';

    // 排序日期
    usort($parsed, function($a, $b) {
        return $a <=> $b;
    });

    $out = [];
    $prevYear = null;

    foreach ($parsed as $i => $dt) {
        $y = (int)$dt->format('Y');
        $m = (int)$dt->format('n');
        $day = (int)$dt->format('j');
        $w = $weekdayMap[(int)$dt->format('w')];

        // 顯示年份的條件：第一個日期或跨年
        if ($i === 0 || $prevYear !== $y) {
            $out[] = sprintf('%04d/%02d/%02d(%s)', $y, $m, $day, $w);
        } else {
            $out[] = sprintf('%02d/%02d(%s)', $m, $day, $w);
        }

        $prevYear = $y;
    }

    return implode('、', $out);
}


/* ===================== 4) 組裝輸出資料 ===================== */

$data = array();

while ($row = $result->fetch_assoc()) {
    $memId = intval($row['mem_id']);

    // ---------- 性別處理 ----------
    $genderMap = [0=>'男',1=>'女',2=>'其他'];
    $rawGender = $row['mem_gender'];
    if ($rawGender === '' || $rawGender === null) {
        $gender = '未提供';
    } elseif (is_numeric($rawGender)) {
        $idx = intval($rawGender);
        $gender = isset($genderMap[$idx]) ? $genderMap[$idx] : '未提供';
    } else {
        $gender = $rawGender;
    }

    // ---------- 會員狀態處理 ----------
    $stateMap = [0=>'啟用',1=>'停用'];
    $rawState = $row['mem_state'];
    if ($rawState === '' || $rawState === null) {
        $state = '未提供';
    } elseif (is_numeric($rawState)) {
        $sidx = intval($rawState);
        $state = isset($stateMap[$sidx]) ? $stateMap[$sidx] : '未提供';
    } else {
        $state = $rawState;
    }

    // 取得該學生的所有課程及時段
    $sqlCourses = "
    SELECT 
      mc.m_cour_id,
      mc.cour_id,
      mc.m_cour_state,
      mc.join_time,
      c.cour_name,
      c.cour_state,
      ct.course_ti_id,
      ct.course_ti_date,
      ct.course_ti_start_time,
      ct.course_ti_end_time,
      ct.tea_id,
      t.tea_name,
      ct.pla_id,
      p.pla_pace_name AS pla_name
    FROM member_course mc
    JOIN course c ON mc.cour_id = c.cour_id
    LEFT JOIN course_time ct ON ct.cour_id = c.cour_id
    LEFT JOIN teacher t ON ct.tea_id = t.tea_id
    LEFT JOIN place p ON ct.pla_id = p.pla_id
    WHERE mc.mem_id = ?
    ORDER BY mc.m_cour_id DESC, ct.course_ti_id ASC
    ";

    $stmt = $conn->prepare($sqlCourses);
    $stmt->bind_param("i", $memId);
    $stmt->execute();
    $courseResult = $stmt->get_result();

    $courseList = [];
    $courseUniqueMap = [];
    $courseStateMap = [0=>'進行中',1=>'審核中',2=>'已完成',3=>'停課中',4=>'退費完成',5=>'退費失敗'];

    // 準備課程日期集合
    $courseDatesMap = [];

    while ($courseRow = $courseResult->fetch_assoc()) {
        $rawMCourState = $courseRow['m_cour_state'];
        if ($rawMCourState === '' || $rawMCourState === null) {
            $mCourState = '未知';
        } elseif (is_numeric($rawMCourState)) {
            $mcIdx = intval($rawMCourState);
            $mCourState = isset($courseStateMap[$mcIdx]) ? $courseStateMap[$mcIdx] : '未知';
        } else {
            $mCourState = $rawMCourState;
        }

        $startTime = '';
        $endTime = '';
        if ($courseRow['course_ti_date'] && $courseRow['course_ti_start_time']) {
            $startTime = $courseRow['course_ti_date'] . ' ' . $courseRow['course_ti_start_time'];
        }
        if ($courseRow['course_ti_date'] && $courseRow['course_ti_end_time']) {
            $endTime = $courseRow['course_ti_date'] . ' ' . $courseRow['course_ti_end_time'];
        }

        // 收集課程日期
        $courId = intval($courseRow['cour_id']);
        if ($courseRow['course_ti_date']) {
            if (!isset($courseDatesMap[$courId])) $courseDatesMap[$courId] = [];
            $courseDatesMap[$courId][] = $courseRow['course_ti_date'];
        }

        $courseList[] = array(
            'm_cour_id'          => intval($courseRow['m_cour_id']),
            'mem_id'             => $memId,
            'mem_student_name'   => $row['mem_student_name'],
            'mem_parent_name'    => $row['mem_parent_name'],
            'mem_contact_number' => $row['mem_contact_number'],
            'mem_gender'         => $gender,
            'mem_state'          => $state,
            'cour_id'            => $courId,
            'cour_name'          => $courseRow['cour_name'],
            'cour_state'         => isset($courseRow['cour_state']) ? intval($courseRow['cour_state']) : null,
            'm_cour_state'       => $mCourState,
            'join_time'          => $courseRow['join_time'],
            'course_ti_id'       => isset($courseRow['course_ti_id']) ? intval($courseRow['course_ti_id']) : null,
            'course_ti_start_time' => $startTime,
            'course_ti_end_time'   => $endTime,
            'tea_id'             => isset($courseRow['tea_id']) ? intval($courseRow['tea_id']) : null,
            'tea_name'           => $courseRow['tea_name'],
            'pla_id'             => isset($courseRow['pla_id']) ? intval($courseRow['pla_id']) : null,
            'pla_name'           => $courseRow['pla_name']
        );

        $uniqueKey = intval($courseRow['m_cour_id']);
        $courseUniqueMap[$uniqueKey] = true;
    }
    $stmt->close();

    // 回傳每個課程時段資料，並加上正確的 course_count 及 class_dates
    $courseCount = count($courseUniqueMap);
    foreach ($courseList as $courseItem) {
        $courId = $courseItem['cour_id'];
        $courseItem['course_count'] = $courseCount;
        $courseItem['class_dates'] = isset($courseDatesMap[$courId]) ? buildClassDates(array_unique($courseDatesMap[$courId])) : '';
        $data[] = $courseItem;
    }
}

/* ===================== 5) 輸出 JSON ===================== */

echo json_encode($data, JSON_UNESCAPED_UNICODE);
$conn->close();
?>
