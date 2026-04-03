<?php
header('Content-Type: application/json');
require_once('db_connect.php');
$conn->set_charset("utf8");

// 檢查連線
if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "資料庫連線失敗：" . $conn->connect_error]));
}

// 確保請求是 POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die(json_encode(["success" => false, "message" => "無效的請求方式"]));
}

// 檢查是否有課程 ID
if (!isset($_POST["cour_id"]) || empty($_POST["cour_id"])) {
    die(json_encode(["success" => false, "message" => "缺少課程 ID"]));
}

$cour_id = intval($_POST["cour_id"]);

// 使用交易（transaction）確保資料一致性
$conn->begin_transaction();
try {
    // 刪除逐堂課
    $stmt1 = $conn->prepare("DELETE FROM course_sessions WHERE cour_id=?");
    $stmt1->bind_param("i", $cour_id);
    $stmt1->execute();
    $stmt1->close();

    // 刪除課程
    $stmt2 = $conn->prepare("DELETE FROM course WHERE cour_id=?");
    $stmt2->bind_param("i", $cour_id);
    $stmt2->execute();
    $stmt2->close();

    $conn->commit();
    echo json_encode(["success" => true, "message" => "課程及逐堂課刪除成功"]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(["success" => false, "message" => "刪除失敗：" . $e->getMessage()]);
}

$conn->close();
?>
