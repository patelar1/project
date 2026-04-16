<?php
// Authentication API Endpoints
require_once '../config/database.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$db = getDB();

switch($action) {
    case 'login':
        handleLogin($db);
        break;
    case 'register':
        handleRegister($db);
        break;
    case 'logout':
        handleLogout();
        break;
    case 'check':
        checkAuth();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

function handleLogin($db) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $phone = $data['phone'] ?? '';
    $password = $data['password'] ?? '';
    
    if (empty($phone) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Phone and password required']);
        return;
    }
    
    try {
        $stmt = $db->prepare("SELECT id, name, phone, password, village, district FROM users WHERE phone = ?");
        $stmt->execute([$phone]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_phone'] = $user['phone'];
            
            // Log activity
            logActivity($db, $user['id'], 'login', 'User logged in');
            
            echo json_encode([
                'success' => true,
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'phone' => $user['phone'],
                    'location' => $user['village'] . ', ' . $user['district']
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Login failed']);
    }
}

function handleRegister($db) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $name = $data['name'] ?? '';
    $phone = $data['phone'] ?? '';
    $password = $data['password'] ?? '';
    $village = $data['village'] ?? '';
    $district = $data['district'] ?? '';
    $preferred_crop = $data['preferred_crop'] ?? '';
    
    if (empty($name) || empty($phone) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Required fields missing']);
        return;
    }
    
    try {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $db->prepare("INSERT INTO users (name, phone, password, village, district, preferred_crop) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $phone, $hashedPassword, $village, $district, $preferred_crop]);
        
        $userId = $db->lastInsertId();
        
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_phone'] = $phone;
        
        echo json_encode([
            'success' => true,
            'message' => 'Registration successful',
            'user' => [
                'id' => $userId,
                'name' => $name,
                'phone' => $phone
            ]
        ]);
    } catch(PDOException $e) {
        if ($e->getCode() == 23000) {
            echo json_encode(['success' => false, 'message' => 'Phone number already registered']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Registration failed']);
        }
    }
}

function handleLogout() {
    session_destroy();
    echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
}

function checkAuth() {
    if (isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => true,
            'user' => [
                'id' => $_SESSION['user_id'],
                'name' => $_SESSION['user_name'],
                'phone' => $_SESSION['user_phone']
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    }
}

function logActivity($db, $userId, $action, $details) {
    try {
        $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR']]);
    } catch(PDOException $e) {
        // Silently fail for logging
    }
}
