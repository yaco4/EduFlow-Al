<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_connect.php';
$conn->set_charset("utf8");

// 只取不重複的課程名稱
$result = $conn->query("SELECT DISTINCT cour_name FROM course");

$courses = [];

while ($row = $result->fetch_assoc()) {
  $courses[] = $row;
}

header('Content-Type: application/json');
echo json_encode($courses);
?>
