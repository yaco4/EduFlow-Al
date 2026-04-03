<?php
require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");

$cour_id = $_GET['cour_id'] ?? '';
if (!$cour_id) {
  echo json_encode([]);
  exit;
}

$stmt = $mysqli->prepare("
  SELECT m.mem_id, m.mem_student_name
  FROM member_course mc
  JOIN member m ON mc.mem_id = m.mem_id
  WHERE mc.cour_id = ?
");
$stmt->bind_param("i", $cour_id);
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
  $students[] = $row;
}
echo json_encode($students);
?>
