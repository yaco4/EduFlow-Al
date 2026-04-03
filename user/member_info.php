<?php
require_once __DIR__ . '/db_connect.php';

if (isset($_GET['orderId'])) {
    $orderId = $_GET['orderId'];

    // 先從訂單表取得該訂單的會員姓名
    $stmt = $conn->prepare("SELECT mem_ord_name FROM member_order_records WHERE mem_ord_id = ?");
    $stmt->bind_param("s", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo "找不到該訂單。";
        exit;
    }

    $orderRow = $result->fetch_assoc();
    $memberName = $orderRow['mem_ord_name'];

    // 用訂單裡的會員姓名去找會員詳細資料
    $stmt = $conn->prepare("SELECT * FROM member WHERE mem_student_name = ?");
    $stmt->bind_param("s", $memberName);
    $stmt->execute();
    $memberResult = $stmt->get_result();

    if ($memberResult->num_rows === 0) {
        echo "找不到該會員資料。";
        exit;
    }

    $member = $memberResult->fetch_assoc();
    $stmt->close();
} else {
    echo "缺少 orderId。";
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>會員資料</title>
    <style>
        body { font-family: sans-serif; padding: 20px; }
        h2 { color: #333; }
        table { border-collapse: collapse; width: 100%; max-width: 700px; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 10px; text-align: left; }
        th { background-color: #f0f0f0; }
    </style>
</head>
<body>

<h2>會員詳細資料</h2>

<table>
    <tr><th>學生姓名</th><td><?= htmlspecialchars($member['mem_student_name']) ?></td></tr>
    <tr><th>家長姓名</th><td><?= htmlspecialchars($member['mem_parent_name']) ?></td></tr>
    <tr><th>聯絡電話</th><td><?= htmlspecialchars($member['mem_contact_number']) ?></td></tr>
    <tr><th>身分證字號</th><td><?= htmlspecialchars($member['mem_ID_card']) ?></td></tr>
    <tr><th>性別</th><td>
        <?php
            switch ($member['mem_gender']) {
                case 1: echo "男"; break;
                case 2: echo "女"; break;
                default: echo "其他"; break;
            }
        ?>
    </td></tr>
    <tr><th>出生日期</th><td><?= htmlspecialchars($member['mem_date_of_birth']) ?></td></tr>
    <tr><th>帳號</th><td><?= htmlspecialchars($member['mem_account_number']) ?></td></tr>
    <tr><th>註冊日期</th><td><?= htmlspecialchars($member['mem_registration_date']) ?></td></tr>
    <tr><th>點數</th><td><?= htmlspecialchars($member['mem_points']) ?></td></tr>
</table>

</body>
</html>
