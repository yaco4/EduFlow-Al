function openLocationModal() {
    openModal('location-modal');
}

function closeLocationModal() {
    closeModal('location-modal');
}

document.addEventListener("DOMContentLoaded", function() {
    loadLocations();
});

function loadLocations() {
    fetch('get_locations.php')
        .then(response => response.json())
        .then(data => {
            const tableBody = document.querySelector('#location-table tbody');
            tableBody.innerHTML = '';

            data.forEach(location => {
                        const row = document.createElement('tr');
                        row.setAttribute('data-id', location.pla_id);
                        row.setAttribute('data-state', location.pla_state);
                row.innerHTML = `
                    <td>${location.pla_id}</td>
                    <td>${location.pla_pace_name}</td>
                    <td>${location.pla_capacity}</td>
                    <td>${convertStatusToText(location.pla_state)}</td>
                    <td>
                        <button class="button edit-btn" data-id="${location.pla_id}">編輯</button>
                        <button class="button delete-btn" data-id="${location.pla_id}">刪除</button>
                    </td>
                `;
                tableBody.appendChild(row);
            });

            document.querySelectorAll('.edit-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    console.log('點擊了編輯按鈕，ID是:', id);
                    editRow(this, 'location');
                });
            });

            document.querySelectorAll('.delete-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    deleteLocation(this, id);
                });
            });
        })
        .catch(error => {
            alert('讀取地點資料失敗');
            console.error('Error:', error);
        });
}

function convertStatusToText(status) {
    const statusMap = { 0: '🟢可借用', 1: '⚠️維修中', 2: '🔴使用中' };
    return statusMap[status] || '未知';
}
// 打開模態視窗
function openModal(id) {
    document.getElementById(id).style.display = "flex";
}

// 關閉模態視窗
function closeModal(id) {
    document.getElementById(id).style.display = "none";
}

// 送出資料到後端
function addLocation() {
    const name = document.getElementById("modal-location-name").value.trim();
    const capacity = Number(document.getElementById("modal-capacity").value.trim());
    const status = Number(document.getElementById("modal-location-status").value);

    if (!name || isNaN(capacity) || capacity <= 0 || isNaN(status)) {
        alert("請填寫完整且有效的資訊");
        return;
    }

    // 使用 fetch() 送出資料
    fetch("add_location.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `name=${encodeURIComponent(name)}&capacity=${encodeURIComponent(capacity)}&status=${encodeURIComponent(status)}`
    })
    .then(response => response.json()) // 解析 JSON 回應
    .then(data => {
        if (data.status === "success") {
            alert("✅ 新地點已新增！");
            loadLocations(); // 重新載入地點列表
            closeModal("location-modal"); // 關閉模態視窗
        } else {
            alert("❌ 新增地點失敗: " + data.message);
        }
    })
    .catch(error => {
        alert("⚠️ 發生錯誤，請稍後再試！");
        console.error("Error:", error);
    });
}


function deleteLocation(button, id) {
    if (!confirm("確定要刪除嗎？")) return;

    fetch('delete_location.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${id}`
    })
    .then(response => response.text())
    .then(data => {
        if (data.trim() === 'success') {
            alert("地點已刪除");
            loadLocations();
        } else {
            alert("刪除失敗，請稍後再試");
        }
    })
    .catch(error => {
        alert("發生錯誤，請稍後再試");
        console.error('Error:', error);
    });
}

function editRow(button, type) {
    const id = button.getAttribute('data-id');
    // delegate to openModal which fills fields for edit mode
    openModal('location-modal', 'edit', id);
}


// 將狀態文字轉換為對應的數字
function convertStatusToValue(statusText) {
    const statusMap = { "🟢可借用": 0, "⚠️維修中": 1, "🔴使用中": 2 };
    return statusMap[statusText] || 0;
}


function saveRow(button) {
    const row = button.closest("tr");
    const id = row.cells[0].querySelector("input").value; // 確保 ID 正確
    const nameInput = row.cells[1].querySelector("input");
    const capacityInput = row.cells[2].querySelector("input");
    const statusSelect = row.cells[3].querySelector("select");

    const name = nameInput ? nameInput.value.trim() : "";
    const capacity = capacityInput ? parseInt(capacityInput.value.trim(), 10) : NaN;
    const status = statusSelect ? parseInt(statusSelect.value, 10) : NaN;

    console.log(`🔹 id=${id}, name=${name}, capacity=${capacity}, status=${status}`);

    if (name || isNaN(capacity) || isNaN(status)) {
        alert("地點名稱、容納人數或狀態無效，請檢查數據");
        return;
    }

    fetch("update_location.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `id=${encodeURIComponent(id)}&name=${encodeURIComponent(name)}&capacity=${encodeURIComponent(capacity)}&status=${encodeURIComponent(status)}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === "success") {
            alert("更新成功！");
            location.reload();
        } else {
            alert("更新失敗：" + data.message);
        }
    })
    .catch(error => {
        console.error("更新錯誤:", error);
        alert("更新時發生錯誤，請稍後再試。");
    });
}



function saveLocationData(id, name, capacity, status) {
    console.log(`🚀 送出更新請求: id=${id}, name=${name}, capacity=${capacity}, status=${status}`);

    // 確保數據有效
    if (isNaN(capacity) || capacity <= 0 || isNaN(status)) {
        console.error("❌ 錯誤: 容納人數或狀態無效");
        alert("容納人數或狀態無效，請檢查數據");
        return;
    }

    fetch('update_location.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${id}&name=${encodeURIComponent(name)}&capacity=${encodeURIComponent(capacity)}&status=${encodeURIComponent(status)}`
    })
    .then(response => response.json())
    .then(data => {
        console.log("🌍 伺服器回應:", data);
        if (data.status === "success") {
            alert("地點更新成功");
            loadLocations();
        } else {
            console.error("❌ 伺服器錯誤: ", data.message);
            alert("更新失敗: " + data.message);
        }
    })
    .catch(error => {
        console.error("❌ 連線錯誤:", error);
        alert("發生錯誤，請稍後再試");
    });
}

function updateLocation(id) {
    const name = document.getElementById("modal-location-name").value.trim();
    const capacity = Number(document.getElementById("modal-capacity").value.trim());
    const status = Number(document.getElementById("modal-location-status").value);

    if (!name || isNaN(capacity) || capacity <= 0 || isNaN(status)) {
        alert("請填寫完整且有效的資訊");
        return;
    }

    // 使用 fetch() 送出資料
    fetch("update_location.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `id=${encodeURIComponent(id)}&name=${encodeURIComponent(name)}&capacity=${encodeURIComponent(capacity)}&status=${encodeURIComponent(status)}`
    })
    .then(response => response.json()) // 解析 JSON 回應
    .then(data => {
        if (data.status === "success") {
            alert("✅ 地點已更新！");
            loadLocations(); // 重新載入地點列表
            closeModal("location-modal"); // 關閉模態視窗
        } else {
            alert("❌ 更新地點失敗: " + data.message);
        }
    })
    .catch(error => {
        alert("⚠️ 發生錯誤，請稍後再試！");
        console.error("Error:", error);
    });
}


// 打開模態視窗並設定按鈕文字及行為
function openModal(modalId, mode, id = null) {
    const modal = document.getElementById(modalId);
    const modalTitle = modal.querySelector('h2'); // 選取標題
    const modalButton = modal.querySelector('button');

    if (mode === 'edit') {
        const row = document.querySelector(`tr[data-id="${id}"]`);
        const cells = row.querySelectorAll('td');
        const nameValue = cells[1].innerText.trim();
        const capacityValue = cells[2].innerText.trim();
        const statusValue = cells[3].innerText.trim();

        document.getElementById('modal-location-name').value = nameValue;
        document.getElementById('modal-capacity').value = capacityValue;
        document.getElementById('modal-location-status').value = convertStatusToValue(statusValue);

        // **修改標題**
        modalTitle.textContent = "編輯地點";

        // **更新按鈕文字為 "確定編輯"**
        modalButton.textContent = "確定編輯";
        modalButton.setAttribute('onclick', `updateLocation(${id})`);
    } else {
        // **修改標題為 "新增地點"**
        modalTitle.textContent = "新增地點";

        document.getElementById('modal-location-name').value = '';
        document.getElementById('modal-capacity').value = '';
        document.getElementById('modal-location-status').value = 0; // 預設值

        modalButton.textContent = "確定新增";
        modalButton.setAttribute('onclick', 'addLocation()');
    }

    modal.style.display = 'block';
}


function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    modal.style.display = 'none';
}

//即時搜尋功能
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('search-input');
  
        const statusFilter = document.getElementById('location-status-filter');

        function applyLocationFilter() {
            const keyword = (searchInput.value || '').toLowerCase();
            const status = statusFilter?.value;
            const rows = document.querySelectorAll('#location-table tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                let visible = true;
                if (keyword) visible = text.includes(keyword);
                if (visible && status !== '') {
                    const ds = row.getAttribute('data-state');
                    visible = String(ds) === String(status);
                }
                row.style.display = visible ? '' : 'none';
            });
        }

        searchInput.addEventListener('input', applyLocationFilter);
        statusFilter?.addEventListener('change', applyLocationFilter);
  });

  
