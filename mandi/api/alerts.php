<?php
// Alerts API - Notifications for farmers
require_once '../config/database.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$userId = $_SESSION['user_id'] ?? 0;

if (!$userId && $action != 'broadcast') {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$db = getDB();

switch($action) {
    case 'get':
        getAlerts($db, $userId);
        break;
    case 'mark-read':
        markAsRead($db, $userId);
        break;
    case 'create':
        createAlert($db, $userId);
        break;
    case 'delete':
        deleteAlert($db, $userId);
        break;
    case 'check-price-alerts':
        checkPriceAlerts($db, $userId);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

// Get user's alerts
function getAlerts($db, $userId) {
    try {
        $stmt = $db->prepare("
            SELECT 
                a.*, 
                m.name as mandi_name, 
                c.name as crop_name,
                DATE_FORMAT(a.created_at, '%d %b %Y, %h:%i %p') as formatted_date
            FROM alerts a
            LEFT JOIN mandis m ON a.mandi_id = m.id
            LEFT JOIN crops c ON a.crop_id = c.id
            WHERE (a.user_id = ? OR a.user_id IS NULL)
            ORDER BY a.created_at DESC
            LIMIT 20
        ");
        $stmt->execute([$userId]);
        $alerts = $stmt->fetchAll();
        
        // Count unread
        $stmt = $db->prepare("
            SELECT COUNT(*) as unread_count 
            FROM alerts 
            WHERE (user_id = ? OR user_id IS NULL) AND is_read = FALSE
        ");
        $stmt->execute([$userId]);
        $unread = $stmt->fetch()['unread_count'] ?? 0;
        
        echo json_encode([
            'success' => true,
            'alerts' => $alerts,
            'unread_count' => (int)$unread
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch alerts']);
    }
}

// Mark alert as read
function markAsRead($db, $userId) {
    $alertId = $_GET['id'] ?? 0;
    
    try {
        if ($alertId == 'all') {
            // Mark all as read
            $stmt = $db->prepare("
                UPDATE alerts 
                SET is_read = TRUE 
                WHERE (user_id = ? OR user_id IS NULL) AND is_read = FALSE
            ");
            $stmt->execute([$userId]);
            $count = $stmt->rowCount();
        } else {
            // Mark specific alert as read
            $stmt = $db->prepare("
                UPDATE alerts 
                SET is_read = TRUE 
                WHERE id = ? AND (user_id = ? OR user_id IS NULL)
            ");
            $stmt->execute([$alertId, $userId]);
            $count = $stmt->rowCount();
        }
        
        echo json_encode([
            'success' => true,
            'message' => $count . ' alert(s) marked as read'
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to update']);
    }
}

// Create new alert (admin/system use)
function createAlert($db, $userId) {
    // Only allow for admin users or system
    $data = json_decode(file_get_contents('php://input'), true);
    
    $targetUserId = $data['user_id'] ?? null; // null = broadcast to all
    $mandiId = $data['mandi_id'] ?? null;
    $cropId = $data['crop_id'] ?? null;
    $alertType = $data['alert_type'] ?? 'system';
    $title = $data['title'] ?? '';
    $message = $data['message'] ?? '';
    
    if (empty($title) || empty($message)) {
        echo json_encode(['success' => false, 'message' => 'Title and message required']);
        return;
    }
    
    try {
        $stmt = $db->prepare("
            INSERT INTO alerts (user_id, mandi_id, crop_id, alert_type, title, message)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$targetUserId, $mandiId, $cropId, $alertType, $title, $message]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Alert created',
            'id' => $db->lastInsertId()
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to create alert']);
    }
}

// Delete alert
function deleteAlert($db, $userId) {
    $alertId = $_GET['id'] ?? 0;
    
    try {
        $stmt = $db->prepare("
            DELETE FROM alerts 
            WHERE id = ? AND (user_id = ? OR user_id IS NULL)
        ");
        $stmt->execute([$alertId, $userId]);
        
        if ($stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Alert deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Alert not found']);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to delete']);
    }
}

// Check and create price alerts automatically
function checkPriceAlerts($db, $userId) {
    try {
        // Get user's preferred crops
        $stmt = $db->prepare("
            SELECT preferred_crop FROM users WHERE id = ?
        ");
        $stmt->execute([$userId]);
        $preferredCrop = $stmt->fetch()['preferred_crop'] ?? null;
        
        // Get user's active crops
        $stmt = $db->prepare("
            SELECT DISTINCT crop_id FROM farmer_crops WHERE user_id = ? AND status = 'active'
        ");
        $stmt->execute([$userId]);
        $userCrops = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $alertsCreated = 0;
        
        // Check price increases for each crop
        foreach ($userCrops as $cropId) {
            // Get today's and yesterday's prices for all mandis
            $stmt = $db->prepare("
                SELECT 
                    m.id as mandi_id,
                    m.name as mandi_name,
                    c.name as crop_name,
                    p1.price as today_price,
                    p2.price as yesterday_price
                FROM mandis m
                JOIN crops c ON c.id = ?
                LEFT JOIN price_data p1 ON p1.mandi_id = m.id AND p1.crop_id = ? AND p1.price_date = CURDATE()
                LEFT JOIN price_data p2 ON p2.mandi_id = m.id AND p2.crop_id = ? AND p2.price_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
                WHERE p1.price IS NOT NULL AND p2.price IS NOT NULL
            ");
            $stmt->execute([$cropId, $cropId, $cropId]);
            $prices = $stmt->fetchAll();
            
            foreach ($prices as $price) {
                $increase = $price['today_price'] - $price['yesterday_price'];
                $percentIncrease = ($increase / $price['yesterday_price']) * 100;
                
                // If price increased by more than 5%
                if ($percentIncrease >= 5) {
                    // Check if alert already exists for this
                    $stmt = $db->prepare("
                        SELECT id FROM alerts 
                        WHERE user_id = ? AND crop_id = ? AND mandi_id = ? 
                        AND alert_type = 'price_up' AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)
                    ");
                    $stmt->execute([$userId, $cropId, $price['mandi_id']]);
                    
                    if (!$stmt->fetch()) {
                        // Create alert
                        $title = "📈 Price Up! {$price['crop_name']} at {$price['mandi_name']}";
                        $message = "Price increased by ₹{$increase} (" . round($percentIncrease, 1) . "%) from yesterday. Current rate: ₹{$price['today_price']}/quintal";
                        
                        $stmt = $db->prepare("
                            INSERT INTO alerts (user_id, mandi_id, crop_id, alert_type, title, message)
                            VALUES (?, ?, ?, 'price_up', ?, ?)
                        ");
                        $stmt->execute([$userId, $price['mandi_id'], $cropId, $title, $message]);
                        $alertsCreated++;
                    }
                }
            }
            
            // Check for high demand
            $stmt = $db->prepare("
                SELECT 
                    m.id as mandi_id,
                    m.name as mandi_name,
                    c.name as crop_name
                FROM price_data pd
                JOIN mandis m ON pd.mandi_id = m.id
                JOIN crops c ON pd.crop_id = c.id
                WHERE pd.crop_id = ? AND pd.price_date >= DATE_SUB(CURDATE(), INTERVAL 3 DAY)
                AND pd.demand_level = 'High'
                GROUP BY m.id
                HAVING COUNT(*) >= 2
            ");
            $stmt->execute([$cropId]);
            $highDemand = $stmt->fetchAll();
            
            foreach ($highDemand as $demand) {
                // Check if alert already exists
                $stmt = $db->prepare("
                    SELECT id FROM alerts 
                    WHERE user_id = ? AND crop_id = ? AND mandi_id = ? 
                    AND alert_type = 'high_demand' AND created_at > DATE_SUB(NOW(), INTERVAL 3 DAY)
                ");
                $stmt->execute([$userId, $cropId, $demand['mandi_id']]);
                
                if (!$stmt->fetch()) {
                    $title = "🔥 High Demand: {$demand['crop_name']} at {$demand['mandi_name']}";
                    $message = "This mandi has shown consistent high demand for {$demand['crop_name']} over the last 3 days. Good time to sell!";
                    
                    $stmt = $db->prepare("
                        INSERT INTO alerts (user_id, mandi_id, crop_id, alert_type, title, message)
                        VALUES (?, ?, ?, 'high_demand', ?, ?)
                    ");
                    $stmt->execute([$userId, $demand['mandi_id'], $cropId, $title, $message]);
                    $alertsCreated++;
                }
            }
        }
        
        // Find best price across all mandis for user's crops
        foreach ($userCrops as $cropId) {
            $stmt = $db->prepare("
                SELECT 
                    m.id as mandi_id,
                    m.name as mandi_name,
                    c.name as crop_name,
                    pd.price
                FROM price_data pd
                JOIN mandis m ON pd.mandi_id = m.id
                JOIN crops c ON pd.crop_id = c.id
                WHERE pd.crop_id = ? AND pd.price_date = CURDATE()
                ORDER BY pd.price DESC
                LIMIT 1
            ");
            $stmt->execute([$cropId]);
            $bestPrice = $stmt->fetch();
            
            if ($bestPrice) {
                // Check if alert already sent today
                $stmt = $db->prepare("
                    SELECT id FROM alerts 
                    WHERE user_id = ? AND crop_id = ? 
                    AND alert_type = 'best_price' AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)
                ");
                $stmt->execute([$userId, $cropId]);
                
                if (!$stmt->fetch()) {
                    $title = "🏆 Best Price Today: {$bestPrice['crop_name']}";
                    $message = "{$bestPrice['mandi_name']} is offering the highest price of ₹{$bestPrice['price']}/quintal for {$bestPrice['crop_name']} today!";
                    
                    $stmt = $db->prepare("
                        INSERT INTO alerts (user_id, mandi_id, crop_id, alert_type, title, message)
                        VALUES (?, ?, ?, 'best_price', ?, ?)
                    ");
                    $stmt->execute([$userId, $bestPrice['mandi_id'], $cropId, $title, $message]);
                    $alertsCreated++;
                }
            }
        }
        
        echo json_encode([
            'success' => true,
            'alerts_created' => $alertsCreated,
            'message' => "Checked and created {$alertsCreated} new alerts"
        ]);
        
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to check alerts']);
    }
}
