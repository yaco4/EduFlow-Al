// 精簡且正確的 course.js
let courses = []; // 儲存從後端取得的課程
let isSubmitting = false; // 防止重複提交

// 顯示課程卡片
function displayCourses(list) {
    const courseList = document.getElementById('course-list');
    if (!courseList) return;
    courseList.innerHTML = '';

    list.forEach(course => {
        const card = document.createElement('div');
        card.className = 'card course-card mb-3';
        card.id = `course-card-${course.cour_id}`;

        const img = document.createElement('img');
        img.className = 'card-img-top';
        img.alt = '課程圖片';
        img.src = course.cour_image ? `images/${JSUtils.escapeHTML(course.cour_image)}` : 'images/default.jpg';

        const body = document.createElement('div');
        body.className = 'card-body';

        const title = document.createElement('h5');
        title.className = 'card-title';
        title.textContent = course.cour_name || '';

        const info = document.createElement('p');
        info.className = 'card-text small text-muted';
        const stateText = course.cour_state == 0 ? '✅ 開課中' : (course.cour_state == 1 ? '🚫 停課中' : '❌ 已停課');
        const enrolledCount = course.enrolled_count ?? 0;
        const totalCapacity = course.cour_total_people ?? 0;
        const enrollmentInfo = totalCapacity > 0 
            ? `${enrolledCount} / ${totalCapacity} 人` 
            : `${enrolledCount} 人`;
        
        info.innerHTML = `
            <strong>價格：</strong>${JSUtils.escapeHTML(String(course.cour_price || '0'))} 元 •
            <strong> 地點：</strong>${JSUtils.escapeHTML(String(course.place_name || '未設定'))} •
            <strong> 老師：</strong>${JSUtils.escapeHTML(String(course.teacher_name || '未設定'))} •
            <strong> 時間：</strong>${JSUtils.escapeHTML(String(course.cour_start_time || ''))} - ${JSUtils.escapeHTML(String(course.cour_end_time || ''))} •
            <strong> 上課人數：</strong>${enrollmentInfo} •
            <strong> 狀態：</strong>${stateText}
        `;

        const actions = document.createElement('div');
        actions.className = 'mt-2';

        const editLink = document.createElement('a');
        editLink.className = 'btn btn-warning btn-sm me-2';
        editLink.href = `mod_table.php?course_id=${encodeURIComponent(course.cour_id)}`;
        editLink.innerHTML = '<i class="fas fa-edit"></i> 編輯';

        const delBtn = document.createElement('button');
        delBtn.className = 'btn btn-danger btn-sm';
        delBtn.innerHTML = '<i class="fas fa-trash"></i> 刪除';
        delBtn.addEventListener('click', () => deleteCourse(course.cour_id));

        actions.appendChild(editLink);
        actions.appendChild(delBtn);

        body.appendChild(title);
        body.appendChild(info);
        body.appendChild(actions);

        card.appendChild(img);
        card.appendChild(body);
        courseList.appendChild(card);
    });
}

// 取得所有課程
function loadCourses() {
    fetch('get_course.php')
        .then(res => res.json())
        .then(data => {
            if (Array.isArray(data)) courses = data;
            else if (data && Array.isArray(data.courses)) courses = data.courses;
            else if (data && data.success && Array.isArray(data.data)) courses = data.data;
            else courses = [];
            displayCourses(courses);
        })
        .catch(err => console.error('載入課程錯誤:', err));
}

// 根據搜尋字串過濾並顯示
function filterAndDisplay(keyword) {
    const k = (keyword || '').toLowerCase();
    if (!k) return displayCourses(courses);
    const filtered = courses.filter(course =>
        (course.cour_name && course.cour_name.toLowerCase().includes(k)) ||
        (course.teacher_name && course.teacher_name.toLowerCase().includes(k)) ||
        (course.place_name && course.place_name.toLowerCase().includes(k))
    );
    displayCourses(filtered);
}

// 新增課程（送到後端）
function addCourse() {
    if (isSubmitting) return;
    const name = document.getElementById('modal-course-name').value.trim();
    const price = Number(document.getElementById('modal-price').value.trim());
    const totalsessions = Number(document.getElementById('modal-total-sessions').value.trim());
    const totalpeople = Number(document.getElementById('modal-total-people').value.trim());
    const content = document.getElementById('modal-content').value.trim();
    const requirements = document.getElementById('modal-requirements').value.trim();
    const trial = document.querySelector('input[name="cour_trial_remind"]:checked')?.value ?? '0';
    const state = document.querySelector('input[name="cour_state"]:checked')?.value ?? '0';
    const imgFile = document.getElementById('modal-image').files[0];


    // 優化驗證：自動標示錯誤欄位、聚焦第一個錯誤、console 印出所有欄位值
    const errors = [];
    if (!name) errors.push({el: document.getElementById('modal-course-name'), msg: '請輸入課程名稱'});
    if (isNaN(price) || price < 0) errors.push({el: document.getElementById('modal-price'), msg: '價格請輸入大於等於 0 的數字'});
    if (isNaN(totalsessions) || totalsessions < 1) errors.push({el: document.getElementById('modal-total-sessions'), msg: '總堂數請輸入至少 1'});
    if (isNaN(totalpeople) || totalpeople < 1) errors.push({el: document.getElementById('modal-total-people'), msg: '人數上限請輸入至少 1'});
    if (!content) errors.push({el: document.getElementById('modal-content'), msg: '請輸入課程簡介'});
    if (!requirements) errors.push({el: document.getElementById('modal-requirements'), msg: '請輸入課程條件'});

    // 清除舊的 is-invalid 樣式
    ['modal-course-name','modal-price','modal-total-sessions','modal-total-people','modal-content','modal-requirements'].forEach(id => {
        const inp = document.getElementById(id);
        if (inp) inp.classList.remove('is-invalid');
    });

        if (errors.length > 0) {
                // 標示第一個錯誤的欄位並聚焦
                const first = errors[0];
                if (first.el && first.el.classList) first.el.classList.add('is-invalid');
                if (first.el && typeof first.el.focus === 'function') first.el.focus();
                alert(errors.map(e => e.msg).join('\n'));
                // 印出所有欄位值協助除錯
                console.log({
                    name, price, totalsessions, totalpeople, content, requirements, trial, state
                });
                return;
        }

    const imgChk = JSUtils.validateImage(imgFile);
    if (!imgChk.ok) {
        document.getElementById('modal-image').classList.add('is-invalid');
        alert(imgChk.message);
        return;
    }

    isSubmitting = true;
    const saveBtn = document.getElementById('save-button');
    if (saveBtn) { saveBtn.disabled = true; saveBtn.dataset.origText = saveBtn.textContent; saveBtn.textContent = '新增中…'; }

    const fd = new FormData();
    fd.append('cour_name', name);
    fd.append('cour_price', price);
    fd.append('cour_total_sessions', totalsessions);
    fd.append('cour_total_people', totalpeople);
    fd.append('cour_content', content);
    fd.append('cour_requirements', requirements);
    fd.append('cour_trial_remind', trial);
    fd.append('cour_state', state);
    if (imgFile) fd.append('cour_image', imgFile);

    fetch('add_course.php', { method: 'POST', body: fd })
        .then(r => r.text())
        .then(text => {
            console.log('add_course response:', text);
            try {
                const data = JSON.parse(text);
                if (data.success) {
                    alert('✅ 課程新增成功！');
                    // 清空 modal（如果需要）
                    document.getElementById('modal-image').value = '';
                    if (document.getElementById('image-preview')) document.getElementById('image-preview').src = '';
                    loadCourses();
                } else {
                    alert('❌ 課程新增失敗：' + (data.message || ''));
                }
            } catch (err) {
                console.error('無法解析 add_course 回傳:', err);
                alert('後端回傳格式錯誤，請查看 console');
            }
        })
        .catch(err => { console.error('addCourse error', err); alert('發生錯誤'); })
        .finally(() => { isSubmitting = false; if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = saveBtn.dataset.origText || '確定新增'; } });
}

// 更新課程（用於 mod_table.php 編輯頁面）
function updateCourse(courseId) {
    if (isSubmitting) return;
    const name = document.getElementById('modal-course-name').value.trim();
    const price = Number(document.getElementById('modal-price').value.trim());
    const totalsessions = Number(document.getElementById('modal-total-sessions').value.trim());
    const totalpeople = Number(document.getElementById('modal-total-people').value.trim());
    const content = document.getElementById('modal-content').value.trim();
    const requirements = document.getElementById('modal-requirements').value.trim();
    const trial = document.querySelector('input[name="cour_trial_remind"]:checked')?.value ?? '0';
    const state = document.querySelector('input[name="cour_state"]:checked')?.value ?? '0';
    const imgFile = document.getElementById('modal-image').files[0];

    if (!name || isNaN(price) || isNaN(totalsessions) || isNaN(totalpeople) || !content || !requirements) {
        alert('請填寫完整且有效的課程資訊');
        return;
    }

    const imgChk = JSUtils.validateImage(imgFile);
    if (!imgChk.ok) { alert(imgChk.message); return; }

    isSubmitting = true;
    const saveBtn = document.getElementById('save-button');
    if (saveBtn) { saveBtn.disabled = true; saveBtn.dataset.origText = saveBtn.textContent; saveBtn.textContent = '更新中…'; }

    const fd = new FormData();
    fd.append('cour_id', courseId);
    fd.append('cour_name', name);
    fd.append('cour_price', price);
    fd.append('cour_total_sessions', totalsessions);
    fd.append('cour_total_people', totalpeople);
    fd.append('cour_content', content);
    fd.append('cour_requirements', requirements);
    fd.append('cour_trial_remind', trial);
    fd.append('cour_state', state);
    if (imgFile) fd.append('cour_image', imgFile);

    fetch('update_course.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                alert('✅ 課程更新成功！');
                window.location.href = 'course.php';
            } else {
                alert('❌ 更新失敗：' + (result.message || ''));
            }
        })
        .catch(err => { console.error('updateCourse error', err); alert('發生錯誤'); })
        .finally(() => { isSubmitting = false; if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = saveBtn.dataset.origText || '更新'; } });
}

// 刪除課程
function deleteCourse(courseId) {
    if (!confirm('確定要刪除這個課程嗎？')) return;
    fetch('delete_course.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ cour_id: courseId }).toString() })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('✅ 課程刪除成功！');
                loadCourses();
            } else {
                alert('❌ 刪除失敗：' + (data.message || ''));
            }
        })
        .catch(err => console.error('deleteCourse error', err));
}

// 載入地點與老師（供 modal 使用）
function loadLocationsAndTeachers() {
    const locSelect = document.getElementById('modal-place');
    const teaSelect = document.getElementById('modal-teacher');
    if (locSelect) {
        fetch('get_locations.php').then(r => r.json()).then(places => {
            locSelect.innerHTML = '<option value="">請選擇地點</option>';
            (places || []).forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.pla_id; opt.textContent = p.pla_pace_name || p.pla_name || p.pla_place_name || '';
                locSelect.appendChild(opt);
            });
        }).catch(err => console.error('載入地點錯誤', err));
    }
    if (teaSelect) {
        fetch('get_teachers.php').then(r => r.json()).then(teachers => {
            teaSelect.innerHTML = '<option value="">請選擇老師</option>';
            (teachers || []).forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.tea_id; opt.textContent = t.tea_name || '';
                teaSelect.appendChild(opt);
            });
        }).catch(err => console.error('載入老師錯誤', err));
    }
}

// 如果在 mod_table.php 編輯頁面，載入單一課程資料
function loadCourseData() {
    const urlParams = new URLSearchParams(window.location.search);
    const courseId = urlParams.get('course_id');
    if (!courseId) return;
    fetch(`get_course.php?id=${courseId}`).then(r => r.json()).then(course => {
        if (!course) return;
        document.getElementById('modal-course-name').value = course.cour_name || '';
        document.getElementById('modal-price').value = course.cour_price || '';
        document.getElementById('modal-place').value = course.pla_id || '';
        document.getElementById('modal-teacher').value = course.tea_id || '';
        document.getElementById('modal-start-time').value = course.cour_start_time || '';
        document.getElementById('modal-end-time').value = course.cour_end_time || '';
        document.getElementById('modal-total-sessions').value = course.cour_total_sessions || '';
        document.getElementById('modal-total-people').value = course.cour_total_people || '';
        document.getElementById('modal-content').value = course.cour_content || '';
        document.getElementById('modal-requirements').value = course.cour_requirements || '';
        document.getElementById('modal-course-state').value = course.cour_state || 0;
        // 勾選週別
        document.querySelectorAll('.course-days input').forEach(input => {
            input.checked = (course.cour_week || '').includes(input.value);
        });
        // 綁定儲存按鈕為 updateCourse
        const saveBtn = document.getElementById('save-button');
        if (saveBtn) saveBtn.onclick = () => updateCourse(courseId);
    }).catch(err => console.error('載入單一課程錯誤', err));
}

// 初始化
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('search-input');
    if (searchInput) {
        searchInput.addEventListener('input', JSUtils.debounce(function () { filterAndDisplay(this.value); }, 300));
    }
    // 綁定新增按鈕（若頁面有）
    const saveBtn = document.getElementById('save-button');
    if (saveBtn && window.location.pathname.endsWith('course.php')) {
        saveBtn.addEventListener('click', addCourse);
    }
    loadLocationsAndTeachers();
    loadCourses();
    loadCourseData();
});
                                                loadCourses();
