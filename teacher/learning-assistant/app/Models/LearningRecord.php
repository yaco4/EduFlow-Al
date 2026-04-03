<?php
// teacher/learning-assistant/app/Models/LearningRecord.php

class LearningRecord {
    private $conn;
    private $table_name = "learning_records";
    
    public $lear_id;
    public $mem_student_name;  // 改為 mem_student_name
    public $learning_context;
    public $learning_type;
    public $file_name;
    public $file_path;
    public $analysis_report;
    public $report_source;
    public $analysis_data;
    public $created_at;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // 建立新記錄
    public function create() {
        $query = "INSERT INTO " . $this->table_name . " 
                 SET mem_student_name=:mem_student_name, learning_context=:learning_context, 
                     learning_type=:learning_type, file_name=:file_name, file_path=:file_path,
                     analysis_report=:analysis_report, report_source=:report_source, 
                     analysis_data=:analysis_data";
        
        $stmt = $this->conn->prepare($query);
        
        // 處理可能為 null 的值
        $this->mem_student_name = $this->sanitizeInput($this->mem_student_name);
        $this->learning_context = $this->sanitizeInput($this->learning_context);
        $this->learning_type = $this->sanitizeInput($this->learning_type);
        $this->file_name = $this->sanitizeInput($this->file_name);
        $this->file_path = $this->sanitizeInput($this->file_path);
        
        // 綁定參數
        $stmt->bindParam(":mem_student_name", $this->mem_student_name);
        $stmt->bindParam(":learning_context", $this->learning_context);
        $stmt->bindParam(":learning_type", $this->learning_type);
        $stmt->bindParam(":file_name", $this->file_name);
        $stmt->bindParam(":file_path", $this->file_path);
        $stmt->bindParam(":analysis_report", $this->analysis_report);
        $stmt->bindParam(":report_source", $this->report_source);
        $stmt->bindParam(":analysis_data", $this->analysis_data);
        
        if($stmt->execute()) {
            $this->lear_id = $this->conn->lastInsertId();
            return true;
        }
        
        // 如果有錯誤，輸出詳細資訊
        $errorInfo = $stmt->errorInfo();
        error_log("資料庫錯誤: " . $errorInfo[2]);
        return false;
    }
    
    // 安全的輸入處理函數
    private function sanitizeInput($input) {
        if ($input === null) {
            return '';
        }
        return htmlspecialchars(strip_tags($input));
    }
    
    // 讀取所有記錄
    public function readAll($page = 1, $records_per_page = 20) {
        $offset = ($page - 1) * $records_per_page;
        
        $query = "SELECT * FROM " . $this->table_name . " 
                 ORDER BY created_at DESC 
                 LIMIT :offset, :records_per_page";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindParam(':records_per_page', $records_per_page, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt;
    }
    
    // 搜尋記錄
    public function search($keyword, $learning_type = '', $start_date = '', $end_date = '') {
        $query = "SELECT * FROM " . $this->table_name . " 
                 WHERE (mem_student_name LIKE :keyword OR learning_context LIKE :keyword)";
        
        $params = [':keyword' => "%$keyword%"];
        
        if (!empty($learning_type)) {
            $query .= " AND learning_type = :learning_type";
            $params[':learning_type'] = $learning_type;
        }
        
        if (!empty($start_date)) {
            $query .= " AND DATE(created_at) >= :start_date";
            $params[':start_date'] = $start_date;
        }
        
        if (!empty($end_date)) {
            $query .= " AND DATE(created_at) <= :end_date";
            $params[':end_date'] = $end_date;
        }
        
        $query .= " ORDER BY created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt;
    }
    
    // 根據 lear_id 讀取單筆記錄
    public function readOne() {
        $query = "SELECT * FROM " . $this->table_name . " 
                 WHERE lear_id = ? LIMIT 0,1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->lear_id);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($row) {
            $this->lear_id = $row['lear_id'];
            $this->mem_student_name = $row['mem_student_name'];
            $this->learning_context = $row['learning_context'];
            $this->learning_type = $row['learning_type'];
            $this->file_name = $row['file_name'];
            $this->file_path = $row['file_path'];
            $this->analysis_report = $row['analysis_report'];
            $this->report_source = $row['report_source'];
            $this->analysis_data = $row['analysis_data'];
            $this->created_at = $row['created_at'];
            return true;
        }
        return false;
    }
    
    // 刪除記錄
    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE lear_id = ?";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->lear_id);
        
        if($stmt->execute()) {
            return true;
        }
        return false;
    }
    
    // 取得總記錄數
    public function countAll() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name;
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
    
    // 取得今日記錄數
    public function countToday() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name . " 
                 WHERE DATE(created_at) = CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
    
    // 取得不重複學生數
    public function countUniqueStudents() {
        $query = "SELECT COUNT(DISTINCT mem_student_name) as total FROM " . $this->table_name;
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }
}
?>