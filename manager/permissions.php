<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_permissions');
?>


<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>權限管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">

  <style>
    /* 讓卡片整排置中 */
    .permission-row {
      justify-content: center !important;
    }

    .permission-container {
      padding: 2rem;
    }

    /* 卡片本體 */
    .permission-card {
      text-align: center;              /* 文字置中 */
      padding: 2rem;
      border: 1px solid #ddd;
      border-radius: 0.5rem;
      transition: 0.3s;
      background-color: #fff;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
      height: 100%;                    /* 使卡片等高 */
      display: flex;                   /* 置中卡片內所有內容 */
      flex-direction: column;
      justify-content: center;
      align-items: center;
    }

    .permission-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .permission-card i {
      font-size: 2.2rem;
      color: #0d6efd;
      margin-bottom: 1rem;
    }

    .permission-card h5 {
      margin-bottom: 0.75rem;
      font-weight: 600;
    }

    .permission-card p {
      margin: 0;
      color: #555;
    }
  </style>

</head>

<body>

  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <div class="permission-container">
      <h2 class="mb-4 text-center"><i class="fas fa-user-shield"></i>權限管理</h2>

      <!-- 讓 row 置中 -->
      <div class="row g-4 permission-row">

        <!-- 角色列表卡片 -->
        <?php if (in_array('view_role_list', $_SESSION['permissions'] ?? [])) : ?>
          <div class="col-md-4 d-flex">
            <a href="role_list.php" class="text-decoration-none text-dark w-100">
              <div class="permission-card">
                <i class="fas fa-user-tag"></i>
                <h5>角色設定管理</h5>
                <p>查看並管理角色清單（新增/刪除、角色相關設定）。</p>
              </div>
            </a>
          </div>
        <?php endif; ?>

        <!-- 指派角色卡片 -->
        <?php if (in_array('assign_roles', $_SESSION['permissions'] ?? [])) : ?>
          <div class="col-md-4 d-flex">
            <a href="assign_role.php" class="text-decoration-none text-dark w-100">
              <div class="permission-card">
                <i class="fas fa-user-plus"></i>
                <h5>管理者角色指派</h5>
                <p>將角色分配給管理者帳號並變更現有指派。</p>
              </div>
            </a>
          </div>
        <?php endif; ?>

        <!-- 設定權限卡片 -->
        <?php if (in_array('manage_role_permissions', $_SESSION['permissions'] ?? [])) : ?>
          <div class="col-md-4 d-flex">
            <a href="permission_setting.php" class="text-decoration-none text-dark w-100">
              <div class="permission-card">
                <i class="fas fa-cogs"></i>
                <h5>設定角色功能權限</h5>
                <p>設定每個角色擁有哪些系統功能權限。</p>
              </div>
            </a>
          </div>
        <?php endif; ?>

      </div>
    </div>

    <?php include 'footer.php'; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
