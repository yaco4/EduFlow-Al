<?php
// config/database.php

class Database {
    private $host = 'localhost';
    private $db_name = 'teachdb';
    private $username = 'root';
    private $password = '';
    public $conn;
    
    public function getConnection() {
        $this->conn = null;
        
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username, 
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            
            error_log("成功連接到 teachdb 資料庫");
            
        } catch(PDOException $exception) {
            error_log("資料庫連線錯誤: " . $exception->getMessage());
        }
        
        return $this->conn;
    }
}
?>