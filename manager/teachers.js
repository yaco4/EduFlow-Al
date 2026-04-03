document.addEventListener('DOMContentLoaded', () => {
  const teacherBody = document.getElementById('teacher-body');
  const searchInput = document.getElementById('search-teacher');
  const stateFilter = document.getElementById('state-filter-teacher');
  const noResultMessage = document.getElementById('no-result-message');

  // 共用：檢查多個必填欄位，失敗時顯示錯誤並 focus
  function validateRequired(fields) {
    for (const f of fields) {
      const el = f.el;
      const val = (el && (el.value ?? '')).toString().trim();
      if (!val) {
        Swal.fire({ icon: 'error', text: `${f.label} 為必填欄位` });
        try { el.focus(); } catch (e) {}
        return false;
      }
    }
    return true;
  }

  // ---------- 密碼顯示 / 隱藏 ----------
  document.addEventListener('click', e => {
    if (e.target.classList.contains('toggle-password')) {
      const input = document.getElementById(e.target.dataset.target);
      input.type = input.type === 'password' ? 'text' : 'password';
      e.target.textContent = input.type === 'password' ? '👁️' : '🙈';
    }
  });

  // ---------- 取得老師資料 ----------
  async function fetchTeachers(forceReload = false) {
    try {
      const res = await fetch('get_teachers.php' + (forceReload ? '?t=' + Date.now() : ''));
      const data = await res.json();
      renderTeachers(data);
    } catch (err) {
      console.error('讀取老師資料錯誤：', err);
    }
  }

  // ---------- 渲染老師表格 ----------
  function renderTeachers(teachers) {
    teacherBody.innerHTML = '';
    if (!teachers.length) {
      noResultMessage.style.display = 'block';
      return;
    }
    noResultMessage.style.display = 'none';

    teachers.forEach(teacher => {
  const tr = document.createElement('tr');
  tr.dataset.state = teacher.tea_state;
      tr.innerHTML = `
        <td>${teacher.tea_id}</td>
        <td><img src="${teacher.tea_image ? teacher.tea_image : 'images/default.png'}" 
                 style="width:50px;height:50px;object-fit:cover;" class="rounded-circle"></td>
        <td>${teacher.tea_name}</td>
        <td>${teacher.tea_gender == 0 ? '男' : teacher.tea_gender == 1 ? '女' : '其他'}</td>
        <td>${teacher.tea_introduction || ''}</td>
        <td>${teacher.tea_contact_number || ''}</td>
        <td>${teacher.tea_line_id || ''}</td>
        <td>${teacher.tea_account_number}</td>
        <td>
          <button class="btn btn-sm ${teacher.tea_state == 0 ? 'btn-success' : 'btn-secondary'} state-btn" 
                  data-id="${teacher.tea_id}">
            ${teacher.tea_state == 0 ? '✅啟用' : '🚫停用'}
          </button>
        </td>
        <td>${teacher.tea_joining_date || ''}</td>
        <td>${teacher.tea_resignation_date || ''}</td>
        <td>
          <button class="btn btn-sm btn-primary edit-btn" data-id="${teacher.tea_id}">編輯</button>
          <button class="btn btn-sm btn-danger delete-btn" data-id="${teacher.tea_id}">刪除</button>
        </td>
      `;
      teacherBody.appendChild(tr);
    });

    document.querySelectorAll('.edit-btn').forEach(btn => {
      btn.addEventListener('click', () => openEditModal(btn.dataset.id));
    });
    document.querySelectorAll('.delete-btn').forEach(btn => {
      btn.addEventListener('click', () => deleteTeacher(btn.dataset.id));
    });
    document.querySelectorAll('.state-btn').forEach(btn => {
      btn.addEventListener('click', () => toggleTeacherState(btn.dataset.id));
    });
  }

  // ---------- 搜尋 + 下拉篩選 ----------
  function applyFilters() {
    const keyword = (searchInput.value || '').toLowerCase();
    const state = (stateFilter && stateFilter.value !== undefined) ? stateFilter.value : '';
    let hasVisible = false;
    document.querySelectorAll('#teacher-body tr').forEach(tr => {
      const textMatch = tr.textContent.toLowerCase().includes(keyword);
      const stateMatch = !state || String(tr.dataset.state) === String(state);
      const show = textMatch && stateMatch;
      tr.style.display = show ? '' : 'none';
      if (show) hasVisible = true;
    });
    noResultMessage.style.display = hasVisible ? 'none' : 'block';
  }

  searchInput.addEventListener('input', applyFilters);
  if (stateFilter) stateFilter.addEventListener('change', applyFilters);

  // ---------- 新增老師 ----------
  const addForm = document.getElementById('add-teacher-form');
  const addPhotoInput = addForm.querySelector('input[name="photo"]');
  const addPreview = document.createElement('img');
  addPreview.style.maxWidth = '120px';
  addPreview.style.marginTop = '10px';
  addPhotoInput.parentNode.appendChild(addPreview);

  addPhotoInput.addEventListener('change', e => {
    const file = e.target.files[0];
    if (!file) return (addPreview.src = '');
    const reader = new FileReader();
    reader.onload = () => (addPreview.src = reader.result);
    reader.readAsDataURL(file);
  });

  addForm.addEventListener('submit', async e => {
    e.preventDefault();
    // client-side required fields
    const addName = addForm.querySelector('input[name="cname"]');
    const addPhone = addForm.querySelector('input[name="phone"]');
    const addAcc = addForm.querySelector('input[name="acc"]');
    const addPass = addForm.querySelector('input[name="pass"]') || document.getElementById('add-teacher-pass');
    const addJoin = addForm.querySelector('input[name="joiningdate"]');

    if (!validateRequired([
      { el: addName, label: '姓名' },
      { el: addPhone, label: '聯絡電話' },
      { el: addAcc, label: '帳號' },
      { el: addPass, label: '密碼' },
      { el: addJoin, label: '入職日期' }
    ])) return;

    const formData = new FormData(addForm);
    const res = await fetch('add_teacher1_res.php', { method: 'POST', body: formData });
    const data = await res.json();
    Swal.fire({ icon: data.success ? 'success' : 'error', text: data.message });
    if (data.success) {
      addForm.reset();
      addPreview.src = '';
      bootstrap.Modal.getInstance(document.getElementById('addTeacherModal')).hide();
      await fetchTeachers(true);
    }
  });

  // ---------- 編輯老師 ----------
  const editModal = new bootstrap.Modal(document.getElementById('editTeacherModal'));
  const editPhotoInput = document.getElementById('edit-teacher-photo');
  const editPreview = document.getElementById('current-teacher-photo');

  editPhotoInput.addEventListener('change', e => {
    const file = e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => (editPreview.src = reader.result);
    reader.readAsDataURL(file);
  });

  async function openEditModal(id) {
    const res = await fetch('get_teachers.php?t=' + Date.now());
    const teachers = await res.json();
    const t = teachers.find(x => x.tea_id == id);
    if (!t) return;

    document.getElementById('edit-teacher-hidden-id').value = t.tea_id;
    document.getElementById('edit-teacher-id').value = t.tea_id;
    document.getElementById('edit-teacher-name').value = t.tea_name;
    document.getElementById('edit-teacher-gender').value = t.tea_gender;
    document.getElementById('edit-teacher-bio').value = t.tea_introduction;
    document.getElementById('edit-teacher-phone').value = t.tea_contact_number;
    document.getElementById('edit-teacher-lineid').value = t.tea_line_id;
    document.getElementById('edit-teacher-acc').value = t.tea_account_number;
    document.getElementById('edit-teacher-pass').value = ''; // 密碼不顯示 hash
    document.getElementById('edit-teacher-state').value = t.tea_state;
    document.getElementById('edit-teacher-joiningdate').value = t.tea_joining_date;
    document.getElementById('edit-teacher-resignationdate').value = t.tea_resignation_date || '';
    // 當編輯窗開啟時，如果已有離職日期則確保狀態為停用；同時監聽離職日變更，若有值則自動設為停用，清空則設回啟用
    const editResignationInput = document.getElementById('edit-teacher-resignationdate');
    const editStateSelect = document.getElementById('edit-teacher-state');
    if (editResignationInput.value) {
      editStateSelect.value = '1';
    }
    // 移除舊的 listener 以避免重複綁定（若多次打開 modal）
    if (editResignationInput._resignListener) {
      editResignationInput.removeEventListener('change', editResignationInput._resignListener);
    }
    editResignationInput._resignListener = function () {
      if (editResignationInput.value) {
        editStateSelect.value = '1';
      } else {
        editStateSelect.value = '0';
      }
    };
    editResignationInput.addEventListener('change', editResignationInput._resignListener);
    editPreview.src = t.tea_image || 'images/default.png';

    editModal.show();
  }

  // ---------- 編輯儲存 ----------
  // 編輯儲存：抽成函式，並綁在按鈕 click 與表單 submit
  const editForm = document.getElementById('edit-teacher-form');
  async function saveEditTeacher(e) {
    if (e && e.preventDefault) e.preventDefault();

    const editName = document.getElementById('edit-teacher-name');
    const editPhone = document.getElementById('edit-teacher-phone');
    const editAcc = document.getElementById('edit-teacher-acc');
    const editPass = document.getElementById('edit-teacher-pass');
    const editJoin = document.getElementById('edit-teacher-joiningdate');

    // 強化檢查：明確檢查 name 不可為空或只含空白
    if (!validateRequired([
      { el: editName, label: '老師姓名' },
      { el: editPhone, label: '電話' },
      { el: editAcc, label: '帳號' },
      { el: editJoin, label: '加入日期' }
    ])) return;

    // 密碼在編輯可以選擇不改：僅在填寫時強制檢查長度（例如最少 6）
    if (editPass && editPass.value && editPass.value.trim().length < 6) {
      Swal.fire({ icon: 'error', text: '密碼長度需至少 6 字元' });
      editPass.focus();
      return;
    }

    const formData = new FormData();
    formData.append('tea_id', document.getElementById('edit-teacher-hidden-id').value);
    formData.append('tea_name', editName.value.trim());
    formData.append('tea_gender', document.getElementById('edit-teacher-gender').value);
    formData.append('tea_contact_number', editPhone.value.trim());
    formData.append('tea_account_number', editAcc.value.trim());
    formData.append('tea_line_id', document.getElementById('edit-teacher-lineid').value.trim());
    formData.append('tea_introduction', document.getElementById('edit-teacher-bio').value);
    formData.append('tea_state', document.getElementById('edit-teacher-state').value);
  formData.append('tea_resignationdate', document.getElementById('edit-teacher-resignationdate').value);
  // 傳入加入日期，讓後端能驗證與更新
  formData.append('tea_joining_date', document.getElementById('edit-teacher-joiningdate').value);
    formData.append('tea_password', editPass.value); // 密碼（若空，後端可選擇不變更）

    if (editPhotoInput.files.length > 0) {
      formData.append('tea_image', editPhotoInput.files[0]);
    }

    try {
      const res = await fetch('edit_teacher1_res.php?nocache=' + Date.now(), {
        method: 'POST',
        body: formData
      });
      const data = await res.json();

      await Swal.fire({
        icon: data.success ? 'success' : 'error',
        text: data.message
      });

      if (data.success) {
        await fetchTeachers(true);
        const modalEl = document.getElementById('editTeacherModal');
        const modal = bootstrap.Modal.getInstance(modalEl);
        modal.hide();
      }
    } catch (err) {
      Swal.fire({ icon: 'error', text: '發生錯誤：' + err.message });
    }
  }

  document.getElementById('confirm-edit-teacher').addEventListener('click', saveEditTeacher);
  if (editForm) editForm.addEventListener('submit', saveEditTeacher);

  // ---------- 刪除老師 ----------
  async function deleteTeacher(id) {
    const result = await Swal.fire({
      title: '確認刪除？',
      text: '刪除後將無法恢復此老師資料',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: '刪除',
      cancelButtonText: '取消'
    });

    if (!result.isConfirmed) return;

    const formData = new FormData();
    formData.append('tea_id', id);

    try {
      const res = await fetch('delete_teacher.php?nocache=' + Date.now(), { method: 'POST', body: formData });
      const data = await res.json();

      if (data.status === 'success' || data.success) {
        await Swal.fire({
          icon: 'success',
          title: '刪除成功',
          text: data.message,
          timer: 1000,
          showConfirmButton: false
        });

        setTimeout(async () => {
          await fetchTeachers(true);
        }, 400);
      } else {
        Swal.fire({ icon: 'error', text: data.message });
      }
    } catch (error) {
      Swal.fire({ icon: 'error', text: '刪除時發生錯誤：' + error.message });
    }
  }

  // ---------- 狀態切換 ----------
  async function toggleTeacherState(id) {
    const result = await Swal.fire({
      title: '確認切換狀態？',
      text: '此操作將更改老師的啟用／停用狀態',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: '確定',
      cancelButtonText: '取消'
    });

    if (!result.isConfirmed) return;

    const formData = new FormData();
    formData.append('tea_id', id);
    try {
      const res = await fetch('update_teacher_state.php?nocache=' + Date.now(), { method: 'POST', body: formData });
      let data;
      try {
        data = await res.json();
      } catch (e) {
        const txt = await res.text();
        console.error('toggleTeacherState -> invalid JSON response:', txt);
        Swal.fire({ icon: 'error', title: '回應解析錯誤', text: txt });
        return;
      }

      if (data.success) {
        Swal.fire({ icon: 'success', text: '狀態已更新' });
        await fetchTeachers(true);
      } else {
        Swal.fire({ icon: 'error', text: data.message });
      }
    } catch (err) {
      console.error('toggleTeacherState -> fetch error:', err);
      Swal.fire({ icon: 'error', text: '發生錯誤：' + err.message });
    }
  }

  // ---------- 初始化 ----------
  fetchTeachers(true);
});
