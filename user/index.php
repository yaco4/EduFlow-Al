<?php
// -----------------------------------------
// 入口：任何輸出之前先載入共用與 session
// -----------------------------------------
require_once __DIR__ . '/auth_check.php';   // 統一 session_start() 在這支
require_once __DIR__ . '/settings.php';     // 共用設定（提供 get_setting）
require_once __DIR__ . '/db_connect.php';   // 資料庫連線

/* ==== 基本變數 ==== */
$is_logged_in = isset($_SESSION['mem_id']) || isset($_SESSION['login']);
$mem_id       = $_SESSION['mem_id'] ?? null;
$user         = $_SESSION['login'] ?? [];
$user_name    = $user['mem_student_name'] ?? ($user['mem_account_number'] ?? '');
$SITE_NAME    = get_setting('site_name', '網站名稱');
$ageText      = htmlspecialchars($_SESSION['mem_student_age'] ?? '—', ENT_QUOTES, 'UTF-8');

/* 取前 4 位啟用中教師 */
$sqlTeachers = "SELECT tea_name, tea_introduction FROM teacher WHERE tea_state = 0 LIMIT 4";
$resTeachers = $conn->query($sqlTeachers);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
  <meta http-equiv="Pragma" content="no-cache">
  <meta http-equiv="Expires" content="0">
  <title><?= htmlspecialchars($SITE_NAME, ENT_QUOTES, 'UTF-8') ?></title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

  <!-- 站內樣式 -->
  <link rel="stylesheet" href="/0928/user/style.css">

  <!-- QR Code 庫 -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

  <script>
    // 提供給前端使用的登入資訊
    window.IS_LOGGED_IN = <?= $is_logged_in ? 'true' : 'false' ?>;
    window.memId = <?= $mem_id !== null ? json_encode((int)$mem_id) : 'null' ?>;
    window.isLoggedIn = window.IS_LOGGED_IN;
  </script>
  <?php require_once __DIR__ . '/ngrok_config.php'; ?>
<script>
  window.APP_BASE_0928 = <?= json_encode(ngrok_url(BASE_0928)); ?>;
</script>

</head>
<!-- 密碼切換功能修復腳本，確保登入Modal的切換可用 -->
<script src="/0928-1/user/password_toggle_fix.js"></script>

<body class="home-page">
  <?php include __DIR__ . '/navbar.php'; ?>

  <!-- 英雄區 -->
  <section id="hero" class="hero d-flex align-items-center text-center">
    <div class="container">
      <p class="lead">歡迎來到 <?= htmlspecialchars($SITE_NAME, ENT_QUOTES, 'UTF-8') ?></p>
      <h3 class="fw-bold">搞不定？只差這一「課」！</h3>
      <a href="#about" class="btn btn-primary btn-lg mb-3">開始探索</a>
    </div>
  </section>

  <!-- 關於我們 -->
  <section id="about" class="help-section py-5">
    <div class="container">
      <div class="row align-items-center">
        <!-- 左側文字內容 -->
        <div class="col-lg-6">
          <h2 class="mb-3">關於我們</h2>
          <hr class="mb-4" style="width: 50px; border: 2px solid #151313;">
          <p>我們是一個致力於推動教育創新的團隊，提供多元課程與彈性學習平台，協助學生、教師與管理者輕鬆連結與成長。</p>
          <p>無論你是學習者還是教學者，都能在這裡找到適合的工具與資源，一起打造高效與有溫度的學習環境。</p>
          <div class="btn-row mt-3">
            <a href="about.php" class="btn-custom">了解更多</a>
            <a href="https://lin.ee/t4oq0DN" target="_blank" rel="noopener" class="btn-custom btn-custom--green">加入 LINE 好友</a>
          </div>
        </div>

        <!-- 右側圖片（絕對路徑 + 後備圖） -->
        <div class="col-lg-6 text-center">
          <img src="/0928/user/images/about.jpg"
               alt="示例圖片"
               class="about-image"
               onerror="this.onerror=null;this.src='/0928/user/images/default.jpg'">
        </div>
      </div>
    </div>
  </section>

  <!-- 課程介紹區 -->
  <section id="features" class="py-5">
    <div class="container">
      <div class="row mb-4 d-flex align-items-center text-left">
        <div class="col-lg-6">
          <h2 class="section-title">課程介紹</h2>
          <hr class="mb-4" style="width: 50px; border: 2px solid #151313;">
          <p class="section-description">我們提供多元化的課程內容，涵蓋學術補強、技能培訓與興趣探索，滿足不同學習需求。</p>
          <p class="section-description">課程設計由專業教師團隊規劃，結合理論與實務，提升學生的學習效率與實戰能力。</p>
          <p class="section-description">無論是線上還是實體學習，皆可彈性選擇，讓學習更自由、更有效率。</p>
        </div>
      </div>

      <!-- 顯示課表按鈕 -->
      <button id="toggleScheduleBtn" class="btn btn-primary mb-3">顯示課表</button>

      <!-- 載入 course.php 的容器 -->
      <div id="courseSchedule" style="display:none;"></div>

      <script>
        // 顯示/隱藏週課表（AJAX 載入 course.php）
        document.getElementById('toggleScheduleBtn').addEventListener('click', function () {
          const scheduleDiv = document.getElementById('courseSchedule');
          const btn = this;

          if (scheduleDiv.style.display === 'none') {
            fetch('course.php')
              .then(r => r.text())
              .then(html => {
                scheduleDiv.innerHTML = html;
                scheduleDiv.style.display = 'block';
                btn.textContent = '隱藏課表';
                // 課表載入後，若子頁使用 inline onclick，也能呼叫到全域函式
              })
              .catch(() => {
                scheduleDiv.innerHTML = '<p style="color:red;">無法載入課表。</p>';
                scheduleDiv.style.display = 'block';
              });
          } else {
            scheduleDiv.style.display = 'none';
            btn.textContent = '顯示課表';
          }
        });
      </script>

      <!-- 課程卡列表 -->
      <?php include __DIR__ . '/class_card.php'; ?>
    </div>
  </section>

  <!-- 結帳明細 Modal -->
  <div class="modal" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="checkoutModalLabel">購買明細</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-bold">訂單編號：</label>
            <span id="orderNumber"></span>
          </div>

          <ul id="checkoutDetails" class="list-group"></ul>

          <div class="mb-3">
            <label for="couponCode" class="form-label">優惠券</label>
            <input type="text" class="form-control" id="couponCode" placeholder="輸入優惠" oninput="autoApplyCoupon()" />
          </div>

          <div class="mb-3">
            <label class="form-label">家長姓名</label>
            <p id="recipientName" class="form-control-plaintext fw-bold">
              <?= htmlspecialchars($_SESSION['mem_parent_name'] ?? '未登入', ENT_QUOTES, 'UTF-8') ?>
            </p>
          </div>

          <div class="mb-3">
            <label class="form-label">學生年齡</label>
            <p id="recipientAge" class="form-control-plaintext fw-bold"><?= $ageText ?></p>
          </div>

          <div class="mb-3">
            <label class="form-label">家長 E-mail</label>
            <p id="recipientEmail" class="form-control-plaintext fw-bold">
              <?= htmlspecialchars($_SESSION['mem_account_number'] ?? '未登入', ENT_QUOTES, 'UTF-8') ?>
            </p>
          </div>

          <div class="mb-3" id="paymentMethodSection">
            <label class="form-label">選擇付款方式：<span class="text-danger">*必填</span></label>
            <div>
              <input type="radio" name="paymentMethod" value="transfer" id="paymentTransfer" /> 轉帳
              <input type="radio" name="paymentMethod" value="linepay" id="paymentLinePay" class="ms-3" /> LINE Pay
            </div>
          </div>

          <div class="mt-3 d-flex flex-column align-items-end me-3">
            <hr class="divider w-100">
            <div class="amount-list text-end">
              <div><span class="me-2">原始總金額：</span><span id="modalTotalPrice">NT$ 0</span></div>
              <div><span class="me-2">折抵金額：</span><span id="couponDiscount">NT$ 0</span></div>
              <div class="fw-bold"><span class="me-2">應付金額：</span><span id="payableAmount">NT$ 0</span></div>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
          <button type="button" class="btn btn-primary" id="showQuestionnaireBtn" onclick="confirmCheckout()">確認結帳</button>
        </div>
      </div>
    </div>
  </div>

  <button id="backToTop" class="back-to-top">↑</button>

  <!-- 老師介紹 -->
  <section id="coach-section" class="help-section py-5">
    <div class="container">
      <div class="row align-items-center">
        <!-- 左側文字 -->
        <div class="col-lg-6">
          <h2 class="mb-3">老師介紹</h2>
          <hr class="mb-4 custom-hr">
          <p>我們的專業老師團隊擁有豐富經驗與熱情，歡迎您認識我們的老師！</p>
          <a href="coach.php" class="btn btn-custom mt-3">了解更多</a>
        </div>

        <!-- 右側圖片組（絕對路徑 + 預設圖） -->
        <div class="col-lg-6">
          <div class="image-grid">
            <?php
            $imageIndex = 1;
            if ($resTeachers && $resTeachers->num_rows > 0) {
              while ($row = $resTeachers->fetch_assoc()) {
                $imgPath = '/0928/user/images/c' . $imageIndex . '.jpg';
                echo '
                  <div class="image-container">
                    <img src="' . htmlspecialchars($imgPath, ENT_QUOTES, 'UTF-8') . '"
                         alt="老師' . (int)$imageIndex . '"
                         class="zoom-image"
                         onerror="this.onerror=null;this.src=\'/0928/user/images/default.jpg\'">
                    <div class="overlay">' . htmlspecialchars($row['tea_name'], ENT_QUOTES, 'UTF-8') . '</div>
                  </div>
                ';
                $imageIndex++;
                if ($imageIndex > 4) break; // 只顯示前 4 張
              }
            } else {
              echo '<p>目前無可顯示的老師。</p>';
            }
            ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 聯絡我們 -->
  <section id="contact-section" class="contact-section">
    <div class="container-fluid">
      <div class="row">
        <div class="col-md-6 contact-info">
          <h2>聯絡我們</h2>
          <p><strong class="bi bi-geo-alt-fill">地址</strong><br> 臺中市霧峰區吉峰東路168號</p>
          <p><strong class="bi bi-envelope-fill">電子信箱</strong><br>
            <a href="mailto:cyut20251202@gmail.com">cyut20251202@gmail.com</a></p>
          <p><strong class="bi bi-telephone-fill">聯絡電話</strong><br>0912345678</p>
          <div class="social-icons">
            <a href="https://www.facebook.com/" target="_blank" class="social-btn"><i class="bi bi-facebook"></i></a>
            <a href="https://www.instagram.com/" target="_blank" class="social-btn"><i class="bi bi-instagram"></i></a>
            <a href="https://www.youtube.com/" target="_blank" class="social-btn"><i class="bi bi-youtube"></i></a>
          </div>
        </div>
        <div class="col-md-6 contact-image"></div>
      </div>
    </div>
  </section>

  <?php include __DIR__ . '/footer.php'; ?>

  <!-- Chatbit -->
  <script>
    window.cbConfig = { chatId: "0b55fe9f-fbe3-4efc-b65d-d0a6abd0a1af" };
  </script>
  <script src="https://app.chatbit.co/embed.min.js" defer></script>

  <!-- 站內 JS -->
  <script src="/0928/user/main.js"></script>

  <!-- 首頁 QR Code 控制 -->
  <script>
    console.log('首頁 QR Code 功能初始化');
    let heroQrCodeGenerated = false;
    let isQRVisible = false;

    document.addEventListener('DOMContentLoaded', function () {
      console.log('DOM 載入完成');
      if (typeof QRCode === 'undefined') {
        console.error('QRCode 庫未載入');
        return;
      } else {
        console.log('QRCode 庫載入成功');
      }
    });

    function toggleQRCode() {
      const qrDisplayArea = document.getElementById('qrDisplayArea');
      const toggleBtn = document.getElementById('qrToggleBtn');
      if (!qrDisplayArea || !toggleBtn) { console.error('找不到必要的元素'); return; }

      isQRVisible = !isQRVisible;
      if (isQRVisible) {
        qrDisplayArea.style.display = 'block';
        toggleBtn.innerHTML = '<i class="bi bi-eye-slash"></i> 隱藏 QR Code';
        toggleBtn.classList.remove('btn-outline-primary');
        toggleBtn.classList.add('btn-primary');

        if (!heroQrCodeGenerated && window.isLoggedIn && window.memId) {
          generateHeroQRCode(window.memId);
          heroQrCodeGenerated = true;
        }
      } else {
        qrDisplayArea.style.display = 'none';
        toggleBtn.innerHTML = '<i class="bi bi-qr-code"></i> 顯示簽到/簽退 QR Code';
        toggleBtn.classList.remove('btn-primary');
        toggleBtn.classList.add('btn-outline-primary');
      }
    }

    function generateHeroQRCode(userId) {
      const qrContainer = document.getElementById('heroQrCodeContainer');
      if (!qrContainer) { console.error('找不到首頁 QR 容器'); return; }

      qrContainer.innerHTML = '';
      try {
        const qrData = `USER_ID:${userId}|TIMESTAMP:${Date.now()}`;
        new QRCode(qrContainer, {
          text: qrData, width: 180, height: 180,
          colorDark: "#000000", colorLight: "#ffffff",
          correctLevel: QRCode.CorrectLevel.M
        });
        console.log('首頁 QR Code 生成成功');
      } catch (e) {
        console.error('生成首頁 QR Code 時發生錯誤:', e);
        qrContainer.innerHTML = '<div class="text-danger">QR Code 生成失敗</div>';
      }
    }

    function refreshHeroQRCode(event) {
      const refreshBtn = event.target;
      refreshBtn.disabled = true;
      refreshBtn.innerHTML = '<i class="bi bi-arrow-clockwise spinner-border spinner-border-sm"></i> 生成中...';
      if (window.isLoggedIn && window.memId) {
        setTimeout(() => {
          generateHeroQRCode(window.memId);
          refreshBtn.disabled = false;
          refreshBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i> 重新生成';
        }, 800);
      }
    }

    // 回到頁面時刷新（避免 QR 狀態不同步）
    window.addEventListener("pageshow", function (event) {
      const navEntry = performance.getEntriesByType("navigation")[0];
      if (event.persisted || (navEntry && navEntry.type === "back_forward")) {
        console.log("透過瀏覽器返回，強制刷新");
        location.reload();
      }
    });
  </script>

  <!-- ===== 週課表全域控制（一定可用） ===== -->
  <script>
  (function(){
    const containerId = 'courseSchedule';

    // 取得當週一（若子頁沒有 hidden 值，就用此計算）
    function mondayOf(dateStr){
      const d = dateStr ? new Date(dateStr) : new Date();
      const day = d.getDay() || 7; // 1..7, 週日=7
      d.setHours(0,0,0,0);
      d.setDate(d.getDate() - (day - 1));
      return d.toISOString().slice(0,10);
    }

    // 建 URL
    function buildUrl(mode, start, partial=true){
      const u = new URL(window.location.href);
      u.searchParams.set('mode', mode);
      u.searchParams.set('start', start);
      if (partial) u.searchParams.set('partial','1');
      return u.toString();
    }

    // AJAX 載入週課表（course.php 會根據 ?mode & ?start 回傳局部）
    async function WK_load(mode, start){
      const el = document.getElementById(containerId);
      if (!el) return;

      const url = buildUrl(mode, start, true);
      const res = await fetch('course.php' + (url.includes('?') ? url.substring(url.indexOf('?')) : ''), {
        headers: {'X-Requested-With':'fetch'}
      });
      const html = await res.text();
      el.innerHTML = html;

      // 更新網址（但不重整）
      const newUrl = new URL(window.location.href);
      newUrl.searchParams.set('mode', mode);
      newUrl.searchParams.set('start', start);
      history.replaceState(null,'', newUrl.toString());
    }

    // 讀取目前週一與 mode
    function getCurrentMonday(){
      const m = document.getElementById('wkCurrentMonday');
      return m ? m.value : mondayOf();
    }
    function getActiveMode(){
      const a = document.querySelector('#' + containerId + ' .wk-mode.active');
      return a ? (a.dataset.mode || 'location') : (new URL(window.location.href).searchParams.get('mode') || 'location');
    }

    // 全域暴露：給 inline onclick 用
    window.WK_click = async function(kind, payload){
      try{
        const start = getCurrentMonday();
        if (kind === 'nav'){
          await WK_load(getActiveMode(), payload || start);
          return;
        }
        if (kind === 'mode'){
          // 切換 active 樣式
          document.querySelectorAll('#' + containerId + ' .wk-mode').forEach(b=>b.classList.remove('active'));
          document.querySelectorAll('#' + containerId + ' .wk-mode').forEach(b=>{
            if ((b.dataset.mode||'') === payload) b.classList.add('active');
          });
          await WK_load(payload, start);
          return;
        }
      }catch(e){
        console.error(e);
        // 兜底換頁（幾乎用不到）
        const u = new URL(window.location.href);
        if (kind === 'nav'){
          u.searchParams.set('start', payload || getCurrentMonday());
          u.searchParams.set('mode', getActiveMode());
        }else if (kind === 'mode'){
          u.searchParams.set('mode', payload);
          u.searchParams.set('start', getCurrentMonday());
        }
        location.href = u.toString();
      }
    };

    // 事件委派：就算子頁沒有 inline，也能運作
    document.addEventListener('click', async (ev)=>{
      const scope = ev.target.closest('#' + containerId);
      if (!scope) return;

      const nav = ev.target.closest('.wk-nav');
      const modeBtn = ev.target.closest('.wk-mode');

      if (nav){
        ev.preventDefault();
        const start = nav.getAttribute('data-week-start') || getCurrentMonday();
        await WK_load(getActiveMode(), start);
      }
      if (modeBtn){
        ev.preventDefault();
        const wanted = modeBtn.dataset.mode || 'location';
        document.querySelectorAll('#' + containerId + ' .wk-mode').forEach(b=>b.classList.remove('active'));
        modeBtn.classList.add('active');
        await WK_load(wanted, getCurrentMonday());
      }
    }, true); // 捕獲階段，避免被其他腳本攔走
  })();
  </script>
  <!-- ===== 週課表控制結束 ===== -->

</body>
</html>
<?php
/* 收尾 */
if ($resTeachers instanceof mysqli_result) { $resTeachers->free(); }
