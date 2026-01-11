<?php
// starkmets/includes/db.php
// Database connection file

if (!defined('DB_HOST')) {
    die('Direct access not allowed');
}

class Database {
    private $conn;
    
    public function __construct() {
        $this->connect();
    }
    
    private function connect() {
        $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        
        if ($this->conn->connect_error) {
            die("Database connection failed: " . $this->conn->connect_error);
        }
        
        $this->conn->set_charset(DB_CHARSET);
    }
    
    public function getConnection() {
        if (!$this->conn || !$this->conn->ping()) {
            $this->connect();
        }
        return $this->conn;
    }
    
    public function close() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}

// Create global database instance
$database = new Database();
$conn = $database->getConnection();

// Function to prepare and execute query safely
function executeQuery($sql, $params = [], $types = '') {
    global $conn;
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Query preparation failed: " . $conn->error);
        return false;
    }
    
    if (!empty($params)) {
        if (empty($types)) {
            $types = str_repeat('s', count($params));
        }
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Query execution failed: " . $stmt->error);
        $stmt->close();
        return false;
    }
    
    return $stmt;
}

// Function to fetch single row
function fetchSingle($sql, $params = [], $types = '') {
    $stmt = executeQuery($sql, $params, $types);
    if (!$stmt) return false;
    
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    $stmt->close();
    return $row ?: false;
}

// Function to fetch all rows
function fetchAll($sql, $params = [], $types = '') {
    $stmt = executeQuery($sql, $params, $types);
    if (!$stmt) return [];
    
    $result = $stmt->get_result();
    $rows = [];
    
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    
    $stmt->close();
    return $rows;
}

// Function to insert and return ID
function insertAndGetId($sql, $params = [], $types = '') {
    $stmt = executeQuery($sql, $params, $types);
    if (!$stmt) return 0;
    
    $id = $stmt->insert_id;
    $stmt->close();
    
    return $id;
}

// Function to update and return affected rows
function updateRows($sql, $params = [], $types = '') {
    $stmt = executeQuery($sql, $params, $types);
    if (!$stmt) return 0;
    
    $affected = $stmt->affected_rows;
    $stmt->close();
    
    return $affected;
}

// Close connection on script end
register_shutdown_function(function() use ($database) {
    $database->close();
});
?>