<?php
require_once("db_config.php");

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["man_id"])) {
    $man_id = intval($_POST["man_id"]);

    session_start();
    if (isset($_SESSION['man_id']) && $_SESSION['man_id'] == $man_id) {
        echo "<script>alert('無法刪除目前登入的帳號！'); history.back();</script>";
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM manager WHERE man_id = ?");
    $stmt->bind_param("i", $man_id);
    if ($stmt->execute()) {
        echo "<script>alert('帳號已刪除！'); window.location.href='assign_role.php';</script>";
    } else {
        echo "<script>alert('刪除失敗，請再試一次。'); history.back();</script>";
    }
    $stmt->close();
}
?>
