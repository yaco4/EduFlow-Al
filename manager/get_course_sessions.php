<?php
header("Content-Type: application/json; charset=UTF-8");
require_once('db_connect.php');
$conn->set_charset("utf8");
if($conn->connect_error) {
    die(json_encode(["success"=>false,"message"=>"資料庫連線失敗"]));
}

// 取得課程 ID
$cour_id = intval($_GET['cour_id'] ?? 0);

$sql = "SELECT cs.*, c.cour_name 
        FROM course_sessions cs 
        JOIN course c ON cs.cour_id = c.cour_id";
if($cour_id) $sql .= " WHERE cs.cour_id = $cour_id";

$res = $conn->query($sql);
if(!$res) {
    echo json_encode(["success"=>false,"message"=>"SQL 錯誤: ".$conn->error]);
    exit;
}

$sessions = [];
while($row = $res->fetch_assoc()) {
    $sessions[] = $row;
}

echo json_encode(["success"=>true,"sessions"=>$sessions]);
$conn->close();
