window.onload = () => {
  const monthPicker = document.getElementById('monthPicker');

  const statusMap = {
    0: '🟢 可借用',
    1: '🟡 維修中',
    2: '🔴 使用中'
  };

  function fetchReportData(month) {
    fetch(`report_api.php?month=${month}`)
      .then(res => {
        if (!res.ok) throw new Error("API 回應非 200");
        return res.json();
      })
      .then(data => {
        console.log("📦 回傳資料：", data);

        // 教室狀態顯示改成各狀態數量 + 使用率
        const usageDiv = document.getElementById("classroom-usage");
        let usageHtml = '';
        let totalRooms = 0;
        let inUseRooms = 0;

        for (const [state, count] of Object.entries(data.classroom_status)) {
          usageHtml += `<div>${statusMap[state]}：${count} 間</div>`;
          totalRooms += count;
          if (state === '2') { // 使用中
            inUseRooms = count;
          }
        }

        // 計算使用率
        const usagePercent = totalRooms > 0 ? ((inUseRooms / totalRooms) * 100).toFixed(2) : '0.00';

        usageHtml += `<div style="margin-top:8px; font-weight:bold;">使用率：${usagePercent}%</div>`;

        usageDiv.innerHTML = usageHtml;


        document.getElementById("total-students").innerText = `授課人數：${data.total_students}`;
        document.getElementById("total-income").innerText = `總收入：$${data.total_income.toLocaleString()}`;

        let teacherHtml = "";
        data.teachers.forEach(t => {
          teacherHtml += `<li>${t.name}：${t.student_count}人，性價比 ${t.value_score}</li>`;
        });
        document.getElementById("teachers-report").innerHTML = teacherHtml;
      })
      .catch(err => {
        console.error("❌ 報表 API 載入錯誤：", err);
        document.getElementById("classroom-usage").innerText = "載入失敗";
        document.getElementById("total-students").innerText = "載入失敗";
        document.getElementById("total-income").innerText = "載入失敗";
        document.getElementById("teachers-report").innerHTML = "<li>載入失敗</li>";
      });
  }

  // 預設選今天月份
  const todayMonth = new Date().toISOString().slice(0,7);
  monthPicker.value = todayMonth;
  fetchReportData(todayMonth);

  monthPicker.addEventListener('change', () => {
    fetchReportData(monthPicker.value);
  });
};
