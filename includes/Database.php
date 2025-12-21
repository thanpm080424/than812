<?php
/**
 * Database Connection Class - ENHANCED VERSION
 * MonkeyGym Management System
 * Updated: 09/12/2025 - Security fixes applied
 * 
 * Uses PDO for better security
 * Added array-based insert/update/delete methods
 */

class Database {
    private $host = DB_HOST;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $dbname = DB_NAME;
    private $charset = DB_CHARSET;
    
    public $conn;
    public $error;
    
    public function __construct() {
        $this->connect();
    }
    
    /**
     * Establish database connection
     */
    private function connect() {
        $this->conn = null;
        
        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->dbname . ";charset=" . $this->charset;
            
            $options = array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            );
            
            $this->conn = new PDO($dsn, $this->user, $this->pass, $options);
            
        } catch(PDOException $e) {
            $this->error = $e->getMessage();
            
            // Log error
            error_log("Database connection failed: " . $this->error);
            
            // Show generic error in production
            if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
                die("Lỗi kết nối hệ thống. Vui lòng liên hệ quản trị viên.");
            } else {
                die("Connection failed: " . $this->error);
            }
        }
        
        return $this->conn;
    }
    
    /**
     * Execute a query with prepared statement
     */
    public function query($sql, $params = []) {
        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch(PDOException $e) {
            $this->error = $e->getMessage();
            error_log("Query failed: " . $this->error . " | SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * Select multiple rows
     */
    public function select($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $stmt->fetchAll();
        }
        return false;
    }
    
    /**
     * Select single row
     */
    public function selectOne($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $stmt->fetch();
        }
        return false;
    }
    
    /**
     * Insert data and return last insert ID
     */
    public function insert($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $this->conn->lastInsertId();
        }
        return false;
    }
    
    /**
     * Update data and return affected rows
     */
    public function update($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $stmt->rowCount();
        }
        return false;
    }
    
    /**
     * Delete data and return affected rows
     */
    public function delete($sql, $params = []) {
        return $this->update($sql, $params);
    }
    
    // ========================================================================
    // ENHANCED METHODS - Array-based operations
    // ========================================================================
    
    /**
     * Insert data using associative array
     * 
     * @param string $table Table name
     * @param array $data Associative array of column => value
     * @return int|false Last insert ID or false on failure
     * 
     * Example:
     * $db->insertArray('goi_tap', [
     *     'ten_goi' => 'Gói VIP',
     *     'gia' => 1000000,
     *     'thoi_han' => 6
     * ]);
     */
    public function insertArray($table, $data) {
        $fields = array_keys($data);
        $values = array_values($data);
        
        $fieldsList = implode(', ', $fields);
        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        
        $sql = "INSERT INTO $table ($fieldsList) VALUES ($placeholders)";
        return $this->insert($sql, $values);
    }
    
    /**
     * Update data using associative arrays
     * 
     * @param string $table Table name
     * @param array $data Data to update (column => value)
     * @param array $where Where conditions (column => value)
     * @return int|false Number of affected rows or false
     * 
     * Example:
     * $db->updateArray('goi_tap', 
     *     ['ten_goi' => 'Gói VIP Updated', 'gia' => 1200000],
     *     ['ma_goi' => 5]
     * );
     */
    public function updateArray($table, $data, $where) {
        $sets = [];
        $values = [];
        
        // Build SET clause
        foreach ($data as $key => $value) {
            $sets[] = "$key = ?";
            $values[] = $value;
        }
        
        // Build WHERE clause
        $whereClause = [];
        foreach ($where as $key => $value) {
            $whereClause[] = "$key = ?";
            $values[] = $value;
        }
        
        $sql = "UPDATE $table SET " . implode(', ', $sets) . 
               " WHERE " . implode(' AND ', $whereClause);
        
        return $this->update($sql, $values);
    }
    
    /**
     * Delete data using associative array
     * 
     * @param string $table Table name
     * @param array $where Where conditions (column => value)
     * @return int|false Number of affected rows or false
     * 
     * Example:
     * $db->deleteArray('goi_tap', ['ma_goi' => 5]);
     */
    public function deleteArray($table, $where) {
        $whereClause = [];
        $values = [];
        
        foreach ($where as $key => $value) {
            $whereClause[] = "$key = ?";
            $values[] = $value;
        }
        
        $sql = "DELETE FROM $table WHERE " . implode(' AND ', $whereClause);
        return $this->delete($sql, $values);
    }
    
    /**
     * Soft delete - sets deleted_at timestamp
     * 
     * @param string $table Table name
     * @param array $where Where conditions
     * @return int|false Number of affected rows or false
     */
    public function softDelete($table, $where) {
        return $this->updateArray($table, ['deleted_at' => date('Y-m-d H:i:s')], $where);
    }
    
    // ========================================================================
    // TRANSACTION METHODS
    // ========================================================================
    
    /**
     * Begin transaction
     */
    public function beginTransaction() {
        return $this->conn->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit() {
        return $this->conn->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback() {
        return $this->conn->rollback();
    }
    
    // ========================================================================
    // UTILITY METHODS
    // ========================================================================
    
    /**
     * Get last error message
     */
    public function getError() {
        return $this->error;
    }
    
    /**
     * Check if table exists
     */
    public function tableExists($table) {
        $sql = "SHOW TABLES LIKE ?";
        $result = $this->selectOne($sql, [$table]);
        return $result !== false;
    }
    
    /**
     * Get row count for a table
     */
    public function count($table, $where = []) {
        if (empty($where)) {
            $sql = "SELECT COUNT(*) as count FROM $table";
            $result = $this->selectOne($sql);
        } else {
            $whereClause = [];
            $values = [];
            foreach ($where as $key => $value) {
                $whereClause[] = "$key = ?";
                $values[] = $value;
            }
            $sql = "SELECT COUNT(*) as count FROM $table WHERE " . implode(' AND ', $whereClause);
            $result = $this->selectOne($sql, $values);
        }
        return $result ? (int)$result['count'] : 0;
    }
    
    /**
     * Check if record exists
     */
    public function exists($table, $where) {
        return $this->count($table, $where) > 0;
    }
}
?>
