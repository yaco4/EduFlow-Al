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
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>功能選單</title>
    <link rel="stylesheet" href="d.css"> <!-- 引入 CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    
</head>
<body>
    <div class="dashboard-container">
    <?php if (!empty($login_success)): ?>

<p style="color: white; text-align: center;"><?= htmlspecialchars($login_success) ?></p>

<?php endif; ?>

        <h1>老師功能選單</h1>
        <div class="card-container">

    <a href="dashboard.php" class="card">
        <i class="fas fa-home"></i>
        <h3>首頁</h3>
    </a>

    <a href="camera_capture.php" class="card">
<i class="fas fa-camera"></i>
        <h3>課堂攝影</h3>
    </a>

    <a href="teacher_attendance.php" class="card">
        <i class="fas fa-clipboard"></i>
        <h3>簽到/簽退</h3>
    </a>

    <a href="students.php" class="card">
        <i class="fas fa-user-graduate"></i>
        <h3>學生名單</h3>
    </a>

    <a href="attendance.php" class="card">
        <i class="fas fa-clipboard-list"></i>
        <h3>學生簽到紀錄</h3>
    </a>

    <a href="schedule.php" class="card">
        <i class="fas fa-calendar-alt"></i>
        <h3>排課管理</h3>
    </a>

    <a href="teacher_courses_res.php" class="card">
        <i class="fas fa-poll"></i>
        <h3>課程問卷</h3>
    </a>

    <a href="teaching_records.php" class="card">
        <i class="fas fa-clipboard-check"></i>
        <h3>授課紀錄</h3>
    </a>

    <a href="location_and_equipment .php" class="card">
        <i class="fas fa-tools"></i>
        <h3>地點及設備申請</h3>
    </a>

    <a href="account_management.php" class="card">
        <i class="fas fa-users-cog"></i>
        <h3>帳戶管理</h3>
    </a>

    <a href="review_change_requests.php" class="card">
        <i class="fas fa-exchange-alt"></i>
        <h3>換課管理</h3>
    </a>

    <a href="course_planning_system.php" class="card">
        <i class="fas fa-book-open"></i>
        <h3>課程簡介</h3>
    </a>

    <a href="teacher_audit.php" class="card">
        <i class="fas fa-file-invoice-dollar"></i>
        <h3>課前評估</h3>
    </a>

    <a href="logout.php" class="card logout">
        <i class="fas fa-sign-out-alt"></i>
        <h3>登出</h3>
    </a>

</div>

           
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
