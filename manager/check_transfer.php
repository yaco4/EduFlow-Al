<?php
ini_set('display_errors',1);
ini_set('display_startup_errors',1);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
require_once('db_connect.php');

$mysqli = $conn;

$out = [];
$q = $mysqli->query("
  SELECT tra_id, tra_name, tra_amount, tra_time, tra_created_at
  FROM transfer
  ORDER BY tra_time DESC
  LIMIT 100
");

while ($t = $q->fetch_assoc()) {
  $traId   = (int)$t['tra_id'];
  $rawName = (string)$t['tra_name'];
  // 去空白（含全形空白）
  $name = preg_replace('/[\s\x{3000}]+/u', '', trim($rawName));
  $amount = (int)$t['tra_amount'];
  // 用「傳送時間」，若沒值才用 created_at
  $sendAt = $t['tra_time'] ?: $t['tra_created_at'];

  // ※ 若你的家長姓名在 member_order_records 而不是 member 表，改掉下面的 JOIN 即可
  $sql = "
    SELECT mor.mem_ord_id, mor.mem_ord_datetime, mor.mem_ord_finalamount,
           mor.mem_ord_state, mor.mem_result, mor.mem_ord_pay,
           m.mem_parent_name
    FROM member_order_records mor
    JOIN member m ON m.mem_id = mor.mem_id
    WHERE REPLACE(REPLACE(REPLACE(m.mem_parent_name,' ',''),CHAR(13),''),CHAR(10),'') = ?
      AND mor.mem_ord_finalamount = ?
      AND mor.mem_ord_datetime <= ?
      AND mor.mem_result = 1           -- ✅ 審核通過 (tinyint)
      AND mor.mem_ord_state = 1        -- 未繳費才核對
      AND mor.mem_ord_pay = 0          -- 轉帳
    ORDER BY mor.mem_ord_datetime DESC
    LIMIT 1
  ";
  $st = $mysqli->prepare($sql);
  $st->bind_param('sis', $name, $amount, $sendAt);
  $st->execute();
  $res = $st->get_result();
  $row = $res->fetch_assoc();
  $st->close();

  if ($row) {
    $upd = $mysqli->prepare("
      UPDATE member_order_records
      SET mem_ord_state = 0,
          mem_ord_approved_at = NOW(),
          mem_ord_note = CONCAT(IFNULL(mem_ord_note,''),' | auto-match tra#',?)
      WHERE mem_ord_id = ? AND mem_ord_state = 1
      LIMIT 1
    ");
    $upd->bind_param('is', $traId, $row['mem_ord_id']);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();

    $out[] = [
      'transfer'  => ['id'=>$traId,'name'=>$rawName,'amount'=>$amount,'time'=>$sendAt],
      'matched_order' => $row,
      'updated'   => $affected
    ];
  } else {
    $out[] = [
      'transfer' => ['id'=>$traId,'name'=>$rawName,'amount'=>$amount,'time'=>$sendAt],
      'matched_order' => null
    ];
  }
}

echo json_encode(['status'=>'ok','result'=>$out], JSON_UNESCAPED_UNICODE);
