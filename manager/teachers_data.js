document.getElementById("addTeacherBtn").addEventListener("click", function () { 
    const name = document.getElementById("name").value.trim();
    const account = document.getElementById("account").value.trim();
    const password = document.getElementById("password").value.trim();
    const gender = document.getElementById("gender").value;
    const line_id = document.getElementById("line_id").value.trim();
    const phone = document.getElementById("phone").value.trim();
    const joining_date = document.getElementById("joining_date").value;
    const resignation = document.getElementById("resignation").value;
    const status = document.getElementById("status").value;

    if (!name || !account || !password || !gender || !line_id || !phone || !joining_date || !status) {
        alert("請填寫所有必填欄位！");
        return;
    }

    const formData = new FormData();
    formData.append("name", name);
    formData.append("account", account);
    formData.append("password", password);
    formData.append("gender", gender);
    formData.append("line_id", line_id);
    formData.append("phone", phone);
    formData.append("joining_date", joining_date);
    formData.append("resignation", resignation);
    formData.append("status", status);

    fetch("add_teacher.php", {
        method: "POST",
        body: formData,
    })
    .then((res) => res.json())
    .then((data) => {
        if (data.success) {
            alert("新增成功！老師ID為：" + data.tea_id);

            // 新增成功後更新表格資料
            fetchTeachers();  // 假設這是一個獲取老師資料的函式

            window.location.reload();
        } else {
            alert("錯誤：" + data.message);
        }
    })
    .catch((err) => {
        alert("發生錯誤：" + err.message);
    });
});

// 假設這是一個用來更新老師資料的函式
function fetchTeachers() {
    fetch("php/get_teachers.php")
    .then(response => response.json())
    .then(teachers => {
        teachers.forEach((teacher, index) => { 
            const row = `
                <tr>
                    <td>${index + 1}</td>
                    <td>${teacher.tea_name}</td>
                    <td>${teacher.tea_gender}</td>
                    <td>${teacher.tea_account_number}</td>
                    <td>${teacher.tea_password}</td>

                    <td>
                        <button class="editBtn">編輯</button>
                        <button class="deleteBtn">刪除</button>
                    </td>
                </tr>
            `;
            document.querySelector("#teacherTable tbody").innerHTML += row;
        });
    })
    .catch(err => {
        console.error("獲取老師資料失敗：", err);
    });
}

//即時搜尋功能
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('search-input');
  
    searchInput.addEventListener('input', function () {
      const keyword = this.value.toLowerCase();
      const teacherRows = document.querySelectorAll('#teacher-list tr'); // 每次重新抓取
      teacherRows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(keyword) ? '' : 'none';
      });
    });
  });
  