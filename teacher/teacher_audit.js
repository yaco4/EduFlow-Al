// ==============================
// teacher_audit.js
// ==============================

// 給退回彈窗用的全域變數（只宣告一次）
let selectedOrderId = null;

// 從 PHP 注入的 courses 陣列（可能不存在，做保護）
const courseOptions = Array.isArray(window.courses) ? window.courses : [];

// ==============================
// 詳細內容展開/收合（h3 點擊用）
// ==============================
function toggleDetail(id) {
  const elem = document.getElementById(id);
  if (!elem) return;
  const cur = elem.style.display;
  elem.style.display = (cur === "none" || cur === "") ? "block" : "none";
}

// ==============================
// 膠囊按鈕切換 + 初始化
// ==============================
document.addEventListener("DOMContentLoaded", () => {
  // 膠囊按鈕綁定
  document.querySelectorAll(".tab-switch").forEach(btn => {
    btn.addEventListener("click", () => {
      const target = btn.dataset.target;
      showTab(target);
    });
  });

  // 過濾表單年月檢查
  const filterForm = document.getElementById("filterForm");
  if (filterForm) {
    filterForm.addEventListener("submit", e => {
      const start = filterForm.querySelector('[name="start_date"]').value;
      const end   = filterForm.querySelector('[name="end_date"]').value;
      if (start && end && start > end) {
        alert("結束時間不能早於開始時間！");
        e.preventDefault();
      }
    });
  }

  // 預設顯示「未審核」
  showTab("pendingOrdersSection");
  updateOrderCount();
});

// ==============================
// 共用：AJAX 呼叫小工具
// ==============================
function postForm(url, dataObj) {
  const body = Object.entries(dataObj)
    .map(([k, v]) => encodeURIComponent(k) + "=" + encodeURIComponent(v))
    .join("&");

  return fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body
  }).then(res => res.text());
}

// ==============================
// 通過訂單（審核通過）
// ==============================
function approveOrder(orderId) {
  if (!confirm("確定要通過此訂單？")) return;

  postForm("update_order_status.php", { order_id: orderId })
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("訂單已通過，並已寄出通知信。");
        location.reload();
      } else {
        alert("通過失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 收回訂單（從已通過 / 已退回 → 未審核）
// ==============================
function revertOrder(orderId) {
  if (!confirm("確定要收回這筆訂單，改回未審核嗎？")) return;

  postForm("revert_order_status.php", { order_id: orderId })
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("訂單已收回為「未審核」，並已寄出通知信。");
        location.reload();
      } else {
        alert("收回失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 刪除訂單（軟刪除 → 回收站）
// ==============================
function deleteOrder(orderId) {
  if (
    !confirm(
      "⚠️ 確定要刪除這筆訂單嗎？\n刪除後會移入回收站，仍可還原。"
    )
  ) return;

  postForm("delete_order.php", { order_id: orderId })
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("訂單已刪除並移入回收站，並已寄出通知信。");
        location.reload();
      } else {
        alert("刪除失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 從回收站還原訂單
// ==============================
function restoreOrder(orderId) {
  if (!confirm("確定要還原這筆訂單嗎？")) return;

  postForm("restore_order.php", { order_id: orderId })
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("訂單已還原為「未審核」，並已寄出通知信。");
        location.reload();
      } else {
        alert("還原失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 收回「退回」訂單（退回 → 未審核）
// ==============================
function revertReturnedOrder(orderId) {
  if (!confirm("確定要收回這筆退回的訂單，改回未審核嗎？")) return;

  postForm("restore_order.php", { order_id: orderId })
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("退回訂單已收回為「未審核」，並已寄出通知信。");
        location.reload();
      } else {
        alert("收回退回訂單失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 建議換課 / 退回：開啟彈窗
// ==============================
function showCoursePopup(orderId) {
  selectedOrderId = orderId;

  const popup  = document.getElementById("coursePopup");
  const select = document.getElementById("courseSelect");

  if (select) {
    select.innerHTML = courseOptions
      .map(c => `<option value="${c}">${c}</option>`)
      .join("");
  }

  if (popup) popup.style.display = "block";
}

// 關閉彈窗
function closePopup() {
  const popup  = document.getElementById("coursePopup");
  const reason = document.getElementById("courseReason");

  if (popup) popup.style.display = "none";
  if (reason) reason.value = "";

  selectedOrderId = null;
}

// 在彈窗按「確認」，送出退回 / 建議換課
function confirmCourseChange() {
  if (!selectedOrderId) {
    alert("找不到對應的訂單 ID");
    return;
  }

  const select = document.getElementById("courseSelect");
  const reason = document.getElementById("courseReason");

  if (!select || !reason) {
    alert("表單元件遺失，請重新整理頁面");
    return;
  }

  const courseName = select.value;
  const reasonText = reason.value.trim();

  if (!courseName) {
    alert("請選擇建議課程");
    return;
  }
  if (!reasonText) {
    alert("請輸入退回原因");
    return;
  }

  const payload = {
    order_id: selectedOrderId,
    course:   courseName,
    reason:   reasonText
  };

  postForm("suggest_course_reject.php", payload)
    .then(txt => {
      const t = txt.trim();
      if (t === "ok") {
        alert("已退回訂單並建議換課，通知信已寄出。");
        closePopup();
        location.reload();
      } else {
        alert("退回失敗：" + t);
      }
    })
    .catch(err => {
      alert("連線失敗：" + err);
    });
}

// ==============================
// 分頁區塊切換
// ==============================
function showTab(idToShow) {
  // 內容區塊顯示/隱藏
  document.querySelectorAll(".tab-content").forEach(sec => {
    const active = sec.id === idToShow;
    sec.style.display = active ? "block" : "none";
    sec.classList.toggle("highlight", active);
  });

  // 膠囊按鈕 active 樣式
  document.querySelectorAll(".tab-switch").forEach(b => {
    b.classList.toggle("active", b.dataset.target === idToShow);
  });
}

// ==============================
// 更新各區塊訂單數量
// ==============================
function updateOrderCount() {
  const pending  = document.querySelectorAll("#pendingOrdersSection .order-block").length;
  const passed   = document.querySelectorAll("#passedOrdersSection .order-block").length;
  const returned = document.querySelectorAll("#returnedOrdersSection .order-block").length;
  const trial    = document.querySelectorAll("#trialOrdersSection .order-block").length;

  const p = document.getElementById("pending-count");   if (p)  p.textContent = pending;
  const a = document.getElementById("passed-count");    if (a)  a.textContent = passed;
  const r = document.getElementById("returned-count");  if (r)  r.textContent = returned;
  const t = document.getElementById("trial-count");     if (t)  t.textContent = trial;

  const pp = document.getElementById("pending-count-pill");  if (pp) pp.textContent = pending;
  const ap = document.getElementById("passed-count-pill");   if (ap) ap.textContent = passed;
  const rp = document.getElementById("returned-count-pill"); if (rp) rp.textContent = returned;
  const tp = document.getElementById("trial-count-pill");    if (tp) tp.textContent = trial;
}
