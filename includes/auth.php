<?php
/**
 * Authentication Helper Functions
 * Centralized authentication and session management
 */

require_once __DIR__ . '/../config/database.php';

class Auth {
    
    /**
     * Start session if not already started
     */
    public static function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    /**
     * Authenticate client login
     */
    public static function authenticateClient($email, $password) {
        $conn = getDB();
        
        $stmt = $conn->prepare("SELECT id, name, password FROM clients WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $client = $result->fetch_assoc();
            
            // Check if password is hashed or plain text
            $password_valid = false;
            if (substr($client['password'], 0, 4) === '$2y$') {
                $password_valid = password_verify($password, $client['password']);
            } else {
                $password_valid = ($password === $client['password']);
            }
            
            if ($password_valid) {
                self::startSession();
                $_SESSION['client_id'] = $client['id'];
                $_SESSION['client_name'] = $client['name'];
                $_SESSION['user_type'] = 'client';
                return ['success' => true, 'user' => $client];
            }
        }
        
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    /**
     * Authenticate tradesperson login
     */
    public static function authenticateTradesperson($email, $password) {
        $conn = getDB();
        
        $stmt = $conn->prepare("SELECT id, name, password, trade FROM tradespeople WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $tradesperson = $result->fetch_assoc();
            
            // Check if password is hashed or plain text
            $password_valid = false;
            if (substr($tradesperson['password'], 0, 4) === '$2y$') {
                $password_valid = password_verify($password, $tradesperson['password']);
            } else {
                $password_valid = ($password === $tradesperson['password']);
            }
            
            if ($password_valid) {
                self::startSession();
                $_SESSION['tradesperson_id'] = $tradesperson['id'];
                $_SESSION['tradesperson_name'] = $tradesperson['name'];
                $_SESSION['user_type'] = 'tradesperson';
                return ['success' => true, 'user' => $tradesperson];
            }
        }
        
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    /**
     * Check if client is logged in
     */
    public static function requireClientAuth() {
        self::startSession();
        if (!isset($_SESSION['client_id']) || $_SESSION['user_type'] !== 'client') {
            header("Location: client-login.php");
            exit();
        }
        return $_SESSION['client_id'];
    }
    
    /**
     * Check if tradesperson is logged in
     */
    public static function requireTradespersonAuth() {
        self::startSession();
        if (!isset($_SESSION['tradesperson_id']) || $_SESSION['user_type'] !== 'tradesperson') {
            header("Location: tradesperson-login.php");
            exit();
        }
        return $_SESSION['tradesperson_id'];
    }
    
    /**
     * Logout user
     */
    public static function logout() {
        self::startSession();
        
        // Clear session data
        $_SESSION = array();
        
        // Delete session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time()-3600, '/');
        }
        
        // Destroy session
        session_destroy();
        
        // Prevent caching
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");
        header("Expires: 0");
    }
    
    /**
     * Register new client
     */
    public static function registerClient($name, $email, $phone, $password) {
        $conn = getDB();
        
        // Check if email already exists
        $check = $conn->prepare("SELECT id FROM clients WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows > 0) {
            return ['success' => false, 'message' => 'Email already registered'];
        }
        
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert new client
        $stmt = $conn->prepare("INSERT INTO clients (name, email, phone, password) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $email, $phone, $hashed_password);
        
        if ($stmt->execute()) {
            $client_id = $conn->insert_id;
            
            // Auto-login after registration
            self::startSession();
            $_SESSION['client_id'] = $client_id;
            $_SESSION['client_name'] = $name;
            $_SESSION['user_type'] = 'client';
            
            return ['success' => true, 'client_id' => $client_id];
        }
        
        return ['success' => false, 'message' => 'Registration failed'];
    }
    
    /**
     * Register new tradesperson
     */
    public static function registerTradesperson($name, $email, $phone, $password, $trade) {
        $conn = getDB();
        
        // Check if email already exists
        $check = $conn->prepare("SELECT id FROM tradespeople WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows > 0) {
            return ['success' => false, 'message' => 'Email already registered'];
        }
        
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert new tradesperson
        $stmt = $conn->prepare("INSERT INTO tradespeople (name, email, phone, password, trade) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $name, $email, $phone, $hashed_password, $trade);
        
        if ($stmt->execute()) {
            $tradesperson_id = $conn->insert_id;
            
            // Auto-login after registration
            self::startSession();
            $_SESSION['tradesperson_id'] = $tradesperson_id;
            $_SESSION['tradesperson_name'] = $name;
            $_SESSION['user_type'] = 'tradesperson';
            
            return ['success' => true, 'tradesperson_id' => $tradesperson_id];
        }
        
        return ['success' => false, 'message' => 'Registration failed'];
    }
    
    /**
     * Validate and sanitize input
     */
    public static function sanitizeInput($input) {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Validate email format
     */
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validate phone number (basic validation)
     */
    public static function validatePhone($phone) {
        return preg_match('/^[\+]?[0-9\s\-\(\)]{8,15}$/', $phone);
    }
}
?>