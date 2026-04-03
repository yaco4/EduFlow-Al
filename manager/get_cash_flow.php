<?php
require_once('db_connect.php');

try {

  $stmt = $pdo->query("SELECT * FROM cash_flow");
  $data = $stmt->fetchAll();

  echo json_encode($data);
} catch (PDOException $e) {
  echo json_encode(['error' => $e->getMessage()]);
}
?>
