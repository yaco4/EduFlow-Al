(function(){
'use strict';

document.addEventListener('DOMContentLoaded', function () {

  let selectedCourId = null;
  let selectedMemId = null;
  let isSubmitting = false; // 🔥 防止重複送出

  const weekMap = {1:"星期一",2:"星期二",3:"星期三",4:"星期四",5:"星期五",6:"星期六",7:"星期日"};

  // ======== Modal 快取 ========
  const courseModal     = new bootstrap.Modal('#courseModal');
  const confirmModal    = new bootstrap.Modal('#confirmRefundModal');
  const refundModal     = new bootstrap.Modal('#refundModal');
  const responseModal   = new bootstrap.Modal('#refundResponseModal');

  // ======== 點課程卡 ========
  document.querySelectorAll('.course-link').forEach(link => {
    link.addEventListener('click', function () {

      const ds = this.dataset;
      selectedCourId = ds.id;
      selectedMemId  = ds.memId;

      const weeks = (ds.week||'').split(',').map(n=>weekMap[n.trim()]||n).join('、');

      const set = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
      };

      set('modalCourseName',   `課程名稱：${ds.name||''}`);
      set('modalCoursePrice',  `NT$ ${ds.price||0}`);
      set('modalCoursePlace',  ds.place||'');
      set('modalCourseTeacher',ds.teacher||'');
      set('modalCourseWeek',   weeks);
      set('modalCourseStart',  ds.start||'');
      set('modalCourseEnd',    ds.end||'');
      set('modalCourseTotal',  `${ds.total||0} 堂`);
      set('modalCourseDesc',   ds.desc||'');
      set('modalCourseStatus', ds.status||'');

      courseModal.show();
    });
  });

  // ======== 退費流程 ========

  // 點「我要退費」
  document.getElementById('refundBtn')?.addEventListener('click', () => {
    courseModal.hide();

    // 只綁一次
    document.getElementById('courseModal').addEventListener('hidden.bs.modal', () => {
      confirmModal.show();
    }, { once:true });
  });

  // 確認退費 → 取得資料
  document.getElementById('confirmRefundBtn')?.addEventListener('click', async () => {

    confirmModal.hide();

    try {
      const res = await fetch(`get_refund_info.php?cour_id=${selectedCourId}&mem_id=${selectedMemId}`);
      const data = await res.json();
      if (data.error) return alert(data.error);

      document.getElementById('refundCourId').value = selectedCourId;
      document.getElementById('refundMemId').value  = selectedMemId;

      const set = (id,val)=>{ const el=document.getElementById(id); if(el) el.textContent = val; };

      set('modalCourseNames', data.name);
      set('modalCoursePrice', data.price);
      set('modalTotalSessions', data.total_sessions);
      set('modalAttended', data.attended);
      set('modalRemaining', data.remaining);

      const fee = Math.round(data.price * 0.05);
      const refundAmount = Math.round((data.price / data.total_sessions) * data.remaining - fee);

      set('modalFee', fee);
      set('modalRefundAmount', refundAmount);
      document.getElementById('refundAmount').value = refundAmount;

      refundModal.show();
    } catch(err){
      alert("無法取得退費資料");
    }
  });

  // ======== 送出退費 ========
  document.getElementById('refundForm')?.addEventListener('submit', async function(e){
    e.preventDefault();

    if (isSubmitting) return;  // 🔥 防止連點
    isSubmitting = true;

    try {
      const res = await fetch('submit_refund.php', { method:'POST', body:new FormData(this) });
      const result = await res.json();

      document.getElementById('refundResponseMessage').textContent =
        result.success ? '退費申請成功，待審核' : (result.error || '退費申請失敗');

      refundModal.hide();

      // 只綁一次
      document.getElementById('refundModal').addEventListener('hidden.bs.modal', () => {
        responseModal.show();
        isSubmitting = false;
      }, { once:true });

    } catch(err){
      refundModal.hide();
      document.getElementById('refundResponseMessage').textContent = '伺服器錯誤';
      responseModal.show();
      isSubmitting = false;
    }
  });

});
})();
