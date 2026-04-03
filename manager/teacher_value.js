window.addEventListener('DOMContentLoaded', () => {
  let ratioChartInstance = null;

  // 建立圖表的工廠函式（延遲建立）
  function createRatioChart() {
    if (ratioChartInstance) return ratioChartInstance;

    const canvas = document.getElementById('ratioChart');
    if (!canvas) {
      console.warn('ratioChart canvas not found');
      return null;
    }

    const ctx = canvas.getContext('2d');
    ratioChartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: teacherLabels,
        datasets: [{
          label: `老師性價比分析 (${selectedMonth})`,
          data: teacherScores,
          backgroundColor: 'rgba(75, 192, 192, 0.5)',
          borderColor: 'rgba(75, 192, 192, 1)',
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            title: { display: true, text: '性價比（元／小時）' }
          }
        },
        plugins: { legend: { display: false } }
      },
      plugins: [{
        id: 'white-background',
        beforeDraw: (chart) => {
          const ctx = chart.ctx;
          ctx.save();
          ctx.globalCompositeOperation = 'destination-over';
          ctx.fillStyle = 'white';
          ctx.fillRect(0, 0, chart.width, chart.height);
          ctx.restore();
        }
      }]
    });

    return ratioChartInstance;
  }

  // 顯示圖表按鈕
  const showChartBtn = document.getElementById('showChartBtn');
  if (showChartBtn) {
    showChartBtn.addEventListener('click', () => {
      const chartCol = document.getElementById('chartCol');
      const tableCol = document.getElementById('tableCol');

      // 1) 顯示 chart 欄位
      if (chartCol) chartCol.classList.remove('d-none');

      // 2) 調整 table 欄位為左右佈局（桌面版兩欄）
      if (tableCol) {
        tableCol.classList.remove('col-12');
        tableCol.classList.add('col-lg-6');
      }

      // 若圖表尚未建立，建立它並讓 Chart.js 正確計算大小
      const chart = createRatioChart();
      if (chart) {
        // 使 chart 重新調整大小
        setTimeout(() => chart.resize(), 50);
      }

      // 將焦點移到圖表（視覺回饋）
      const canvas = document.getElementById('ratioChart');
      if (canvas) canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  // 下載圖表按鈕（若圖表尚未建立，先建立再下載）
  const downloadChartBtn = document.getElementById('downloadChartBtn');
  if (downloadChartBtn) {
    downloadChartBtn.addEventListener('click', () => {
      const chart = ratioChartInstance || createRatioChart();
      if (!chart) {
        alert('圖表尚未建立，請先按「顯示圖表」。');
        return;
      }
      const canvas = document.getElementById('ratioChart');
      const link = document.createElement('a');
      link.download = `teacher_value_chart_${selectedMonth}.png`;
      link.href = canvas.toDataURL('image/png');
      link.click();
    });
  }

  // ==== 下載表格資料（CSV） ====
  const downloadDataBtn = document.getElementById('downloadDataBtn');
  if (downloadDataBtn) {
    downloadDataBtn.addEventListener('click', () => {
      const table = document.querySelector('table.table');
      if (!table) {
        alert('找不到資料表格！');
        return;
      }

      // 加上欄位名稱（第一列）
      let csvContent = '"老師姓名","學生人數","總收入","退費","授課時數","性價比（元/小時）"\r\n';

      const rows = table.querySelectorAll('tbody tr');
      rows.forEach(row => {
        const cols = row.querySelectorAll('td');
        const rowData = Array.from(cols).map(col => {
          let text = col.innerText.trim().replace(/"/g, '""');
          return `"${text}"`;
        });
        csvContent += rowData.join(',') + '\r\n';
      });

      // 加入 BOM
      const BOM = '\uFEFF';
      const blob = new Blob([BOM + csvContent], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `teacher_value_data_${selectedMonth}.csv`;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(url);
    });
  }
});
