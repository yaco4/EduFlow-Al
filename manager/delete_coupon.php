<?php
session_start(); // 一定要放在最前面
require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8");

$id = intval($_GET['id']);

// 刪除主表資料
$mysqli->query("DELETE FROM coupon WHERE coup_id = $id");

// 同時刪除對應的使用紀錄
$mysqli->query("DELETE FROM coupon_usage WHERE coup_id = $id");

// 設定提示訊息
$_SESSION['coupon_message'] = 'deleted';

header("Location: coupons.php");
exit;
