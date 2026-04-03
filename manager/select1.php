<?php
// 連線資料庫
require_once('db_connect.php');
$conn = $conn;
if ($conn->connect_error) {
    die("連線失敗：" . $conn->connect_error);
}

// 查詢資料
$sql = "SELECT * FROM teacher";
$results = $conn->query($sql);

if ($results->num_rows > 0) {
    // 輸出資料
    while ($row = $results->fetch_assoc()) {
        echo "姓名: " . $row['tea_name'] . "<br>";
        echo "性別: " . ($row['tea_gender'] == 0 ? "男" : ($row['tea_gender'] == 1 ? "女" : "其他")) . "<br>";
        echo "聯絡電話: " . $row['tea_contact_number'] . "<br>";
        echo "LINE ID: " . $row['tea_line_id'] . "<br>";
        echo "帳號: " . $row['tea_account_number'] . "<br>";
        echo "密碼: " . $row['tea_password'] . "<br>";
        echo "狀態: " . ($row['tea_state'] == 0 ? "啟用" : "停用") . "<br>";
        echo "到職日: " . $row['tea_joining_date'] . "<br>";

        // 檢查離職日期是否為 NULL 或 0000-00-00
        $resignation_date = isset($row['tea_resignation_date']) && !empty($row['tea_resignation_date']) && $row['tea_resignation_date'] !== '0000-00-00' ? $row['tea_resignation_date'] : '未離職';
        echo "離職日期: " . $resignation_date . "<br><br>";
    }
} else {
    echo "沒有資料。";
}

$conn->close();
?>

<br>
<a href='add_teacher1.php'><button>新增老師</button></a>
