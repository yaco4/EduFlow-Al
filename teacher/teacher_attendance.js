document.addEventListener("DOMContentLoaded", () => {
  const manualSignInForm  = document.getElementById("manualSignInForm");
  const manualSignOutForm = document.getElementById("manualSignOutForm");
  const manualSignBtn     = document.getElementById("manualSignBtn");
  const manualSignOutBtn  = document.getElementById("manualSignOutBtn");
  const qrAutoCode        = document.getElementById("qrAutoCode");

  const signInMessageEl   = document.getElementById("signInMessage");
  const signOutMessageEl  = document.getElementById("signOutMessage");

  function hideQr() {
    if (qrAutoCode) qrAutoCode.style.display = "none";
  }

  function showManual(mode) {
    if (manualSignInForm)  manualSignInForm.style.display  = (mode === "in") ? "block" : "none";
    if (manualSignOutForm) manualSignOutForm.style.display = (mode === "out") ? "block" : "none";
    hideQr();
  }

  // 切換：手動簽到
  manualSignBtn?.addEventListener("click", () => {
    showManual("in");
    if (signInMessageEl) {
      signInMessageEl.innerHTML = `
        <div class="alert alert-primary">
          <i class="fas fa-info-circle me-2"></i>請確認簽到資訊後，點擊「確認簽到」。
        </div>
      `;
    }
    if (signOutMessageEl) signOutMessageEl.innerHTML = "";
  });

  // 切換：手動簽退
  manualSignOutBtn?.addEventListener("click", () => {
    showManual("out");
    if (signOutMessageEl) {
      signOutMessageEl.innerHTML = `
        <div class="alert alert-warning">
          <i class="fas fa-info-circle me-2"></i>請確認簽退資訊後，點擊「確認簽退」。
        </div>
      `;
    }
    if (signInMessageEl) signInMessageEl.innerHTML = "";
  });

  // 表單提交：簽到
  manualSignInForm?.addEventListener("submit", (e) => {
    e.preventDefault();
    handleSignIn();
  });

  // 表單提交：簽退
  manualSignOutForm?.addEventListener("submit", (e) => {
    e.preventDefault();
    handleSignOut();
  });

  function apiPost(action, messageEl) {
    if (!messageEl) return;

    messageEl.innerHTML = `<div class="alert alert-info">${action === "sign_in" ? "簽到" : "簽退"}處理中...</div>`;

    fetch("teacher_attendance_api.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action })
    })
      .then(async (res) => {
        const text = await res.text();
        try { return JSON.parse(text); }
        catch { return { success: false, message: "伺服器回傳非 JSON：" + text }; }
      })
      .then((data) => {
        messageEl.innerHTML = `
          <div class="alert alert-${data.success ? "success" : "danger"}">
            <i class="fas fa-${data.success ? "check-circle" : "exclamation-circle"} me-2"></i>
            ${data.message || "未取得訊息"}
          </div>
        `;
        if (data.success) setTimeout(() => location.reload(), 1200);
      })
      .catch((err) => {
        messageEl.innerHTML = `
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            系統錯誤：${err.message}
          </div>
        `;
      });
  }

  function handleSignIn() {
    apiPost("sign_in", signInMessageEl);
  }

  function handleSignOut() {
    apiPost("sign_out", signOutMessageEl);
  }
});
