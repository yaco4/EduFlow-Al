<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$teacherAccount = $_SESSION['username'] ?? '';

require_once 'db_connect.php';   // 這裡現在只會建立 $pdo（PDO 連線）

// ==================== 取得教師姓名 ====================
try {
    $stmt = $pdo->prepare("
        SELECT tea_name 
        FROM teacher 
        WHERE tea_account_number = ?
    ");
    $stmt->execute([$teacherAccount]);
    $row = $stmt->fetch();
    $teacherName = $row['tea_name'] ?? $teacherAccount;
} catch (PDOException $e) {
    // 若查詢失敗，避免整頁爆炸，退回帳號字串
    $teacherName = $teacherAccount;
}

// ==================== 狀態標籤定義 ====================
$statusBadge = [
    '0' => '<span class="badge bg-secondary">審核中</span>',
    '1' => '<span class="badge bg-success">已核准</span>',
    '2' => '<span class="badge bg-danger">已拒絕</span>'
];

// ==================== 查詢地點申請記錄 ====================
try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM location_applications 
        WHERE loc_app_name = ?
        ORDER BY loc_app_date DESC, loc_app_start_time DESC
    ");
    $stmt->execute([$teacherName]);
    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    echo '<div class="alert alert-danger">資料讀取失敗：' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
    $applications = [];
}

if (!empty($applications)) {

    echo '<table class="table table-striped table-hover">';
    echo '<thead><tr>
            <th>地點名稱</th>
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

    // 預先準備一個查詢週期性明細的 PDO statement（效能較好）
    $weeklyStmt = $pdo->prepare("
        SELECT loc_app_date, loc_app_start_time, loc_app_end_time
        FROM location_applications
        WHERE weekly_group_id = ?
        ORDER BY loc_app_date
    ");

    foreach ($applications as $row) {
        // loc_app_status 合法值檢查
        $status = (isset($row['loc_app_status']) && in_array($row['loc_app_status'], ['0', '1', '2'], true))
            ? $row['loc_app_status']
            : '0';

        // 格式化時間顯示
        $start_time = $row['loc_app_start_time'] ? date('H:i', strtotime($row['loc_app_start_time'])) : '';
        $end_time   = $row['loc_app_end_time']   ? date('H:i', strtotime($row['loc_app_end_time']))   : '';
        $time_display = ($start_time && $end_time) ? ($start_time . ' - ' . $end_time) : '';

        // 判斷是否為週期性申請
        $isWeekly      = isset($row['is_weekly']) && (int)$row['is_weekly'] === 1 && !empty($row['weekly_group_id']);
        $weeklyGroupId = $row['weekly_group_id'] ?? null;

        // 如果這是週期性申請且群組已處理過，則跳過
        if ($isWeekly && $weeklyGroupId && in_array($weeklyGroupId, $processedGroups, true)) {
            continue;
        }

        if ($isWeekly && $weeklyGroupId) {
            // 記錄此群組 ID，避免重覆列出
            $processedGroups[] = $weeklyGroupId;

            // 查詢同一個週期性申請的其他日期
            $weeklyDates = [];
            try {
                $weeklyStmt->execute([$weeklyGroupId]);
                $weeklyRows = $weeklyStmt->fetchAll();
                foreach ($weeklyRows as $weeklyRow) {
                    $weeklyStart = $weeklyRow['loc_app_start_time'] ? date('H:i', strtotime($weeklyRow['loc_app_start_time'])) : '';
                    $weeklyEnd   = $weeklyRow['loc_app_end_time']   ? date('H:i', strtotime($weeklyRow['loc_app_end_time']))   : '';
                    $weeklyDates[] = [
                        'date' => $weeklyRow['loc_app_date'],
                        'time' => ($weeklyStart && $weeklyEnd) ? ($weeklyStart . ' - ' . $weeklyEnd) : ''
                    ];
                }
            } catch (PDOException $e) {
                // 若查詢週期性資料失敗，weeklyDates 保持空即可
            }

            // 將日期列表轉為 JSON 格式，以便 JavaScript 使用
            $weeklyDatesJson = htmlspecialchars(json_encode($weeklyDates, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

            echo '<tr>';
            echo '<td>' . htmlspecialchars($row['loc_app_location_name'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_date'], ENT_QUOTES, 'UTF-8') . ' (週期性)</td>';
            echo '<td>' . $time_display . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_contact_person'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_phone'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . ($statusBadge[$status] ?? $statusBadge['0']) . '</td>';
            echo '<td>週期性申請</td>';
            echo '<td><button class="btn btn-sm btn-info view-dates-btn" data-dates=\'' . $weeklyDatesJson . '\'>查看日期</button></td>';
            echo '</tr>';
        } else {
            // 單次申請
            echo '<tr>';
            echo '<td>' . htmlspecialchars($row['loc_app_location_name'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_date'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . $time_display . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_contact_person'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($row['loc_app_phone'], ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . ($statusBadge[$status] ?? $statusBadge['0']) . '</td>';
            echo '<td>單次申請</td>';
            echo '<td></td>';
            echo '</tr>';
        }
    }

    echo '</tbody></table>';

    // ==================== 查看日期的彈出框 + JS ====================
    echo '
    <div class="modal fade" id="datesModal" tabindex="-1" aria-labelledby="datesModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="datesModalLabel">週期性申請詳細日期</h5>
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
                        <tbody id="datesTableBody">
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
        document.querySelectorAll(".view-dates-btn").forEach(function(btn) {
            btn.addEventListener("click", function() {
                var dates = JSON.parse(this.getAttribute("data-dates"));
                var tableBody = document.getElementById("datesTableBody");
                tableBody.innerHTML = "";

                dates.forEach(function(date) {
                    var row = document.createElement("tr");
                    row.innerHTML = `
                        <td>${date.date}</td>
                        <td>${date.time}</td>
                    `;
                    tableBody.appendChild(row);
                });

                var modalEl = document.getElementById("datesModal");
                var modal = new bootstrap.Modal(modalEl);
                modal.show();
            });
        });
    });
    </script>
    ';
} else {
    echo '<div class="alert alert-info">沒有地點申請記錄</div>';
}
?>
