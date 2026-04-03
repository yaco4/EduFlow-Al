<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("db_config.php");
require_once("check_permission.php");
check_permission('manage_role_permissions');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $role_id = intval($_POST['role_id']);
    $permissions = $_POST['permissions'] ?? [];

    if ($role_id <= 0) {
        die("<script>alert('角色 ID 無效');history.back();</script>");
    }

    // ✅ 真正依照你的資料庫修正後的主從對照表
    $main_map = [
        // 權限控制
        'view_role_list' => 'manage_permissions',
        'assign_roles' => 'manage_permissions',
        'manage_role_permissions' => 'manage_permissions',

        // 資料管理
        'manage_teacher_list' => 'manage_teacher_data',
        'manage_student_data' => 'manage_teacher_data',
        'manage_member_data'  => 'manage_teacher_data',

        // 報表管理
        'view_classroom_usage' => 'view_reports',
        'view_course_income'   => 'view_reports',
        'view_teacher_value'   => 'view_reports',
    ];

    // ✅ 從資料庫撈出所有權限
    $perm_map = [];        
    $perm_id_to_key = [];  
    $res = $conn->query("SELECT permission_id, permission_key FROM permissions");
    while ($r = $res->fetch_assoc()) {
        $perm_map[$r['permission_key']] = $r['permission_id'];
        $perm_id_to_key[$r['permission_id']] = $r['permission_key'];
    }

    // ✅ 把勾選的 id 轉成 key
    $checked_keys = [];
    foreach ($permissions as $pid) {
        if (isset($perm_id_to_key[$pid])) {
            $checked_keys[] = $perm_id_to_key[$pid];
        }
    }

    // ✅ 根據子功能自動補上主功能
    foreach ($checked_keys as $key) {
        if (isset($main_map[$key])) {
            $main_key = $main_map[$key];
            if (isset($perm_map[$main_key])) {
                $permissions[] = $perm_map[$main_key]; // 補主權限 ID
            }
        }
    }

    // ✅ 清空舊資料
    $stmt = $conn->prepare("DELETE FROM role_permissions WHERE role_id = ?");
    $stmt->bind_param("i", $role_id);
    $stmt->execute();

    // ✅ 寫入新資料
    $insert = $conn->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
    foreach (array_unique($permissions) as $pid) {
        $pid = intval($pid);
        $insert->bind_param("ii", $role_id, $pid);
        $insert->execute();
    }

    // ✅ 更新 session 權限
    if (isset($_SESSION['role_id']) && $_SESSION['role_id'] == $role_id) {
        $_SESSION['permissions'] = [];
        $sql = "SELECT p.permission_key 
                FROM role_permissions rp 
                JOIN permissions p ON rp.permission_id = p.permission_id 
                WHERE rp.role_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $role_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $_SESSION['permissions'][] = $row['permission_key'];
        }
    }

    // ✅ SweetAlert 提示
        // ✅ SweetAlert 提示（完整 HTML 格式）
    echo <<<HTML
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>權限更新成功</title>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<script>
document.addEventListener('DOMContentLoaded', () => {
  Swal.fire({
    icon: 'success',
    title: '權限更新成功',
    text: '系統已自動補齊主功能權限。',
    confirmButtonText: '返回',
    allowOutsideClick: false,
    allowEscapeKey: false
  }).then(() => {
    window.location.href = 'permission_setting.php?role_id={$role_id}';
  });
});
</script>
</body>
</html>
HTML;
    exit;
} // ✅ 關閉 if ($_SERVER['REQUEST_METHOD'] === 'POST')
?>

