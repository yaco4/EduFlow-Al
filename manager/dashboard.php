<?php 
session_start();

// 確保使用者已登入
if (!isset($_SESSION["username"])) {
    header("Location: login.php");
    exit();
}

// 顯示一次性的登入成功訊息
$login_success = $_SESSION["login_success"] ?? '';
unset($_SESSION["login_success"]);
$permissions = $_SESSION["permissions"] ?? [];
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>功能選單</title>
    <link rel="stylesheet" href="d.css"> <!-- 引入自訂 CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>

<body>
<div class="dashboard-container">
    <?php if (!empty($login_success)): ?>
        <p style="color: white; text-align: center;"><?= htmlspecialchars($login_success) ?></p>
    <?php endif; ?>

    <h1>管理者功能選單</h1>
    <div class="card-container">

        <a href="profile.php" class="card">
            <i class="fa-solid fa-user-gear"></i>
            <h2>個人帳號管理</h2>
        </a>

        <?php if (in_array('manage_attendance', $permissions)) : ?>
            <a href="attendance_managment.php" class="card">
                <i class="fas fa-clock"></i>
                <h2>簽到/簽退</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_permissions', $permissions)) : ?>
            <a href="permissions.php" class="card">
                <i class="fas fa-user-shield"></i>
                <h2>權限管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_coupons', $permissions)) : ?>
            <a href="coupons.php" class="card">
                <i class="fas fa-ticket-alt"></i>
                <h2>優惠券管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_points', $permissions)) : ?>
            <a href="points.php" class="card">
                <i class="fa-solid fa-coins"></i>
                <h2>點數管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_places', $permissions)) : ?>
            <a href="place.php" class="card">
                <i class="fas fa-map-marker-alt"></i>
                <h2>地點管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_courses', $permissions)) : ?>
            <a href="course.php" class="card">
                <i class="fas fa-chalkboard"></i>
                <h2>課程管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_payments', $permissions)) : ?>
            <a href="payment_management.php" class="card">
                <i class="fas fa-credit-card"></i>
                <h2>繳費管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_refunds', $permissions)) : ?>
            <a href="refund_requests.php" class="card">
                <i class="fas fa-receipt"></i>
                <h2>退費申請</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('approve_resources', $permissions)) : ?>
            <a href="resource_approval.php" class="card">
                <i class="fas fa-tools"></i>
                <h2>地點設備審核</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_equipment', $permissions)) : ?>
            <a href="equipment_management.php" class="card">
                <i class="fas fa-cogs"></i>
                <h2>設備管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_teacher_data', $permissions)) : ?>
            <a href="teachers_data.php" class="card">
                <i class="fas fa-chalkboard-teacher"></i>
                <h2>資料管理</h2>
            </a>
        <?php endif; ?>

        <?php if (in_array('view_reports', $permissions)) : ?>
            <a href="reports.php" class="card">
                <i class="fas fa-chart-bar"></i>
                <h2>報表管理</h2>
            </a>
        <?php endif; ?>

        <!-- 登出按鈕永遠顯示 -->
        <a href="logout.php" class="card logout">
            <i class="fas fa-sign-out-alt"></i>
            <h3>登出</h3>
        </a>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
