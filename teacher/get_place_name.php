<?php
session_start();

require_once 'db_connect.php';

$place_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($place_id > 0) {
    $stmt = $pdo->prepare("SELECT pla_pace_name FROM place WHERE pla_id = ?");
    $stmt->execute([$place_id]);
    $place = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($place) {
        echo $place['pla_pace_name'];
        exit;
    }
}

echo '未知教室';
?>