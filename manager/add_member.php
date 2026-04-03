<?php   
header("Content-Type: application/json; charset=UTF-8");
require_once('db_connect.php');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // 讀取 JSON 並解析
    $data = json_decode(file_get_contents("php://input"), true);

    $student_name = trim($data['student_name']);
    $parent_name = trim($data['parent_name']);
    $account = trim($data['account']);
    $password = trim($data['password']);
    $gender = $data['gender'];
    $phone = trim($data['phone']);
    $status = $data['state'];

    // 檢查必填欄位，注意不能用 empty 檢查數值 0（如性別與狀態）
    if (
        $student_name === "" || $parent_name === "" || $account === "" ||
        $password === "" || $phone === "" ||
        !isset($gender) || !isset($status)
    ) {
        echo json_encode(["success" => false, "message" => "請填寫完整的會員資訊"]);
        exit();
    }

    // 帳號是否重複
    $check_sql = "SELECT mem_id FROM member WHERE mem_account_number = ?";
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

    // 寫入資料（mem_id 為 AUTO_INCREMENT）
    $sql = "INSERT INTO member (
                mem_student_name,
                mem_parent_name,
                mem_gender,
                mem_contact_number,
                mem_account_number,
                mem_password,
                mem_state
            ) VALUES (?, ?, ?, ?, ?, ?, ?)";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ssisssi", $student_name, $parent_name, $gender, $phone, $account, $password, $status);

        if ($stmt->execute()) {
            $last_id = $conn->insert_id;
            echo json_encode(["success" => true, "message" => "會員資料新增成功", "mem_id" => $last_id]);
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
