<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('view_role_list');
require_once("db_config.php");

// === 新增角色 ===
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["role_name"])) {
    $role_name = trim($_POST["role_name"]);

    if (!empty($role_name)) {
        // 新增角色
        $stmt = $conn->prepare("INSERT INTO roles (role_name) VALUES (?)");
        $stmt->bind_param("s", $role_name);
        $stmt->execute();
        $new_role_id = $conn->insert_id;
        $stmt->close();

        // 建立帳號
        $account = "admin" . str_pad($new_role_id, 2, "0", STR_PAD_LEFT);
        $default_password = password_hash("123456", PASSWORD_DEFAULT);
        $default_name = "新管理者" . $new_role_id;

        // 自動綁定角色
        $stmt2 = $conn->prepare("
            INSERT INTO manager (
                man_name,
                man_class,
                man_account_number,
                man_password,
                man_account_locked,
                man_number_of_errors,
                man_state,
                role_id
            )
            VALUES (?, 0, ?, ?, 0, 0, 0, ?)
        ");
        $stmt2->bind_param("sssi", $default_name, $account, $default_password, $new_role_id);
        $stmt2->execute();
        $stmt2->close();

        echo "<script>
            alert('角色「{$role_name}」新增成功！\\n已建立帳號：{$account} (密碼:123456) 並自動綁定該角色。');
            window.location.href='role_list.php';
        </script>";
        exit;
    } else {
        echo "<script>alert('角色名稱不能為空！'); history.back();</script>";
        exit;
    }
}

// === 讀取角色 ===
// 使用專用變數名稱，避免被 sidebar.php / navbar.php 蓋掉
$sql_roles   = "SELECT * FROM roles ORDER BY role_id ASC";
$roleResult  = $conn->query($sql_roles);
if (!$roleResult) {
    die("查詢角色列表失敗：" . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>角色管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
</head>

<body class="p-4">
  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <div class="container mt-4">
      <h2 class="mb-3">角色設定管理</h2>

      <div class="alert alert-info">
        <i class="fa-solid fa-circle-info"></i> 新增角色後，系統會自動建立管理者帳號並綁定該角色。<br>
        帳號格式：<code>admin角色ID</code>，預設密碼：<code>123456</code>。
      </div>

      <!-- 搜尋與新增（放在說明下方） -->
      <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
        <div class="input-group" style="min-width:220px; max-width:420px; flex:1;">
          <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
          <input type="text" id="roleSearch" class="form-control" placeholder="搜尋角色 ID 或名稱...">
        </div>

        <form method="POST" class="d-flex" style="min-width:260px; max-width:420px;">
          <input type="text" name="role_name" class="form-control me-2" placeholder="請輸入角色名稱" required>
          <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-plus"></i> 新增角色
          </button>
        </form>
      </div>

      <!-- 角色列表 -->
      <table id="rolesTable" class="table table-bordered align-middle">
        <thead class="table-light">
          <tr>
            <th>角色 ID</th>
            <th>角色名稱</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody>
          <?php while ($row = $roleResult->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($row['role_id']) ?></td>
              <td><?= htmlspecialchars($row['role_name']) ?></td>
              <td>
                <form action="delete_role.php" method="POST" onsubmit="return confirm('確定要刪除這個角色嗎？');">
                  <input type="hidden" name="role_id" value="<?= $row['role_id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">
                    <i class="fa-solid fa-trash"></i> 刪除
                  </button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>

    </div>
    <?php include 'footer.php'; ?>
  </div>

  <script>
  // 角色列表搜尋
  document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('roleSearch');
    if (!input) return;
    const rows = document.querySelectorAll('#rolesTable tbody tr');
    input.addEventListener('input', function() {
      const q = this.value.toLowerCase().trim();
      rows.forEach(r => {
        const id = r.querySelector('td:nth-child(1)')?.textContent.toLowerCase() || '';
        const name = r.querySelector('td:nth-child(2)')?.textContent.toLowerCase() || '';
        r.style.display = (id.includes(q) || name.includes(q)) ? '' : 'none';
      });
    });
  });
  </script>
</body>
</html>
