<?php
header('Content-Type: application/json');

require_once __DIR__ . '/db_connect.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

function getGenderCode($gender) {
    return $gender === '男' ? 0 : ($gender === '女' ? 1 : 2);
}

switch ($method) {
    case 'GET':
        $stmt = $pdo->query("SELECT * FROM teacher");
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $stmt = $pdo->prepare("INSERT INTO teacher (tea_name, tea_contact_number, tea_gender, tea_line_id, tea_account_number, tea_password, tea_joining_date, tea_resignation, tea_state)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $input['tea_name'],
            $input['tea_contact_number'],
            getGenderCode($input['tea_gender']),
            $input['tea_line_id'],
            $input['tea_account_number'],
            $input['tea_password'],
            $input['tea_joining_date'],
            $input['tea_resignation'],
            $input['tea_state']
        ]);
        echo json_encode(['message' => '新增成功']);
        break;

    case 'PUT':
        $stmt = $pdo->prepare("UPDATE teacher SET tea_name=?, tea_contact_number=?, tea_gender=?, tea_line_id=?, tea_account_number=?, tea_password=?, tea_joining_date=?, tea_resignation=?, tea_state=? WHERE tea_id=?");
        $stmt->execute([
            $input['tea_name'],
            $input['tea_contact_number'],
            getGenderCode($input['tea_gender']),
            $input['tea_line_id'],
            $input['tea_account_number'],
            $input['tea_password'],
            $input['tea_joining_date'],
            $input['tea_resignation'],
            $input['tea_state'],
            $input['tea_id']
        ]);
        echo json_encode(['message' => '更新成功']);
        break;

    case 'DELETE':
        $stmt = $pdo->prepare("DELETE FROM teacher WHERE tea_id = ?");
        $stmt->execute([$input['tea_id']]);
        echo json_encode(['message' => '刪除成功']);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => '不支援的請求方法']);
        break;
}
