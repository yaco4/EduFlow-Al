(function(){'use strict';
//搜尋功能 
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('courseSearch');
    const clearBtn = document.getElementById('clearSearch');
    const rows = document.querySelectorAll('.course-row');
  
    // 搜尋輸入事件
    searchInput.addEventListener('input', function () {
      const keyword = this.value.toLowerCase();
      let hasVisible = false;
  
      // 顯示或隱藏每一張卡片
      rows.forEach(row => {
        const cards = row.querySelectorAll('.course-card');
        let rowHasVisibleCard = false;
  
        cards.forEach(card => {
          const text = card.textContent.toLowerCase();
          const col = card.closest('.col-md-6, .col-lg-4');
          if (text.includes(keyword)) {
            col.style.display = 'block';
            rowHasVisibleCard = true;
            hasVisible = true;
          } else {
            col.style.display = 'none';
          }
        });
  
        const state = row.getAttribute('data-state');
        const title = row.previousElementSibling;
        row.style.display = rowHasVisibleCard ? 'flex' : 'none';
        if (title && title.classList.contains('state-title')) {
          title.style.display = rowHasVisibleCard ? 'block' : 'none';
        }
      });
  
      // 顯示或隱藏「找不到」訊息
      const noResult = document.getElementById('noResult');
      if (noResult) {
        noResult.style.display = hasVisible ? 'none' : 'block';
      }
  
      // 顯示或隱藏清除按鈕
      clearBtn.classList.toggle('d-none', this.value === '');
    });
  
  
  });
  
  
  // 控制詳細資訊 Modal
  const courseDetailModal = document.getElementById('courseDetailModal');
  courseDetailModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
  
    document.getElementById('modalCourseName').textContent = button.getAttribute('data-coursename');
    document.getElementById('modalWeek').textContent = button.getAttribute('data-week');
    document.getElementById('modalTime').textContent = button.getAttribute('data-time');
    document.getElementById('modalTeacher').textContent = button.getAttribute('data-teacher');
    document.getElementById('modalPlace').textContent = button.getAttribute('data-place');
    document.getElementById('modalSessions').textContent = button.getAttribute('data-sessions');
  
  });
  
  document.addEventListener('DOMContentLoaded', function () {
    const clearBtn = document.getElementById('clearSearch');
    const rows = document.querySelectorAll('.course-row');
  
    // 換課按鈕事件
    document.querySelectorAll('.btn-change-course').forEach(button => {
      button.addEventListener('click', function () {
        const courseId = this.getAttribute('data-cour-id');
        // 換課操作，可以跳轉或顯示相應頁面
        window.location.href = `change_course.php?cour_id=${courseId}`;
      });
    });
  
  // 退費流程
  let selectedCourId = null;
  let selectedMemId = null;
  
  // 只保留這一段 btn-refund 的邏輯
  document.querySelectorAll('.btn-refund').forEach(button => {
    button.addEventListener('click', function () {
      selectedCourId = this.dataset.courId;
      selectedMemId = this.dataset.memId;
  
      // 開啟退費確認 Modal
      const confirmModal = new bootstrap.Modal(document.getElementById('confirmRefundModal'));
      confirmModal.show();
    });
  });
  
  // 點選「是，繼續退費」後才載入資料並打開申請Modal
  document.getElementById('confirmRefundBtn').addEventListener('click', async function () {
    // 關閉確認 Modal
    const confirmModalEl = bootstrap.Modal.getInstance(document.getElementById('confirmRefundModal'));
    confirmModalEl.hide();
  
    try {
      // 呼叫後端 API 取得課程資料
      const res = await fetch(`get_refund_info.php?cour_id=${selectedCourId}&mem_id=${selectedMemId}`);
      const data = await res.json();
      
  
  
      if (data.error) {
        alert(data.error);
        return;
      }
  
      // 填入隱藏欄位
      document.getElementById('refundCourId').value = selectedCourId;
      document.getElementById('refundMemId').value = selectedMemId;
  
      // 顯示課程資料
      document.getElementById('modalCourseNames').textContent = data.name;
      document.getElementById('modalCoursePrice').textContent = data.price;
      document.getElementById('modalTotalSessions').textContent = data.total_sessions;
      document.getElementById('modalAttended').textContent = data.attended;
      document.getElementById('modalRemaining').textContent = data.remaining;
  
      const fee = Math.round(data.price * 0.05);
      const refundAmount = Math.round((data.price / data.total_sessions) * (data.total_sessions - data.attended) - fee);
  
      document.getElementById('modalFee').textContent = fee;
      document.getElementById('modalRefundAmount').textContent = refundAmount;
      document.getElementById('refundAmount').value = refundAmount;
  
      // 顯示退費申請 Modal
      const refundModal = new bootstrap.Modal(document.getElementById('refundModal'));
      refundModal.show();
    } catch (err) {
      alert('無法取得課程資料');
    }
  });
  
  
  
    // 搜尋輸入事件
    document.getElementById('courseSearch').addEventListener('input', function () {
      const keyword = this.value.toLowerCase();
      let hasVisible = false;
  
      rows.forEach(row => {
        const cards = row.querySelectorAll('.course-card');
        let rowHasVisibleCard = false;
  
        cards.forEach(card => {
          const text = card.textContent.toLowerCase();
          const col = card.closest('.col-md-6, .col-lg-4');
          if (text.includes(keyword)) {
            col.style.display = 'block';
            rowHasVisibleCard = true;
            hasVisible = true;
          } else {
            col.style.display = 'none';
          }
        });
  
        const state = row.getAttribute('data-state');
        const title = row.previousElementSibling;
        row.style.display = rowHasVisibleCard ? 'flex' : 'none';
        if (title && title.classList.contains('state-title')) {
          title.style.display = rowHasVisibleCard ? 'block' : 'none';
        }
      });
  
      const noResult = document.getElementById('noResult');
      if (noResult) {
        noResult.style.display = hasVisible ? 'none' : 'block';
      }
    });
  
    // 清除按鈕事件
    clearBtn.addEventListener('click', function () {
      document.getElementById('courseSearch').value = '';
      clearBtn.classList.add('d-none');
      document.getElementById('courseSearch').dispatchEvent(new Event('input'));
    });
  });
  
   
  
  // 申請退費回應訊息
  document.getElementById('refundForm').addEventListener('submit', async function (e) {
    e.preventDefault(); // 防止表單默認提交
  
    const formData = new FormData(this);
  
    try {
      // 發送退費請求到伺服器
      const res = await fetch('submit_refund.php', {
        method: 'POST',
        body: formData
      });
  
      const result = await res.json();
      // 關閉 refundModal
      bootstrap.Modal.getInstance(document.getElementById('refundModal'))?.hide();
  
      // 取得 Modal 顯示訊息的 DOM 元素
      const messageElement = document.getElementById('refundResponseMessage');
      const responseModal = new bootstrap.Modal(document.getElementById('refundResponseModal'));
  
      // 根據後端回應結果顯示相應訊息
      if (result.success) {
        messageElement.textContent = '退費申請成功，待審核';
      } else {
        messageElement.textContent = result.error || '退費申請失敗，請稍後再試';
      }
  
      // 顯示 Modal
      responseModal.show();
  
    } catch (error) {
      // 關閉 refundModal 即使錯誤也關掉
      bootstrap.Modal.getInstance(document.getElementById('refundModal'))?.hide();
  
      // 顯示伺服器錯誤訊息
      document.getElementById('refundResponseMessage').textContent = '伺服器錯誤，請稍後再試';
      const responseModal = new bootstrap.Modal(document.getElementById('refundResponseModal'));
      responseModal.show();
    }
    
  });
  
  //退費銀行帳號-非數字就自動移除&只允許數字與一個 -
  document.addEventListener('DOMContentLoaded', function () {
      const bankInput = document.getElementById('refBankAccount');
    
      bankInput.addEventListener('input', function () {
        // 只允許數字和一個破折號
        let val = this.value.replace(/[^0-9\-]/g, '');
    
        // 若有多個破折號，只保留第一個
        const parts = val.split('-');
        if (parts.length > 2) {
          val = parts[0] + '-' + parts.slice(1).join('');
        }
    
        this.value = val;
      });
    });
  
  // 動態載入課程卡片
  function renderCourseCards() {
    const container = document.getElementById('courseCardsContainer');
    if (!container) return;
    container.innerHTML = '<div class="text-center py-4">載入中...</div>';
    fetch('get_course.php')
      .then(res => res.json())
      .then(data => {
        if (!data.success || !Array.isArray(data.courses)) {
          container.innerHTML = '<div class="text-danger">課程資料載入失敗</div>';
          return;
        }
        if (data.courses.length === 0) {
          container.innerHTML = '<div class="text-muted">目前沒有開課</div>';
          return;
        }
        container.innerHTML = '';
        data.courses.forEach(course => {
          const img = course.cour_image || 'default.jpg';
          const card = document.createElement('div');
          card.className = 'course-card';
          card.innerHTML = `
            <div class="card mb-3">
              <img src="/0928/user/images/${img}" class="card-img-top" alt="課程圖片" style="height:160px;object-fit:cover;" onerror="this.onerror=null;this.src='/0928/user/images/default.jpg';">
              <div class="card-body">
                <h5 class="card-title">${course.cour_name}</h5>
                <p class="card-text">
                  <strong>價格：</strong>${course.cour_price} 元<br>
                  <strong>人數上限：</strong>${course.cour_total_people}<br>
                  <strong>總堂數：</strong>${course.cour_total_sessions}<br>
                  <strong>簡介：</strong>${course.cour_content ? course.cour_content.substring(0,40) : ''}
                </p>
              </div>
            </div>
          `;
          container.appendChild(card);
        });
      })
      .catch(() => {
        container.innerHTML = '<div class="text-danger">課程資料載入失敗</div>';
      });
  }
  
  document.addEventListener('DOMContentLoaded', function () {
    renderCourseCards();
  });

})();

