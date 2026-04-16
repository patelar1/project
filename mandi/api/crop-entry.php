<?php
// Crop Entry API - Add/Delete farmer's crops
require_once '../config/database.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$userId = $_SESSION['user_id'] ?? 0;

if (!$userId) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$db = getDB();

switch($method) {
    case 'POST':
        addCropEntry($db, $userId);
        break;
    case 'DELETE':
        deleteCropEntry($db, $userId);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}

function addCropEntry($db, $userId) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $cropId = $data['crop_id'] ?? 0;
    $quantity = $data['quantity'] ?? 0;
    $quality = $data['quality'] ?? 'B';
    
    if (!$cropId || !$quantity) {
        echo json_encode(['success' => false, 'message' => 'Crop and quantity required']);
        return;
    }
    
    try {
        $stmt = $db->prepare("
            INSERT INTO farmer_crops (user_id, crop_id, quantity, quality_grade)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $cropId, $quantity, $quality]);
        
        // Log activity
        $cropName = getCropName($db, $cropId);
        logActivity($db, $userId, 'add_crop', "Added {$quantity}q of {$cropName}");
        
        echo json_encode(['success' => true, 'message' => 'Crop added successfully', 'id' => $db->lastInsertId()]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to add crop']);
    }
}

function deleteCropEntry($db, $userId) {
    $id = $_GET['id'] ?? 0;
    
    try {
        $stmt = $db->prepare("DELETE FROM farmer_crops WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        
        if ($stmt->rowCount() > 0) {
            logActivity($db, $userId, 'delete_crop', "Removed crop entry #{$id}");
            echo json_encode(['success' => true, 'message' => 'Crop removed']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Crop not found']);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to remove crop']);
    }
}

function getCropName($db, $cropId) {
    try {
        $stmt = $db->prepare("SELECT name FROM crops WHERE id = ?");
        $stmt->execute([$cropId]);
        $result = $stmt->fetch();
        return $result['name'] ?? 'Unknown';
    } catch(PDOException $e) {
        return 'Unknown';
    }
}

function logActivity($db, $userId, $action, $details) {
    try {
        $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR']]);
    } catch(PDOException $e) {
        // Silently fail
    }
}
