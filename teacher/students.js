// students.js
document.addEventListener("DOMContentLoaded", () => {

  // ===== 狀態 =====
  let allStudents      = [];
  let searchQuery      = "";

  let selectedCourseId = "";   // cour_id（第一層課名）
  let selectedGroupKey = "";   // group_key（第二層時段）

  let allCourseGroups  = [];   // listCourses() 回來的每組規律課

  // ===== DOM =====
  const studentBody     = document.getElementById("student-body");
  const searchInput     = document.getElementById("search-student");
  const courseNameRow   = document.getElementById("course-name-row");
  const timeRangeSelect = document.getElementById("time-range");

  if (!studentBody) return;

  // ===== 初始化 =====
  init();

  async function init() {
    await loadCourseGroups();       // 先抓課程+時段 (listCourses)
    buildCourseNameButtons();       // 依 cour_id 產生「課名」按鈕
    buildTimeRangeOptions("");      // ✅ 初始：所有課程 → 要顯示所有時段（可下拉）
    await fetchAndRender();         // 初次載入：顯示這位老師所有課程的學生
  }

  // ===== 搜尋 =====
  if (searchInput) {
    searchInput.addEventListener("input", () => {
      searchQuery = searchInput.value.trim();
      renderStudents();
    });
  }

  // ===== 點課名（第一層） =====
  courseNameRow?.addEventListener("click", (ev) => {
    const btn = ev.target.closest(".course-name-btn");
    if (!btn) return;

    // 切換 active 樣式
    document.querySelectorAll(".course-name-btn").forEach(b => b.classList.remove("active"));
    btn.classList.add("active");

    selectedCourseId = btn.getAttribute("data-cour-id") || "";
    selectedGroupKey = "";

    // ✅ 課名改變 → 重建時段下拉（所有課程時也要列出所有時段）
    buildTimeRangeOptions(selectedCourseId);

    // 重新抓學生
    fetchAndRender();
  });

  // ===== 選擇課程時段（第二層） =====
  timeRangeSelect?.addEventListener("change", () => {
    selectedGroupKey = timeRangeSelect.value || "";
    fetchAndRender();
  });

  // ===== 從後端抓學生（依老師／課程／時段） =====
  async function fetchAndRender() {
    try {
      const params = new URLSearchParams({ action: "read" });

      // ✅ 情境 A：已選某門課（selectedCourseId != ""）
      if (selectedCourseId) {
        params.set("course_id", selectedCourseId);
        if (selectedGroupKey) {
          params.set("group_key", selectedGroupKey);
        }
      }
      // ✅ 情境 B：所有課程（selectedCourseId == ""）
      else {
        // 如果仍是「全部時段」
        if (!selectedGroupKey) {
          params.set("teacher_scope", "1");
        } else {
          // ✅ 在「所有課程」狀態選到某個時段：
          // group_key 內含 cour_id|tea_id|pla_id|week|start|end
          const courId = getCourIdFromGroupKey(selectedGroupKey);
          if (courId) {
            params.set("course_id", String(courId));
            params.set("group_key", selectedGroupKey);
          } else {
            // 解析失敗就退回老師全部課程
            params.set("teacher_scope", "1");
          }
        }
      }

      const res = await fetch(`students_api.php?${params.toString()}`, { cache: "no-store" });
      const data = await res.json().catch(() => []);

      allStudents = Array.isArray(data) ? data : [];

    } catch (err) {
      console.error("讀取學生資料失敗：", err);
      allStudents = [];
    }

    renderStudents();
  }

  // ===== 渲染學生表格 =====
  function renderStudents() {
    let filtered = Array.isArray(allStudents) ? allStudents : [];

    // 搜尋
    if (searchQuery) {
      filtered = filtered.filter(s =>
        String(s.mem_student_name ?? "").includes(searchQuery) ||
        String(s.mem_parent_name ?? "").includes(searchQuery) ||
        String(s.mem_contact_number ?? "").includes(searchQuery)
      );
    }

    if (filtered.length === 0) {
      studentBody.innerHTML = `<tr><td colspan="5" class="text-center text-danger">查無資料</td></tr>`;
      return;
    }

    studentBody.innerHTML = filtered.map((s) => `
      <tr data-id="${escapeAttr(String(s.mem_id))}"
          data-name="${escapeAttr(String(s.mem_student_name ?? ""))}">
        <td>${escapeHtml(s.mem_student_name ?? "")}</td>
        <td>${renderGender(s.mem_gender)}</td>
        <td>${escapeHtml(s.mem_parent_name ?? "")}</td>
        <td>${escapeHtml(s.mem_contact_number ?? "")}</td>
        <td>
          <button class="btn btn-danger btn-sm" data-action="delete">刪除</button>
        </td>
      </tr>
    `).join("");

    bindRowActions();
  }

  // ===== 綁定刪除 =====
  function bindRowActions() {
    studentBody.querySelectorAll("button[data-action='delete']").forEach(btn => {
      btn.addEventListener("click", async (e) => {
        const tr   = e.target.closest("tr");
        if (!tr) return;

        const memId = tr.dataset.id;
        const name  = tr.dataset.name || "";

        if (!confirm(`確定要刪除「${name}」嗎？`)) return;

        try {
          const res = await fetch("students_api.php?action=delete", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ mem_id: memId })
          });

          const result = await res.json();

          if (result.success) {
            allStudents = allStudents.filter(s => String(s.mem_id) !== String(memId));
            renderStudents();
          } else {
            alert(result.error || "刪除失敗");
          }

        } catch (err) {
          console.error(err);
          alert("刪除失敗，請稍後再試");
        }
      });
    });
  }

  // ===== 性別顯示 =====
  function renderGender(g) {
    if (g == 0) return "男";
    if (g == 1) return "女";
    return "其他";
  }

  // ===== 載入所有規律課（listCourses） =====
  async function loadCourseGroups() {
    try {
      const res  = await fetch("students_api.php?action=listCourses", { cache: "no-store" });
      const list = await res.json();
      allCourseGroups = Array.isArray(list) ? list : [];
    } catch (e) {
      console.error("課程載入失敗：", e);
      allCourseGroups = [];
    }
  }

  // ===== 產生課名按鈕（第一層） =====
  function buildCourseNameButtons() {
    if (!courseNameRow) return;

    // 先保留「所有課程」按鈕，其餘移除再重建
    courseNameRow
      .querySelectorAll(".course-name-btn:not([data-cour-id=''])")
      .forEach(el => el.remove());

    const nameMap = new Map(); // cour_id -> 課名
    allCourseGroups.forEach(c => {
      if (!nameMap.has(c.cour_id)) {
        nameMap.set(c.cour_id, c.name);
      }
    });

    for (const [cid, name] of nameMap.entries()) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "course-name-btn student-class-btn";
      btn.dataset.courId = String(cid);
      btn.textContent = name;
      courseNameRow.appendChild(btn);
    }
  }

  // ===== 建立時段選單（第二層） =====
  function buildTimeRangeOptions(courId) {
    if (!timeRangeSelect) return;

    // ✅ 先放「全部時段」
    timeRangeSelect.innerHTML = `<option value="">全部時段</option>`;
    timeRangeSelect.disabled = false;
    selectedGroupKey = "";
    timeRangeSelect.value = "";

    // ✅ 所有課程：列出所有時段（跨課程）
    if (!courId) {
      const used = new Set();
      allCourseGroups.forEach(g => {
        const value = String(g.group_key || "");
        if (!value || used.has(value)) return;
        used.add(value);

        // ✅ 建議 label 加上課名，避免多課程時段看起來一樣
        const label = `${g.name}｜${g.weekday} ${g.time}｜${g.place}`;
        const opt = document.createElement("option");
        opt.value = value;
        opt.textContent = label;
        timeRangeSelect.appendChild(opt);
      });
      return;
    }

    // 有選課程：只列該課程的時段
    const groups = allCourseGroups.filter(c => String(c.cour_id) === String(courId));
    groups.forEach(g => {
      const value = String(g.group_key);
      const label = `${g.weekday} ${g.time}｜${g.place}`;
      const opt   = document.createElement("option");
      opt.value   = value;
      opt.textContent = label;
      timeRangeSelect.appendChild(opt);
    });
  }

  // ===== group_key 解析 cour_id =====
  function getCourIdFromGroupKey(groupKey) {
    const parts = String(groupKey || "").split("|");
    if (parts.length !== 6) return null;
    const cid = parseInt(parts[0], 10);
    return Number.isFinite(cid) && cid > 0 ? cid : null;
  }

  // ===== helpers =====
  function escapeHtml(s){
    return (s ?? '').toString().replace(/[&<>"']/g, ch => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[ch]));
  }
  function escapeAttr(s){
    return (s ?? '').toString().replace(/"/g,'&quot;');
  }

});
