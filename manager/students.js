document.addEventListener("DOMContentLoaded", () => {
  // 假設的學生資料
  let studentsData = {
    "A班": [
      { id: 1, class: "A班", name: "小明" },
      { id: 2, class: "A班", name: "阿華" },
      { id: 3, class: "A班", name: "小美" },
      { id: 4, class: "A班", name: "志強" }
    ],
    "B班": [
      { id: 1, class: "B班", name: "John" },
      { id: 2, class: "B班", name: "Mary" },
      { id: 3, class: "B班", name: "David" },
      { id: 4, class: "B班", name: "Lisa" }
    ],
    "C班": [
      { id: 1, class: "C班", name: "陳大文" },
      { id: 2, class: "C班", name: "張小英" },
      { id: 3, class: "C班", name: "王小強" },
      { id: 4, class: "C班", name: "何美麗" }
    ]
  };

  let currentClass = "";     // 用來記錄目前顯示的班級 (若 'all' -> 顯示所有)
  let searchQuery = "";      // 搜尋關鍵字
  let editingStudent = null; // 用來記錄「正在編輯的學生 { cls, id }」

  // DOM 元素
  const studentBody   = document.getElementById("student-body");
  const classButtons  = document.querySelectorAll(".student-class-btn");
  const searchInput   = document.getElementById("search-student");
  const saveEditBtn   = document.getElementById("confirm-edit-student");
  const btnConfirmAdd = document.getElementById("confirm-add-student");

  // ============ 1. 初始顯示「所有班級」 ============ //
  renderAllStudents();

  // ============ 2. 班級按鈕 ============ //
  classButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      const className = btn.getAttribute("data-class");
      currentClass = className;

      if (className === "all") {
        renderAllStudents(searchQuery);
      } else {
        renderClassStudents(className, searchQuery);
      }
    });
  });

  // ============ 3. 搜尋功能 ============ //
  searchInput.addEventListener("input", () => {
    searchQuery = searchInput.value.trim();
    if (currentClass && currentClass !== "all") {
      renderClassStudents(currentClass, searchQuery);
    } else {
      renderAllStudents(searchQuery);
    }
  });

  // ============ 4. 「新增學生」Modal - 確認新增 ============ //
  btnConfirmAdd.addEventListener("click", () => {
    const nameInput  = document.getElementById("new-student-name");
    const classSelect= document.getElementById("new-student-class");
    const idInput    = document.getElementById("new-student-id");

    let newName  = nameInput.value.trim();
    let newClass = classSelect.value.trim();
    let newId    = parseInt(idInput.value, 10);

    if (!newName || !newClass || isNaN(newId)) {
      alert("請確實填寫學生姓名、班級、編號！");
      return;
    }

    // 若該班級不存在 => 建立空陣列
    if (!studentsData[newClass]) {
      studentsData[newClass] = [];
    }

    // 檢查是否已有同樣 id
    const idExists = studentsData[newClass].some(stu => stu.id === newId);
    if (idExists) {
      alert(`編號 ${newId} 在 ${newClass} 已存在！`);
      return;
    }

    // 新增
    studentsData[newClass].push({
      id: newId,
      class: newClass,
      name: newName
    });

    // 按照 id 排序
    studentsData[newClass].sort((a, b) => a.id - b.id);

    // 重新渲染
    if (currentClass === newClass) {
      renderClassStudents(newClass, searchQuery);
    } else if (currentClass === "all") {
      renderAllStudents(searchQuery);
    } else {
      // 若當前不是 all 也不是 newClass
      currentClass = newClass;
      renderClassStudents(newClass, searchQuery);
    }

    // 關閉 Modal
    let addModal = bootstrap.Modal.getInstance(document.getElementById("addStudentModal"));
    addModal.hide();

    // 清空
    nameInput.value = "";
    idInput.value   = "";
  });

  // ============ 5. 編輯學生 - 確認編輯 ============ //
  saveEditBtn.addEventListener("click", () => {
    if (!editingStudent) return;
  
    const newClass = document.getElementById("edit-student-class").value.trim();
    const newName  = document.getElementById("edit-student-name").value.trim();
  
    if (!newClass || !newName) {
      alert("請確實填寫班級與姓名！");
      return;
    }
  
    const oldClass = editingStudent.cls;
    const oldId    = editingStudent.id;
  
    // 找原本的學生資料
    const student = studentsData[oldClass].find(s => s.id === oldId);
    if (!student) {
      alert("找不到原始學生資料，無法編輯！");
      return;
    }
  
    // 若新班級不存在，先建立
    if (!studentsData[newClass]) {
      studentsData[newClass] = [];
    }
  
    // ✅ 檢查：新班級中是否已有相同 ID 的學生（排除自己）
    const conflict = studentsData[newClass].some(s => s.id === oldId && !(s === student && newClass === oldClass));
    if (conflict) {
      alert(`無法儲存：${newClass} 已經有編號 ${oldId} 的學生，請確認後再修改！`);
      return; // ✅ 中止更新
    }
  
    if (newClass !== oldClass) {
      // 從舊班移除
      studentsData[oldClass] = studentsData[oldClass].filter(s => s.id !== oldId);
      // 舊班重新編號
      studentsData[oldClass].forEach((stu, idx) => stu.id = idx + 1);
  
      // 更新學生資訊並加入新班
      student.class = newClass;
      student.name = newName;
      studentsData[newClass].push(student);
    } else {
      // 沒換班，直接更新姓名
      student.name = newName;
    }
  
    // 重新渲染畫面
    if (currentClass === "all") {
      renderAllStudents(searchQuery);
    } else {
      renderClassStudents(currentClass, searchQuery);
    }
  
    // 關閉編輯 Modal
    let editModal = bootstrap.Modal.getInstance(document.getElementById("editStudentModal"));
    editModal.hide();
  });
  
  

  // ============ 渲染所有班級 ============ //
  function renderAllStudents(query = "") {
    studentBody.innerHTML = "";
    let hasData = false;

    Object.keys(studentsData).forEach((cls) => {
      // 篩選符合搜尋
      const filtered = studentsData[cls].filter(stu => stu.name.includes(query));
      if (filtered.length > 0) {
        hasData = true;
        renderClassData(cls, filtered);
      }
    });

    if (!hasData) {
      studentBody.innerHTML = `<tr><td colspan="4" class="text-center text-danger">查無結果</td></tr>`;
    }
  }

  // ============ 渲染指定班級 ============ //
  function renderClassStudents(cls, query = "") {
    if (cls === "all") {
      renderAllStudents(query);
      return;
    }

    studentBody.innerHTML = "";
    if (!studentsData[cls]) {
      studentBody.innerHTML = `<tr><td colspan="4" class="text-center text-danger">無此班級</td></tr>`;
      return;
    }

    const filtered = studentsData[cls].filter(stu => stu.name.includes(query));
    if (filtered.length > 0) {
      renderClassData(cls, filtered);
    } else {
      studentBody.innerHTML = `<tr><td colspan="4" class="text-center text-danger">該班無學生或查無結果</td></tr>`;
    }
  }

  // ============ 真正把篩好的資料加入 <tbody> ============ //
  function renderClassData(className, records) {
    records.forEach((record) => {
      const tr = document.createElement("tr");

      // 班級
      const tdClass = document.createElement("td");
      tdClass.textContent = record.class;
      tdClass.className = "fw-bold text-primary text-center";

      // 編號
      const studentIdFormatted = `${record.class[0]}${String(record.id).padStart(4, "0")}`;
      const tdId = document.createElement("td");
      tdId.textContent = studentIdFormatted;

      // 姓名
      const tdName = document.createElement("td");
      tdName.textContent = record.name;

      // 操作按鈕
      const tdActions = document.createElement("td");
      const editBtn = document.createElement("button");
      editBtn.className = "btn btn-warning btn-sm me-2";
      editBtn.textContent = "編輯";
      editBtn.addEventListener("click", () => openEditModal(className, record));

      const deleteBtn = document.createElement("button");
      deleteBtn.className = "btn btn-danger btn-sm";
      deleteBtn.textContent = "刪除";
      deleteBtn.addEventListener("click", () => deleteRecord(className, record.id));

      tdActions.appendChild(editBtn);
      tdActions.appendChild(deleteBtn);

      tr.appendChild(tdClass);
      tr.appendChild(tdId);
      tr.appendChild(tdName);
      tr.appendChild(tdActions);
      studentBody.appendChild(tr);
    });
  }

  // ============ 點擊「編輯」按鈕 ============ //
  function openEditModal(cls, student) {
    editingStudent = { cls, id: student.id };

    // 輸入新班級 & 新姓名
    document.getElementById("edit-student-class").value = cls;
    document.getElementById("edit-student-name").value  = student.name;

    // 顯示 Modal
    let editModal = new bootstrap.Modal(document.getElementById("editStudentModal"));
    editModal.show();
  }

  // ============ 刪除學生 ============ //
  function deleteRecord(cls, id) {
    if (!confirm("確定要刪除這位學生嗎？")) return;
    studentsData[cls] = studentsData[cls].filter(s => s.id !== id);
    // 刪除後重新編號
    studentsData[cls].forEach((stu, index) => stu.id = index + 1);

    // 重新渲染
    if (currentClass === "all") {
      renderAllStudents(searchQuery);
    } else {
      renderClassStudents(currentClass, searchQuery);
    }
  }
});

  

  





    
    
 
    
    


//----------------
// 初始化頁面
//----------------
document.addEventListener("DOMContentLoaded", function() {
    console.log("🔄 JavaScript 載入成功！");

    // 取得登入表單
    const loginForm = document.getElementById("login-form");
    if (!loginForm) {
        console.error("❌ login-form 找不到！請確認 HTML 是否正確");
        return;
    }

    loginForm.addEventListener("submit", function(event) {
        event.preventDefault(); // 防止表單提交刷新頁面

        let username = document.getElementById("username").value.trim();
        let password = document.getElementById("password").value.trim();
        let errorMsg = document.getElementById("error-msg");

        console.log("🔑 輸入的帳號:", username);
        console.log("🔒 輸入的密碼:", password);

        let validUsername = "teacher";
        let validPassword = "123456";

        if (username === validUsername && password === validPassword) {
            console.log("✅ 登入成功，跳轉到 dashboard.html");
            alert("🎉 登入成功！即將跳轉...");
            setTimeout(() => {
                window.location.href = "dashboard.html"; 
            }, 1500);
        } else {
            console.log("❌ 帳號或密碼錯誤！");
            errorMsg.textContent = "帳號或密碼錯誤，請重試";
            errorMsg.style.color = "red";
        }
    });
});

