<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once('db_connect.php');

// 確認連線物件存在而且是開啟狀態
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("資料庫連線尚未建立");
}

$conn->set_charset("utf8");

// 查詢是否有 ref_state = 1 的處理中資料
$pending_refunds = false;
if ($result = $conn->query("SELECT COUNT(*) AS cnt FROM refund_request WHERE ref_state = 1")) {
    $row = $result->fetch_assoc();
    $pending_refunds = ($row['cnt'] ?? 0) > 0;
    $result->free();
}

// 權限變數
$perms = $_SESSION['permissions'] ?? [];
?>

<link rel="stylesheet" href="p.css">
<aside class="sidebar text-white d-flex flex-column p-3">
    <h2 class="text-center fw-bold">⚙️ 管理者後台</h2>
    <hr class="border-light">
    <ul class="nav flex-column">
        <a href="dashboard.php" class="nav-link">
            <i class="fas fa-tachometer-alt"></i> 後台首頁
        </a>

        <a href="profile.php" class="nav-link">
            <i class="fa-solid fa-user-gear"></i> 個人帳號管理
        </a>

        <?php if (in_array('manage_attendance', $perms)) : ?>
            <a href="attendance_managment.php" class="nav-link">
                <i class="fas fa-clock"></i> 簽到/簽退
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_permissions', $perms)) : ?>
            <a href="permissions.php" class="nav-link">
                <i class="fas fa-user-shield"></i> 權限管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_coupons', $perms)) : ?>
            <a href="coupons.php" class="nav-link">
                <i class="fas fa-ticket-alt"></i> 優惠券管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_points', $perms)) : ?>
            <a href="points.php" class="nav-link">
                <i class="fa-solid fa-coins"></i> 點數管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_places', $perms)) : ?>
            <a href="place.php" class="nav-link">
                <i class="fas fa-map-marker-alt"></i> 地點管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_courses', $perms)) : ?>
            <a href="course.php" class="nav-link">
                <i class="fas fa-chalkboard"></i> 課程管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_payments', $perms)) : ?>
            <a href="payment_management.php" class="nav-link">
                <i class="fas fa-credit-card"></i> 繳費管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_refunds', $perms)) : ?>
            <li class="nav-item position-relative">
                <a class="nav-link d-flex align-items-center" href="refund_requests.php">
                    <span class="position-relative me-2">
                        <i class="fas fa-receipt"></i>
                        <?php if ($pending_refunds): ?>
                            <span class="position-absolute bg-danger border border-light rounded-circle"
                                style="top: -2px; left: 100px; width: 8px; height: 8px; z-index: 1;"></span>
                        <?php endif; ?>
                    </span>
                    退費申請
                </a>
            </li>
        <?php endif; ?>

        <?php if (in_array('approve_resources', $perms)) : ?>
            <a href="resource_approval.php" class="nav-link">
                <i class="fas fa-tools"></i> 地點及設備審核
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_equipment', $perms)) : ?>
            <a href="equipment_management.php" class="nav-link">
                <i class="fas fa-cogs"></i> 設備管理
            </a>
        <?php endif; ?>

        <?php if (in_array('manage_teacher_data', $perms)) : ?>
            <a href="teachers_data.php" class="nav-link">
                <i class="fas fa-chalkboard-teacher"></i> 資料管理
            </a>
        <?php endif; ?>

        <?php if (in_array('view_reports', $perms)) : ?>
            <a href="reports.php" class="nav-link">
                <i class="fas fa-chart-bar"></i> 報表管理
            </a>
        <?php endif; ?>

    </ul>
</aside>
