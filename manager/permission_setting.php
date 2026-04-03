<?php 
session_start();
require_once("db_config.php");
require_once("check_permission.php");
check_permission('manage_role_permissions');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>設定角色權限</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <style>
    .permission-container {
      max-height: 60vh;
      overflow-y: auto;
      border: 1px solid #e3edf9;
      border-radius: .75rem;
      padding: 1rem;
      background: linear-gradient(180deg, #ffffff 0%, #f3f8ff 100%);
      box-shadow: 0 8px 30px rgba(15,23,42,0.04);
    }
    .permission-item.hidden {
      display: none !important;
    }
    /* 強化勾選框可見性 */
    .permission-item .form-check-input {
      width: 1.25rem;
      height: 1.25rem;
      margin-right: 0.6rem;
      transform: translateY(-0.05rem) scale(1.05);
      border: 2px solid #6c757d;
      background-clip: padding-box;
      background-color: #fff;
      box-shadow: none;
      accent-color: #0d6efd; /* modern browsers */
    }
    .permission-item .form-check-input:focus {
      outline: 2px solid rgba(13,110,253,0.18);
      outline-offset: 2px;
    }
    .permission-item .form-check-input:checked {
      box-shadow: 0 0 0 4px rgba(13,110,253,0.06) inset;
      border-color: #0d6efd;
    }
    .control-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
      justify-content: space-between;
    }
    .control-bar select,
    .control-bar input {
      flex: 1;
      min-width: 180px;
    }
    /* 提高權限項目文字可讀性 */
    .permission-item label {
      color: #212529; /* 深色字以增加對比 */
      font-weight: 600;
      margin-left: 0.1rem;
    }
    .permission-item { background: transparent; }
  </style>
</head>
<body class="p-4">
<?php include 'sidebar.php'; ?>
<div id="content">
  <?php include 'navbar.php'; ?>

  <div class="container mt-4">
    <h2 class="mb-4 fw-bold">設定角色功能權限</h2>

    <!-- 表單 -->
    <form method="POST" action="update_permissions.php" id="permissionForm">
      
      <!-- 上方控制列：角色 + 搜尋 + 全選 -->
      <div class="control-bar mb-3">
        <!-- 選擇角色 -->
        <select name="role_id" id="role_id" class="form-select" required>
          <option value="">請選擇角色</option>
          <?php
          $roles = $conn->query("SELECT * FROM roles");
          while($r = $roles->fetch_assoc()):
          ?>
            <option value="<?= $r['role_id'] ?>"><?= htmlspecialchars($r['role_name']) ?></option>
          <?php endwhile; ?>
        </select>

        <!-- 搜尋框 -->
        <input type="text" id="searchBox" class="form-control" placeholder="🔍 搜尋權限名稱...">

        <!-- 一鍵全選 -->
        <button type="button" id="selectAllBtn" class="btn btn-outline-primary">
          <i class="fa-solid fa-check-double"></i> 全選
        </button>
      </div>

      <!-- 權限清單 -->
      <div class="permission-container">
        <div class="row row-cols-2 row-cols-md-3 g-2" id="permissionList">
          <?php
          $permissions = $conn->query("SELECT * FROM permissions ORDER BY permission_id ASC");
          while($p = $permissions->fetch_assoc()):
          ?>
            <div class="col form-check permission-item">
              <input type="checkbox" class="form-check-input permission-checkbox" 
                     name="permissions[]" value="<?= $p['permission_id'] ?>" 
                     id="perm<?= $p['permission_id'] ?>">
              <label class="form-check-label" for="perm<?= $p['permission_id'] ?>">
                <?= htmlspecialchars($p['permission_name']) ?>
              </label>
            </div>
          <?php endwhile; ?>
        </div>
      </div>

      <button type="submit" class="btn btn-success mt-4">儲存權限設定</button>
    </form>
  </div>

  <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
document.addEventListener("DOMContentLoaded", () => {

  // ✅ 一鍵全選 / 取消全選
  const selectAllBtn = document.getElementById('selectAllBtn');
  const searchBox = document.getElementById('searchBox');
  const roleSelect = document.getElementById('role_id');

  if (selectAllBtn) {
    selectAllBtn.addEventListener('click', function() {
      const checkboxes = document.querySelectorAll('.permission-checkbox');
      const allChecked = Array.from(checkboxes).every(cb => cb.checked);
      checkboxes.forEach(cb => cb.checked = !allChecked);
      this.innerHTML = allChecked 
        ? '<i class="fa-solid fa-check-double"></i> 全選'
        : '<i class="fa-solid fa-xmark"></i> 取消全選';
    });
  }

  // ✅ 搜尋權限名稱
  if (searchBox) {
    searchBox.addEventListener('input', function() {
      const keyword = this.value.toLowerCase().trim();
      document.querySelectorAll('.permission-item').forEach(item => {
        const text = item.querySelector('label').innerText.toLowerCase();
        item.classList.toggle('hidden', !text.includes(keyword));
      });
    });
  }

  // ✅ 當選擇角色時，自動載入該角色權限
  if (roleSelect) {
    roleSelect.addEventListener('change', function() {
      const roleId = this.value;
      const checkboxes = document.querySelectorAll('.permission-checkbox');
      checkboxes.forEach(cb => cb.checked = false);

      if (!roleId) return;

      fetch(`get_role_permissions.php?role_id=${roleId}`)
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            data.permissions.forEach(pid => {
              const box = document.querySelector(`.permission-checkbox[value="${pid}"]`);
              if (box) box.checked = true;
            });
          } else {
            Swal.fire({
              icon: 'error',
              title: '載入失敗',
              text: data.message || '無法取得角色權限資料'
            });
          }
        })
        .catch(err => {
          Swal.fire({
            icon: 'error',
            title: '伺服器錯誤',
            text: err.message
          });
        });
    });
  }

});
</script>

</body>
</html>
