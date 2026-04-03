// course_report.js
document.addEventListener("DOMContentLoaded", () => {
  const incomeBtn        = document.getElementById("btnIncome");
  const studentBtn       = document.getElementById("btnStudent");
  const downloadChartBtn = document.getElementById("downloadChartBtn");
  const downloadCSVBtn   = document.getElementById("downloadCSVBtn");

  const incomeCanvas  = document.getElementById("incomeChart");
  const studentCanvas = document.getElementById("studentPieChart");

  const incomeContainer  = document.getElementById("incomeChartContainer");
  const studentContainer = document.getElementById("studentPieChartContainer");

  const chartCol = document.getElementById("chartCol");
  const tableCol = document.getElementById("tableCol");

  let incomeChart, studentChart;

  /* ================= 淨收入橫條圖 ================= */
  incomeBtn.addEventListener("click", () => {
    // 顯示圖表欄，隱藏表格
    if (chartCol) {
      chartCol.classList.remove("d-none");
      chartCol.classList.remove("col-lg-6");
      chartCol.classList.add("col-12");
    }
    if (tableCol) tableCol.classList.add("d-none");

    // 顯示淨收入圖、隱藏圓餅圖
    incomeContainer.style.display  = "block";
    studentContainer.style.display = "none";

    if (!incomeChart) {
      incomeChart = new Chart(incomeCanvas, {
        type: "bar",               // 仍然是 bar
        data: {
          labels: labels,
          datasets: [{
            label: "課程淨收入",
            data: netIncomes,
            backgroundColor: "rgba(54, 162, 235, 0.6)",
            borderColor: "rgba(54, 162, 235, 1)",
            borderWidth: 1
          }]
        },
        options: {
          indexAxis: "y",          // ★ 這一行：改成「橫條圖」
          responsive: true,
          maintainAspectRatio: false,

          plugins: {
            legend: { display: false },
            datalabels: {
              anchor: "end",
              align: "right",
              formatter: value => "$" + value.toLocaleString(),
              color: "#000",
              clamp: true
            }
          },

          scales: {
            x: {
              beginAtZero: true,
              ticks: {
                callback: value => "$" + value
              }
            },
            y: {
              ticks: {
                autoSkip: false,
                font: { size: 12 }
              }
            }
          }
        },
        plugins: [ChartDataLabels]
      });

      setTimeout(() => incomeChart.resize(), 50);
    }
  });

  /* ================= 學生人數圓餅圖 ================= */
  studentBtn.addEventListener("click", () => {
    // 顯示圖表欄，隱藏表格
    if (chartCol) {
      chartCol.classList.remove("d-none");
      chartCol.classList.remove("col-lg-6");
      chartCol.classList.add("col-12");
    }
    if (tableCol) tableCol.classList.add("d-none");

    // 顯示圓餅圖、隱藏淨收入圖
    studentContainer.style.display = "block";
    incomeContainer.style.display  = "none";

    if (!studentChart) {
      studentChart = new Chart(studentCanvas, {
        type: "pie",
        data: {
          labels: labels,
          datasets: [{
            label: "學生人數比重",
            data: students,
            backgroundColor: labels.map(() =>
              `hsl(${Math.random() * 360}, 70%, 70%)`
            )
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          plugins: {
            legend: { position: "top" },
            datalabels: {
              formatter: (value, context) => {
                const total = context.chart.data.datasets[0].data
                  .reduce((a, b) => a + b, 0);
                const percentage = ((value / total) * 100).toFixed(1);
                return `${percentage}%`;
              },
              color: "#000"
            }
          }
        },
        plugins: [ChartDataLabels]
      });

      setTimeout(() => studentChart.resize(), 50);
    }
  });

  /* ================= 下載圖表 PNG ================= */
  downloadChartBtn.addEventListener("click", () => {
    const useIncome = incomeContainer.style.display !== "none";
    const canvas    = useIncome ? incomeCanvas : studentCanvas;

    const tmpCanvas = document.createElement("canvas");
    tmpCanvas.width  = canvas.width;
    tmpCanvas.height = canvas.height;
    const ctx = tmpCanvas.getContext("2d");

    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, tmpCanvas.width, tmpCanvas.height);
    ctx.drawImage(canvas, 0, 0);

    const link = document.createElement("a");
    link.download = "chart_" + selectedMonth + ".png";
    link.href = tmpCanvas.toDataURL("image/png");
    link.click();
  });

  /* ================= 匯出 CSV ================= */
  downloadCSVBtn.addEventListener("click", () => {
    const rows = [["課程名稱", "授課老師", "學生人數", "總收入", "退費", "淨收入"]];
    document.querySelectorAll("#dataTable tbody tr").forEach(tr => {
      const row = [];
      tr.querySelectorAll("td").forEach(td => {
        row.push(td.innerText.replace(/[$,]/g, ""));
      });
      rows.push(row);
    });

    const csvContent = "\uFEFF" + rows.map(e => e.join(",")).join("\n");
    const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `course_report_${selectedMonth}.csv`;
    link.click();
  });
});
