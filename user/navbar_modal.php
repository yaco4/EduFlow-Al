<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* 统一由 ngrok_config.php 管理網址 */
require_once __DIR__ . '/ngrok_config.php';

/* ===== LINE Developers 設定 ===== */
$client_id = "2007977882";

/* 由 ngrok_config.php 產生完整回呼網址（自動切換 NGROK / LOCAL） */
$redirect_uri = ngrok_url(BASE_0928 . '/user/line_callback.php');

/* 產生 state (防止 CSRF 攻擊) */
$state_token = bin2hex(random_bytes(8));
$_SESSION['oauth_state'] = $state_token;

/* scope */
$scope = "openid profile";

/* 組合 LINE 授權網址 */
$auth_url = "https://access.line.me/oauth2/v2.1/authorize?" . http_build_query([
    "response_type" => "code",
    "client_id"     => $client_id,
    "redirect_uri"  => $redirect_uri,
    "state"         => $state_token,
    "scope"         => $scope
]);
?>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

<!-- 登入 Modal -->
<div class="modal fade" id="loginModal" data-bs-backdrop="false" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content custom-modal-content">
      <div class="modal-header custom-modal-header">
        <h5 class="modal-title" id="loginModalLabel">會員登入</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body custom-modal-body">
        <p>請輸入帳號密碼</p>

        <!-- 與原本後端一致，使用 GET 傳送登入資訊 -->
        <form action="index_in.php" method="get">
          <!-- 帳號 -->
          <div class="mb-3">
            <label for="login_username" class="form-label">使用者名稱</label>
            <input type="email"
                   name="mem_account_number"
                   class="form-control"
                   id="login_username"
                   placeholder="輸入您的帳號">
          </div>

          <!-- 密碼 -->
          <div class="mb-3 position-relative">
            <label for="login_password" class="form-label">使用者密碼</label>
            <div class="input-group">
              <input type="password"
                     name="mem_password"
                     class="form-control"
                     id="login_password"
                     placeholder="輸入您的密碼">

              <!-- 顯示 / 隱藏密碼按鈕 -->
              <button
                class="btn btn-outline-secondary"
                type="button"
                aria-label="切換密碼顯示"
                title="顯示/隱藏密碼"
                id="login-password-toggle-btn"
              >
                <i id="login_password_icon" class="bi bi-eye" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <!-- 記住我 -->
          <div class="mb-3 form-check">
            <input type="checkbox" name="remember_me" class="form-check-input" id="rememberMe" value="1">
            <label class="form-check-label" for="rememberMe">記住我</label>
          </div>

          <!-- 登入按鈕 -->
          <button type="submit" class="btn btn-primary w-100">登入</button>

          <!-- LINE 登入 -->
          <div class="mt-3">
            <a id="line-login-btn" href="<?= htmlspecialchars($auth_url, ENT_QUOTES) ?>" class="btn btn-success btn-lg w-100">
              <i class="bi bi-line"></i> 用 LINE 登入
            </a>
          </div>
        </form>
      </div>

      <div class="modal-footer d-block text-center">
        <a href="#"
           class="link-secondary"
           data-bs-dismiss="modal"
           data-bs-toggle="modal"
           data-bs-target="#forgotPasswordModal">忘記密碼？</a><br>
        <span>還不是會員？</span>
        <a href="#"
           class="link-primary"
           data-bs-dismiss="modal"
           data-bs-toggle="modal"
           data-bs-target="#registerModal">註冊</a>
      </div>
    </div>
  </div>

      <!-- 密碼切換功能 -->
      <script>
      (function() {
        function setupPasswordToggle() {
          const btn = document.getElementById('login-password-toggle-btn');
          if (!btn) return;
          
          btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const input = document.getElementById('login_password');
            const icon = document.getElementById('login_password_icon');
            
            if (!input || !icon) return;
            
            if (input.type === 'password') {
              input.type = 'text';
              icon.classList.remove('bi-eye');
              icon.classList.add('bi-eye-slash');
            } else {
              input.type = 'password';
              icon.classList.remove('bi-eye-slash');
              icon.classList.add('bi-eye');
            }
          });
        }
        
        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', setupPasswordToggle);
        } else {
          setupPasswordToggle();
        }
      })();
      </script>
</div>

<!-- 忘記密碼 Modal -->
<div class="modal fade" id="forgotPasswordModal" tabindex="-1" aria-labelledby="forgotPasswordModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content custom-modal-content">
      <div class="modal-header custom-modal-header">
        <h5 class="modal-title" id="forgotPasswordModalLabel">忘記密碼</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body custom-modal-body">
        <form action="index_forget.php" method="get">
          <label class="form-label">請輸入您的帳號</label>
          <input type="email"
                 name="mem_account_number"
                 class="form-control"
                 placeholder="輸入您的帳號">
          <button type="submit" class="btn btn-primary w-100 mt-3">申請重設密碼</button>
        </form>
        <p class="text-muted mt-2" style="font-size: 0.85rem;">
          重設密碼連結將由管理員發送至您的郵箱。
        </p>
      </div>
      <div class="modal-footer custom-modal-footer d-flex justify-content-between">
        <div>
          <span>返回</span>
          <a href="#"
             class="link-primary"
             data-bs-dismiss="modal"
             data-bs-toggle="modal"
             data-bs-target="#loginModal">登入</a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- 註冊 Modal -->
<div class="modal fade" id="registerModal" tabindex="-1" aria-labelledby="registerModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content custom-modal-content">
      <div class="modal-header custom-modal-header">
        <h5 class="modal-title" id="registerModalLabel">建立帳戶</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body custom-modal-body">
        <form action="index_res.php" method="get">
          <div class="mb-3">
            <label class="form-label">家長姓名</label>
            <input type="text" name="mem_parent_name" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">學生姓名</label>
            <input type="text" name="mem_student_name" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">聯絡電話</label>
            <input type="text" name="mem_contact_number" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">使用者帳號</label>
            <input type="text" name="mem_account_number" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">密碼</label>
            <input type="password" name="mem_password" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">再次輸入密碼</label>
            <input type="password" name="mem_password2" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">性別</label>
            <select name="mem_gender" class="form-select">
              <option disabled selected>請選擇</option>
              <option value="0">男</option>
              <option value="1">女</option>
              <option value="2">其他</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">出生年月日</label>
            <input type="date" name="mem_date_of_birth" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">LINE ID</label>
            <input type="text" name="mem_line_id" class="form-control">
          </div>
          <button type="submit" class="btn btn-primary w-100">註冊會員</button>
        </form>
      </div>
      <div class="modal-footer d-block text-center">
        <span>已經是會員？</span>
        <a href="#"
           class="link-primary"
           data-bs-dismiss="modal"
           data-bs-toggle="modal"
           data-bs-target="#loginModal">登入</a>
      </div>
    </div>
  </div>
</div>
