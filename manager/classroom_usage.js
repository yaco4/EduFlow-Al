// classroom_usage.js
// 搜尋功能
document.getElementById('searchBox').addEventListener('input', function () {
  const keyword = this.value.toLowerCase()
  document.querySelectorAll('.classroom-row').forEach(row => {
    const name = row.dataset.name
    row.style.display = name.includes(keyword) ? '' : 'none'
  })
})

// 匯出 XLSX
function exportTable() {
  let wb = XLSX.utils.table_to_book(document.getElementById('usageTable'), {sheet:"教室使用率"})
  XLSX.writeFile(wb, '教室使用率_報表.xlsx')
}

// 準備資料（從 PHP 輸出的 JSON script 讀取）
const classroomLabels = (function(){
  const el = document.querySelector("script[type='application/json'][data-chart='labels']")
  return el ? JSON.parse(el.textContent || '[]') : []
})()
const classroomData = (function(){
  const el = document.querySelector("script[type='application/json'][data-chart='data']")
  return el ? JSON.parse(el.textContent || '[]') : []
})()

let rateChartInstance = null

function createRateChart() {
  if (rateChartInstance) return rateChartInstance
  const canvas = document.getElementById('rateChart')
  if (!canvas) return null
  const ctx = canvas.getContext('2d')
  rateChartInstance = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: classroomLabels,
      datasets: [{
        label: '使用率 %',
        data: classroomData,
        backgroundColor: 'rgba(54, 162, 235, 0.6)',
        borderColor: 'rgba(54, 162, 235, 1)',
        borderWidth: 1
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        y: { beginAtZero: true, max: 100 }
      },
      plugins: { legend: { display: false } }
    },
    plugins: [{
      id: 'white-background',
      beforeDraw: (chart) => {
        const ctx = chart.ctx
        ctx.save()
        ctx.globalCompositeOperation = 'destination-over'
        ctx.fillStyle = 'white'
        ctx.fillRect(0, 0, chart.width, chart.height)
        ctx.restore()
      }
    }]
  })

  // 延遲 resize 以修正隱藏容器建立尺寸問題
  setTimeout(() => { try { rateChartInstance.resize() } catch (e) {} }, 50)
  return rateChartInstance
}

// DOM ready：設置按鈕行為
document.addEventListener('DOMContentLoaded', () => {
  const showChartBtn = document.getElementById('showChartBtn')
  const downloadChartBtn = document.getElementById('downloadChartBtn')
  const downloadDataBtn = document.getElementById('downloadDataBtn')

  const chartCol = document.getElementById('chartCol')
  const tableCol = document.getElementById('tableCol')

    if (showChartBtn) {
      showChartBtn.addEventListener('click', () => {
        const chartHidden = chartCol && chartCol.classList.contains('d-none')

        if (chartHidden) {
          // 目前是隱藏狀態，顯示圖表並隱藏表格（圖表全寬）
          if (chartCol) {
            chartCol.classList.remove('d-none')
            chartCol.classList.remove('col-lg-6')
            chartCol.classList.add('col-12')
          }
          if (tableCol) tableCol.classList.add('d-none')
          // 修改按鈕文字/樣式
          showChartBtn.innerText = '📋 顯示表格'
          showChartBtn.classList.remove('btn-outline-primary')
          showChartBtn.classList.add('btn-primary')

          const chart = createRateChart()
          if (chart) setTimeout(() => chart.resize(), 50)
          const canvas = document.getElementById('rateChart')
          if (canvas) canvas.scrollIntoView({ behavior: 'smooth', block: 'center' })
        } else {
          // 目前是顯示狀態，隱藏圖表並還原表格（表格全寬）
          if (chartCol) {
            chartCol.classList.add('d-none')
            chartCol.classList.remove('col-12')
            chartCol.classList.add('col-lg-6')
          }
          if (tableCol) {
            tableCol.classList.remove('d-none')
            tableCol.classList.remove('col-lg-6')
            tableCol.classList.add('col-12')
          }
          // 還原按鈕文字/樣式
          showChartBtn.innerText = '📊 顯示圖表'
          showChartBtn.classList.remove('btn-primary')
          showChartBtn.classList.add('btn-outline-primary')
          // 把視窗焦點回到表格
          const table = document.getElementById('usageTable')
          if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' })
        }
      })
    }

  if (downloadChartBtn) {
    downloadChartBtn.addEventListener('click', () => {
      const chart = rateChartInstance || createRateChart()
      if (!chart) {
        alert('圖表尚未建立，請先按「顯示圖表」。')
        return
      }
      const canvas = document.getElementById('rateChart')
      try {
        const link = document.createElement('a')
        link.download = `classroom_usage_chart.png`
        link.href = canvas.toDataURL('image/png')
        link.click()
      } catch (e) {
        alert('匯出失敗：' + e.message)
      }
    })
  }

  if (downloadDataBtn) {
    downloadDataBtn.addEventListener('click', () => {
      const rows = [["教室名稱","狀態","實際使用時數","理論可用時數","使用率","平均每日使用"]]
      document.querySelectorAll('#usageTable tbody tr').forEach(tr => {
        if (tr.style.display === 'none') return
        const cols = []
        tr.querySelectorAll('td').forEach(td => {
          let txt = td.innerText || ''
          txt = txt.replace(/小時/g, '').replace(/%/g, '').trim()
          cols.push(txt)
        })
        rows.push(cols)
      })

      const csv = '\uFEFF' + rows.map(r => r.map(c => '"'+String(c).replace(/"/g,'""')+'"').join(',')).join('\n')
      const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
      const link = document.createElement('a')
      link.href = URL.createObjectURL(blob)
      link.download = 'classroom_usage_report.csv'
      link.click()
    })
  }
})
