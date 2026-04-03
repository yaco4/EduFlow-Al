<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once("check_permission.php");
check_permission('approve_resources');
require_once('db_connect.php');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = $conn;

// 取表單欄位
$name   = trim($_POST['name'] ?? '');
$code   = strtoupper(trim($_POST['code'] ?? ''));
$desc   = trim($_POST['desc'] ?? '');
$type   = $_POST['type'] ?? 'fixed';      // fixed | percent
$value  = (float)($_POST['value'] ?? 0);
$start  = $_POST['start'] ?? '';
$end    = $_POST['end'] ?? '';
$send   = $_POST['send_type'] ?? 'all';   // all | custom | no_course | course
$members = isset($_POST['members']) ? (array)$_POST['members'] : [];
$course_students = isset($_POST['course_students']) ? (array)$_POST['course_students'] : [];

// ===== 驗證 =====
if ($name==='' || $code==='' || $start==='' || $end==='') { echo "<script>alert('缺少必要欄位');history.back();</script>"; exit; }
if (strtotime($end) < time()) { echo "<script>alert('到期時間不能是過去的時間');history.back();</script>"; exit; }
if (strtotime($start) > strtotime($end)) { echo "<script>alert('起始時間不能晚於到期時間');history.back();</script>"; exit; }
if (!in_array($type,['fixed','percent'],true)) { echo "<script>alert('折扣類型不合法');history.back();</script>"; exit; }
if ($type==='percent' && ($value<=0 || $value>100)) { echo "<script>alert('百分比折扣需介於 0~100');history.back();</script>"; exit; }
if ($type==='fixed' && $value<=0) { echo "<script>alert('固定金額需大於 0');history.back();</script>"; exit; }

if ($send==='custom') {
  $members = array_values(array_unique(array_map(fn($v)=>(int)$v, $members)));
  if (!count($members)) { echo "<script>alert('請至少選擇 1 位指定會員');history.back();</script>"; exit; }
}

if ($send==='course') {
  $course_students = array_values(array_unique(array_map(fn($v)=>(int)$v, $course_students)));
  if (!count($course_students)) { echo "<script>alert('請至少選擇 1 位課程學生');history.back();</script>"; exit; }
}

// ===== 優惠碼不可重複 =====
$ck = $db->prepare("SELECT 1 FROM coupon WHERE coup_random_number=?");
$ck->bind_param("s",$code); $ck->execute();
if ($ck->get_result()->num_rows>0) {
  echo "<script>alert('系統產生的優惠碼已存在，請重新產生');history.back();</script>";
  exit;
}

try {
  $db->begin_transaction();

  // ===== 新增 coupon =====
  $ins = $db->prepare("
    INSERT INTO coupon
      (coup_name, coup_random_number, coup_description, coup_discount_type, coup_discount_value, coup_effective_time, coup_expiration_time)
    VALUES (?,?,?,?,?,?,?)
  ");
  $ins->bind_param("sssssss", $name,$code,$desc,$type,$value,$start,$end);
  $ins->execute();
  $coupId = $ins->insert_id;

  // ===== 建立收件人名單 =====
  $recipientIds = [];

  if ($send === 'all') {
    // 全部會員
    $rs = $db->query("SELECT mem_id FROM member WHERE mem_state != 1");
    while ($row = $rs->fetch_assoc()) $recipientIds[] = (int)$row['mem_id'];

  } elseif ($send === 'no_course') {
    // 未購課會員
    $sql = "
      SELECT m.mem_id
      FROM member m
      WHERE m.mem_state != 1
        AND NOT EXISTS ( SELECT 1 FROM member_course mc WHERE mc.mem_id = m.mem_id )
    ";
    $rs = $db->query($sql);
    while ($row = $rs->fetch_assoc()) $recipientIds[] = (int)$row['mem_id'];

  } elseif ($send === 'custom') {
    // 指定會員
    $recipientIds = $members;

  } elseif ($send === 'course') {
    // 課程學生
    $recipientIds = $course_students;
  }

  // ===== 寫入 coupon_usage =====
  if ($recipientIds) {
    $u = $db->prepare("
      INSERT INTO coupon_usage (mem_id, coup_id, usage_status)
      SELECT ?, ?, 0
      FROM DUAL
      WHERE NOT EXISTS (
        SELECT 1 FROM coupon_usage cu WHERE cu.coup_id = ? AND cu.mem_id = ?
      )
    ");
    foreach ($recipientIds as $mid) {
      $u->bind_param("iiii", $mid, $coupId, $coupId, $mid);
      $u->execute();
    }
  }

  // ===== 成功 =====
  $db->commit();
  $_SESSION['coupon_message'] = 'created';
  header("Location: coupons.php");
  exit;

} catch (Throwable $e) {
  $db->rollback();
  echo "<pre>新增失敗：" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</pre>";
  exit;
}
?>
