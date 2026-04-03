<?php
$teacherAccount = $_SESSION['username'] ?? '';
require_once 'db_connect.php';

// 獲取教師姓名
$sql = "SELECT tea_name FROM teacher WHERE tea_account_number = '".$conn->real_escape_string($teacherAccount)."'";
$result = $conn->query($sql);
$teacherName = ($result->num_rows > 0) ? $result->fetch_assoc()['tea_name'] : $teacherAccount;

// 狀態標籤定義
$statusBadge = [
    '0' => '<span class="badge bg-secondary">審核中</span>',
    '1' => '<span class="badge bg-success">已核准</span>',
    '2' => '<span class="badge bg-danger">已拒絕</span>'
];

// 查詢設備申請記錄
$sql = "SELECT * FROM equipment_applications 
        WHERE equ_app_name = '".$conn->real_escape_string($teacherName)."' 
        ORDER BY equ_app_date DESC, equ_app_start_time DESC";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo '<table class="table table-striped table-hover">';
    echo '<thead><tr>
            <th>設備名稱</th>
            <th>使用日期</th>
            <th>使用時間</th>
            <th>聯絡人</th>
            <th>電話</th>
            <th>狀態</th>
            <th>申請類型</th>
            <th>操作</th>
          </tr></thead>';
    echo '<tbody>';
    
    // 用於追蹤已處理的週期性申請群組
    $processedGroups = [];
    
    while ($row = $result->fetch_assoc()) {
        $status = isset($row['equ_app_status']) && in_array($row['equ_app_status'], ['0', '1', '2']) 
                ? $row['equ_app_status'] 
                : '0';
        
        // 格式化時間顯示
        $start_time = date('H:i', strtotime($row['equ_app_start_time']));
        $end_time = date('H:i', strtotime($row['equ_app_end_time']));
        $time_display = $start_time . ' - ' . $end_time;
        
        // 判斷是否為週期性申請
        $isWeekly = isset($row['is_weekly']) && $row['is_weekly'] == 1;
        $weeklyGroupId = $row['weekly_group_id'] ?? null;
        
        // 如果這是週期性申請且群組已處理過，則跳過
        if ($isWeekly && $weeklyGroupId && in_array($weeklyGroupId, $processedGroups)) {
            continue;
        }
        
        // 如果是週期性申請，記錄群組ID
        if ($isWeekly && $weeklyGroupId) {
            $processedGroups[] = $weeklyGroupId;
            
            // 查詢同一個週期性申請的其他日期
            $weeklySql = "SELECT equ_app_date, equ_app_start_time, equ_app_end_time FROM equipment_applications 
                         WHERE weekly_group_id = '".$conn->real_escape_string($weeklyGroupId)."' 
                         ORDER BY equ_app_date";
            $weeklyResult = $conn->query($weeklySql);
            $weeklyDates = [];
            if ($weeklyResult->num_rows > 0) {
                while ($weeklyRow = $weeklyResult->fetch_assoc()) {
                    $weeklyStart = date('H:i', strtotime($weeklyRow['equ_app_start_time']));
                    $weeklyEnd = date('H:i', strtotime($weeklyRow['equ_app_end_time']));
                    $weeklyDates[] = [
                        'date' => $weeklyRow['equ_app_date'],
                        'time' => $weeklyStart . ' - ' . $weeklyEnd
                    ];
                }
            }
            
            // 將日期列表轉為JSON格式以便JavaScript使用
            $weeklyDatesJson = htmlspecialchars(json_encode($weeklyDates), ENT_QUOTES, 'UTF-8');
            
            echo '<tr>';
            echo '<td>'.htmlspecialchars($row['equ_app_equipment_name']).'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_date']).' (週期性)</td>';
            echo '<td>'.$time_display.'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_contact_person']).'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_phone']).'</td>';
            echo '<td>'.$statusBadge[$status].'</td>';
            echo '<td>週期性申請</td>';
            echo '<td><button class="btn btn-sm btn-info view-dates-btn" data-dates=\''.$weeklyDatesJson.'\'>查看日期</button></td>';
            echo '</tr>';
        } else {
            // 單次申請
            echo '<tr>';
            echo '<td>'.htmlspecialchars($row['equ_app_equipment_name']).'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_date']).'</td>';
            echo '<td>'.$time_display.'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_contact_person']).'</td>';
            echo '<td>'.htmlspecialchars($row['equ_app_phone']).'</td>';
            echo '<td>'.$statusBadge[$status].'</td>';
            echo '<td>單次申請</td>';
            echo '<td></td>';
            echo '</tr>';
        }
    }
    
    echo '</tbody></table>';
    
    // 添加查看日期的彈出框
    echo '
    <div class="modal fade" id="equipmentDatesModal" tabindex="-1" aria-labelledby="equipmentDatesModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="equipmentDatesModalLabel">週期性申請詳細日期</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>日期</th>
                                <th>時間</th>
                            </tr>
                        </thead>
                        <tbody id="equipmentDatesTableBody">
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉</button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        document.addEventListener("click", function(e) {
            if (e.target && e.target.classList.contains("view-dates-btn")) {
                try {
                    const dates = JSON.parse(e.target.getAttribute("data-dates"));
                    const tableBody = document.getElementById("equipmentDatesTableBody");
                    tableBody.innerHTML = "";
                    
                    dates.forEach(date => {
                        const row = document.createElement("tr");
                        row.innerHTML = `
                            <td>${date.date}</td>
                            <td>${date.time}</td>
                        `;
                        tableBody.appendChild(row);
                    });
                    
                    const modal = new bootstrap.Modal(document.getElementById("equipmentDatesModal"));
                    modal.show();
                } catch (error) {
                    console.error("Error parsing dates data:", error);
                }
            }
        });
    });
    </script>
    ';
} else {
    echo '<div class="alert alert-info">沒有設備申請記錄</div>';
}

$conn->close();
?>