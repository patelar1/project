<?php
// Analytics API - Price trends and statistics
require_once '../config/database.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$db = getDB();

switch($action) {
    case 'price-history':
        getPriceHistory($db);
        break;
    case 'market-summary':
        getMarketSummary($db);
        break;
    case 'crop-statistics':
        getCropStatistics($db);
        break;
    case 'trend-analysis':
        getTrendAnalysis($db);
        break;
    case 'transport-calculator':
        calculateTransport($db);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

// Get comprehensive price history
function getPriceHistory($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $mandiId = $_GET['mandi_id'] ?? 0;
    $days = $_GET['days'] ?? 30;
    
    try {
        // Get price data
        $stmt = $db->prepare("
            SELECT 
                pd.price_date,
                pd.price,
                pd.arrival_quantity,
                pd.demand_level,
                m.name as mandi_name,
                c.name as crop_name,
                DAYNAME(pd.price_date) as day_name
            FROM price_data pd
            JOIN mandis m ON pd.mandi_id = m.id
            JOIN crops c ON pd.crop_id = c.id
            WHERE pd.crop_id = ? AND pd.mandi_id = ?
            AND pd.price_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            ORDER BY pd.price_date ASC
        ");
        $stmt->execute([$cropId, $mandiId, $days]);
        $history = $stmt->fetchAll();
        
        // Calculate statistics
        if (count($history) > 0) {
            $prices = array_column($history, 'price');
            $stats = [
                'min_price' => min($prices),
                'max_price' => max($prices),
                'avg_price' => round(array_sum($prices) / count($prices), 2),
                'current_price' => end($prices),
                'price_range' => max($prices) - min($prices),
                'volatility' => round(stats_standard_deviation($prices), 2)
            ];
            
            // Calculate trend
            if (count($prices) >= 2) {
                $firstWeek = array_slice($prices, 0, min(7, count($prices)));
                $lastWeek = array_slice($prices, -min(7, count($prices)));
                $firstAvg = array_sum($firstWeek) / count($firstWeek);
                $lastAvg = array_sum($lastWeek) / count($lastWeek);
                $trendChange = (($lastAvg - $firstAvg) / $firstAvg) * 100;
                
                $stats['trend_percent'] = round($trendChange, 2);
                $stats['trend_direction'] = $trendChange > 0 ? 'up' : ($trendChange < 0 ? 'down' : 'stable');
            }
        } else {
            $stats = null;
        }
        
        echo json_encode([
            'success' => true,
            'history' => $history,
            'statistics' => $stats,
            'days_analyzed' => count($history)
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch history']);
    }
}

// Get market summary for all crops
function getMarketSummary($db) {
    try {
        $stmt = $db->query("
            SELECT 
                c.name as crop_name,
                c.variety,
                COUNT(DISTINCT pd.mandi_id) as mandi_count,
                MIN(pd.price) as min_price,
                MAX(pd.price) as max_price,
                AVG(pd.price) as avg_price,
                SUM(pd.arrival_quantity) as total_arrival
            FROM price_data pd
            JOIN crops c ON pd.crop_id = c.id
            WHERE pd.price_date = CURDATE()
            GROUP BY c.id, c.name, c.variety
            ORDER BY avg_price DESC
        ");
        $summary = $stmt->fetchAll();
        
        // Add price status indicators
        foreach ($summary as &$item) {
            $priceDiff = $item['max_price'] - $item['min_price'];
            $diffPercent = ($priceDiff / $item['min_price']) * 100;
            
            $item['price_spread'] = $priceDiff;
            $item['spread_percent'] = round($diffPercent, 1);
            
            if ($diffPercent > 10) {
                $item['market_status'] = 'volatile';
            } elseif ($diffPercent > 5) {
                $item['market_status'] = 'active';
            } else {
                $item['market_status'] = 'stable';
            }
        }
        
        echo json_encode([
            'success' => true,
            'summary' => $summary,
            'date' => date('Y-m-d'),
            'mandi_count' => $db->query("SELECT COUNT(*) FROM mandis")->fetchColumn()
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch summary']);
    }
}

// Get detailed crop statistics
function getCropStatistics($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    $days = $_GET['days'] ?? 30;
    
    try {
        // Price statistics by mandi
        $stmt = $db->prepare("
            SELECT 
                m.name as mandi_name,
                m.district,
                COUNT(pd.id) as data_points,
                MIN(pd.price) as min_price,
                MAX(pd.price) as max_price,
                AVG(pd.price) as avg_price,
                MAX(pd.price) - MIN(pd.price) as price_range,
                SUM(pd.arrival_quantity) as total_arrival,
                AVG(CASE WHEN pd.demand_level = 'High' THEN 1 ELSE 0 END) * 100 as high_demand_percent
            FROM price_data pd
            JOIN mandis m ON pd.mandi_id = m.id
            WHERE pd.crop_id = ? 
            AND pd.price_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY m.id, m.name, m.district
            ORDER BY avg_price DESC
        ");
        $stmt->execute([$cropId, $days]);
        $mandiStats = $stmt->fetchAll();
        
        // Weekly pattern analysis
        $stmt = $db->prepare("
            SELECT 
                DAYNAME(price_date) as day_of_week,
                AVG(price) as avg_price,
                COUNT(*) as records
            FROM price_data
            WHERE crop_id = ? 
            AND price_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY DAYNAME(price_date), DAYOFWEEK(price_date)
            ORDER BY DAYOFWEEK(price_date)
        ");
        $stmt->execute([$cropId, $days]);
        $weeklyPattern = $stmt->fetchAll();
        
        // Best days to sell
        $bestDay = null;
        $maxAvgPrice = 0;
        foreach ($weeklyPattern as $day) {
            if ($day['avg_price'] > $maxAvgPrice) {
                $maxAvgPrice = $day['avg_price'];
                $bestDay = $day['day_of_week'];
            }
        }
        
        echo json_encode([
            'success' => true,
            'mandi_statistics' => $mandiStats,
            'weekly_pattern' => $weeklyPattern,
            'best_day_to_sell' => $bestDay,
            'analysis_period_days' => $days
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to fetch statistics']);
    }
}

// Get trend analysis
function getTrendAnalysis($db) {
    $cropId = $_GET['crop_id'] ?? 0;
    
    try {
        // Get last 14 days of data
        $stmt = $db->prepare("
            SELECT 
                price_date,
                AVG(price) as avg_price,
                SUM(arrival_quantity) as total_arrival
            FROM price_data
            WHERE crop_id = ? 
            AND price_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
            GROUP BY price_date
            ORDER BY price_date ASC
        ");
        $stmt->execute([$cropId]);
        $trends = $stmt->fetchAll();
        
        if (count($trends) < 7) {
            echo json_encode(['success' => false, 'message' => 'Insufficient data']);
            return;
        }
        
        // Calculate moving averages
        $analysis = [];
        $prices = array_column($trends, 'avg_price');
        
        for ($i = 3; $i < count($prices); $i++) {
            $ma3 = array_sum(array_slice($prices, $i-3, 3)) / 3;
            $analysis[] = [
                'date' => $trends[$i]['price_date'],
                'price' => $prices[$i],
                'ma3' => round($ma3, 2),
                'trend' => $prices[$i] > $ma3 ? 'above_avg' : 'below_avg'
            ];
        }
        
        // Overall trend
        $firstHalf = array_slice($prices, 0, floor(count($prices) / 2));
        $secondHalf = array_slice($prices, floor(count($prices) / 2));
        $firstAvg = array_sum($firstHalf) / count($firstHalf);
        $secondAvg = array_sum($secondHalf) / count($secondHalf);
        
        $overallTrend = 'stable';
        $trendPercent = (($secondAvg - $firstAvg) / $firstAvg) * 100;
        
        if ($trendPercent > 3) {
            $overallTrend = 'rising';
        } elseif ($trendPercent < -3) {
            $overallTrend = 'falling';
        }
        
        // Support and resistance levels
        $support = min($prices) * 1.02;
        $resistance = max($prices) * 0.98;
        
        echo json_encode([
            'success' => true,
            'daily_analysis' => $analysis,
            'overall_trend' => $overallTrend,
            'trend_percent' => round($trendPercent, 2),
            'support_level' => round($support, 2),
            'resistance_level' => round($resistance, 2),
            'current_vs_ma3' => round(end($prices) - end($analysis)['ma3'], 2)
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to analyze trends']);
    }
}

// Transport cost calculator
function calculateTransport($db) {
    $fromDistrict = $_GET['from'] ?? '';
    $toMandiId = $_GET['to'] ?? 0;
    $quantity = $_GET['quantity'] ?? 1; // quintals
    $vehicleType = $_GET['vehicle'] ?? 'tractor'; // tractor, pickup, truck
    
    try {
        // Get mandi details
        $stmt = $db->prepare("SELECT name, district, distance_from_lucknow FROM mandis WHERE id = ?");
        $stmt->execute([$toMandiId]);
        $mandi = $stmt->fetch();
        
        if (!$mandi) {
            echo json_encode(['success' => false, 'message' => 'Mandi not found']);
            return;
        }
        
        // Distance lookup (simplified - in real app use distance matrix API)
        // Assume farmer's village is near their district center
        $distance = rand(20, 150); // Simulated distance
        
        // Transport rates per km by vehicle type
        $rates = [
            'tractor' => 8,      // ₹8/km - small loads
            'pickup' => 12,      // ₹12/km - medium
            'truck' => 18        // ₹18/km - large loads
        ];
        
        $ratePerKm = $rates[$vehicleType] ?? $rates['tractor'];
        
        // Calculate costs
        $transportCost = $distance * $ratePerKm;
        $loadingCost = $quantity * 10; // ₹10 per quintal
        $unloadingCost = $quantity * 10;
        $marketFee = $transportCost * 0.02; // 2% commission
        
        $totalCost = $transportCost + $loadingCost + $unloadingCost + $marketFee;
        
        echo json_encode([
            'success' => true,
            'breakdown' => [
                'distance_km' => $distance,
                'vehicle_type' => $vehicleType,
                'transport_cost' => $transportCost,
                'loading_cost' => $loadingCost,
                'unloading_cost' => $unloadingCost,
                'market_fee' => round($marketFee, 2),
                'total_cost' => round($totalCost, 2)
            ],
            'cost_per_quintal' => round($totalCost / $quantity, 2),
            'recommendation' => $totalCost > 1000 ? 'Consider bulk transport with truck for lower per-quintal cost' : 'Transport cost is reasonable'
        ]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Calculation failed']);
    }
}

// Standard deviation helper
function stats_standard_deviation($values) {
    if (count($values) < 2) return 0;
    
    $mean = array_sum($values) / count($values);
    $variance = 0;
    
    foreach ($values as $val) {
        $variance += pow($val - $mean, 2);
    }
    
    $variance /= count($values);
    return sqrt($variance);
}
