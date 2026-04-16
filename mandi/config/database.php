<?php
// Smart Mandi Intelligence System - Database Configuration

class Database {
    private $host = 'localhost';
    private $db_name = 'mandi_system';
    private $username = 'root';      // Default XAMPP username
    private $password = '';          // Default XAMPP password (empty)
    private $conn;

    public function connect() {
        $this->conn = null;

        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch(PDOException $e) {
            // Silently fail - error will be handled by calling code
            // error_log("Database connection failed: " . $e->getMessage());
        }

        return $this->conn;
    }
}

// Helper function to get DB connection
function getDB() {
    $database = new Database();
    return $database->connect();
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set timezone
date_default_timezone_set('Asia/Kolkata');
