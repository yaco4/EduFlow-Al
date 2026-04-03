// ============================================================
// ✅ 產生優惠代碼
// ============================================================
function generateCode() {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
  let code = '';
  for (let i = 0; i < 6; i++) {
    code += chars[Math.floor(Math.random() * chars.length)];
  }
  document.getElementById('coupon-code').value = code;
}
window.addEventListener('DOMContentLoaded', generateCode);

// ============================================================
// ✅ 時間檢查
// ============================================================
document.getElementById("coupon-form").addEventListener("submit", function (e) {
  const now = new Date();
  const start = new Date(document.querySelector('input[name="start"]').value);
  const end = new Date(document.querySelector('input[name="end"]').value);

  if (end < now) {
    alert("到期時間不能是過去的時間！");
    e.preventDefault();
    return;
  }
  if (start > end) {
    alert("起始時間不能晚於到期時間！");
    e.preventDefault();
    return;
  }
});

// ============================================================
// ✅ 搜尋優惠券（上方搜尋框）
// ============================================================
document.getElementById('coupon-search').addEventListener('input', function () {
  applyCouponFilters();
});

// coupon filters: type + period + keyword
function applyCouponFilters() {
  const keyword = (document.getElementById('coupon-search').value || '').toLowerCase();
  const typeFilter = (document.getElementById('coupon-type-filter')?.value || '').toLowerCase();
  const periodFilter = (document.getElementById('coupon-period-filter')?.value || 'all');
  const rows = document.querySelectorAll('#list table tbody tr');
  rows.forEach(row => {
    const name = (row.children[1].textContent || '').toLowerCase();
    const code = (row.children[2].textContent || '').toLowerCase();
    const typeText = (row.children[3].textContent || '').toLowerCase();
    const periodText = (row.children[8].textContent || ''); // format: start ~ end

    let visible = true;
    // keyword
    if (keyword) visible = (name.includes(keyword) || code.includes(keyword) || typeText.includes(keyword) || periodText.toLowerCase().includes(keyword));

    // type filter
    if (visible && typeFilter) {
      if (typeFilter === 'fixed' && !typeText.includes('固定')) visible = false;
      if (typeFilter === 'percent' && !typeText.includes('百分比')) visible = false;
    }

    // period filter
    if (visible && periodFilter && periodFilter !== 'all') {
      try {
        const parts = periodText.split('~').map(s => s.trim());
        const end = parts[1] ? new Date(parts[1]) : null;
        const now = new Date();
        if (periodFilter === 'active') {
          if (!end || end < now) visible = false;
        } else if (periodFilter === 'expired') {
          if (!end || end >= now) visible = false;
        }
      } catch (e) { /* ignore parse errors */ }
    }

    row.style.display = visible ? '' : 'none';
  });
}

// bind filter selects
document.getElementById('coupon-type-filter')?.addEventListener('change', applyCouponFilters);
document.getElementById('coupon-period-filter')?.addEventListener('change', applyCouponFilters);

// ============================================================
// ✅ 發送對象切換邏輯
// ============================================================
$(document).ready(function() {
  console.log("✅ jQuery ready");

  $('#send-type').on('change', function() {
    const type = $(this).val();
    console.log("🔁 send-type changed to", type);
    $('#member-select, #course-select, #course-student-select').hide();

    if (type === 'custom') {
      $('#member-select').show();
      loadMembers();
    } else if (type === 'course') {
      $('#course-select').show();
      loadCourses();
    }
  });

  // ============================================================
  // ✅ 會員載入（自動生成 checkbox）
  // ============================================================
  function loadMembers() {
    console.log("📦 loadMembers()");
    $.ajax({
      url: 'get_members.php',
      method: 'GET',
      dataType: 'json',
      success: function(data) {
        console.log("📥 會員資料筆數:", data.length);
        const container = $('#member-checkbox-container');
        container.empty();

        if (!data.length) {
          container.html('<div class="text-muted">目前沒有可選的會員。</div>');
          return;
        }

        data.forEach(m => {
          container.append(`
            <div class="form-check member-item d-inline-block me-3 mb-2"
                 data-name="${m.mem_student_name}">
              <input class="form-check-input" type="checkbox" name="members[]" value="${m.mem_id}" id="mem${m.mem_id}">
              <label class="form-check-label" for="mem${m.mem_id}">
                ${m.mem_student_name}
              </label>
            </div>
          `);
        });

        storeOriginalMembers();
        bindMemberSearch();
      },
      error: function() {
        $('#member-checkbox-container').html('<div class="text-danger">無法載入會員名單。</div>');
      }
    });
  }

  // ============================================================
  // ✅ 儲存會員原始資料
  // ============================================================
  let allMembersData = [];
  const memberContainer = document.getElementById("member-checkbox-container");

  function storeOriginalMembers() {
    allMembersData = Array.from(memberContainer.querySelectorAll(".member-item")).map(div => {
      const checkbox = div.querySelector("input[type='checkbox']");
      return { id: checkbox.value, html: div.outerHTML };
    });
  }

  // ============================================================
  // ✅ 搜尋會員功能（保留勾選項）
  // ============================================================
  function bindMemberSearch() {
    const memberSearch = document.getElementById("member-search");
    console.log("🔗 綁定 member-search");

    memberSearch?.addEventListener("input", function () {
      const keyword = this.value.toLowerCase().trim();
      console.log("✏️ 觸發 input:", keyword);

      // 儲存勾選狀態
      const checkedSet = new Set(
        Array.from(memberContainer.querySelectorAll("input[type='checkbox']:checked")).map(cb => cb.value)
      );

      // 篩選邏輯
      memberContainer.querySelectorAll(".member-item").forEach(div => {
        const name = div.dataset.name.toLowerCase();
        const checkbox = div.querySelector("input[type='checkbox']");
        const checked = checkedSet.has(checkbox.value);

        // 顯示條件：符合搜尋 or 已勾選 or 搜尋空白
        div.style.display = (keyword === '' || name.includes(keyword)) ? 'flex' : 'none';

      });
    });
  }

  // ============================================================
  // ✅ 課程清單載入
  // ============================================================
  function loadCourses() {
    $.getJSON('get_courses.php', function(data) {
      const $select = $('#courses');
      $select.empty().append('<option value="">請選擇課程</option>');
      data.forEach(c => {
        $select.append(`<option value="${c.cour_id}">${c.cour_name}</option>`);
      });
    });
  }

  // ============================================================
  // ✅ 選課 → 載入學生
  // ============================================================
  $('#courses').on('change', function() {
    const cour_id = $(this).val();
    const $container = $('#student-checkbox-container');
    $container.empty();

    if (!cour_id) {
      $('#course-student-select').hide();
      return;
    }

    $.getJSON('get_students_by_course.php', { cour_id }, function(data) {
      if (data.length > 0) {
        data.forEach(stu => {
          $container.append(`
            <div class="form-check student-item d-inline-block me-3 mb-2"
                 data-name="${stu.mem_student_name}"
                 data-course="${stu.courses ? stu.courses.join(',') : cour_id}">
              <input class="form-check-input" type="checkbox" name="course_students[]" value="${stu.mem_id}" id="stu${stu.mem_id}">
              <label class="form-check-label" for="stu${stu.mem_id}">
                ${stu.mem_student_name}
              </label>
            </div>
          `);
        });
        $('#course-student-select').show();
        storeOriginalStudents();
        bindStudentSearch();
      } else {
        $container.html('<span class="text-muted">此課程暫無學生</span>');
        $('#course-student-select').show();
      }
    });
  });

  // ============================================================
  // ✅ 全選 / 全不選 功能
  // ============================================================
  $(document).on('click', '#select-all-members', () => {
    $('#member-checkbox-container input[type="checkbox"]').prop('checked', true);
  });
  $(document).on('click', '#deselect-all-members', () => {
    $('#member-checkbox-container input[type="checkbox"]').prop('checked', false);
  });
  $(document).on('click', '#select-all-students', () => {
    $('#student-checkbox-container input[type="checkbox"]').prop('checked', true);
  });
  $(document).on('click', '#deselect-all-students', () => {
    $('#student-checkbox-container input[type="checkbox"]').prop('checked', false);
  });

  // ============================================================
  // ✅ 表單送出前確認
  // ============================================================
  $('#coupon-form').on('submit', function(e) {
    const sendType = $('#send-type').val();
    let selectedCount = 0;
    let message = '確定要新增這張優惠券嗎？';

    if (sendType === 'custom') {
      selectedCount = $('#member-checkbox-container input:checked').length;
      if (selectedCount === 0) {
        alert('請至少勾選一位會員');
        e.preventDefault();
        return;
      }
      message = `確定要發送給這 ${selectedCount} 位會員嗎？`;
    }

    if (sendType === 'course') {
      selectedCount = $('#student-checkbox-container input:checked').length;
      if (selectedCount === 0) {
        alert('請至少勾選一位學生');
        e.preventDefault();
        return;
      }
      message = `確定要發送給這 ${selectedCount} 位學生嗎？`;
    }

    if (!confirm(message)) {
      e.preventDefault();
    }
  });

  // ============================================================
  // ✅ 搜尋課程學生（同會員邏輯）
  // ============================================================
  const studentContainer = document.getElementById("student-checkbox-container");
  let allStudentsData = [];

  function storeOriginalStudents() {
    allStudentsData = Array.from(studentContainer.querySelectorAll(".student-item")).map(div => {
      const checkbox = div.querySelector("input[type='checkbox']");
      return { id: checkbox.value, html: div.outerHTML };
    });
  }

  function bindStudentSearch() {
    const studentSearch = document.getElementById("student-search");
    studentSearch?.addEventListener("input", function () {
      const keyword = this.value.toLowerCase().trim();
      const checkedSet = new Set(
        Array.from(studentContainer.querySelectorAll("input[type='checkbox']:checked")).map(cb => cb.value)
      );

      studentContainer.querySelectorAll(".student-item").forEach(div => {
        const name = div.dataset.name.toLowerCase();
        const checkbox = div.querySelector("input[type='checkbox']");
        const checked = checkedSet.has(checkbox.value);
        div.style.display = (keyword === '' || name.includes(keyword)) ? 'flex' : 'none';

      });
    });
  }
});
