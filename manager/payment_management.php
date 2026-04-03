<?php
// 預設內容不需要PHP處理，以下純HTML+JS
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>繳費管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />

  <!-- Libs -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>

  <!-- 保留站內框架，不修改 -->
  <link rel="stylesheet" href="common.css">

  <style>
    body{ background-color:#e9f0e5; font-family:"Noto Sans TC",sans-serif; }
    #content{ flex-grow:1; padding:20px; min-height:100vh; }

    /* ===== 篩選區 ===== */
    .filters .form-label{ font-weight:600; color:#2f3b2e; }
    .filters .form-control,.filters .form-select{ background:#fff; }
    .btn-chip{ border-radius:12px; }
    .tab-btn{ border-radius:12px; font-weight:700; }
    .stat-muted{ font-size:.9rem; color:#6b6b6b; }

    /* ===== 表格容器卡片（美化） ===== */
    .table-wrapper {
      background:#fff;
      border-radius:16px;
      box-shadow:0 4px 12px rgba(0,0,0,0.08);
      padding:16px 20px;
      margin-top:15px;
      transition:box-shadow .3s ease;
    }
    .table-wrapper:hover { box-shadow:0 6px 16px rgba(0,0,0,0.12); }

    /* ===== 表格（美化） ===== */
    .custom-table{ width:100%; border-collapse:separate; border-spacing:0; overflow:hidden; }
    .custom-table th{
      background:linear-gradient(135deg,#758c6e,#5f6e5c);
      color:#fff; font-weight:700; padding:12px; border:none;
      text-align:center; letter-spacing:.05em; white-space:nowrap;
    }
    .custom-table th:first-child{ border-top-left-radius:10px; }
    .custom-table th:last-child{ border-top-right-radius:10px; }

    .custom-table td{
      background:#fafafa; border-bottom:1px solid #e2e2e2;
      padding:10px 12px; text-align:center; color:#2b2b2b; vertical-align:middle;
    }
    .custom-table tbody tr:nth-child(even) td{ background:#f3f7f2; }

    .custom-table tbody tr{
      transition:transform .2s ease, box-shadow .2s ease, background .2s ease;
    }
    .custom-table tbody tr:hover{
      background-color:#e8efe4 !important;
      transform:scale(1.01);
      box-shadow:0 2px 6px rgba(0,0,0,0.1);
    }

    .table-responsive{ overflow-x:auto; }

    @media (max-width:768px){
      .custom-table th,.custom-table td{ font-size:.85rem; padding:8px; white-space:nowrap; }
    }
    @media (max-width:576px){
      .table-wrapper{ padding:10px; }
      .custom-table th,.custom-table td{ font-size:.8rem; }
    }
  </style>
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <?php include 'navbar.php'; ?>

  <div id="content">
    <h2 class="mb-4 text-center"><i class="fas fa-credit-card"></i>繳費管理</h2>

    <!-- 分頁切換 -->
    <div class="d-flex justify-content-center mb-4 gap-2 gap-md-3">
      <button class="btn btn-primary tab-btn" data-target="#orderRecords">訂單紀錄</button>
      <button class="btn btn-outline-primary tab-btn" data-target="#linepayRecords">LINE Pay 紀錄</button>
      <button class="btn btn-outline-primary tab-btn" data-target="#transferRecords">轉帳紀錄</button>
    </div>

    <!-- ================= 訂單紀錄 ================= -->
    <section id="orderRecords" class="tab-content">
      <div class="filters card shadow-sm mb-3">
        <div class="card-body">
          <div class="row g-2">
            <div class="col-12 col-md-3">
              <label class="form-label">關鍵字</label>
              <input type="text" id="searchOrder" class="form-control" placeholder="學生/家長/訂單編號/課程">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">起日</label>
              <input type="date" id="orderDateStart" class="form-control">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">迄日</label>
              <input type="date" id="orderDateEnd" class="form-control">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">付款狀態</label>
              <select id="orderPayState" class="form-select">
                <option value="">全部</option>
              </select>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">審核狀態</label>
              <select id="orderReviewState" class="form-select">
                <option value="">全部</option>
              </select>
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label">課程</label>
              <select id="orderCourse" class="form-select">
                <option value="">全部</option>
              </select>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">金額(最小)</label>
              <input type="number" id="orderAmtMin" class="form-control" min="0" placeholder="≥">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">金額(最大)</label>
              <input type="number" id="orderAmtMax" class="form-control" min="0" placeholder="≤">
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
              <button id="orderReset" class="btn btn-outline-secondary w-100 btn-chip">重置篩選</button>
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="stat-muted" id="orderCount">共 0 筆</div>
      </div>

      <div class="table-wrapper">
        <div class="table-responsive">
          <table class="custom-table" id="orderTable">
            <thead>
              <tr>
                <th>訂單時間</th>
                <th>訂單編號</th>
                <th>學生姓名</th>
                <th>家長姓名</th>
                <th>課程</th>
                <th>應付金額</th>
                <!-- ✅ 已移除：付款方式 -->
                <th>付款狀態</th>
                <th>審核狀態</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ================= LINE Pay 紀錄 ================= -->
    <section id="linepayRecords" class="tab-content" style="display:none;">
      <div class="filters card shadow-sm mb-3">
        <div class="card-body">
          <div class="row g-2">
            <div class="col-12 col-md-4">
              <label class="form-label">關鍵字（訂單編號）</label>
              <input type="text" id="searchLinepay" class="form-control" placeholder="輸入訂單編號關鍵字">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label">起日</label>
              <input type="date" id="lpDateStart" class="form-control">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label">迄日</label>
              <input type="date" id="lpDateEnd" class="form-control">
            </div>
            <div class="col-12 col-md-2">
              <label class="form-label">狀態</label>
              <select id="lpStatus" class="form-select">
                <option value="">全部</option>
              </select>
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
              <button id="lpReset" class="btn btn-outline-secondary w-100 btn-chip">重置篩選</button>
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="stat-muted" id="lpCount">共 0 筆</div>
      </div>

      <div class="table-wrapper">
        <div class="table-responsive">
          <table class="custom-table" id="linepayTable">
            <thead>
              <tr>
                <th>編號</th>
                <th>訂單編號</th>
                <th>交易時間</th>
                <th>金額</th>
                <th>狀態</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ================= 轉帳紀錄 ================= -->
    <section id="transferRecords" class="tab-content" style="display:none;">
      <div class="filters card shadow-sm mb-3">
        <div class="card-body">
          <div class="row g-2">
            <div class="col-12 col-md-4">
              <label class="form-label">關鍵字（姓名/用戶ID/編號）</label>
              <input type="text" id="searchTransfer" class="form-control" placeholder="輸入關鍵字">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label">起日</label>
              <input type="date" id="tfDateStart" class="form-control">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label">迄日</label>
              <input type="date" id="tfDateEnd" class="form-control">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">金額(最小)</label>
              <input type="number" id="tfAmtMin" class="form-control" min="0" placeholder="≥">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label">金額(最大)</label>
              <input type="number" id="tfAmtMax" class="form-control" min="0" placeholder="≤">
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
              <button id="tfReset" class="btn btn-outline-secondary w-100 btn-chip">重置篩選</button>
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="stat-muted" id="tfCount">共 0 筆</div>
      </div>

      <div class="table-wrapper">
        <div class="table-responsive">
          <table class="custom-table" id="transferTable">
            <thead>
              <tr>
                <th>編號</th>
                <th>傳送時間</th>
                <th>用戶ID</th>
                <th>用戶名稱</th>
                <th>轉出金額</th>
                <th>交易日期</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </section>
  </div>

  <?php include 'footer.php'; ?>

  <script>
    // ------------------ 全域資料快取 ------------------
    let rawOrders = [];
    let rawLinepay = [];
    let rawTransfers = [];

    // ------------------ 小工具 ------------------
    function toDate(v){
      if(!v) return null;
      const t = new Date(String(v).replace(/-/g,'/')); // 兼容 yyyy-mm-dd hh:mm:ss
      return isNaN(t.getTime()) ? null : t;
    }
    function withinDate(d, start, end){
      if(!d) return false;
      if(start && d < start) return false;
      if(end   && d > end)   return false;
      return true;
    }
    function num(val){ const n = Number(val); return isNaN(n) ? 0 : n; }
    function unique(list){ return [...new Set(list.filter(Boolean))]; }
    function fillSelectOptions($sel, values){
      const cur = $sel.val() || '';
      $sel.find('option:not([value=""])').remove();
      values.forEach(v => $sel.append(`<option value="${String(v)}">${String(v)}</option>`));
      if(values.includes(cur)) $sel.val(cur);
    }

    // ------------------ 分頁切換 ------------------
    $('.tab-btn').on('click', function(){
      const target = $(this).data('target');
      $('.tab-btn').removeClass('btn-primary').addClass('btn-outline-primary');
      $(this).removeClass('btn-outline-primary').addClass('btn-primary');
      $('.tab-content').hide();
      $(target).show();
      localStorage.setItem('paymgr_active_tab', String(target));
    });

    // ------------------ 訂單：載入/篩選/渲染 ------------------
    async function loadOrderRecords(){
      try{
        const res  = await fetch('get_orders.php');
        const data = await res.json();
        rawOrders = Array.isArray(data) ? data : [];
        populateOrderFilters(rawOrders);
        renderOrders();
      }catch(e){ console.error('訂單載入錯誤', e); }
    }
    function populateOrderFilters(rows){
      // ✅ 只保留：審核狀態 / 課程（付款方式相關不再處理）
      const reviewStates = unique(rows.map(x => x.mem_result))
        .map(v => v === 0 || v === '0' ? '未審核' : '已審核');

      const allCourses = [];
      rows.forEach(x=>{
        const c = (x.courses || '').split(/[、,|]/).map(s => s.trim()).filter(Boolean);
        allCourses.push(...c);
      });

      // 付款狀態下拉（原本程式未提供對應資料，保留空白選項，不影響使用）
      // 如果你有固定狀態值（例如 未繳費/已繳費/核對中），我可以再幫你自動帶入選項。

      fillSelectOptions($('#orderReviewState'), reviewStates);
      fillSelectOptions($('#orderCourse'), unique(allCourses).sort());
    }
    function getOrderFiltered(){
      const kw      = $('#searchOrder').val().trim().toLowerCase();
      const d1      = toDate($('#orderDateStart').val());
      const d2raw   = toDate($('#orderDateEnd').val());
      const d2      = d2raw ? new Date(d2raw.getFullYear(), d2raw.getMonth(), d2raw.getDate(), 23,59,59,999) : null;
      const pay     = $('#orderPayState').val();
      const review  = $('#orderReviewState').val();
      const courSel = $('#orderCourse').val();
      const aMin    = num($('#orderAmtMin').val());
      const aMaxRaw = $('#orderAmtMax').val();
      const aMax    = aMaxRaw === '' ? Number.POSITIVE_INFINITY : num(aMaxRaw);

      return rawOrders.filter(o=>{
        const dt = toDate(o.mem_ord_datetime || o.mem_ord_date || '');
        if(d1 || d2){ if(!dt || !withinDate(dt, d1, d2)) return false; }

        // 保留原邏輯：付款狀態/審核狀態
        if(pay && String(o.mem_ord_state) !== String(pay)) return false;
        if(review && String(o.mem_result) !== String(review)) return false;

        if(courSel){
          const list = String(o.courses||'');
          if(!list.includes(courSel)) return false;
        }

        const amt = num(o.mem_ord_finalamount);
        if(amt < aMin) return false;
        if(amt > aMax) return false;

        if(kw){
          const txt = [
            o.mem_student_name, o.mem_parent_name, o.mem_ord_id,
            o.courses, o.mem_ord_state, o.mem_result
          ].map(v=>String(v||'').toLowerCase()).join(' ');
          if(!txt.includes(kw)) return false;
        }
        return true;
      });
    }
    function renderOrders(){
      const rows = getOrderFiltered();
      const $tb  = $('#orderTable tbody');
      $tb.empty();

      rows.forEach(o=>{
        $tb.append(`
          <tr>
            <td>${o.mem_ord_datetime||''}</td>
            <td>${o.mem_ord_id||''}</td>
            <td>${o.mem_student_name||''}</td>
            <td>${o.mem_parent_name||''}</td>
            <td style="text-align:left;">${o.courses||''}</td>
            <td>${o.mem_ord_finalamount||''}</td>
            <!-- ✅ 已移除：付款方式欄位 -->
            <td>${o.mem_ord_state||''}</td>
            <td>${o.mem_result||''}</td>
          </tr>
        `);
      });

      $('#orderCount').text(`共 ${rows.length} 筆`);
    }

    // ------------------ LINE Pay：載入/篩選/渲染 ----------------
    async function loadLinepayRecords(){
      try{
        const res  = await fetch('linepay_transactions.php');
        const data = await res.json();
        rawLinepay = Array.isArray(data) ? data : [];
        populateLinepayFilters(rawLinepay);
        renderLinepay();
      }catch(e){ console.error('LINE Pay 載入錯誤', e); }
    }
    function populateLinepayFilters(rows){
      const statuses = unique(rows.map(x => x.line_tra_status));
      fillSelectOptions($('#lpStatus'), statuses);
    }
    function getLinepayFiltered(){
      const kw    = $('#searchLinepay').val().trim().toLowerCase();
      const d1    = toDate($('#lpDateStart').val());
      const d2raw = toDate($('#lpDateEnd').val());
      const d2    = d2raw ? new Date(d2raw.getFullYear(), d2raw.getMonth(), d2raw.getDate(), 23,59,59,999) : null;
      const stat  = $('#lpStatus').val();

      return rawLinepay.filter(l=>{
        const dt = toDate(l.line_tra_transaction_date || '');
        if(d1 || d2){ if(!dt || !withinDate(dt, d1, d2)) return false; }
        if(stat && String(l.line_tra_status)!==String(stat)) return false;
        if(kw){
          const txt = String(l.line_tra_order_id||'').toLowerCase();
          if(!txt.includes(kw)) return false;
        }
        return true;
      });
    }
    function renderLinepay(){
      const rows = getLinepayFiltered();
      const $tb  = $('#linepayTable tbody');
      $tb.empty();
      rows.forEach(l=>{
        $tb.append(`
          <tr>
            <td>${l.line_tra_id||''}</td>
            <td>${l.line_tra_order_id||''}</td>
            <td>${l.line_tra_transaction_date||''}</td>
            <td>${l.line_tra_amount||''}</td>
            <td>${l.line_tra_status||''}</td>
          </tr>
        `);
      });
      $('#lpCount').text(`共 ${rows.length} 筆`);
    }

    // ------------------ 轉帳：載入/篩選/渲染 ------------------
    async function loadTransferRecords(){
      try{
        const res  = await fetch('get_transfer.php');
        const data = await res.json();
        rawTransfers = Array.isArray(data) ? data : [];
        renderTransfers();
      }catch(e){ console.error('轉帳載入錯誤', e); }
    }
    function getTransferFiltered(){
      const kw    = $('#searchTransfer').val().trim().toLowerCase();
      const d1    = toDate($('#tfDateStart').val());
      const d2raw = toDate($('#tfDateEnd').val());
      const d2    = d2raw ? new Date(d2raw.getFullYear(), d2raw.getMonth(), d2raw.getDate(), 23,59,59,999) : null;
      const aMin  = num($('#tfAmtMin').val());
      const aMaxV = $('#tfAmtMax').val();
      const aMax  = aMaxV === '' ? Number.POSITIVE_INFINITY : num(aMaxV);

      return rawTransfers.filter(t=>{
        const dt = toDate(t.tra_transaction_date || t.tra_time || '');
        if(d1 || d2){ if(!dt || !withinDate(dt, d1, d2)) return false; }
        const amt = num(t.tra_amount);
        if(amt < aMin) return false;
        if(amt > aMax) return false;
        if(kw){
          const txt = [t.tra_inquiry_number, t.tra_member_id, t.tra_name]
            .map(v=>String(v||'').toLowerCase()).join(' ');
          if(!txt.includes(kw)) return false;
        }
        return true;
      });
    }
    function renderTransfers(){
      const rows = getTransferFiltered();
      const $tb  = $('#transferTable tbody');
      $tb.empty();
      rows.forEach(t=>{
        $tb.append(`
          <tr>
            <td>${t.tra_inquiry_number||''}</td>
            <td>${t.tra_time||''}</td>
            <td>${t.tra_member_id||''}</td>
            <td>${t.tra_name||''}</td>
            <td>${t.tra_amount||''}</td>
            <td>${t.tra_transaction_date||''}</td>
          </tr>
        `);
      });
      $('#tfCount').text(`共 ${rows.length} 筆`);
    }

    // ------------------ 綁定事件（即時篩選） ------------------
    // 訂單
    $('#searchOrder, #orderDateStart, #orderDateEnd, #orderPayState, #orderReviewState, #orderCourse, #orderAmtMin, #orderAmtMax')
      .on('input change', renderOrders);
    $('#orderReset').on('click', function(){
      $('#searchOrder').val('');
      $('#orderDateStart, #orderDateEnd').val('');
      $('#orderPayState, #orderReviewState, #orderCourse').val('');
      $('#orderAmtMin, #orderAmtMax').val('');
      renderOrders();
    });

    // LINE Pay
    $('#searchLinepay, #lpDateStart, #lpDateEnd, #lpStatus')
      .on('input change', renderLinepay);
    $('#lpReset').on('click', function(){
      $('#searchLinepay').val('');
      $('#lpDateStart, #lpDateEnd').val('');
      $('#lpStatus').val('');
      renderLinepay();
    });

    // 轉帳
    $('#searchTransfer, #tfDateStart, #tfDateEnd, #tfAmtMin, #tfAmtMax')
      .on('input change', renderTransfers);
    $('#tfReset').on('click', function(){
      $('#searchTransfer').val('');
      $('#tfDateStart, #tfDateEnd').val('');
      $('#tfAmtMin, #tfAmtMax').val('');
      renderTransfers();
    });

    // ------------------ 自動核對 + 定時刷新 ------------------
    async function autoCheckTransfers(){
      try{
        await fetch('check_transfer.php');
        await loadOrderRecords(); // 核對後同步訂單狀態
      }catch(e){ console.error('轉帳核對失敗', e); }
    }

    // ------------------ 初始化 ------------------
    $(function(){
      const last = localStorage.getItem('paymgr_active_tab') || '#orderRecords';
      $(`.tab-btn[data-target="${last}"]`).trigger('click');

      loadOrderRecords();
      loadLinepayRecords();
      loadTransferRecords();

      autoCheckTransfers();
      setInterval(autoCheckTransfers, 15000);
      setInterval(loadLinepayRecords, 15000);
      setInterval(loadTransferRecords, 15000);
    });
  </script>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
