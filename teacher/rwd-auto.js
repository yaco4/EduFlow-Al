// rwd-auto.js — 全站自動套用表格 RWD（零改 HTML）
(() => {
  // 讓 CSS 能啟用「自動模式」：加個 class 在 <body>
  const enableAutoClass = () => {
    const onReady = () => document.body.classList.add('rwd-auto');
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', onReady);
    } else {
      onReady();
    }
  };

  // 包裝節點
  const wrap = (el, className) => {
    const w = document.createElement('div');
    w.className = className;
    el.parentNode.insertBefore(w, el);
    w.appendChild(el);
    return w;
  };

  // 幫表格的 <td> 補 data-label（讓小螢幕堆疊時顯示欄名）
  const applyTableLabels = (table) => {
    const heads = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
    table.querySelectorAll('tbody tr').forEach(tr => {
      Array.from(tr.children).forEach((td, i) => {
        if (!td.hasAttribute('data-label')) {
          td.setAttribute('data-label', heads[i] || '');
        }
      });
    });
  };

  // 針對 #content 裡所有 .table 自動套用 RWD
  const enhanceTables = (root = document) => {
    const tables = root.querySelectorAll('#content table.table:not([data-rwd="off"]):not([data-rwd-processed])');
    tables.forEach(table => {
      // 包裝捲動與堆疊容器
      if (!table.closest('.rwd-table-wrap')) {
        wrap(table, 'table-responsive rwd-table-wrap rwd-table-stack');
      }
      // sticky 表頭
      table.classList.add('rwd-table-sticky');
      // data-label
      applyTableLabels(table);
      // 標記已處理
      table.setAttribute('data-rwd-processed', '1');
    });
  };

  // 初次執行
  const init = () => {
    enhanceTables();
    // 監聽 #content 動態變更（例如 Ajax 載入表格）
    const content = document.getElementById('content') || document.body;
    const mo = new MutationObserver(() => {
      clearTimeout(enhanceTables._t);
      enhanceTables._t = setTimeout(() => enhanceTables(content), 120);
    });
    mo.observe(content, { childList: true, subtree: true });
  };

  enableAutoClass();

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
