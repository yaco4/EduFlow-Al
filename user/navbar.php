<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/settings.php'; // 讀取共用設定

$SITE_NAME = get_setting('site_name', '網站名稱');

$is_logged_in = isset($_SESSION["login"]);
$user_name = $is_logged_in ? ($_SESSION["login"]["mem_student_name"] ?? '使用者') : '';

// 自動判斷是否為首頁，支援任何層級
$is_home = strpos($_SERVER['SCRIPT_NAME'], 'index.php') !== false;
$navbar_class = $is_home ? 'navbar-transparent' : 'navbar-colored';

$home_link = $is_logged_in ? 'after_login.php#hero' : 'index.php#hero';
$about_link = $is_logged_in ? 'after_login.php#about' : 'index.php#about';
$features_link = $is_logged_in ? 'after_login.php#features' : 'index.php#features';
$coach_link = $is_logged_in ? 'after_login.php#coach-section' : 'index.php#coach-section';
$contact_link = $is_logged_in ? 'after_login.php#contact-section' : 'index.php#contact-section';
?>
<link rel="stylesheet" href="style.css">

<nav class="navbar navbar-expand-lg fixed-top <?= $navbar_class ?>" id="mainNavbar">
  <div class="container">
    <a class="navbar-brand" href="<?= $home_link ?>"><?= htmlspecialchars($SITE_NAME) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto align-items-center">
        <li class="nav-item">
          <a class="nav-link d-flex align-items-center" href="voice.php">
            <i class="bi bi-mic me-1"></i> 語音購物
          </a>
        </li>
        <li class="nav-item"><a class="nav-link" href="<?= $home_link ?>">首頁</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $about_link ?>">關於我們</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $features_link ?>">課程介紹</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $coach_link ?>">老師介紹</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $contact_link ?>">聯絡我們</a></li>

        <!-- 購物車 -->
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" id="cartDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            NT$<span id="totalPrice">0</span> <i class="bi bi-cart"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end" id="cartItems">
            <li><span class="dropdown-item">購物車內沒有商品</span></li>
            <li><button class="btn btn-secondary w-100 mt-2" onclick="showCheckoutModal()">結帳</button></li>
          </ul>
        </li>

        <!-- 使用者區塊 -->
        <?php if ($is_logged_in): ?>
          <li class="nav-item">
            <span class="nav-link">您好，<?= htmlspecialchars($user_name) ?> <i class="bi bi-person"></i></span>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="index_out.php"><i class="bi bi-box-arrow-right"></i> 登出</a>
          </li>
        <?php else: ?>
          <li class="nav-item">
            <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#loginModal">
              登入/註冊 <i class="bi bi-person"></i>
            </a>
          </li>
        <?php endif; ?>

        <!-- 功能選單 -->
        <li class="nav-item dropdown">
          <a class="nav-link" href="#" id="menuDropdown" role="button" data-bs-toggle="dropdown">
            <i class="bi bi-list fs-4"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="menuDropdown">
            <?php if ($is_logged_in): ?>
              <a class="dropdown-item" href="profile.php">個人檔案</a>
              <a class="dropdown-item" href="my_courses.php">我的課程</a>
              <a class="dropdown-item" href="my_points.php">我的點數</a>
              <a class="dropdown-item" href="my_coupons.php">我的優惠券</a>
              <a class="dropdown-item" href="my_orders.php">我的訂單</a>

              <a class="dropdown-item" href="leave_application.php">請假申請</a>
              <a class="dropdown-item" href="attendance_record.php">到課紀錄</a>
            <?php else: ?>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">個人檔案</a>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">我的課程</a>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">我的點數</a>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">我的優惠券</a>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">我的訂單</a>

              <a class="dropdown-item" href="#" onclick="showLoginAlert()">請假申請</a>
              <a class="dropdown-item" href="#" onclick="showLoginAlert()">到課紀錄</a>
            <?php endif; ?>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>

<?php include 'navbar_modal.php'; ?>
<!-- 保險：載入密碼切換修復腳本，涵蓋非 index.php 頁面 -->
<script src="/0928-1/user/password_toggle_fix.js"></script>