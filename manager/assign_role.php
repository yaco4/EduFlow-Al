<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('assign_roles');
require_once("db_connect.php");

// 撈取管理者與角色
$managers = $conn->query("
    SELECT m.man_id, m.man_name, m.man_account_number, m.role_id, r.role_name
    FROM manager m
    LEFT JOIN roles r ON m.role_id = r.role_id
    ORDER BY m.man_id ASC
");

$roles = $conn->query("SELECT * FROM roles ORDER BY role_id ASC");
$role_options = [];
while ($r = $roles->fetch_assoc()) {
    $role_options[$r['role_id']] = $r['role_name'];
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>角色指派管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <style>
    td.action-cell {
      text-align: center;
      vertical-align: middle;
    }
    td.action-cell form,
    td.action-cell button {
      display: inline-block;
      margin: 2px;
    }
  </style>
</head>

<body class="p-4">
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <div class="container mt-4">
    <h2 class="mb-4">管理者角色指派</h2>

    <!-- 搜尋框 -->
    <div class="mb-3 d-flex justify-content-between align-items-center">
      <div class="input-group w-50">
        <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
        <input type="text" id="searchInput" class="form-control" placeholder="搜尋帳號或姓名...">
      </div>
    </div>


    <table class="table table-bordered align-middle" id="managerTable">
      <thead class="table-light text-center">
        <tr>
          <th style="width: 8%">ID</th>
          <th style="width: 15%">帳號</th>
          <th style="width: 20%">姓名</th>
          <th style="width: 20%">目前角色</th>
          <th style="width: 25%">變更角色</th>
          <th style="width: 12%">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php while ($m = $managers->fetch_assoc()): ?>
        <tr>
          <td class="text-center"><?= $m['man_id'] ?></td>
          <td class="man-account"><?= htmlspecialchars($m['man_account_number']) ?></td>
          <td class="man-name">
            <form action="update_role.php" method="POST" class="d-flex">
              <input type="text" name="man_name" class="form-control me-2"
                     value="<?= htmlspecialchars($m['man_name']) ?>" required>
          </td>
          <td class="current-role"><?= htmlspecialchars($m['role_name'] ?? '尚未指派') ?></td>
          <td>
              <select name="role_id" class="form-select">
                <option value="">請選擇角色</option>
                <?php foreach ($role_options as $rid => $rname): ?>
                  <option value="<?= $rid ?>" <?= ($m['role_id'] == $rid) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($rname) ?>
                  </option>
                <?php endforeach; ?>
              </select>
          </td>
          <td class="action-cell">
              <input type="hidden" name="man_id" value="<?= $m['man_id'] ?>">
              <button type="submit" class="btn btn-primary btn-sm" title="儲存">
                <i class="fa-solid fa-floppy-disk"></i>
              </button>
            </form>

            <!-- 刪除帳號 -->
            <form action="delete_manager.php" method="POST" 
                  onsubmit="return confirm('確定要刪除此帳號嗎？此操作無法復原！');" style="display:inline-block;">
              <input type="hidden" name="man_id" value="<?= $m['man_id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm" title="刪除帳號">
                <i class="fa-solid fa-trash"></i>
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


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>

// 即時搜尋功能
const searchInput = document.getElementById("searchInput");
const rows = document.querySelectorAll("#managerTable tbody tr");

searchInput.addEventListener("input", function() {
  const query = this.value.toLowerCase().trim();
  rows.forEach(row => {
    const name = row.querySelector(".man-name input")?.value.toLowerCase() || "";
    const account = row.querySelector(".man-account")?.textContent.toLowerCase() || "";
    const role = row.querySelector(".current-role")?.textContent.toLowerCase() || "";
    row.style.display = (name.includes(query) || account.includes(query) || role.includes(query)) ? "" : "none";
  });
});
</script>
</body>
</html>
