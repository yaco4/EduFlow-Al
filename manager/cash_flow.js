document.addEventListener('DOMContentLoaded', () => {
    const tbody = document.querySelector('#cashFlowTable tbody');
    const buttons = document.querySelectorAll('.filter-buttons button');
  
    function loadData(type = 'all') {
      fetch('get_cash_flow.php')
        .then(res => res.json())
        .then(data => {
          tbody.innerHTML = '';
          const filtered = data.filter(item => {
            if (type === 'all') return true;
            if (type === '0' || type === '1') {
              return item.cas_cash_flow_type == type; // 收入或支出過濾
            }
            // 根據狀態過濾
            if (type === 'pending') return item.cas_state == 0;
            if (type === 'approved') return item.cas_state == 1;
            if (type === 'cancelled') return item.cas_state == 2;
          });
          filtered.forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
              <td>${row.cas_id}</td>
              <td>${row.mem_id}</td>
              <td>${row.cour_id}</td>
              <td>${row.pay_id}</td>
              <td>${row.cas_cash_flow_type == 0 ? '收入' : '支出'}</td>
              <td>${row.cas_amount}</td>
              <td>${row.cas_transaction_date_and_time}</td>
              <td>${row.cas_payment_method == 0
                ? '信用卡'
                : row.cas_payment_method == 1
                ? '現金'
                : row.cas_payment_method == 2
                ? '銀行轉帳'
                : row.cas_payment_method == 3
                ? 'Line Pay'
                : '其他'}</td>
              <td>${row.cas_state == 0
                ? '待處理'
                : row.cas_state == 1
                ? '已通過'
                : '已取消'}</td>
            `;
            tbody.appendChild(tr);
          });
        })
        .catch(err => console.error('載入失敗:', err));
    }
  
    buttons.forEach(btn => {
      btn.addEventListener('click', () => {
        loadData(btn.dataset.type);
      });
    });
  
    loadData(); // 預設載入全部
  });
  