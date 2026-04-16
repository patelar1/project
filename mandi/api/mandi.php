<?php
// Mandi Data API Endpoints
require_once '../config/database.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$db = getDB();

switch($action) {
    case 'crops':
        getCrops($db);
        break;
    case 'mandis':
        getMandis($db);
        break;
    case 'today-prices':
        getTodayPrices($db);
        break;
    case 'price-trend':
        getPriceTrend($db);
        break;
    case 'compare':
        compareMandis($db);
        break;
    case 'predict':
        getPrediction($db);
        break;
    case 'insights':
        getInsights($db);
        break;
    case 'alerts':
        getAlerts($db);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

// Get all crops
function getCrops($db) {
    try {
        $stmt = $db->query("SELECT id, name, variety, base_price FROM crops ORDER BY name");
        $crops = $stmt->fetchAll();
        echo json_encode(['success' => true, 'crops' => $crops]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch crops']);
    }
}

// Get all mandis
function getMandis($db) {
    try {
        $stmt = $db->query("SELECT id, name, district, distance_from_lucknow as distance FROM mandis ORDER BY name");
        $mandis = $stmt->fetchAll();
        echo json_encode(['success' => true, 'mandis' => $mandis]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch mandis']);
    }
}

// Get today's prices for a crop
function getTodayPrices($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $district = $_GET['district'] ?? '';
    
    try {
        $sql = "
            SELECT 
                m.id as mandi_id,
                m.name as mandi_name,
                m.district,
                m.distance_from_lucknow as distance,
                c.name as crop_name,
                c.variety,
                pd.price,
                pd.demand_level,
                pd.arrival_quantity
            FROM mandis m
            JOIN price_data pd ON m.id = pd.mandi_id
            JOIN crops c ON pd.crop_id = c.id
            WHERE pd.crop_id = ? AND pd.price_date = CURDATE()
        ";
        
        if (!empty($district)) {
            $sql .= " AND m.district = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute([$cropId, $district]);
        } else {
            $stmt = $db->prepare($sql);
            $stmt->execute([$cropId]);
        }
        
        $prices = $stmt->fetchAll();
        
        // Calculate profit (price - transport cost)
        foreach ($prices as &$price) {
            $transportCost = $price['distance'] * 5; // ₹5 per km
            $price['transport_cost'] = $transportCost;
            $price['net_profit'] = $price['price'] - $transportCost;
        }
        
        echo json_encode(['success' => true, 'prices' => $prices]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch prices']);
    }
}

// Get price trend for chart
function getPriceTrend($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $mandiId = $_GET['mandi_id'] ?? 0;
    $days = $_GET['days'] ?? 30;
    
    try {
        $stmt = $db->prepare("
            SELECT price_date, price, arrival_quantity, demand_level
            FROM price_data
            WHERE crop_id = ? AND mandi_id = ? AND price_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            ORDER BY price_date
        ");
        $stmt->execute([$cropId, $mandiId, $days]);
        $trend = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'trend' => $trend]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch trend']);
    }
}

// Compare mandis for a crop
function compareMandis($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $userDistrict = $_GET['user_district'] ?? '';
    
    try {
        $sql = "
            SELECT 
                m.id,
                m.name,
                m.district,
                m.distance_from_lucknow as distance,
                pd.price,
                pd.demand_level,
                CASE 
                    WHEN pd.price = (SELECT MAX(price) FROM price_data WHERE crop_id = ? AND price_date = CURDATE()) 
                    THEN 'best_price' 
                    ELSE 'normal' 
                END as price_status
            FROM mandis m
            JOIN price_data pd ON m.id = pd.mandi_id
            WHERE pd.crop_id = ? AND pd.price_date = CURDATE()
            ORDER BY pd.price DESC
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$cropId, $cropId]);
        $results = $stmt->fetchAll();
        
        // Calculate best profit
        $maxProfit = 0;
        $bestMandi = null;
        
        foreach ($results as &$result) {
            $transportCost = $result['distance'] * 5;
            $result['transport_cost'] = $transportCost;
            $result['net_profit'] = $result['price'] - $transportCost;
            
            if ($result['net_profit'] > $maxProfit) {
                $maxProfit = $result['net_profit'];
                $bestMandi = $result['id'];
            }
        }
        
        // Mark best profit mandi
        foreach ($results as &$result) {
            if ($result['id'] == $bestMandi) {
                $result['profit_status'] = 'best_profit';
            } else {
                $result['profit_status'] = 'normal';
            }
        }
        
        echo json_encode(['success' => true, 'comparison' => $results]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to compare']);
    }
}

// Predict prices using moving average
function getPrediction($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $mandiId = $_GET['mandi_id'] ?? 0;
    
    try {
        // Get last 7 days of data
        $stmt = $db->prepare("
            SELECT price, price_date
            FROM price_data
            WHERE crop_id = ? AND mandi_id = ? AND price_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            ORDER BY price_date
        ");
        $stmt->execute([$cropId, $mandiId]);
        $history = $stmt->fetchAll();
        
        if (count($history) < 3) {
            echo json_encode(['success' => false, 'message' => 'Insufficient data for prediction']);
            return;
        }
        
        // Calculate moving average and trend
        $prices = array_column($history, 'price');
        $ma3 = array_sum(array_slice($prices, -3)) / 3;
        $trend = ($prices[count($prices)-1] - $prices[count($prices)-3]) / 2;
        
        // Predict next 3 days
        $predictions = [];
        $currentPrice = end($prices);
        
        for ($i = 1; $i <= 3; $i++) {
            $predictedPrice = round($ma3 + ($trend * $i) + (rand(-10, 10)));
            $predictions[] = [
                'day' => $i,
                'date' => date('Y-m-d', strtotime("+$i days")),
                'predicted_price' => $predictedPrice,
                'change_percent' => round((($predictedPrice - $currentPrice) / $currentPrice) * 100, 1)
            ];
        }
        
        // Determine recommendation
        $avgPrediction = array_sum(array_column($predictions, 'predicted_price')) / count($predictions);
        $trendDirection = $avgPrediction > $currentPrice ? 'up' : 'down';
        
        $recommendation = '';
        if ($trendDirection == 'up') {
            $recommendation = 'Prices likely to increase. Consider waiting 2-3 days for better rates.';
        } else {
            $recommendation = 'Prices may decline. Consider selling now for maximum profit.';
        }
        
        echo json_encode([
            'success' => true,
            'current_price' => $currentPrice,
            'predictions' => $predictions,
            'trend' => $trendDirection,
            'recommendation' => $recommendation,
            'confidence' => 0.75
        ]);
        
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Prediction failed']);
    }
}

// Generate insights
function getInsights($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $userId = $_SESSION['user_id'] ?? 0;
    
    $insights = [];
    
    try {
        // Get best mandi today
        $stmt = $db->prepare("
            SELECT m.name, pd.price, m.distance_from_lucknow
            FROM price_data pd
            JOIN mandis m ON pd.mandi_id = m.id
            WHERE pd.crop_id = ? AND pd.price_date = CURDATE()
            ORDER BY pd.price DESC
            LIMIT 1
        ");
        $stmt->execute([$cropId]);
        $best = $stmt->fetch();
        
        if ($best) {
            $netProfit = $best['price'] - ($best['distance_from_lucknow'] * 5);
            $insights[] = [
                'type' => 'best_price',
                'icon' => '🏆',
                'title' => 'Best Price Today',
                'message' => "{$best['name']} offers ₹{$best['price']}/quintal (Net: ₹{$netProfit})"
            ];
        }
        
        // Price trend analysis
        $stmt = $db->prepare("
            SELECT AVG(price) as avg_price
            FROM price_data
            WHERE crop_id = ? AND price_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            GROUP BY price_date
            ORDER BY price_date
        ");
        $stmt->execute([$cropId]);
        $trend = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (count($trend) >= 2) {
            $firstAvg = $trend[0];
            $lastAvg = $trend[count($trend)-1];
            $change = (($lastAvg - $firstAvg) / $firstAvg) * 100;
            
            if ($change > 2) {
                $insights[] = [
                    'type' => 'trend_up',
                    'icon' => '📈',
                    'title' => 'Rising Trend',
                    'message' => "Prices up by " . round($change, 1) . "% in last 7 days. Good time to sell!"
                ];
            } elseif ($change < -2) {
                $insights[] = [
                    'type' => 'trend_down',
                    'icon' => '📉',
                    'title' => 'Declining Trend',
                    'message' => "Prices down by " . round(abs($change), 1) . "% in last 7 days. Sell quickly!"
                ];
            }
        }
        
        // High demand alert
        $stmt = $db->prepare("
            SELECT m.name, COUNT(*) as high_demand_count
            FROM price_data pd
            JOIN mandis m ON pd.mandi_id = m.id
            WHERE pd.crop_id = ? AND pd.demand_level = 'High' AND pd.price_date >= DATE_SUB(CURDATE(), INTERVAL 3 DAY)
            GROUP BY m.id
            HAVING high_demand_count >= 2
            LIMIT 1
        ");
        $stmt->execute([$cropId]);
        $highDemand = $stmt->fetch();
        
        if ($highDemand) {
            $insights[] = [
                'type' => 'demand',
                'icon' => '🔥',
                'title' => 'High Demand Alert',
                'message' => "{$highDemand['name']} showing consistent high demand!"
            ];
        }
        
        echo json_encode(['success' => true, 'insights' => $insights]);
        
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to generate insights']);
    }
}

// Get user alerts
function getAlerts($db) {
    $userId = $_SESSION['user_id'] ?? 0;
    
    try {
        $stmt = $db->prepare("
            SELECT a.*, m.name as mandi_name, c.name as crop_name
            FROM alerts a
            LEFT JOIN mandis m ON a.mandi_id = m.id
            LEFT JOIN crops c ON a.crop_id = c.id
            WHERE a.user_id = ? OR a.user_id IS NULL
            ORDER BY a.created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$userId]);
        $alerts = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'alerts' => $alerts]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch alerts']);
    }
}
