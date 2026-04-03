<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_attendance');
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>簽到 / 簽退</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

  <style>
    body {
      background: url('images/background.jpg') no-repeat center center fixed;
      background-size: cover;
      margin: 0;
      padding: 0;
      font-family: 'Segoe UI', sans-serif;
    }
    .overlay {
      background: rgba(0, 0, 0, 0.5);
      position: fixed;
      top: 0; left: 0;
      width: 100%;
      height: 100%;
      z-index: 0;
    }
    .main-content {
      position: relative;
      z-index: 1;
      text-align: center;
      color: white;
      padding-top: 10vh;
    }
    .main-content h1 {
      font-size: 2.5rem;
      font-weight: bold;
      margin-bottom: 2rem;
    }
    .square-button {
      width: 260px;
      height: 260px;
      border-radius: 20px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      font-size: 1.7rem;
      font-weight: bold;
      box-shadow: 0 4px 12px rgba(0,0,0,0.3);
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .square-button:hover {
      transform: scale(1.05);
      box-shadow: 0 6px 20px rgba(0,0,0,0.4);
    }
    .square-button i {
      font-size: 4.5rem;
      margin-bottom: 15px;
    }

    /* --------------------------
       🔥 全新的漂亮掃描視窗
    ---------------------------*/
    
    /* 讓 Html5Qrcode 的 video 填滿掃描框 */
    #reader video {
      width: 100% !important;
      height: 100% !important;
      object-fit: cover !important;
      border-radius: 12px;
    }

    #cameraOverlay {
      display: none;
      position: fixed;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: rgba(0,0,0,0.6);
      z-index: 9998;
    }

    #scanModal {
      display: none;
      position: fixed;
      top: 50%; left: 50%;
      transform: translate(-50%, -50%);
      z-index: 9999;
      text-align: center;
    }

    /* 掃描框外觀 */
    .scan-frame {
      width: 300px;
      height: 300px;
      border-radius: 12px;
      position: relative;
      overflow: hidden;
      box-shadow: 0 0 25px rgba(0,255,255,0.5);
    }

    /* 四角藍光 */
    .scan-frame:before,
    .scan-frame:after {
      content: "";
      position: absolute;
      width: 40px;
      height: 40px;
      border: 4px solid #00d1ff;
    }
    .scan-frame:before {
      top: 0; left: 0;
      border-right: none;
      border-bottom: none;
    }
    .scan-frame:after {
      bottom: 0; right: 0;
      border-left: none;
      border-top: none;
    }

    /* 綠色掃描線 */
    .scan-line {
      position: absolute;
      width: 100%;
      height: 3px;
      background: #00ff66;
      animation: scanMove 2s linear infinite;
    }

    @keyframes scanMove {
      0%   { top: 0; }
      100% { top: 100%; }
    }

    /* 提示框 */
    #resultBox {
      margin-top: 20px;
      max-width: 600px;
      margin-left: auto;
      margin-right: auto;
      display: none;
      opacity: 1;
      transition: opacity 0.8s ease-out;
    }
    #resultBox.fade-out {
      opacity: 0;
    }
  </style>
</head>

<body>
  <div class="overlay"></div>

  <div class="container main-content">
    <h1>📅簽到 / 簽退</h1>

    <div class="d-flex justify-content-center">
        <button class="btn btn-primary square-button" onclick="startScan()">
          <i class="bi bi-qr-code-scan"></i>
          簽到 / 簽退
        </button>
    </div>
  </div>

  <!-- 🔥 漂亮掃描 UI -->
  <div id="cameraOverlay"></div>

  <div id="scanModal">
    <div class="scan-frame" id="reader">
      <div class="scan-line"></div>
    </div>
    <button class="btn btn-light mt-3" onclick="closeScanner()">關閉</button>
  </div>

  <div id="resultBox" class="alert" role="alert"></div>

<script>
function b64_to_utf8(str) {
  try {
    return decodeURIComponent(escape(atob(str)));
  } catch (e) {
    return null;
  }
}

/* --------------------------
   🔥 打開掃描視窗
---------------------------*/
function startScan() {
  document.getElementById("cameraOverlay").style.display = "block";
  document.getElementById("scanModal").style.display = "block";

  const scanner = new Html5Qrcode("reader");

  scanner.start(
    { facingMode: "environment" },
    { fps: 10, qrbox: 250 },
    qrText => {
      scanner.stop().then(() => {
        closeScanner();
        handleQrResult(qrText);
      });
    }
  ).catch(err => showResult("開啟鏡頭失敗：" + err, "danger"));

  window._scannerInstance = scanner;
}

/* --------------------------
   🔥 關閉掃描視窗
---------------------------*/
function closeScanner() {
  document.getElementById("cameraOverlay").style.display = "none";
  document.getElementById("scanModal").style.display = "none";

  if (window._scannerInstance) {
    try { window._scannerInstance.stop(); } catch(e) {}
  }
}

/* --------------------------
   🔥 顯示結果
---------------------------*/
function showResult(message, type = "info", duration = 3000) {
  const box = document.getElementById("resultBox");
  box.className = "alert alert-" + type;
  box.innerHTML = message;
  box.style.display = "block";
  box.classList.remove("fade-out");

  clearTimeout(window._hideTimer);
  window._hideTimer = setTimeout(() => {
    box.classList.add("fade-out");
    setTimeout(() => { box.style.display = "none"; }, 800);
  }, duration);
}

/* --------------------------
   🔥 處理 QR 結果
---------------------------*/
function handleQrResult(decodedText) {
  const utf8Text = b64_to_utf8(decodedText);
  if (!utf8Text) {
    showResult("❌ 無法解碼 QRCode！", "danger");
    return;
  }

  let json;
  try {
    json = JSON.parse(utf8Text);
  } catch (e) {
    showResult("❌ QRCode JSON 格式錯誤！", "danger");
    return;
  }

  fetch("record_attendance.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(json)
  })
  .then(res => res.text())
  .then(text => {
    if (text.includes("✅")) showResult(text, "success");
    else if (text.includes("⚠️")) showResult(text, "warning");
    else showResult(text, "danger");
  });
}
</script>

</body>
</html>
