<?php  
header("Content-Type: application/json; charset=UTF-8");
require_once('db_connect.php');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // 讀取 JSON 並解析
    $data = json_decode(file_get_contents("php://input"), true);

    $name = trim($data['name']);
    $account = trim($data['account']);
    $password = trim($data['password']);
    $gender = $data['gender'];
    $line_id = trim($data['lineId']);
    $phone = trim($data['phone']);
    $joining_date = $data['joinDate'];
    $resignation = $data['resignationDate'];
    $status = $data['state'];

    if (
        empty($name) || empty($account) || empty($password) || empty($gender) ||
        empty($line_id) || empty($phone) || empty($joining_date) || empty($resignation) || empty($status)
    ) {
        echo json_encode(["success" => false, "message" => "請填寫完整的老師資訊"]);
        exit();
    }

    // 帳號是否重複
    $check_sql = "SELECT tea_id FROM teacher WHERE tea_account_number = ?";
    if ($check_stmt = $conn->prepare($check_sql)) {
        $check_stmt->bind_param("s", $account);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            echo json_encode(["success" => false, "message" => "帳號已被使用，請更換其他帳號"]);
            $check_stmt->close();
            exit();
        }
        $check_stmt->close();
    } else {
        echo json_encode(["success" => false, "message" => "帳號檢查失敗：" . $conn->error]);
        exit();
    }

    // 寫入資料
    $sql = "INSERT INTO teacher (
                tea_name,
                tea_account_number,
                tea_password,
                tea_gender,
                tea_line_id,
                tea_contact_number,
                tea_joining_date,
                tea_resignation,
                tea_state
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("sssssssss", $name, $account, $password, $gender, $line_id, $phone, $joining_date, $resignation, $status);

        if ($stmt->execute()) {
            $last_id = $conn->insert_id;
            echo json_encode(["success" => true, "message" => "老師資料新增成功", "tea_id" => $last_id]);
        } else {
            echo json_encode(["success" => false, "message" => "新增失敗：" . $stmt->error]);
        }

        $stmt->close();
    } else {
        echo json_encode(["success" => false, "message" => "SQL 錯誤：" . $conn->error]);
    }
} else {
    echo json_encode(["success" => false, "message" => "無效的請求方式"]);
}

$conn->close();
?>

