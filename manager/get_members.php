<?php
require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");

$result = $mysqli->query("SELECT mem_id, mem_student_name FROM member WHERE mem_state != 1 ORDER BY mem_student_name ASC");

$data = [];
while ($row = $result->fetch_assoc()) {
  $data[] = $row;
}
header('Content-Type: application/json');
echo json_encode($data);
?>
