<?php
require_once("db_config.php");
header('Content-Type: application/json; charset=utf-8');

$role_id = intval($_GET['role_id'] ?? 0);
if ($role_id <= 0) {
    echo json_encode(['success' => false, 'message' => '角色 ID 無效']);
    exit;
}

$sql = "SELECT permission_id FROM role_permissions WHERE role_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $role_id);
$stmt->execute();
$result = $stmt->get_result();

$permissions = [];
while ($row = $result->fetch_assoc()) {
    $permissions[] = intval($row['permission_id']);
}

echo json_encode(['success' => true, 'permissions' => $permissions]);
exit;
?>
