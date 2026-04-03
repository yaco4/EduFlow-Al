<?php
require_once("db_config.php");

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["role_id"])) {
    $role_id = intval($_POST["role_id"]);

    // 解除綁定
    $stmt1 = $conn->prepare("UPDATE manager SET role_id = NULL WHERE role_id = ?");
    $stmt1->bind_param("i", $role_id);
    $stmt1->execute();
    $stmt1->close();

    // 刪除角色
    $stmt2 = $conn->prepare("DELETE FROM roles WHERE role_id = ?");
    $stmt2->bind_param("i", $role_id);
    $stmt2->execute();
    $stmt2->close();

    echo "<script>alert('角色已刪除，相關帳號角色已解除綁定。'); window.location.href='role_list.php';</script>";
}
?>
