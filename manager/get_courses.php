<?php
require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");

$result = $mysqli->query("SELECT cour_id, cour_name FROM course ORDER BY cour_name ASC");
$courses = [];
while ($row = $result->fetch_assoc()) {
  $courses[] = $row;
}
echo json_encode($courses);
?>
