<?php
// 檢查 session 狀態
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>

<link rel="stylesheet" href="p.css">

<!-- Bootstrap 導覽列 -->
<nav class="navbar navbar-expand-lg px-3">
    <div class="container-fluid">

        <!-- 響應式按鈕 -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- 導覽列內容 -->
        <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
            <ul class="navbar-nav align-items-center">
                <?php if (isset($_SESSION['username'])): ?>
                    <li class="nav-item me-3">
                        <span class="navbar-text text-black">
                            Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>!
                        </span>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a href="logout.php" class="btn btn-danger px-3">
                        <i class="fas fa-sign-out-alt"></i> 登出
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>