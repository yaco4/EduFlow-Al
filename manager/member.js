// DOM 元素
const tbody = document.getElementById("member-body");
const searchInput = document.getElementById("search-member");
const stateFilterMember = document.getElementById("state-filter-member");
const noResultMessage = document.getElementById("no-result-message");

// 初始化
window.onload = () => {
  loadMembers();
  setupPasswordToggle();
};

// 取得會員資料
async function loadMembers(forceReload = false) {
  try {
    const res = await fetch("get_member.php" + (forceReload ? "?t=" + Date.now() : ""));
    const members = await res.json();
    renderMembers(members);
  } catch (err) {
    console.error("讀取會員資料錯誤：", err);
  }
}

// 渲染會員表格
function renderMembers(members) {
  tbody.innerHTML = "";
  if (!members.length) {
    noResultMessage.style.display = "block";
    return;
  }
  noResultMessage.style.display = "none";

  members.forEach((m) => {
  const tr = document.createElement("tr");
  tr.dataset.state = m.mem_state;
    tr.innerHTML = `
      <td>${m.mem_id}</td>
      <td>${m.mem_student_name}</td>
      <td>${m.mem_parent_name}</td>
      <td>${genderToText(m.mem_gender)}</td>
      <td>${m.mem_contact_number}</td>
      <td>${m.mem_account_number}</td>
      <td>
        <button class="btn btn-sm ${m.mem_state == 0 ? "btn-success" : "btn-secondary"} state-btn" 
                data-id="${m.mem_id}">
          ${m.mem_state == 0 ? "✅啟用" : "🚫停用"}
        </button>
      </td>
      <td>
  <button class="btn btn-sm btn-primary edit-btn" data-member='${JSON.stringify(m)}'>編輯</button>
        <button class="btn btn-danger btn-sm delete-btn" data-id="${m.mem_id}">刪除</button>
      </td>
    `;
    tbody.appendChild(tr);
  });

  document.querySelectorAll(".state-btn").forEach(btn =>
    btn.addEventListener("click", () => toggleMemberState(btn.dataset.id))
  );
  bindEditButtons();
}

// SweetAlert 切換狀態
async function toggleMemberState(id) {
  const result = await Swal.fire({
    title: "確認切換狀態？",
    text: "此操作將更改會員的啟用／停用狀態",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "確定",
    cancelButtonText: "取消"
  });
  if (!result.isConfirmed) return;

  const formData = new FormData();
  formData.append("mem_id", id);

  try {
    console.log('toggleMemberState -> sending mem_id=', id);
    const res = await fetch("update_member_state.php?nocache=" + Date.now(), {
      method: "POST",
      body: formData
    });

    let data;
    try {
      data = await res.json();
    } catch (parseErr) {
      const txt = await res.text();
      console.error('toggleMemberState -> invalid JSON response:', txt);
      Swal.fire({ icon: 'error', title: '回應解析錯誤', text: txt });
      return;
    }

    if (data && data.success) {
      await Swal.fire({ icon: "success", text: "會員狀態已更新！" });
      await loadMembers(true);
    } else {
      Swal.fire({ icon: "error", text: data.message || "更新失敗" });
    }
  } catch (err) {
    console.error('toggleMemberState -> fetch error:', err);
    Swal.fire({ icon: "error", text: "發生錯誤：" + err.message });
  }
}

// 其他功能不變
function bindEditButtons() {
  document.querySelectorAll(".edit-btn").forEach((btn) => {
    const memberData = JSON.parse(btn.getAttribute("data-member"));
    btn.addEventListener("click", () => openEditModal(memberData));
  });
}

function genderToText(value) {
  if (value == 0) return "男";
  if (value == 1) return "女";
  return "其他";
}

// 搜尋
searchInput.addEventListener("input", () => {
  applyMemberFilters();
});

if (stateFilterMember) stateFilterMember.addEventListener('change', applyMemberFilters);

function applyMemberFilters() {
  const keyword = (searchInput.value || '').toLowerCase();
  const state = stateFilterMember ? stateFilterMember.value : '';
  const rows = tbody.querySelectorAll("tr");
  let found = false;
  rows.forEach((row) => {
    const textMatch = row.innerText.toLowerCase().includes(keyword);
    const stateMatch = !state || String(row.dataset.state) === String(state);
    const show = textMatch && stateMatch;
    row.style.display = show ? "" : "none";
    if (show) found = true;
  });
  noResultMessage.style.display = found ? "none" : "block";
}

// 密碼顯示/隱藏
function setupPasswordToggle() {
  document.querySelectorAll(".toggle-password").forEach((btn) => {
    btn.addEventListener("click", () => {
      const input = document.getElementById(btn.dataset.target);
      input.type = input.type === "password" ? "text" : "password";
      btn.textContent = input.type === "password" ? "👁️" : "🙈";
    });
  });
}

// 刪除會員
document.addEventListener("click", async (e) => {
  if (e.target.classList.contains("delete-btn")) {
    const id = e.target.dataset.id;
    const result = await Swal.fire({
      title: "確認刪除？",
      text: "刪除後將無法恢復會員資料",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "刪除",
      cancelButtonText: "取消"
    });
    if (!result.isConfirmed) return;

    console.log('delete member -> sending id=', id);
    try {
      const res = await fetch("delete_member.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id })
      });

      let data;
      try {
        data = await res.json();
      } catch (parseErr) {
        const txt = await res.text();
        console.error('delete -> invalid JSON response:', txt);
        Swal.fire({ icon: 'error', title: '回應解析錯誤', text: txt });
        return;
      }

      if (data.success || data.status === "success") {
        await Swal.fire({ icon: "success", text: "刪除成功！" });
        await loadMembers(true);
      } else {
        Swal.fire({ icon: "error", text: data.message || "刪除失敗" });
      }
    } catch (err) {
      console.error('delete -> fetch error:', err);
      Swal.fire({ icon: "error", text: "刪除時發生錯誤：" + err.message });
    }
  }
});

// 編輯
function openEditModal(member) {
  document.getElementById("edit-member-id").value = member.mem_id;
  document.getElementById("edit-member-student-name").value = member.mem_student_name;
  document.getElementById("edit-member-parent-name").value = member.mem_parent_name;
  document.getElementById("edit-member-gender").value = member.mem_gender;
  document.getElementById("edit-member-contact-number").value = member.mem_contact_number;
  document.getElementById("edit-member-account-number").value = member.mem_account_number;
  // 不預填密碼，編輯時若不填則不變更密碼
  document.getElementById("edit-member-password").value = '';
  document.getElementById("edit-member-state").value = member.mem_state;
  new bootstrap.Modal(document.getElementById("editMemberModal")).show();
}

// 編輯確認儲存
document.getElementById("confirm-edit-member").addEventListener("click", async () => {
  const updatedMember = {
    mem_id: document.getElementById("edit-member-id").value,
    mem_student_name: document.getElementById("edit-member-student-name").value,
    mem_parent_name: document.getElementById("edit-member-parent-name").value,
    mem_gender: document.getElementById("edit-member-gender").value,
    mem_contact_number: document.getElementById("edit-member-contact-number").value,
    mem_account_number: document.getElementById("edit-member-account-number").value,
    mem_password: document.getElementById("edit-member-password").value,
    mem_state: document.getElementById("edit-member-state").value,
  };

  if (!updatedMember.mem_student_name || !updatedMember.mem_contact_number || !updatedMember.mem_account_number) {
    Swal.fire({ icon: "warning", text: "請填寫所有必要欄位！" });
    return;
  }

  try {
    console.log('edit member -> sending', updatedMember);
    const res = await fetch("edit_member1.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(updatedMember),
    });

    let data;
    try {
      data = await res.json();
    } catch (parseErr) {
      const txt = await res.text();
      console.error('edit_member -> invalid JSON response:', txt);
      Swal.fire({ icon: 'error', title: '回應解析錯誤', text: txt });
      return;
    }

    if (data.success) {
      Swal.fire({ icon: "success", text: "資料已更新！" });
      const modal = bootstrap.Modal.getInstance(document.getElementById("editMemberModal"));
      modal.hide();
      await loadMembers(true);
    } else {
      Swal.fire({ icon: "error", text: data.message || "更新失敗" });
    }
  } catch (err) {
    console.error('edit_member -> fetch error:', err);
    Swal.fire({ icon: "error", text: "更新資料時發生錯誤：" + err.message });
  }
});
