<?php
require_once("db_connect.php");

if (isset($_POST['role_name'])) {
    $role_name = trim($_POST['role_name']);

    if ($role_name !== '') {
        $stmt = $conn->prepare("INSERT INTO roles (role_name) VALUES (?)");
        $stmt->bind_param("s", $role_name);
        $stmt->execute();
    }
}

header("Location: role_list.php");
exit;
