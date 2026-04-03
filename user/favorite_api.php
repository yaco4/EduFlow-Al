<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db_connect.php'; // 需提供 $conn (mysqli)

$mem_id = 0;
if (!empty($_SESSION['mem_id'])) {
  $mem_id = (int)$_SESSION['mem_id'];
} elseif (!empty($_SESSION['login']) && is_array($_SESSION['login']) && !empty($_SESSION['login']['mem_id'])) {
  $mem_id = (int)$_SESSION['login']['mem_id'];
}

function jsonOut(array $data, int $code = 200): void {
  http_response_code($code);
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit;
}

if ($mem_id <= 0) jsonOut(['success' => false, 'message' => '未登入'], 401);

/* ✅ 建表（不存在才建） */
$conn->query("
  CREATE TABLE IF NOT EXISTS `member_favorites` (
    `fav_id` INT NOT NULL AUTO_INCREMENT,
    `mem_id` INT NOT NULL,
    `cour_id` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`fav_id`),
    UNIQUE KEY `uq_mem_cour` (`mem_id`,`cour_id`),
    KEY `idx_mem_id` (`mem_id`),
    KEY `idx_cour_id` (`cour_id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) $payload = [];

$action  = (string)($payload['action'] ?? '');
$cour_id = (int)($payload['cour_id'] ?? 0);

function getFavCount(mysqli $conn, int $mem_id): int {
  $stmt = $conn->prepare("SELECT COUNT(*) c FROM member_favorites WHERE mem_id=?");
  if (!$stmt) return 0;
  $stmt->bind_param("i", $mem_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  return (int)($row['c'] ?? 0);
}

if ($action === 'toggle') {
  if ($cour_id <= 0) jsonOut(['success' => false, 'message' => '缺少 cour_id'], 400);

  $stmt = $conn->prepare("SELECT 1 FROM member_favorites WHERE mem_id=? AND cour_id=? LIMIT 1");
  $stmt->bind_param("ii", $mem_id, $cour_id);
  $stmt->execute();
  $exists = ($stmt->get_result()->num_rows > 0);
  $stmt->close();

  if ($exists) {
    $stmt = $conn->prepare("DELETE FROM member_favorites WHERE mem_id=? AND cour_id=?");
    $stmt->bind_param("ii", $mem_id, $cour_id);
    $ok = $stmt->execute();
    $stmt->close();

    $cnt = getFavCount($conn, $mem_id);
    jsonOut(['success' => (bool)$ok, 'favorited' => false, 'fav_count' => $cnt]);
  } else {
    $stmt = $conn->prepare("INSERT INTO member_favorites (mem_id, cour_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $mem_id, $cour_id);
    $ok = $stmt->execute();
    $stmt->close();

    $cnt = getFavCount($conn, $mem_id);
    jsonOut(['success' => (bool)$ok, 'favorited' => true, 'fav_count' => $cnt]);
  }
}

if ($action === 'count') {
  $cnt = getFavCount($conn, $mem_id);
  jsonOut(['success' => true, 'fav_count' => $cnt]);
}

if ($action === 'list') {
  $stmt = $conn->prepare("SELECT cour_id FROM member_favorites WHERE mem_id=? ORDER BY created_at DESC");
  $stmt->bind_param("i", $mem_id);
  $stmt->execute();
  $res = $stmt->get_result();
  $ids = [];
  while ($r = $res->fetch_assoc()) $ids[] = (int)$r['cour_id'];
  $stmt->close();
  jsonOut(['success' => true, 'favorites' => $ids]);
}

jsonOut(['success' => false, 'message' => '未知 action'], 400);
