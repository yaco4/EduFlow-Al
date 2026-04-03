//「核准」或「駁回」modal
  const approveModal = document.getElementById('approveModal');
  approveModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    const refId = button.getAttribute('data-ref-id');
    approveModal.querySelector('#approve-ref-id').value = refId;
  });

  document.addEventListener('DOMContentLoaded', () => {
    const rejectModal = document.getElementById('rejectModal');
    rejectModal.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      const refId = button.getAttribute('data-ref-id');
      document.getElementById('reject-ref-id').value = refId;
    });
  });

  //搜尋欄位
  document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('refundSearch');
    const noResultsMessage = document.getElementById('noResultsMessage');
  
    searchInput.addEventListener('input', function () {
      const keyword = this.value.toLowerCase().trim();
      let totalVisible = 0;
  
      document.querySelectorAll('.refund-section').forEach(section => {
        const cards = section.querySelectorAll('.card');
        let anyVisible = false;
  
        cards.forEach(card => {
          const text = card.textContent.toLowerCase();
          const visible = text.includes(keyword);
          card.closest('.col').style.display = visible ? '' : 'none';
          if (visible) {
            anyVisible = true;
            totalVisible++;
          }
        });
  
        section.style.display = anyVisible ? '' : 'none';
      });
  
      // 顯示或隱藏「查無資料」提示
      noResultsMessage.style.display = totalVisible === 0 ? 'block' : 'none';
    });
  });
  
  //箭頭自動轉
  document.addEventListener('DOMContentLoaded', () => {
    const collapses = document.querySelectorAll('.collapse');
    collapses.forEach(collapse => {
      const id = collapse.id;
      const arrowIcon = document.querySelector(`a[href="#${id}"] .collapse-arrow`);
      
      if (!arrowIcon) return;

      // 切換圖示方向
      collapse.addEventListener('show.bs.collapse', () => {
        arrowIcon.classList.remove('fa-chevron-right');
        arrowIcon.classList.add('fa-chevron-down');
      });

      collapse.addEventListener('hide.bs.collapse', () => {
        arrowIcon.classList.remove('fa-chevron-down');
        arrowIcon.classList.add('fa-chevron-right');
      });
    });
  });

  document.addEventListener('DOMContentLoaded', function () {
    const approveModal = document.getElementById('approveModal');
  
    approveModal.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      const refId = button.getAttribute('data-ref-id');
      const bankAccount = button.getAttribute('data-bank-account');
  
      // 設定隱藏欄位
      document.getElementById('approve-ref-id').value = refId;
  
      // 顯示銀行帳號
      const bankInfoDiv = document.getElementById('bank-account-info');
      bankInfoDiv.innerHTML = `
        <label class="form-label"><strong>銀行帳號</strong></label><br>
        <div class="alert alert-info mb-0">
          ${bankAccount ? bankAccount : '（無提供）'}
        </div>
      `;
    });
  });
  

