// attendance.js — 完整修正版（Bootstrap dropdown：永遠往下展開 + 所有課程可列出所有時段）
document.addEventListener('DOMContentLoaded', () => {

  /* ---------------------------------------------------------
    DOM
  --------------------------------------------------------- */
  const monthButtons   = document.querySelectorAll('.month-btn');
  const courseButtons  = document.querySelectorAll('.course-course-btn');

  // ✅ 改用 dropdown（不再用 <select>）
  const timeBtn  = document.getElementById('time-range-btn');
  const timeMenu = document.getElementById('time-range-menu');

  const searchInput    = document.getElementById('search-student');
  const tbody          = document.getElementById('attendance-body');
  const sendAbsenceBtn = document.getElementById('send-absence-btn');

  // Modal
  const editIdInput   = document.getElementById('editId');
  const editNameInput = document.getElementById('editName');
  const editTimeInput = document.getElementById('editTime');
  const saveEditBtn   = document.getElementById('saveEditBtn');
  const editModal     = new bootstrap.Modal(document.getElementById('editModal'));

  /* ---------------------------------------------------------
    狀態
  --------------------------------------------------------- */
  let currentYM = "";
  let currentCourseId = "";       // 課程按鈕選到的 cour_id（所有課程為空字串）
  let currentWeek = "";
  let currentStart = "";
  let currentEnd = "";
  let currentSearch = "";
  let currentCourseTimeId = "";   // 單一課程時段才有

  // dropdown 選到的 raw value（"" 表示全部時段）
  let currentTimeValue = "";

  const weekMap = {
    1: "星期一", 2: "星期二", 3: "星期三",
    4: "星期四", 5: "星期五", 6: "星期六", 7: "星期日"
  };

  /* ---------------------------------------------------------
    月份切換
  --------------------------------------------------------- */
  monthButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      monthButtons.forEach(b => b.classList.remove('btn-primary','active'));
      monthButtons.forEach(b => b.classList.add('btn-outline-primary'));

      btn.classList.add('btn-primary','active');
      btn.classList.remove('btn-outline-primary');

      currentYM = btn.dataset.ym || "";
      loadAttendance();
    });
  });

  /* ---------------------------------------------------------
    課程切換
  --------------------------------------------------------- */
  courseButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      courseButtons.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');

      currentCourseId = btn.dataset.courId || "";

      // ✅ 切課程時：重建時段清單並回到「全部時段」
      buildTimeOptions(currentCourseId);
      setTimeSelection("", "全部時段");
      loadAttendance();
    });
  });

  /* ---------------------------------------------------------
    建立時段下拉（✔ 所有課程列出所有時段）
  --------------------------------------------------------- */
  function buildTimeOptions(courId) {
    if (!timeBtn || !timeMenu) return;

    // 先清空
    timeMenu.innerHTML = "";

    // 缺席提醒預設隱藏
    sendAbsenceBtn.style.display = 'none';
    sendAbsenceBtn.disabled = true;

    const allTimes = window.COURSE_TIMES || [];

    // ✅ 先塞「全部時段」
    appendMenuItem({
      value: "",
      label: "全部時段"
    });

    // ✅ 所有課程：顯示所有課程的所有時段
    if (!courId) {
      const used = new Set();

      allTimes.forEach(c => {
        const key = `${c.cour_id}|${c.course_ti_week}|${c.course_ti_start_time}|${c.course_ti_end_time}`;
        if (used.has(key)) return;
        used.add(key);

        const weekText = weekMap[c.course_ti_week] || `星期${c.course_ti_week}`;
        const start = (c.course_ti_start_time || "").slice(0,5);
        const end   = (c.course_ti_end_time || "").slice(0,5);

        // value：week|start|end|cour_id（給前端解析）
        const value = `${c.course_ti_week}|${c.course_ti_start_time}|${c.course_ti_end_time}|${c.cour_id}`;
        const label = `${c.cour_name}｜${weekText} ${start} ~ ${end}`;

        appendMenuItem({ value, label });
      });

      // ✅ 允許點
      timeBtn.disabled = false;
      return;
    }

    // ✅ 單一課程：只顯示該課程時段
    const filtered = allTimes.filter(c => String(c.cour_id) === String(courId));
    filtered.forEach(c => {
      const weekText = weekMap[c.course_ti_week] || `星期${c.course_ti_week}`;
      const start = (c.course_ti_start_time || "").slice(0,5);
      const end   = (c.course_ti_end_time || "").slice(0,5);

      // value：course_ti_id|week|start|end（缺席提醒需要 ti_id）
      const value = `${c.course_ti_id}|${c.course_ti_week}|${c.course_ti_start_time}|${c.course_ti_end_time}`;
      const label = `${weekText} ${start} ~ ${end} (${c.start_date} ~ ${c.end_date})`;

      appendMenuItem({ value, label });
    });

    timeBtn.disabled = false;
  }

  function appendMenuItem({ value, label }) {
    const li = document.createElement("li");
    const a  = document.createElement("button");
    a.type = "button";
    a.className = "dropdown-item";
    a.dataset.value = value;
    a.textContent = label;

    a.addEventListener("click", () => {
      setTimeSelection(value, label);
      applyTimeValue(value);
      loadAttendance();
    });

    li.appendChild(a);
    timeMenu.appendChild(li);
  }

  /* ---------------------------------------------------------
    設定 dropdown 顯示文字 + 記錄 value
  --------------------------------------------------------- */
  function setTimeSelection(value, label) {
    currentTimeValue = value || "";
    timeBtn.textContent = label || "全部時段";
  }

  /* ---------------------------------------------------------
    解析 value → 填入 currentWeek/start/end/courId/tiId
  --------------------------------------------------------- */
  function applyTimeValue(value) {
    // 重置
    currentWeek = currentStart = currentEnd = "";
    currentCourseTimeId = "";

    // 全部時段
    if (!value) {
      // ✅ 若目前是「所有課程」，cour_id 保持空，等於查全部課程
      // ✅ 若目前是「單一課程」，cour_id 維持該課程，只是不限時段
      sendAbsenceBtn.style.display = 'none';
      sendAbsenceBtn.disabled = true;
      return;
    }

    const parts = String(value).split("|");

    // 所有課程時段：week|start|end|cour_id
    if (!currentCourseId && parts.length === 4) {
      const [w, s, e, courId] = parts;
      // ✅ 這裡把 cour_id 套上，才能送到 API 篩選
      currentCourseId = courId;
      currentWeek  = w;
      currentStart = s;
      currentEnd   = e;

      // 所有課程模式，不開缺席提醒（你原本規則）
      sendAbsenceBtn.style.display = 'none';
      sendAbsenceBtn.disabled = true;
      return;
    }

    // 單一課程時段：tiId|week|start|end
    if (currentCourseId && parts.length === 4) {
      const [tiId, w, s, e] = parts;
      currentCourseTimeId = tiId;
      currentWeek  = w;
      currentStart = s;
      currentEnd   = e;

      // ✅ 單一課程選到特定時段才顯示缺席提醒
      sendAbsenceBtn.style.display = 'inline-block';
      sendAbsenceBtn.disabled = false;
      return;
    }
  }

  /* ---------------------------------------------------------
    搜尋
  --------------------------------------------------------- */
  let searchTimer = null;
  searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      currentSearch = searchInput.value.trim();
      loadAttendance();
    }, 300);
  });

  /* ---------------------------------------------------------
    載入資料
  --------------------------------------------------------- */
  async function loadAttendance() {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted">載入中...</td></tr>`;

    const params = new URLSearchParams();
    if (currentYM) params.append("ym", currentYM);
    if (currentCourseId) params.append("cour_id", currentCourseId);
    if (currentWeek) params.append("week", currentWeek);
    if (currentStart) params.append("start", currentStart);
    if (currentEnd) params.append("end", currentEnd);
    if (currentSearch) params.append("search", currentSearch);

    try {
      const res = await fetch("attendance_api.php?" + params.toString());
      const data = await res.json();

      if (!data.success) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-danger text-center">${data.message}</td></tr>`;
        return;
      }

      const rows = data.data || [];
      if (rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-muted text-center">沒有紀錄</td></tr>`;
        return;
      }

      tbody.innerHTML = "";
      rows.forEach(r => {
        const tr = document.createElement("tr");
        tr.dataset.id = r.stu_att_id;

        const time = (r.stu_att_sign_in_time || "").replace(".000000", "");

        tr.innerHTML = `
          <td>${escape(r.cour_name)}</td>
          <td>${escape(r.stu_att_name)}</td>
          <td>${escape(time)}</td>
          <td>
            <button class="btn btn-sm btn-primary edit-btn">編輯</button>
            <button class="btn btn-sm btn-danger delete-btn">刪除</button>
          </td>
        `;
        tbody.appendChild(tr);
      });

    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="4" class="text-danger text-center">錯誤：${err.message}</td></tr>`;
    }
  }

  /* ---------------------------------------------------------
    編輯 / 刪除
  --------------------------------------------------------- */
  tbody.addEventListener("click", e => {
    const btn = e.target.closest("button");
    if (!btn) return;

    const tr = btn.closest("tr");
    const id = tr.dataset.id;

    if (btn.classList.contains("edit-btn")) {
      const name = tr.children[1].textContent.trim();
      const time = tr.children[2].textContent.trim().replace(".000000", "");

      editIdInput.value = id;
      editNameInput.value = name;

      const [d, t] = time.split(" ");
      editTimeInput.value = `${d}T${t.slice(0, 5)}`;

      editModal.show();
    }

    if (btn.classList.contains("delete-btn")) {
      if (confirm("確定要刪除？")) deleteRecord(id);
    }
  });

  saveEditBtn.addEventListener("click", async () => {
    const id = editIdInput.value;
    const name = editNameInput.value.trim();
    const time = editTimeInput.value;

    if (!id || !name || !time) return alert("請完整填寫資料");

    const res = await fetch("attendance_api.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "update", id, name, time })
    });

    const data = await res.json();
    if (!data.success) return alert(data.message || "更新失敗");

    alert("更新成功！");
    editModal.hide();
    loadAttendance();
  });

  async function deleteRecord(id) {
    const res = await fetch("attendance_api.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete", id })
    });

    const data = await res.json();
    if (!data.success) return alert(data.message || "刪除失敗");

    alert("刪除成功！");
    loadAttendance();
  }

  /* ---------------------------------------------------------
    缺席提醒（保留你原本規則：只允許單一課程特定時段）
  --------------------------------------------------------- */
  sendAbsenceBtn.addEventListener('click', function() {
    if (!currentCourseTimeId || !currentCourseId) {
      alert("請先選擇一個特定的課程時段！");
      return;
    }

    const ok = confirm(`確定要針對課程 ID: ${currentCourseId} (時段代號: ${currentCourseTimeId}) 發送缺席提醒郵件嗎？\n\n系統會自動檢查是否已超過上課 30 分鐘。`);
    if (!ok) return;

    sendAbsenceBtn.disabled = true;
    sendAbsenceBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> 發送中...';

    fetch('send_absence_mail.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        'course_ti_id': currentCourseTimeId,
        'cour_id': currentCourseId
      })
    })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        const absentList = (data.absent_students || []).join(', ');
        alert(`發送成功！\n已發送 ${data.sent_count} 封缺席提醒郵件。\n缺席學生：${absentList}`);
      } else {
        alert('發送失敗：' + (data.message || '未知錯誤'));
      }
    })
    .catch(err => {
      console.error(err);
      alert('郵件發送請求失敗，請檢查網路或後端設定。');
    })
    .finally(() => {
      sendAbsenceBtn.disabled = false;
      sendAbsenceBtn.innerHTML = '<i class="fas fa-envelope-exclamation"></i> 發送今日缺席提醒';
    });
  });

  function escape(str) {
    return String(str).replace(/[&<>"']/g, s => ({
      "&": "&amp;", "<": "&lt;", ">": "&gt;",
      '"': "&quot;", "'": "&#039;"
    })[s]);
  }

  /* ---------------------------------------------------------
    初始化
  --------------------------------------------------------- */
  // ✅ 初始：所有課程 → 時段可下拉 + 顯示所有時段
  buildTimeOptions("");
  setTimeSelection("", "全部時段");
  timeBtn.disabled = false;

  loadAttendance();
});
