<?php
//權限檢查
if (session_status() === PHP_SESSION_NONE) session_start();
require_once("check_permission.php");
check_permission('manage_courses');
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>課程管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="course_styles.css">

  <style>
    .panel { padding: 16px; background: transparent; }
    .panel.hidden { display: none !important; }

    .calendar-frame { width: 100%; height: 78vh; border: none; background: transparent; }

    .session-block {
      border: 1px solid #e9ecef;
      border-radius: 8px;
      padding: 12px;
      margin-bottom: 10px;
      background: #fff;
    }

    .session-head { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
    .session-chip { display: inline-block; background: #f1f3f5; color: #495057; border-radius: 999px; padding: 2px 10px; font-weight: 600; }

    .modal-backdrop-like { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.35); z-index: 1049; }

    .modal-like {
      display: none;
      position: fixed;
      left: 50%;
      top: 50%;
      transform: translate(-50%, -50%);
      z-index: 1050;
      width: min(980px, 95vw);
      max-height: 90vh;
      overflow: auto;
      background: #fff;
      border-radius: 12px;
      box-shadow: 0 20px 60px rgba(0,0,0,.25);
    }

    .modal-like .modal-header,
    .modal-like .modal-footer { padding: 12px 16px; }
    .modal-like .modal-body { padding: 16px; }

    .modal-like .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid #eee;
    }

    .modal-like .close-x { cursor: pointer; }

    .sticky-tools {
      position: sticky;
      top: 0;
      background: #fff;
      padding: 8px 0;
      z-index: 2;
      display: flex;
      gap: 8px;
    }

    .status-badge { display: inline-block; border-radius: 8px; padding: 2px 8px; font-weight: 600; }
    .status-open { background: #d1f7d6; color: #0f7a29; }
    .status-paused { background: #ffe9bf; color: #8a5b00; }
    .status-closed { background: #ffd6d6; color: #8a0014; }

    .trial-yes { background: #d6ecff; color: #135e96; }
    .trial-no { background: #e9ecef; color: #495057; }

    .content-link { cursor: pointer; color: #135e96; font-weight: 700; }

    #course-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; }
    .course-card img { width: 100%; height: 220px; object-fit: cover; display: block; }
  </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div id="content">
  <?php include 'navbar.php'; ?>

  <div class="d-flex justify-content-between align-items-center mt-3">
    <h3 class="mb-0"><i class="fas fa-chalkboard"></i> 課程管理</h3>
    <button id="add-course-btn" class="btn btn-primary">
      <i class="fas fa-plus"></i> 新增課程
    </button>
  </div>

  <div class="d-flex align-items-center gap-2 my-3" style="max-width: 820px;">
    <div class="input-group flex-grow-1">
      <span class="input-group-text"><i class="fas fa-search"></i></span>
      <input type="text" id="search-input" class="form-control" placeholder="搜尋課程名稱、老師、地點…">
    </div>

    <select id="course-state-filter" class="form-select" style="width:170px;">
      <option value="">全部狀態</option>
      <option value="0">開課中</option>
      <option value="1">停課中</option>
      <option value="2">已刪除</option>
    </select>

    <select id="course-trial-filter" class="form-select" style="width:150px;">
      <option value="">全部體驗提醒</option>
      <option value="yes">提醒</option>
      <option value="no">不提醒</option>
    </select>

    <select id="course-type-filter" class="form-select" style="width:140px;">
      <option value="">全部課程</option>
      <option value="0">正式課程</option>
      <option value="1">體驗課</option>
    </select>

    <button type="button" class="btn btn-outline-secondary" id="btn-calendar-toggle">
      <i class="fa-regular fa-calendar"></i> 行事曆
    </button>
  </div>

  <section class="panel" id="panel-list">
    <div id="course-list"></div>
  </section>

  <section class="panel hidden" id="panel-calendar">
    <div id="calendar-placeholder" class="text-center py-5">
      <div class="spinner-border" role="status" style="display:none" id="calendar-loading">
        <span class="visually-hidden">Loading...</span>
      </div>
      <p class="text-muted mb-0" id="calendar-hint">切換到「行事曆」後載入 <code>course_schedule.php</code></p>
    </div>
    <div id="calendar-frame-wrap"></div>
  </section>

  <div id="backdrop" class="modal-backdrop-like"></div>

  <div id="course-modal" class="modal-like" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-header">
      <h5 class="modal-title" id="modal-title">新增課程</h5>
      <span class="close-x" id="modal-close"><i class="fa-solid fa-xmark"></i></span>
    </div>

    <div class="modal-body">
      <form id="course-form" enctype="multipart/form-data">
        <input type="hidden" id="modal-course-id">

        <div class="form-section">
          <div class="section-title">
            <span class="ico"><i class="fa-solid fa-list-check"></i></span><span>基本資訊</span>
          </div>

          <div class="mb-2">
            <label class="form-label"><span class="text-danger">*</span>課程名稱</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fa-regular fa-rectangle-list"></i></span>
              <input type="text" id="modal-course-name" name="cour_name" class="form-control" placeholder="請輸入課程名稱">
            </div>
          </div>

          <div class="row g-2">
            <div class="col-md-3">
              <label class="form-label"><span class="text-danger">*</span>價格</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-dollar-sign"></i></span>
                <input type="number" id="modal-price" name="cour_price" class="form-control" min="0" placeholder="0">
              </div>
            </div>

            <div class="col-md-3">
              <label class="form-label"><span class="text-danger">*</span>人數上限</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-users"></i></span>
                <input type="number" id="modal-total-people" name="cour_total_people" min="1" class="form-control" placeholder="1">
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label"><span class="text-danger">*</span>總堂數</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-layer-group"></i></span>
                <input type="number" id="modal-total-sessions" name="cour_total_sessions" class="form-control" min="1" value="1" />
              </div>
            </div>
          </div>

          <div class="row g-2 mt-1">
            <div class="col-md-3">
              <label class="form-label d-block"><span class="text-danger">*</span>課程類型</label>
              <div class="btn-group w-100" role="group" aria-label="course-type">
                <input type="radio" class="btn-check" name="cour_is_trial" id="type-regular" value="0" autocomplete="off" checked>
                <label class="btn btn-outline-info" for="type-regular"><i class="fa-solid fa-graduation-cap"></i> 正式課程</label>

                <input type="radio" class="btn-check" name="cour_is_trial" id="type-trial" value="1" autocomplete="off">
                <label class="btn btn-outline-warning" for="type-trial"><i class="fa-solid fa-star"></i> 體驗課</label>
              </div>
            </div>

            <div class="col-md-3">
              <label class="form-label d-block"><span class="text-danger">*</span>體驗課提醒</label>
              <div class="btn-group w-100" role="group" aria-label="trial-remind">
                <input type="radio" class="btn-check" name="cour_trial_remind" id="trial-yes" value="0" autocomplete="off">
                <label class="btn btn-outline-primary" for="trial-yes"><i class="fa-regular fa-bell"></i> 要提醒</label>

                <input type="radio" class="btn-check" name="cour_trial_remind" id="trial-no" value="1" autocomplete="off">
                <label class="btn btn-outline-secondary" for="trial-no"><i class="fa-regular fa-bell-slash"></i> 不提醒</label>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label d-block"><span class="text-danger">*</span>狀態</label>
              <div class="btn-group w-100" role="group" aria-label="course-state">
                <input type="radio" class="btn-check" name="cour_state" id="state-open" value="0" autocomplete="off">
                <label class="btn btn-outline-success" for="state-open"><i class="fa-regular fa-square-check"></i> 開課中</label>

                <input type="radio" class="btn-check" name="cour_state" id="state-paused" value="1" autocomplete="off">
                <label class="btn btn-outline-warning" for="state-paused"><i class="fa-solid fa-circle-pause"></i> 停課中</label>

                <input type="radio" class="btn-check" name="cour_state" id="state-closed" value="2" autocomplete="off">
                <label class="btn btn-outline-danger" for="state-closed"><i class="fa-solid fa-xmark"></i> 已刪除</label>
              </div>
            </div>
          </div>

          <!-- 關聯正式課程選項（僅體驗課顯示） -->
          <div id="related-course-section" class="row g-2 mt-2" style="display: none;">
            <div class="col-md-12">
              <label class="form-label">關聯的正式課程 <small class="text-muted">(可選)</small></label>
              <select id="modal-related-course" name="cour_related_course_id" class="form-select">
                <option value="">請選擇相關正式課程...</option>
                <!-- 動態載入正式課程選項 -->
              </select>
              <div class="form-text">選擇此體驗課對應的正式課程，方便後續引導學員報名</div>
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="section-title"><span class="ico"><i class="fa-regular fa-file-lines"></i></span><span>內容與要求</span></div>

          <div class="mt-1">
            <label class="form-label"><span class="text-danger">*</span>課程簡介</label>
            <textarea id="modal-content" name="cour_content" rows="3" class="form-control" placeholder="請輸入課程簡介"></textarea>
          </div>

          <div class="mt-2">
            <label class="form-label"><span class="text-danger">*</span>條件</label>
            <textarea id="modal-requirements" name="cour_requirements" rows="3" class="form-control" placeholder="請輸入課程條件"></textarea>
          </div>
        </div>

        <div class="form-section">
          <div class="section-title"><span class="ico"><i class="fa-regular fa-image"></i></span><span>封面圖片</span></div>
          <div class="upload-wrap d-flex gap-3 align-items-start">
            <div class="flex-grow-1">
              <input type="file" id="modal-image" name="cour_image" accept="image/*" class="form-control">
              <div class="form-text mt-1"><i class="fa-solid fa-circle-info"></i> 建議比例 4:3 或 16:9，JPG/PNG 最佳。</div>
            </div>

            <img id="image-preview" style="display:none;width:160px;height:120px;object-fit:cover;border-radius:8px;border:1px solid #eee">
          </div>
        </div>

        <div class="form-section">
          <div class="section-title"><span class="ico"><i class="fa-solid fa-layer-group"></i></span><span>逐堂內容設定</span></div>

          <div class="sticky-tools">
            <button type="button" class="btn btn-outline-primary btn-sm" id="btn-add-session"><i class="fa-solid fa-plus"></i> 新增一堂</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-remove-session"><i class="fa-solid fa-minus"></i> 刪除最後一堂</button>
          </div>

          <div id="course-sessions"></div>
        </div>
      </form>
    </div>

    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" id="modal-cancel">取消</button>
      <button type="button" class="btn btn-success" id="save-button">更新</button>
    </div>
  </div>

<!-- 查看課程 Modal -->
<div class="modal fade" id="viewCourseModal" tabindex="-1" aria-labelledby="viewCourseModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      
      <!-- Header -->
      <div class="modal-header bg-info text-white">
        <h5 class="modal-title" id="viewCourseModalLabel">課程詳細資訊</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      
      <!-- Body -->
      <div class="modal-body">
        <div id="viewCourseSessions"></div>
      </div>

      <!-- Footer -->
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
      </div>

    </div>
  </div>
</div>

  </div>

  <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
  // 工具函式集中
  const utils = {
    encodeHTML(str) {
      if (!str) return '';
      return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    },
    safeText(v, d='') { 
      return (v !== undefined && v !== null && v !== '') ? v : d; 
    },
    // 專門處理圖片名稱，允許空字串但轉為預設值
    safeImage(v, d='default.jpg') { 
      return (v !== undefined && v !== null && v !== '') ? v : d; 
    },
    fetchJson(url, options) {
      return fetch(url, options).then(r => {
        if (!r.ok) throw new Error('網路錯誤');
        return r.json();
      });
    },
    fetchText(url, options) {
      return fetch(url, options).then(r => {
        if (!r.ok) throw new Error('網路錯誤');
        return r.text();
      });
    },
    // debounce 簡單實作
    debounce(fn, wait = 250) {
      let t = null;
      return function (...args) {
        clearTimeout(t);
        t = setTimeout(() => fn.apply(this, args), wait);
      };
    },
    // 驗證圖片檔案 (type, size)
    validateImage(file, maxBytes = 2 * 1024 * 1024) {
      if (!file) return { ok: true };
      if (!file.type || !file.type.startsWith('image/')) return { ok: false, message: '僅接受圖片檔案 (JPG/PNG/GIF)' };
      if (file.size > maxBytes) return { ok: false, message: '檔案過大，請選擇 2MB 以內圖片' };
      return { ok: true };
    },
    // 驗證課程資料
    validateCourseData(data) {
      const errors = [];
      if (!data.name || data.name.trim().length === 0) errors.push('課程名稱必填');
      const price = Number(data.price);
      if (isNaN(price) || price < 0) errors.push('價格必須是大於等於 0 的數字');
      const people = parseInt(data.total_people, 10);
      if (isNaN(people) || people < 1) errors.push('人數上限必須是大於等於 1 的整數');
      const sessions = parseInt(data.total_sessions, 10);
      if (isNaN(sessions) || sessions < 1) errors.push('總堂數必須是大於等於 1 的整數');
      if (!data.content || data.content.trim().length === 0) errors.push('課程簡介必填');
      if (!data.requirements || data.requirements.trim().length === 0) errors.push('課程條件必填');
      return errors;
    }
  };

  // 狀態集中
  const courseManager = {
    showingCalendar: false,
    calendarLoaded: false,
    saving: false,
    editCourseId: null,
    coursesData: [],
    isEditMode: false,
    get el() {
      return {
        btnToggle: document.getElementById('btn-calendar-toggle'),
        panelList: document.getElementById('panel-list'),
        panelCal: document.getElementById('panel-calendar'),
        frameWrap: document.getElementById('calendar-frame-wrap'),
        hint: document.getElementById('calendar-hint'),
        spinner: document.getElementById('calendar-loading'),
        courseForm: document.getElementById('course-form'),
        sessionsBox: document.getElementById('course-sessions'),
        totalSessionsInput: document.getElementById('modal-total-sessions'),
        modalEl: document.getElementById('course-modal'),
        backdrop: document.getElementById('backdrop'),
        closeBtn: document.getElementById('modal-close'),
        cancelBtn: document.getElementById('modal-cancel'),
        addBtn: document.getElementById('add-course-btn'),
        searchInput: document.getElementById('search-input'),
        courseList: document.getElementById('course-list'),
        imageInput: document.getElementById('modal-image'),
        imagePreview: document.getElementById('image-preview'),
        saveBtn: document.getElementById('save-button'),
        btnAddSession: document.getElementById('btn-add-session'),
        btnRemoveSession: document.getElementById('btn-remove-session'),
      };
    },
    showCalendar() {
      const el = this.el;
      el.panelList.classList.add('hidden');
      el.panelCal.classList.remove('hidden');
      el.btnToggle.innerHTML = '<i class="fa-solid fa-arrow-left"></i> 返回列表';
      this.showingCalendar = true;
      if (!this.calendarLoaded) {
        el.spinner.style.display = 'inline-block';
        el.hint.textContent = '行事曆載入中…';
        const iframe = document.createElement('iframe');
        iframe.className = 'calendar-frame';
        iframe.src = 'course_schedule.php';
        iframe.allowTransparency = true;
        iframe.onload = () => { el.spinner.style.display = 'none'; el.hint.style.display = 'none'; };
        el.frameWrap.appendChild(iframe);
        this.calendarLoaded = true;
      }
    },
    showList() {
      const el = this.el;
      el.panelCal.classList.add('hidden');
      el.panelList.classList.remove('hidden');
      el.btnToggle.innerHTML = '<i class="fa-regular fa-calendar"></i> 行事曆';
      this.showingCalendar = false;
    },
    showModal() {
      const el = this.el;
      el.modalEl.style.display = 'block';
      el.backdrop.style.display = 'block';
      el.modalEl.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    },
    hideModal() {
      const el = this.el;
      el.modalEl.style.display = 'none';
      el.backdrop.style.display = 'none';
      el.modalEl.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    },
    makeSessionBlock(i, init = { topic: '', content: '', remind: 0, remindMsg: '' }) {
      const div = document.createElement('div');
      div.className = 'session-block';
      div.innerHTML = `
        <div class="session-head">
          <span class="session-chip">第 ${i} 堂</span>
          <span class="text-muted small">設定本堂主題與描述</span>
        </div>
        <label class="form-label mb-1">課程主題</label>
        <input type="text" class="form-control session-topic" value="${utils.encodeHTML(init.topic || init.cour_sess_topic || '')}">
        <label class="form-label mt-2 mb-1">課程描述</label>
        <textarea class="form-control session-content" rows="2">${utils.encodeHTML(init.content || init.cour_sess_content || '')}</textarea>
        <div class="border rounded p-2 mt-2">
          <div class="form-check">
            <input class="form-check-input session-remind" type="checkbox" ${parseInt(init.remind ?? init.cour_sess_remind ?? 0) === 1 ? 'checked' : ''} id="remind-${i}">
            <label class="form-check-label" for="remind-${i}">是否設定續課提醒</label>
          </div>
          <div class="remind-message-block mt-2" style="display:${parseInt(init.remind ?? init.cour_sess_remind ?? 0) === 1 ? 'block' : 'none'};">
            <label class="form-label">提醒訊息</label>
            <input type="text" class="form-control remind-message" value="${utils.encodeHTML(init.remindMsg || init.cour_sess_remind_message || '')}">
          </div>
        </div>`;
      const chk = div.querySelector('.session-remind');
      const box = div.querySelector('.remind-message-block');
      chk.addEventListener('change', () => { box.style.display = chk.checked ? 'block' : 'none'; });
      return div;
    },
    renumberSessionChips() {
      [...this.el.sessionsBox.children].forEach((block, idx) => {
        const chip = block.querySelector('.session-chip');
        if (chip) chip.textContent = `第 ${idx+1} 堂`;
      });
    },
    generateSessions(n = 1, data = []) {
      const box = this.el.sessionsBox;
      box.innerHTML = '';
      const total = Math.max(1, n);
      for (let i = 1; i <= total; i++) {
        const init = data[i - 1] || {};
        box.appendChild(this.makeSessionBlock(i, init));
      }
    },
    handleTrialTypeChange() {
      const isTrialChecked = document.querySelector('input[name="cour_is_trial"]:checked')?.value === '1';
      const relatedCourseSection = document.getElementById('related-course-section');
      const totalSessionsInput = document.getElementById('modal-total-sessions');
      const priceInput = document.getElementById('modal-price');
      
      if (isTrialChecked) {
        // 體驗課模式
        relatedCourseSection.style.display = 'block';
        totalSessionsInput.value = '1';
        totalSessionsInput.readOnly = true;
        totalSessionsInput.parentElement.style.opacity = '0.6';
        priceInput.placeholder = '建議體驗價 (如: 0, 299, 499)';
        
        // 重新生成逐堂內容 (固定1堂)
        this.generateSessions(1);
        
        // 載入正式課程選項到下拉選單
        this.loadRegularCoursesForSelect();
      } else {
        // 正式課程模式
        relatedCourseSection.style.display = 'none';
        totalSessionsInput.readOnly = false;
        totalSessionsInput.parentElement.style.opacity = '1';
        priceInput.placeholder = '請輸入課程價格';
        
        // 清空關聯課程選項
        const relatedSelect = document.getElementById('modal-related-course');
        if (relatedSelect) {
          relatedSelect.value = '';
          relatedSelect.innerHTML = '<option value="">請選擇關聯的正式課程</option>';
        }
        
        // 重置總堂數
        if (totalSessionsInput.value === '1') {
          totalSessionsInput.value = '4'; // 預設正式課程4堂
          this.generateSessions(4);
        }
      }
    },
    
    // 🆕 新增：專門處理關聯課程恢復的函數
    async restoreRelatedCourse(relatedCourseId) {
      if (!relatedCourseId) return;
      
      console.log('開始恢復關聯課程:', relatedCourseId);
      const selectEl = document.getElementById('modal-related-course');
      if (!selectEl) return;
      
      // 等待選項載入完成
      let retries = 0;
      const maxRetries = 10;
      
      const tryRestore = () => {
        // 嘗試直接設定
        selectEl.value = relatedCourseId;
        
        if (selectEl.value == relatedCourseId) {
          console.log('✅ 關聯課程恢復成功:', relatedCourseId);
          return true;
        }
        
        // 如果設定失敗，檢查是否選項中有這個值
        const existingOption = selectEl.querySelector(`option[value="${relatedCourseId}"]`);
        if (!existingOption) {
          console.log('選項中沒有此課程，嘗試從 API 獲取...');
          // 從 API 獲取課程資料
          fetch('get_course.php')
            .then(response => response.json())
            .then(data => {
              if (data.success && data.courses) {
                const targetCourse = data.courses.find(c => c.cour_id == relatedCourseId);
                if (targetCourse) {
                  const option = document.createElement('option');
                  option.value = relatedCourseId;
                  option.textContent = `${targetCourse.cour_name}${targetCourse.cour_state !== 0 ? ' (已停課)' : ''}`;
                  option.selected = true;
                  selectEl.appendChild(option);
                  console.log('✅ 已添加並選取關聯課程:', targetCourse.cour_name);
                } else {
                  console.warn('找不到課程ID:', relatedCourseId);
                }
              }
            })
            .catch(error => {
              console.error('獲取課程資料失敗:', error);
            });
        } else {
          existingOption.selected = true;
          console.log('✅ 關聯課程恢復成功 (通過選項):', relatedCourseId);
        }
        
        return false;
      };
      
      // 如果第一次嘗試失敗，重試幾次
      if (!tryRestore()) {
        const retryInterval = setInterval(() => {
          retries++;
          if (tryRestore() || retries >= maxRetries) {
            clearInterval(retryInterval);
            if (retries >= maxRetries) {
              console.warn('⚠️ 關聯課程恢復失敗，已達最大重試次數');
            }
          }
        }, 200);
      }
    },
    
    async loadRegularCoursesForSelect() {
      const selectEl = document.getElementById('modal-related-course');
      if (!selectEl) {
        console.error('找不到關聯課程下拉選單元素');
        return;
      }
      
      // 保存當前選取的值
      const currentValue = selectEl.value;
      
      try {
        const response = await fetch('get_course.php');
        const data = await response.json();
        console.log('取得課程資料:', data);
        
        if (data.success) {
          const courses = data.courses || [];
          console.log('所有課程:', courses);
          
          // 過濾條件：非體驗課且狀態為開課中
          const regularCourses = courses.filter(c => {
            // 處理 cour_is_trial 可能是布林值或數字的情況
            const isTrialValue = c.cour_is_trial;
            // 更完整的檢查 - 只有明確的 1, '1', 或 true 才是體驗課
            const isTrial = (isTrialValue === 1 || isTrialValue === '1' || isTrialValue === true);
            const isNotTrial = !isTrial;
            const isActive = parseInt(c.cour_state || 0) === 0;
            console.log(`課程 ${c.cour_name}: cour_is_trial=${isTrialValue} (型別: ${typeof isTrialValue}), 體驗課=${isTrial}, 非體驗課=${isNotTrial}, 開課中=${isActive}`);
            return isNotTrial && isActive;
          });
          
          console.log('篩選後的正式課程:', regularCourses);
          
          selectEl.innerHTML = '<option value="">請選擇相關正式課程...</option>';
          if (regularCourses.length === 0) {
            selectEl.innerHTML += '<option value="" disabled>目前沒有可選的正式課程</option>';
          } else {
            regularCourses.forEach(course => {
              selectEl.innerHTML += `<option value="${course.cour_id}">${utils.encodeHTML(course.cour_name)}</option>`;
            });
          }
          
          // 恢復之前選取的值
          if (currentValue && currentValue !== '') {
            setTimeout(() => {
              selectEl.value = currentValue;
              console.log('延遲恢復關聯課程選取值:', currentValue, '實際設定:', selectEl.value);
              
              // 如果還是設定不成功，可能是課程不在選項中
              if (selectEl.value !== currentValue) {
                console.log('課程不在選項中，嘗試查找課程名稱...');
                // 從原始資料中查找課程名稱
                const targetCourse = courses.find(c => c.cour_id == currentValue);
                if (targetCourse) {
                  const option = document.createElement('option');
                  option.value = currentValue;
                  option.textContent = `${targetCourse.cour_name} (已停課或體驗課)`;
                  option.selected = true;
                  selectEl.appendChild(option);
                  console.log('已添加缺失的選項:', targetCourse.cour_name);
                }
              }
            }, 100);
          }
        } else {
          console.error('取得課程資料失敗:', data.message);
          selectEl.innerHTML = '<option value="" disabled>載入課程失敗</option>';
        }
      } catch (error) {
        console.error('載入正式課程選項失敗:', error);
        selectEl.innerHTML = '<option value="" disabled>載入課程失敗</option>';
      }
    },
    openCourseModal(course = null) {
      const el = this.el;
      if (course) {
        this.isEditMode = true;
        this.editCourseId = course.cour_id;
        console.log('📝 開啟編輯課程 Modal:', course); // Debug: 檢查課程物件
        document.getElementById('modal-title').textContent = '編輯課程';
        el.saveBtn.textContent = '更新';
        document.getElementById('modal-course-id').value = course.cour_id || '';
        document.getElementById('modal-course-name').value = course.cour_name || '';
        document.getElementById('modal-price').value = course.cour_price || '';
        document.getElementById('modal-total-people').value = course.cour_total_people || '';
        document.getElementById('modal-content').value = course.cour_content || '';
        console.log('✅ 課程簡介已設定:', document.getElementById('modal-content').value); // Debug: 確認值
        document.getElementById('modal-requirements').value = course.cour_requirements || '';
        const trialVal = Number(course.cour_trial_remind ?? 0);
        const trialRadio = document.querySelector(`input[name="cour_trial_remind"][value="${trialVal}"]`);
        if (trialRadio) trialRadio.checked = true;
        const stateVal = String(course?.cour_state ?? '0');
        const stateRadio = document.querySelector(`input[name="cour_state"][value="${stateVal}"]`);
        if (stateRadio) stateRadio.checked = true;
        
        // 處理體驗課相關欄位
        const isTrialVal = String(course?.cour_is_trial ?? '0');
        const isTrialRadio = document.querySelector(`input[name="cour_is_trial"][value="${isTrialVal}"]`);
        if (isTrialRadio) isTrialRadio.checked = true;
        
        // 觸發體驗課類型變更處理（載入選項）
        this.handleTrialTypeChange();
        
        // 如果是體驗課且有關聯課程，使用新的恢復函數
        if (isTrialVal === '1' && course.cour_related_course_id) {
          // 延遲呼叫恢復函數，確保選項載入完成
          setTimeout(() => {
            this.restoreRelatedCourse(course.cour_related_course_id);
          }, 600);
        }
        
        // 使用 utils.safeImage 處理圖片
        const safeImageName = utils.safeImage(course.cour_image);
        el.imagePreview.src = 'images/' + safeImageName; 
        el.imagePreview.style.display = 'block';
        // 加入圖片錯誤處理
        el.imagePreview.onerror = function() {
          this.src = 'images/default.jpg';
          console.warn('課程圖片載入失敗，使用預設圖片:', course.cour_image);
        };
        const totalFromDB = parseInt(course.cour_total_sessions || (course.sessions?.length || 1)) || 1;
        el.totalSessionsInput.value = totalFromDB;
        const arr = (course.sessions || []).map(s => ({
          topic: s.cour_sess_topic ?? s.topic ?? '',
          content: s.cour_sess_content ?? s.content ?? '',
          remind: parseInt(s.cour_sess_remind ?? s.remind) || 0,
          remindMsg: s.cour_sess_remind_message ?? s.remindMsg ?? ''
        }));
        this.generateSessions(Math.max(1, totalFromDB), arr);
      } else {
        this.isEditMode = false;
        this.editCourseId = null;
        document.getElementById('modal-title').textContent = '新增課程';
        el.saveBtn.textContent = '確定新增';
        el.courseForm.reset();
        el.imagePreview.style.display = 'none';
        this.generateSessions(1);
        el.totalSessionsInput.value = 1;
        document.querySelector('input[name="cour_trial_remind"][value="0"]').checked = true;
        document.querySelector('input[name="cour_state"][value="0"]').checked = true;
        
        // 重置體驗課相關設定為正式課程
        document.querySelector('input[name="cour_is_trial"][value="0"]').checked = true;
        
        // 重置關聯課程選單並隱藏
        const relatedSection = document.getElementById('related-course-section');
        if (relatedSection) {
          relatedSection.style.display = 'none';
        }
        const relatedSelect = document.getElementById('modal-related-course');
        if (relatedSelect) {
          relatedSelect.innerHTML = '<option value="">請選擇相關正式課程...</option>';
        }
        
        // 確保觸發類型變更處理
        this.handleTrialTypeChange();
      }
      this.showModal();
    },
    collectSessions() {
      return [...this.el.sessionsBox.children].map((block, idx) => ({
        cour_sess_session_number: idx + 1,
        cour_sess_topic: block.querySelector('.session-topic').value.trim(),
        cour_sess_content: block.querySelector('.session-content').value.trim(),
        cour_sess_remind: block.querySelector('.session-remind').checked ? 1 : 0,
        cour_sess_remind_message: (block.querySelector('.remind-message')?.value || '').trim()
      }));
    },
    saveCourse() {
      const el = this.el;
      if (this.saving) return; // 避免重複提交
      const totalSessions = parseInt(el.totalSessionsInput.value || 1) || 1;
      const name = document.getElementById('modal-course-name');
      const priceEl = document.getElementById('modal-price');
      const pplEl = document.getElementById('modal-total-people');
      const contEl = document.getElementById('modal-content');
      const reqEl = document.getElementById('modal-requirements');
      const trial = document.querySelector('input[name="cour_trial_remind"]:checked')?.value ?? '0';
      const state = document.querySelector('input[name="cour_state"]:checked')?.value ?? '0';
      const isTrialCourse = document.querySelector('input[name="cour_is_trial"]:checked')?.value ?? '0';
      const relatedCourseId = document.getElementById('modal-related-course')?.value || '';

      // 清除舊樣式
      [name, priceEl, pplEl, contEl, reqEl].forEach(i => i && i.classList && i.classList.remove('is-invalid'));

      const errors = [];
      if (!name || name.value.trim().length === 0) errors.push({ el: name, msg: '請輸入課程名稱' });
      const price = Number(priceEl.value);
      if (isNaN(price) || price < 0) errors.push({ el: priceEl, msg: '價格請輸入大於等於 0 的數字' });
      const ppl = parseInt(pplEl.value, 10);
      if (isNaN(ppl) || ppl < 1) errors.push({ el: pplEl, msg: '人數上限請輸入至少 1' });
      if (!contEl || contEl.value.trim().length === 0) errors.push({ el: contEl, msg: '請輸入課程簡介' });
      if (!reqEl || reqEl.value.trim().length === 0) errors.push({ el: reqEl, msg: '請輸入課程需求或條件' });
      if (isNaN(totalSessions) || totalSessions < 1) errors.push({ el: el.totalSessionsInput, msg: '總堂數至少為 1' });

      // 體驗課特殊驗證
      if (isTrialCourse === '1' && totalSessions !== 1) {
        errors.push({ el: el.totalSessionsInput, msg: '體驗課總堂數必須為 1' });
      }
      
      // 體驗課必須選擇關聯的正式課程
      if (isTrialCourse === '1' && (!relatedCourseId || relatedCourseId === '')) {
        const relatedSelect = document.getElementById('modal-related-course');
        errors.push({ el: relatedSelect, msg: '體驗課必須選擇關聯的正式課程' });
        console.warn('體驗課驗證失敗 - 沒有選擇關聯課程:', relatedCourseId);
      }
      
      // 除錯：記錄關聯課程ID的值
      console.log('準備儲存課程 - 體驗課:', isTrialCourse === '1', '關聯課程ID:', relatedCourseId);

      // 圖片驗證
      const file = el.imageInput.files && el.imageInput.files[0];
      const imgCheck = utils.validateImage(file);
      if (!imgCheck.ok) errors.push({ el: el.imageInput, msg: imgCheck.message });

      // 不檢查逐堂內容的續課提醒欄位是否有填寫

      if (errors.length > 0) {
        // 標示第一個錯誤的欄位並聚焦
        const first = errors[0];
        if (first.el && first.el.classList) first.el.classList.add('is-invalid');
        alert(errors.map(e => e.msg).join('\n'));
        return;
      }

      // 準備送出
      const fd = new FormData(el.courseForm);
      fd.set('sessions', JSON.stringify(this.collectSessions()));
      fd.set('cour_total_sessions', String(totalSessions));
      fd.set('cour_trial_remind', trial);
      fd.set('cour_state', state);
      fd.set('cour_is_trial', isTrialCourse);
      
      // 只有體驗課才設置關聯課程ID，否則設為空字串或null
      const finalRelatedCourseId = (isTrialCourse === '1' && relatedCourseId) ? relatedCourseId : '';
      fd.set('cour_related_course_id', finalRelatedCourseId);
      
      console.log('最終關聯課程ID:', finalRelatedCourseId, '(體驗課:', isTrialCourse === '1', ')');
      
      if (this.isEditMode) fd.set('cour_id', this.editCourseId);

      const url = this.isEditMode ? 'update_course.php' : 'add_course.php';
      this.saving = true;
      const originalText = el.saveBtn.textContent;
      el.saveBtn.disabled = true;
      el.saveBtn.textContent = this.isEditMode ? '更新中…' : '新增中…';

      // DEBUG: 列出要送出的欄位（不印出二進位檔案）
      try {
        const entries = [];
        for (const pair of fd.entries()) {
          const k = pair[0];
          const v = pair[1];
          if (v instanceof File) entries.push([k, `${v.name}(${v.type}, ${v.size} bytes)`]);
          else entries.push([k, String(v)]);
        }
        console.debug('saveCourse FormData:', entries);
      } catch (e) { console.debug('FormData listing failed', e); }

      fetch(url, { method: 'POST', body: fd })
        .then(async (r) => {
          const ct = r.headers.get('content-type') || '';
          if (ct.includes('application/json')) {
            return r.json();
          }
          const text = await r.text();
          console.error('saveCourse: 非 JSON 回應:', text);
          throw new Error('後端回傳非 JSON');
        })
        .then(d => {
          alert(d.message || (d.success ? (this.isEditMode ? '更新成功' : '新增成功') : '操作失敗'));
          if (d.success) { this.hideModal(); this.loadCourses(); }
        }).catch((err) => {
          console.error('saveCourse error', err);
          alert('操作發生錯誤，請查看 console');
        }).finally(() => {
          this.saving = false;
          el.saveBtn.disabled = false;
          el.saveBtn.textContent = originalText;
        });
    },
    loadCourses() {
      utils.fetchText('get_course.php')
        .then(text => {
          let data;
          try { data = JSON.parse(text); } catch(e) { console.error('解析 JSON 失敗:', e, text); return; }
          if (!data.success) { console.error('取得課程資料錯誤:', data.message); return; }
          const courses = data.courses || [];
          this.coursesData = courses.map(c => ({
            ...c,
            sessions: (c.sessions || []).map(s => ({
              cour_sess_session_number: s.session_number,
              cour_sess_topic: s.topic,
              cour_sess_content: s.content,
              cour_sess_remind: parseInt(s.remind || 0),
              cour_sess_remind_message: s.remindMsg || ''
            })),
            times: c.times || [],
            cour_total_sessions: parseInt(c.cour_total_sessions || (c.sessions||[]).length || 1)
          }));
          this.displayCoursesList(this.coursesData);
        })
        .catch(err => console.error('載入課程時發生錯誤:', err));
    },
    displayCoursesList(list) {
      const el = this.el;
      const keyword = (el.searchInput.value || '').trim().toLowerCase();
      const stateFilter = (document.getElementById('course-state-filter')?.value ?? '');
      const trialFilter = (document.getElementById('course-trial-filter')?.value ?? '');
      const typeFilter = (document.getElementById('course-type-filter')?.value ?? '');
      
      el.courseList.innerHTML = '';
      const filtered = list.filter(c => {
        // state filter
        if (stateFilter !== '') {
          if (String(c.cour_state ?? '') !== String(stateFilter)) return false;
        }
        // trial filter
        if (trialFilter !== '') {
          const trialYes = parseInt(c.cour_trial_remind ?? 0) === 0;
          if (trialFilter === 'yes' && !trialYes) return false;
          if (trialFilter === 'no' && trialYes) return false;
        }
        // type filter (體驗課篩選)
        if (typeFilter !== '') {
          if (String(c.cour_is_trial ?? 0) !== String(typeFilter)) return false;
        }
        
        if (!keyword) return true;
        // 多欄位搜尋：課名、簡介、每堂主題、上課時間的老師/地點
        const hay = [];
        hay.push(String(c.cour_name || '').toLowerCase());
        hay.push(String(c.cour_content || '').toLowerCase());
        if (Array.isArray(c.sessions)) c.sessions.forEach(s => { hay.push(String(s.cour_sess_topic || s.topic || '').toLowerCase()); });
        if (Array.isArray(c.times)) c.times.forEach(t => { hay.push(String(t.teacher || t.place || t.date || '').toLowerCase()); });
        return hay.some(h => h.includes(keyword));
      });
      
      filtered.sort((a, b) => (a.cour_id || 0) - (b.cour_id || 0));
      filtered.forEach(course => {
        if (!course.cour_id) return;
        const card = document.createElement('div');
        card.className = 'card course-card mb-3';
        card.id = `course-card-${course.cour_id}`;
        
        let stateBadgeClass = '', stateIcon = '', stateLabel = '';
        switch (parseInt(course.cour_state)) {
          case 0: stateBadgeClass = 'status-open'; stateIcon = '✅'; stateLabel = '開課中'; break;
          case 1: stateBadgeClass = 'status-paused'; stateIcon = '🚫'; stateLabel = '停課中'; break;
          case 2: stateBadgeClass = 'status-closed'; stateIcon = '❌'; stateLabel = '已刪除'; break;
          default: stateBadgeClass = 'status-closed'; stateIcon = '❌'; stateLabel = '未知'; break;
        }
        const stateHTML = `<span class="status-badge ${stateBadgeClass}">${stateIcon} ${stateLabel}</span>`;
        
        const trialYes = parseInt(course.cour_trial_remind) === 0;
        const trialHTML = `<span class="status-badge ${trialYes ? 'trial-yes' : 'trial-no'}">${trialYes ? '🔔 要提醒' : '🔕 不提醒'}</span>`;
        
        // 體驗課標記
        const isTrialCourse = parseInt(course.cour_is_trial) === 1;
        const typeHTML = isTrialCourse 
          ? `<span class="status-badge" style="background: #fff3cd; color: #856404; border: 1px solid #ffeaa7;">⭐ 體驗課</span>`
          : `<span class="status-badge" style="background: #d6ecff; color: #135e96;">📚 正式課程</span>`;
        
        const courImage = utils.encodeHTML(utils.safeImage(course.cour_image));
        const courName = utils.encodeHTML(utils.safeText(course.cour_name));
        const courPrice = utils.encodeHTML(utils.safeText(course.cour_price, 0));
        const courTotalPeople = utils.encodeHTML(utils.safeText(course.cour_total_people, 1));
        const courTotalSess = utils.encodeHTML(utils.safeText(course.cour_total_sessions, 1));
        
        card.innerHTML = `
          <img src="images/${courImage}" class="card-img-top" alt="課程圖片" onerror="this.onerror=null;this.src='images/default.jpg';console.warn('課程圖片載入失敗:', '${courImage}');">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <h5 class="card-title mb-0">${courName}</h5>
              ${typeHTML}
            </div>
            <p class="card-text">
              <strong>價格：</strong>${courPrice} 元<br>
              <strong>人數上限：</strong>${courTotalPeople}<br>
              <strong>總堂數：</strong>${courTotalSess}<br>
              <strong>狀態：</strong>${stateHTML}<br>
              <strong>體驗課提醒：</strong>${trialHTML}
            </p>
            <div class="course-actions mt-3 d-flex gap-2">
              <button class="btn btn-info btn-sm" onclick="window.courseManager.viewCourseById(${course.cour_id})">
                <i class="fas fa-eye"></i> 查看
              </button>
              <button class="btn btn-warning btn-sm" onclick="window.courseManager.editCourseById(${course.cour_id})">
                <i class="fas fa-edit"></i> 編輯
              </button>
              <button class="btn btn-danger btn-sm" onclick="window.courseManager.deleteCourse(${course.cour_id})">
                <i class="fas fa-trash"></i> 刪除
              </button>
            </div>
          </div>
        `;
        el.courseList.appendChild(card);
      });
    },
    editCourseById(id) {
      const c = this.coursesData.find(x => String(x.cour_id) === String(id));
      if (!c) { alert('找不到課程資料'); return; }
      this.openCourseModal(c);
    },
    deleteCourse(cour_id) {
      if (!confirm('確定要刪除這堂課嗎？')) return;
      fetch('delete_course.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'cour_id=' + encodeURIComponent(cour_id)
      })
        .then(res => res.json())
        .then(data => {
          alert(data.message || (data.success ? '刪除成功' : '刪除失敗'));
          if (data.success) this.loadCourses();
        })
        .catch(err => console.error('刪除課程時發生錯誤:', err));
    },
    viewCourseById(cour_id) {
      if (!cour_id) { alert('課程 ID 無效'); return; }
      utils.fetchJson(`get_course.php?cour_id=${cour_id}`)
        .then(data => {
          if (!data.success) return alert(data.message || '找不到課程');
          const course = (data.courses || []).find(c => String(c.cour_id) === String(cour_id));
          if (!course) return alert('課程資料不存在');
          const sessions = Array.isArray(course.sessions) ? course.sessions : [];
          const times = Array.isArray(course.times) ? course.times : [];
          this.showCourseModal(course, sessions, times);
        })
        .catch(err => console.error('取得課程資料錯誤:', err));
    },
    showCourseModal(course, sessions = [], times = []) {
      function escapeHTML(str) {
        if (!str) return '';
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;").replace(/\\/g, "\\\\");
      }
      const sessionsDiv = document.getElementById('viewCourseSessions');
      // 取得課程時段資訊
      let periodText = '', weekText = '', timeText = '', placeText = '', teacherText = '', dateListText = '';
      if (Array.isArray(times) && times.length > 0) {
        // 取第一個時段與最後一個時段
        const sorted = [...times].sort((a, b) => new Date(a.date) - new Date(b.date));
        const startDate = new Date(sorted[0].date);
        const endDate = new Date(sorted[sorted.length-1].date);
        periodText = `${startDate.getFullYear()}/${String(startDate.getMonth()+1).padStart(2,'0')}/${String(startDate.getDate()).padStart(2,'0')} – ${endDate.getFullYear()}/${String(endDate.getMonth()+1).padStart(2,'0')}/${String(endDate.getDate()).padStart(2,'0')}`;
        // 星期
        const weekMap = {'1':'星期一','2':'星期二','3':'星期三','4':'星期四','5':'星期五','6':'星期六','7':'星期日'};
        const weekNum = sorted[0].week;
        weekText = `每${weekMap[weekNum] || '週'}，共 ${sorted.length} 堂`;
        // 時間
        const trimSec = t => typeof t === 'string' ? t.replace(/:00$/, '') : t;
        timeText = `${trimSec(sorted[0].start_time)} – ${trimSec(sorted[0].end_time)}`;
        // 地點、老師
        placeText = sorted[0].place || '';
        teacherText = sorted[0].teacher || '';
        // 上課日期
        dateListText = sorted.map(d => {
          const dt = new Date(d.date);
          return `${dt.getMonth()+1}/${dt.getDate()}`;
        }).join('、');
      }
      // 課程基本資料
      let basicInfoHtml = `<div class="mb-3">`
        + `<div>課程名稱：${escapeHTML(course.cour_name || '')}</div>`
        + `<div>價格：$${course.cour_price || 0}</div>`
        + `<div>總堂數：${course.cour_total_sessions || 0} 堂</div>`
        + `<div>人數上限：${course.cour_total_people || 0} 人</div>`
        + `<div>課程介紹：${escapeHTML(course.cour_content || '')}</div>`
        + `<div>需求或條件：${escapeHTML(course.cour_requirements || '')}</div>`
        + `<div>課程狀態：${course.cour_state == 0 ? '開課中' : (course.cour_state == 1 ? '停課中' : '已刪除')}</div>`
        + `<div>體驗課提醒：${course.cour_trial_remind == 0 ? '要提醒' : '不要提醒'}</div>`
        + `</div>`;

      // 每堂課細節
      let sessionDetailHtml = '';
      if (sessions.length > 0) {
        sessionDetailHtml += '<div class="mb-3">';
        sessions.forEach((s, idx) => {
          const sessionNo = s.cour_sess_session_number ?? s.session_number ?? (idx+1);
          const topic = escapeHTML(s.cour_sess_topic ?? s.topic ?? '未命名');
          const content = escapeHTML(s.cour_sess_content ?? s.content ?? '無');
          const remind = (s.cour_sess_remind ?? s.remind ?? 0) == 1 ? '是' : '否';
          const remindMsg = escapeHTML(s.cour_sess_remind_message ?? s.remindMsg ?? '');
          sessionDetailHtml += `<div class="card mb-2">
            <div class="card-header">第 ${sessionNo} 堂課：${topic}</div>
            <div class="card-body">
              <div>內容：${content}</div>
              <div>是否提醒：${remind}</div>
              <div>提醒訊息：${remindMsg}</div>
            </div>
          </div>`;
        });
        sessionDetailHtml += '</div>';
      }

      // 課程時間區塊
        // 分組：依 week, start_time, end_time 分群
        let timeGroups = {};
        if (Array.isArray(times) && times.length > 0) {
          times.forEach(t => {
            const key = `${t.week || ''}_${t.start_time || ''}_${t.end_time || ''}`;
            if (!timeGroups[key]) timeGroups[key] = [];
            timeGroups[key].push(t);
          });
        }
        let timeInfoHtml = '';
        const weekMap = {'1':'星期一','2':'星期二','3':'星期三','4':'星期四','5':'星期五','6':'星期六','7':'星期日'};
        Object.keys(timeGroups).forEach((key, idx) => {
          const group = timeGroups[key];
          if (group.length === 0) return;
          // 取第一個時段
          const first = group[0];
          // 期間
          const sorted = [...group].sort((a, b) => new Date(a.date) - new Date(b.date));
          const startDate = new Date(sorted[0].date);
          const endDate = new Date(sorted[sorted.length-1].date);
          const periodText = `${startDate.getFullYear()}/${String(startDate.getMonth()+1).padStart(2,'0')}/${String(startDate.getDate()).padStart(2,'0')} – ${endDate.getFullYear()}/${String(endDate.getMonth()+1).padStart(2,'0')}/${String(endDate.getDate()).padStart(2,'0')}`;
          // 星期
          let weekNum = String(first.week).trim().replace(/^0+/, '');
          let weekLabel = '';
          if (weekMap[weekNum]) {
            weekLabel = weekMap[weekNum];
          } else {
            // 若 weekNum 不在 1~7，則用第一個日期推算星期
            if (first.date) {
              const dt = new Date(first.date);
              const jsWeek = dt.getDay(); // 0:日, 1:一, ... 6:六
              const weekNumFromDate = jsWeek === 0 ? '7' : String(jsWeek);
              weekLabel = weekMap[weekNumFromDate] || '資料未設定';
            } else {
              weekLabel = '資料未設定';
            }
          }
          const weekText = `每${weekLabel}，共 ${group.length} 堂`;
          // 時間
          const trimSec = t => typeof t === 'string' ? t.replace(/:00$/, '') : t;
          const timeText = `${trimSec(first.start_time)} – ${trimSec(first.end_time)}`;
          // 地點、老師
          const placeText = first.place || '';
          const teacherText = first.teacher || '';
          // 上課日期
          const dateListText = group.map(d => {
            const dt = new Date(d.date);
            return `${dt.getMonth()+1}/${dt.getDate()}`;
          }).join('、');
            // 計算這個時段組的報名人數
            const enrolledCount = first.enrolled_count ?? 0;
            const totalPeople = course.cour_total_people ?? 0;
            timeInfoHtml += `<div class=\"mb-3\" style=\"border:1px solid #eee;border-radius:8px;padding:8px;margin-bottom:8px;\">`
              + `<div>🕓 課程期間：${periodText}</div>`
              + `<div>📅 上課日：${weekText}</div>`
              + `<div>⏰ 課程時間：${timeText}</div>`
              + `<div>🏫 地點：${placeText}</div>`
              + `<div>👩‍🏫 老師：${teacherText}</div>`
              + `<div style=\"color: #dc3545; font-weight: bold;\">👥 已報名：${enrolledCount} / ${totalPeople} 人</div>`
              + `<div>上課日期：${dateListText}</div>`
              + `</div>`;
        });

      // 依照需求：基本資料、每堂課細節、課程時間
      sessionsDiv.innerHTML = basicInfoHtml + sessionDetailHtml + timeInfoHtml;
      const modal = new bootstrap.Modal(document.getElementById('viewCourseModal'));
      modal.show();
    },
    init() {
      const el = this.el;
      // 行事曆切換
      el.btnToggle.addEventListener('click', () => { this.showingCalendar ? this.showList() : this.showCalendar(); });
      // Modal 關閉
      el.closeBtn.onclick = () => this.hideModal();
      el.cancelBtn.onclick = () => this.hideModal();
      el.backdrop.onclick = () => this.hideModal();
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && el.modalEl.style.display === 'block') { this.hideModal(); } });
      // 逐堂內容
      el.totalSessionsInput.addEventListener('input', () => {
        let v = parseInt(el.totalSessionsInput.value || 1);
        if (isNaN(v) || v < 1) v = 1;
        const current = el.sessionsBox.children.length;
        if (v > current) {
          for (let i = current + 1; i <= v; i++) el.sessionsBox.appendChild(this.makeSessionBlock(i));
        } else if (v < current) {
          while (el.sessionsBox.children.length > v) el.sessionsBox.lastElementChild.remove();
        }
        el.totalSessionsInput.value = v;
        this.renumberSessionChips();
      });
      el.btnAddSession.onclick = () => {
        const currentCount = el.sessionsBox.children.length;
        el.sessionsBox.appendChild(this.makeSessionBlock(currentCount + 1));
        el.totalSessionsInput.value = currentCount + 1;
      };
      el.btnRemoveSession.onclick = () => {
        if (el.sessionsBox.children.length > 1) {
          el.sessionsBox.lastElementChild.remove();
          el.totalSessionsInput.value = el.sessionsBox.children.length;
          this.renumberSessionChips();
        }
      };
      // 新增課程
      el.addBtn.addEventListener('click', () => this.openCourseModal(null));
      
      // 體驗課類型切換處理
      document.querySelectorAll('input[name="cour_is_trial"]').forEach(radio => {
        radio.addEventListener('change', () => this.handleTrialTypeChange());
      });
      
      // 搜尋（debounce）
      el.searchInput.addEventListener('input', utils.debounce(() => this.displayCoursesList(this.coursesData), 250));
      
      // 下拉篩選：當選項改變時也重新產生列表
      const stateFilterEl = document.getElementById('course-state-filter');
      const trialFilterEl = document.getElementById('course-trial-filter');
      const typeFilterEl = document.getElementById('course-type-filter');
      stateFilterEl?.addEventListener('change', () => this.displayCoursesList(this.coursesData));
      trialFilterEl?.addEventListener('change', () => this.displayCoursesList(this.coursesData));
      typeFilterEl?.addEventListener('change', () => this.displayCoursesList(this.coursesData));
      // 儲存課程
      el.saveBtn.onclick = () => this.saveCourse();
      // 圖片預覽
      el.imageInput.addEventListener('change', function () {
        if (this.files && this.files[0]) {
          // 驗證檔案大小/格式
          const chk = utils.validateImage(this.files[0]);
          if (!chk.ok) { alert(chk.message); this.value = ''; el.imagePreview.style.display = 'none'; return; }
          const reader = new FileReader();
          reader.onload = e => { el.imagePreview.src = e.target.result; el.imagePreview.style.display = 'block'; };
          reader.readAsDataURL(this.files[0]);
        } else { el.imagePreview.style.display = 'none'; }
      });
      // 當使用者輸入時清除 is-invalid 樣式
      ['modal-course-name','modal-price','modal-total-people','modal-content','modal-requirements','modal-total-sessions'].forEach(id => {
        const inp = document.getElementById(id);
        if (inp) inp.addEventListener('input', () => inp.classList.remove('is-invalid'));
      });
      // 初始載入
      this.loadCourses();
    }
  };

  window.courseManager = courseManager;
  courseManager.init();
</script>

</body>
</html>
