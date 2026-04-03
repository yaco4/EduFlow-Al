<?php
require_once("db_config.php");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $man_id = intval($_POST["man_id"]);
    $man_name = trim($_POST["man_name"]);
    $role_id = !empty($_POST["role_id"]) ? intval($_POST["role_id"]) : NULL;

    if ($man_id > 0 && !empty($man_name)) {
        $stmt = $conn->prepare("UPDATE manager SET man_name = ?, role_id = ? WHERE man_id = ?");
        $stmt->bind_param("sii", $man_name, $role_id, $man_id);
        $stmt->execute();
        $stmt->close();

        echo "<script>alert('資料更新成功！'); window.location.href='assign_role.php';</script>";
    } else {
        echo "<script>alert('資料不完整！'); history.back();</script>";
    }
}
?>
