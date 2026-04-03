<?php
// students_api.php
header("Content-Type: application/json; charset=utf-8");
session_start();

/* ====================== 資料庫連線 ====================== */
require_once 'db_connect.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case "read":
        readStudents($conn, $dbname);
        break;
    case "delete":
        deleteStudent($conn);
        break;
    case "listCourses":
        listCourses($conn, $dbname);
        break;
    default:
        echo json_encode(["success" => false, "error" => "未知的操作"]);
}

$conn->close();
exit;

/* ============================================================
   共用：解析老師 ID
============================================================ */
function resolveTeacherId($conn, $db)
{
    foreach (['tea_id', 'teacher_id', 'teaId'] as $k) {
        if (isset($_SESSION[$k]) && is_numeric($_SESSION[$k]) && (int)$_SESSION[$k] > 0) {
            return (int)$_SESSION[$k];
        }
    }
    return null;
}

/* ============================================================
   從 mem_ord_item JSON 遞迴抓出所有「數字 ID」
============================================================ */
function extractOrderIdsFlexible($node)
{
    $ids = [];

    $walk = function ($n) use (&$ids, &$walk) {
        if (is_array($n)) {
            foreach ($n as $k => $v) {
                $key = is_string($k) ? strtolower($k) : $k;

                if (is_numeric($v)) {
                    if ($key === 'id') {
                        $ids[] = (int)$v;
                        continue;
                    }
                    if (is_string($key) &&
                        strpos($key, 'cour') !== false &&
                        strpos($key, 'id')   !== false) {
                        $ids[] = (int)$v;
                        continue;
                    }
                }

                if (is_array($v)) {
                    $walk($v);
                }
            }
        }
    };

    $walk($node);

    return array_values(
        array_unique(
            array_filter($ids, fn($x) => $x > 0)
        )
    );
}

/* ============================================================
   將「可能是 course_ti_id」的數字轉成對應 cour_id
============================================================ */
function mapOrderIdsToCourseIds(mysqli $conn, array $ids): array
{
    $ids = array_values(
        array_unique(
            array_filter(array_map('intval', $ids), fn($x) => $x > 0)
        )
    );
    if (!$ids) return [];

    $idList = implode(',', $ids);

    $sql = "SELECT DISTINCT cour_id FROM course_time WHERE course_ti_id IN ($idList)";
    $rs  = $conn->query($sql);

    $courIds = [];
    if ($rs) {
        while ($row = $rs->fetch_assoc()) {
            $courIds[] = (int)$row['cour_id'];
        }
    }

    return array_values(array_unique($courIds));
}

/* ============================================================
   從一串數字裡過濾出「真的存在於 course_time 的 course_ti_id」
============================================================ */
function filterExistingCourseTimeIds(mysqli $conn, array $ids): array
{
    $ids = array_values(
        array_unique(
            array_filter(array_map('intval', $ids), fn($x) => $x > 0)
        )
    );
    if (!$ids) return [];

    $idList = implode(',', $ids);

    $sql = "SELECT DISTINCT course_ti_id FROM course_time WHERE course_ti_id IN ($idList)";
    $rs  = $conn->query($sql);

    $tiIds = [];
    if ($rs) {
        while ($row = $rs->fetch_assoc()) {
            $tiIds[] = (int)$row['course_ti_id'];
        }
    }

    return array_values(array_unique($tiIds));
}

/* ============================================================
   小工具：由 place / teacher id 取名稱
============================================================ */
function getPlaceNameById(mysqli $conn, int $plaId): string
{
    if ($plaId <= 0) return '';
    $stmt = $conn->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ?");
    $stmt->bind_param("i", $plaId);
    $stmt->execute();
    $rs = $stmt->get_result();
    if ($row = $rs->fetch_assoc()) {
        return (string)$row['pla_pace_name'];
    }
    return '';
}

function getTeacherNameById(mysqli $conn, int $teaId): string
{
    if ($teaId <= 0) return '';
    $stmt = $conn->prepare("SELECT tea_name FROM teacher WHERE tea_id = ?");
    $stmt->bind_param("i", $teaId);
    $stmt->execute();
    $rs = $stmt->get_result();
    if ($row = $rs->fetch_assoc()) {
        return (string)$row['tea_name'];
    }
    return '';
}

/* ============================================================
   從 JSON 裡收集所有含 time 欄位的 item
============================================================ */
function collectTimeItemsFromOrder($node): array
{
    $items = [];

    $walk = function($n) use (&$items, &$walk) {
        if (is_array($n)) {
            if (array_key_exists('time', $n)) {
                $items[] = $n;
            }
            foreach ($n as $v) {
                if (is_array($v)) {
                    $walk($v);
                }
            }
        }
    };

    $walk($node);
    return $items;
}

/* ============================================================
   讀取學生名單（核心入口）
============================================================ */
function readStudents($conn, $db)
{
    $courseId  = trim($_GET['course_id'] ?? '');
    $groupKey  = trim($_GET['group_key'] ?? '');
    $teacherSc = trim($_GET['teacher_scope'] ?? '');

    // 先抓所有「啟用中的會員」
    $sql = "SELECT 
                mem_id,
                mem_student_name,
                mem_gender,
                mem_parent_name,
                mem_contact_number
            FROM member
            WHERE mem_state = 0";
    $rows = $conn->query($sql);

    $students = [];
    while ($r = $rows->fetch_assoc()) {
        $students[] = $r;
    }

    if (!$students) {
        echo json_encode([]);
        return;
    }

    // 1) 指定課程（可選時段）
    if ($courseId !== '') {
        $students = filterByCourse($conn, $students, (int)$courseId, $groupKey);
        echo json_encode($students);
        return;
    }

    // 2) 老師全部課程（只看「已繳費訂單」的學生）
    if ($teacherSc === "1") {
        $students = filterTeacherAllCourses($conn, $students, $db);
        echo json_encode($students);
        return;
    }

    // 3) 預設：全部啟用中的學生
    echo json_encode($students);
}

/* ============================================================
   依「課程 + 時段 group_key」篩學生
   group_key = cour_id|tea_id|pla_id|week|start_time|end_time
============================================================ */
function filterByCourse($conn, $students, $courseId, $groupKey)
{
    if (!$students) return [];

    // 沒有 group_key → 只看整門課（不分時段）
    if ($groupKey === '') {
        return filterStudentsByOrder($conn, $students, (int)$courseId, []);
    }

    $parts = explode('|', $groupKey);
    if (count($parts) !== 6) {
        return [];
    }

    [$gCour, $gTea, $gPla, $gWeek, $gStart, $gEnd] = $parts;

    $gCour  = (int)$gCour;
    $gTea   = (int)$gTea;
    $gPla   = (int)$gPla;
    $gWeek  = (int)$gWeek;
    $gStart = trim($gStart);
    $gEnd   = trim($gEnd);

    if ($gCour !== (int)$courseId) {
        return [];
    }

    // 用 mem_ord_item 的 time 字串 + 該 group 的日期，嚴格比對
    return filterStudentsByOrderUsingTime($conn, $students, $gCour, $gWeek, $gStart, $gEnd, $gPla, $gTea);
}

/* ============================================================
   只抓「已繳費完成」訂單，判斷誰是某門課的學生（不分時段）
============================================================ */
function filterStudentsByOrder($conn, $students, $targetCourId, array $allowedTiIds = [])
{
    $targetCourId = (int)$targetCourId;

    $memIds = array_column($students, "mem_id");
    if (!$memIds) return [];

    $memIdList = implode(",", array_map("intval", $memIds));

    $sql = "
        SELECT mem_id, mem_ord_item
        FROM member_order_records
        WHERE mem_ord_state = 0
          AND mem_id IN ($memIdList)
    ";
    $rs = $conn->query($sql);

    $eligible = [];

    while ($r = $rs->fetch_assoc()) {
        $json = json_decode($r["mem_ord_item"], true);
        if (!$json) continue;

        $ids = extractOrderIdsFlexible($json);
        if (!$ids) continue;

        $orderIds = array_values(array_unique(array_map('intval', $ids)));

        if (in_array($targetCourId, $orderIds, true)) {
            $eligible[$r["mem_id"]] = true;
            continue;
        }

        $mappedCourIds = mapOrderIdsToCourseIds($conn, $orderIds);
        if (in_array($targetCourId, $mappedCourIds, true)) {
            $eligible[$r["mem_id"]] = true;
        }
    }

    $result = [];
    foreach ($students as $s) {
        $mid = (int)$s["mem_id"];
        if ($eligible[$mid] ?? false) {
            $result[] = $s;
        }
    }

    return $result;
}

/* ============================================================
   使用 mem_ord_item 的 time 字串 + 本期上課日期
   嚴格判斷是否為指定「課程＋時段」學生
============================================================ */
function filterStudentsByOrderUsingTime(
    mysqli $conn,
    array $students,
    int $courId,
    int $week,
    string $startTime,
    string $endTime,
    int $plaId,
    int $teaId
) {
    $memIds = array_column($students, "mem_id");
    if (!$memIds) return [];

    $memIdList = implode(",", array_map("intval", $memIds));

    // 週幾（轉成「一、二、三...」）
    $weekName = ["", "一", "二", "三", "四", "五", "六", "日"];
    $weekChar = $weekName[$week] ?? '';

    // HH:MM
    $startHM = substr($startTime, 0, 5);
    $endHM   = substr($endTime, 0, 5);

    // 地點名稱、老師姓名
    $placeName   = getPlaceNameById($conn, $plaId);
    $teacherName = getTeacherNameById($conn, $teaId);

    // 先抓出這個 group 在 course_time 裡的所有日期，轉成 Y/m/d 字串
    $dates = [];
    $stmtD = $conn->prepare("
        SELECT course_ti_date
        FROM course_time
        WHERE cour_id = ?
          AND tea_id  = ?
          AND pla_id  = ?
          AND course_ti_week = ?
          AND course_ti_start_time = ?
          AND course_ti_end_time   = ?
    ");
    $stmtD->bind_param("iiiiss", $courId, $teaId, $plaId, $week, $startTime, $endTime);
    $stmtD->execute();
    $rsD = $stmtD->get_result();
    while ($rowD = $rsD->fetch_assoc()) {
        if (!empty($rowD['course_ti_date'])) {
            $dates[] = date("Y/m/d", strtotime($rowD['course_ti_date']));
        }
    }
    $dates = array_values(array_unique($dates));

    $sql = "
        SELECT mem_id, mem_ord_item
        FROM member_order_records
        WHERE mem_ord_state = 0
          AND mem_id IN ($memIdList)
    ";
    $rs = $conn->query($sql);

    $eligible = [];

    while ($r = $rs->fetch_assoc()) {
        $memId = (int)$r["mem_id"];
        $json  = json_decode($r["mem_ord_item"], true);
        if (!$json) continue;

        $items = collectTimeItemsFromOrder($json);
        if (!$items) continue;

        $matchThisOrder = false;

        foreach ($items as $it) {
            $id = isset($it['id']) ? (int)$it['id'] : 0;
            if ($id !== $courId) {
                continue; // 只處理這門課
            }

            $timeStr = isset($it['time']) ? (string)$it['time'] : '';
            if ($timeStr === '') continue;

            // 移除 emoji
            $clean = preg_replace('/[\x{1F000}-\x{1FFFF}]/u', '', $timeStr);
            $clean = preg_replace('/\s+/u', ' ', $clean);

            // 1) 每週X
            if ($weekChar !== '') {
                if (strpos($clean, "每週".$weekChar) === false &&
                    strpos($clean, "每周".$weekChar) === false) {
                    continue;
                }
            }

            // 2) 課程時間：HH:MM – HH:MM（- 或 –）
            $pat1 = $startHM." - ".$endHM;
            $pat2 = $startHM." – ".$endHM;
            $pat3 = $startHM."-".$endHM;
            $pat4 = $startHM."–".$endHM;

            if (strpos($clean, $pat1) === false &&
                strpos($clean, $pat2) === false &&
                strpos($clean, $pat3) === false &&
                strpos($clean, $pat4) === false) {
                continue;
            }

            // 3) 地點名稱
            if ($placeName !== '' && strpos($clean, $placeName) === false) {
                continue;
            }

            // 4) 老師姓名
            if ($teacherName !== '' && strpos($clean, $teacherName) === false) {
                continue;
            }

            // 5) 上課日期（至少要包含這一期其中一個日期）
            if (!empty($dates)) {
                $dateHit = false;
                foreach ($dates as $d) {
                    if (strpos($clean, $d) !== false) {
                        $dateHit = true;
                        break;
                    }
                }
                if (!$dateHit) {
                    continue;
                }
            }

            // 全部條件通過 → 此訂單視為本期這個時段的學生
            $matchThisOrder = true;
            break;
        }

        if ($matchThisOrder) {
            $eligible[$memId] = true;
        }
    }

    $result = [];
    foreach ($students as $s) {
        $mid = (int)$s["mem_id"];
        if ($eligible[$mid] ?? false) {
            $result[] = $s;
        }
    }

    return $result;
}

/* ============================================================
   老師全部課程的學生（teacher_scope=1 用）
============================================================ */
function filterTeacherAllCourses($conn, $students, $db)
{
    $teaId = resolveTeacherId($conn, $db);
    if (!$teaId) return [];

    $sql = "SELECT DISTINCT cour_id FROM course_time WHERE tea_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $teaId);
    $stmt->execute();
    $rs = $stmt->get_result();

    $teacherCourseIds = [];
    while ($r = $rs->fetch_assoc()) {
        $teacherCourseIds[] = (int)$r["cour_id"];
    }

    if (!$teacherCourseIds) return [];

    $teacherCourseIds = array_values(array_unique(array_map('intval', $teacherCourseIds)));

    $memIds = array_column($students, "mem_id");
    if (!$memIds) return [];

    $memIdList = implode(",", array_map("intval", $memIds));

    $sql2 = "
        SELECT mem_id, mem_ord_item
        FROM member_order_records
        WHERE mem_ord_state = 0
          AND mem_id IN ($memIdList)
    ";
    $rs2 = $conn->query($sql2);

    $eligible = [];

    while ($r = $rs2->fetch_assoc()) {
        $json = json_decode($r["mem_ord_item"], true);
        if (!$json) continue;

        $ids = extractOrderIdsFlexible($json);
        if (!$ids) continue;

        $orderIds = array_values(array_unique(array_map('intval', $ids)));

        $intersect = array_intersect($orderIds, $teacherCourseIds);
        if (!empty($intersect)) {
            $eligible[$r["mem_id"]] = true;
            continue;
        }

        $mappedCourIds = mapOrderIdsToCourseIds($conn, $orderIds);
        $intersect2    = array_intersect($mappedCourIds, $teacherCourseIds);
        if (!empty($intersect2)) {
            $eligible[$r["mem_id"]] = true;
        }
    }

    $result = [];
    foreach ($students as $s) {
        $mid = (int)$s["mem_id"];
        if ($eligible[$mid] ?? false) {
            $result[] = $s;
        }
    }

    return $result;
}

/* ============================================================
   刪除學生（從 member 刪除）
============================================================ */
function deleteStudent($conn)
{
    $data = json_decode(file_get_contents("php://input"), true);
    $id   = intval($data["mem_id"] ?? 0);

    if ($id <= 0) {
        echo json_encode(["success" => false, "error" => "無效的 mem_id"]);
        return;
    }

    $ok = $conn->query("DELETE FROM member WHERE mem_id=$id");
    echo json_encode(["success" => $ok ? true : false]);
}

/* ============================================================
   課程清單：抓「登入老師」所有課程＋時段
============================================================ */
function listCourses($conn, $db)
{
    $teaId = resolveTeacherId($conn, $db);
    if (!$teaId) {
        echo json_encode([]);
        return;
    }

    $sql = "
        SELECT 
            c.cour_id,
            c.cour_name,
            ct.tea_id,
            ct.pla_id,
            ct.course_ti_week,
            ct.course_ti_start_time,
            ct.course_ti_end_time,
            ct.course_ti_date,
            ct.course_ti_id,
            p.pla_pace_name,
            t.tea_name
        FROM course_time ct
        JOIN course  c ON c.cour_id = ct.cour_id
        LEFT JOIN place   p ON p.pla_id = ct.pla_id
        LEFT JOIN teacher t ON t.tea_id = ct.tea_id
        WHERE ct.tea_id = ?
        ORDER BY c.cour_id ASC, ct.course_ti_id ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $teaId);
    $stmt->execute();
    $rs = $stmt->get_result();

    $groups = [];
    while ($r = $rs->fetch_assoc()) {

        $start = $r["course_ti_start_time"];
        $end   = $r["course_ti_end_time"];

        $gk = implode("|", [
            $r["cour_id"],
            $r["tea_id"],
            $r["pla_id"],
            $r["course_ti_week"],
            $start,
            $end
        ]);

        if (!isset($groups[$gk])) {
            $groups[$gk] = [
                "cour_id"   => (int)$r["cour_id"],
                "name"      => $r["cour_name"],
                "tea_id"    => (int)$r["tea_id"],
                "pla_id"    => (int)$r["pla_id"],
                "week"      => (int)$r["course_ti_week"],
                "start"     => $start,
                "end"       => $end,
                "place"     => $r["pla_pace_name"],
                "teacher"   => $r["tea_name"],
                "dates"     => [],
                "ti_ids"    => [],
                "group_key" => $gk
            ];
        }

        $groups[$gk]["dates"][]  = $r["course_ti_date"];
        $groups[$gk]["ti_ids"][] = (int)$r["course_ti_id"];
    }

    $weekName = ["", "一", "二", "三", "四", "五", "六", "日"];
    $result   = [];

    foreach ($groups as $gk => $g) {

        $dates = $g["dates"];
        sort($dates);
        if (!$dates) continue;

        $first = $dates[0];
        $last  = end($dates);
        $count = count($dates);

        $dateLabels = [];
        foreach ($dates as $idx => $d) {
            $w = $weekName[(int)date("N", strtotime($d))];
            $label = $idx === 0
                ? date("Y/m/d", strtotime($d))
                : date("m/d", strtotime($d));
            $dateLabels[] = "{$label}({$w})";
        }

        $result[] = [
            "cour_id"   => $g["cour_id"],
            "name"      => $g["name"],
            "period"    => date("Y/m/d", strtotime($first)) . " – " . date("Y/m/d", strtotime($last)),
            "weekday"   => "每週" . $weekName[$g["week"]],
            "count"     => $count,
            "time"      => substr($g["start"], 0, 5) . " – " . substr($g["end"], 0, 5),
            "place"     => $g["place"],
            "teacher"   => $g["teacher"],
            "dates"     => implode("、", $dateLabels),
            "group_key" => $g["group_key"]
        ];
    }

    echo json_encode($result);
}
