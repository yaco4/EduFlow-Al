let rawData = [];

// 初始載入
document.addEventListener('DOMContentLoaded', () => {
  loadStudentCourseData();

  document.getElementById('searchInput').addEventListener('input', filterAndRender);
  document.getElementById('courseFilter').addEventListener('change', filterAndRender);
  document.getElementById('statusFilter').addEventListener('change', filterAndRender);

  // 🔝 回到頂端按鈕
  const scrollTopBtn = document.getElementById('scrollTopBtn');
  window.addEventListener('scroll', () => {
    if (document.documentElement.scrollTop > 200) {
      scrollTopBtn.style.display = 'flex';
    } else {
      scrollTopBtn.style.display = 'none';
    }
  });
  scrollTopBtn.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
});

// 取得學生 + 課程資料
function loadStudentCourseData() {
  fetch('get_member_course.php')
    .then(res => {
      if (!res.ok) {
        throw new Error('HTTP 狀態碼：' + res.status);
      }
      return res.json();
    })
    .then(data => {
      if (!Array.isArray(data)) {
        console.error('API 回傳格式錯誤：', data);
        return;
      }
      rawData = data;
      renderStudentTable(rawData);
      populateCourseFilter(rawData);
    })
    .catch(err => {
      console.error('載入學生課程資料失敗：', err);
      const tbody = document.getElementById('studentTableBody');
      if (tbody) {
        tbody.innerHTML = `<tr>
          <td colspan="6" class="no-data text-danger">
            資料載入失敗，請稍後再試或聯絡系統管理員。
          </td>
        </tr>`;
      }
    });
}

// 🔎 篩選學生
function filterAndRender() {
  const searchValue = document.getElementById('searchInput').value.trim().toLowerCase();
  const courseValue = document.getElementById('courseFilter').value;
  const statusValue = document.getElementById('statusFilter').value;

  const filtered = rawData.filter(item => {
    const name = (item.mem_student_name || '').toLowerCase();
    const matchName = name.includes(searchValue);

    const matchCourse =
      courseValue === '' || item.cour_name === courseValue;

    const matchStatus =
      statusValue === 'all' || String(item.cour_state) === statusValue;

    return matchName && matchCourse && matchStatus;
  });

  renderStudentTable(filtered);
}

// 🧮 渲染主表（學生為主軸）
function renderStudentTable(data) {
  const tbody = document.getElementById('studentTableBody');
  tbody.innerHTML = '';

  if (!data || data.length === 0) {
    tbody.innerHTML = `<tr>
      <td colspan="6" class="no-data">沒有符合條件的學生資料</td>
    </tr>`;
    return;
  }

  // 以 mem_id 分組，避免同名學生被併在一起
  const grouped = {};
  data.forEach(item => {
    const key = item.mem_id || item.mem_student_name;
    if (!grouped[key]) {
      grouped[key] = {
        info: item,
        courses: []
      };
    }
    grouped[key].courses.push(item);
  });

  const groupArray = Object.values(grouped);

  groupArray.forEach((group, index) => {
    // 直接使用後端回傳的 course_count（每個會員的唯一課程數量）
    const courseCount = group.courses.length > 0 ? group.courses[0].course_count : 0;
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td>${group.info.mem_student_name}</td>
      <td>${group.info.mem_parent_name || '-'}</td>
      <td>${group.info.mem_gender || '-'}</td>
      <td>${courseCount}</td>
      <td>${group.info.mem_contact_number || '-'}</td>
      <td class="text-center">
        <button class="btn btn-sm btn-outline-secondary toggle-details" data-index="${index}" title="展開 / 收合">
          <i class="fa-solid fa-chevron-down"></i>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });

  // 註冊展開按鈕事件
  document.querySelectorAll('.toggle-details').forEach((btn, i) => {
    btn.addEventListener('click', e => {
      toggleStudentDetails(groupArray[i], e.currentTarget);
    });
  });
}

// 📂 展開詳細資料（含課程卡片與橫向滾動）
function toggleStudentDetails(studentGroup, button) {
  const currentRow = button.closest('tr');
  const nextRow = currentRow.nextElementSibling;
  const alreadyOpen = nextRow && nextRow.classList.contains('details-row');

  if (alreadyOpen) {
    nextRow.remove();
    button.innerHTML = `<i class="fa-solid fa-chevron-down"></i>`;
    return;
  }

  // 關閉其他已展開列
  document.querySelectorAll('.details-row').forEach(r => r.remove());
  document.querySelectorAll('.toggle-details i').forEach(i => {
    i.className = 'fa-solid fa-chevron-down';
  });

  // 課程分組（按 m_cour_id，確保每個 member_course 只產生一張卡片）
  function groupCourses(courses) {
    if (!courses || courses.length === 0) return [];
    const map = {};
    courses.forEach(c => {
      const key = c.m_cour_id;
      if (!map[key]) {
        map[key] = {
          m_cour_id: c.m_cour_id,
          cour_id: c.cour_id,
          tea_id: c.tea_id,
          pla_id: c.pla_id,
          cour_name: c.cour_name,
          tea_name: c.tea_name,
          pla_name: c.pla_name,
          sessions: [],
        };
      }
      map[key].sessions.push(c);
    });
    // 依照第一堂課日期排序
    return Object.values(map).sort((a, b) => {
      const aDate = a.sessions[0]?.course_ti_start_time || '';
      const bDate = b.sessions[0]?.course_ti_start_time || '';
      return aDate.localeCompare(bDate);
    });
  }

  // 美化格式
  function formatCourseGroup(group) {
    // 取得課程期間（第一堂和最後一堂的日期）
    let start = '';
    let end = '';
    if (group.sessions.length > 0) {
      const firstSession = group.sessions[0];
      const lastSession = group.sessions[group.sessions.length - 1];
      if (firstSession.course_ti_start_time) {
        start = firstSession.course_ti_start_time.split(' ')[0];
      }
      if (lastSession.course_ti_start_time) {
        end = lastSession.course_ti_start_time.split(' ')[0];
      }
    }
    
    const weekMap = ['日','一','二','三','四','五','六'];
    const dates = group.sessions
      .filter(s => s.course_ti_start_time)
      .map(s => {
        const d = new Date(s.course_ti_start_time.replace(' ', 'T'));
        const m = d.getMonth() + 1;
        const day = d.getDate();
        const w = weekMap[d.getDay()];
        return `${d.getFullYear()}/${m.toString().padStart(2,'0')}/${day.toString().padStart(2,'0')}(${w})`;
      });
    
    let timeStr = '';
    if (group.sessions.length > 0 && group.sessions[0].course_ti_start_time) {
      const timeParts = group.sessions[0].course_ti_start_time.split(' ');
      const endParts = group.sessions[0].course_ti_end_time.split(' ');
      const st = timeParts.length > 1 ? timeParts[1].substring(0, 5) : '';
      const et = endParts.length > 1 ? endParts[1].substring(0, 5) : '';
      timeStr = `${st} – ${et}`;
    }
    
    const place = group.pla_name || '未設定';
    const teacher = group.tea_name || '未設定';
    
    // 狀態資訊（只顯示一次，因為同一組課程的狀態應該相同）
    const firstSession = group.sessions[0];
    const joinTime = firstSession.join_time || '未記錄';
    const status = firstSession.m_cour_state || '未知';
    
    return `
      <div class="course-card beautified">
        <div class="mb-2"><strong>${group.cour_name}</strong></div>
        <div>🕓 課程期間：${start} – ${end}</div>
        <div>📅 上課日：共 ${group.sessions.length} 堂</div>
        <div>⏰ 課程時間：${timeStr}</div>
        <div>🏫 地點：${place}</div>
        <div>👩‍🏫 老師：${teacher}</div>
        <div class="mt-2"><strong>上課日期：</strong>${group.sessions[0].class_dates || ''}</div>
        <div class="mt-2" style="font-size:0.9em; padding-left:1em;">
          <div>⏰ 加入時間：${joinTime}</div>
          <div>💬 課程狀態：${status}</div>
        </div>
      </div>
    `;
  }

  // 分組後渲染
  const courseGroups = groupCourses(studentGroup.courses);
  const coursesHTML = courseGroups.map(formatCourseGroup).join('');

  const detailsRow = document.createElement('tr');
  detailsRow.classList.add('details-row');
  detailsRow.innerHTML = `
    <td colspan="6">
      <div class="student-info-card mb-3">
        <strong>👨‍🎓 學生狀態：</strong> ${studentGroup.info.mem_state || '未提供'}<br>
        <strong>📞 聯絡電話：</strong> ${studentGroup.info.mem_contact_number || '未提供'}
      </div>

      <h6 class="mb-3 text-primary">
        <i class="fa-solid fa-layer-group me-1"></i> 選課總覽
      </h6>

      <div class="details-scroll-wrapper">
        <div class="course-card-container">
          ${coursesHTML}
        </div>
      </div>
    </td>
  `;

  currentRow.after(detailsRow);
  button.innerHTML = `<i class="fa-solid fa-chevron-up"></i>`;
}

// 📚 課程下拉選單
function populateCourseFilter(data) {
  const courseSet = new Set();
  data.forEach(item => {
    if (item.cour_name) {
      courseSet.add(item.cour_name);
    }
  });

  const courseFilter = document.getElementById('courseFilter');
  courseFilter.innerHTML = '<option value="">📚 篩選課程名稱（全部）</option>';

  courseSet.forEach(course => {
    const opt = document.createElement('option');
    opt.value = course;
    opt.textContent = course;
    courseFilter.appendChild(opt);
  });
}
