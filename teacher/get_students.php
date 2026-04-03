<?php
$host = "localhost";
$dbname = "teachdb";  // <-- 請改成你的
$username = "root";
$password = ""; // 預設是空白，除非你有設密碼

header("Content-Type: application/json");

require_once 'db_connect.php';

try {
    $sql = "SELECT students_id, name, class FROM students";
    $stmt = $pdo->query($sql);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 整理成 { "A班": [...], "B班": [...] } 的結構
    $grouped = [];
    foreach ($students as $student) {
        $cls = $student['class'];
        if (!isset($grouped[$cls])) $grouped[$cls] = [];
        $grouped[$cls][] = $student;
    }

    echo json_encode($grouped, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    echo json_encode(["error" => $e->getMessage()]);
}
