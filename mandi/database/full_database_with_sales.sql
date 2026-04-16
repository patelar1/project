-- Smart Mandi Intelligence System - Complete Database with Sales History
-- Run this entire file in phpMyAdmin

-- Create database
CREATE DATABASE IF NOT EXISTS mandi_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mandi_system;

-- ============================================
-- DROP TABLES IF EXIST (for clean setup)
-- ============================================
DROP TABLE IF EXISTS sales_transactions;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS predictions;
DROP TABLE IF EXISTS price_data;
DROP TABLE IF EXISTS farmer_crops;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS crops;
DROP TABLE IF EXISTS mandis;

-- ============================================
-- CREATE TABLES
-- ============================================

-- Users table (Farmers)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) UNIQUE NOT NULL,
    email VARCHAR(100),
    password VARCHAR(255) NOT NULL,
    village VARCHAR(100),
    district VARCHAR(100),
    state VARCHAR(50) DEFAULT 'Uttar Pradesh',
    preferred_crop_id INT DEFAULT NULL,
    total_sales DECIMAL(15, 2) DEFAULT 0,
    total_quantity_sold DECIMAL(10, 2) DEFAULT 0,
    registration_date DATE DEFAULT (CURRENT_DATE),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Mandis (Markets)
CREATE TABLE mandis (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    district VARCHAR(100) NOT NULL,
    state VARCHAR(50) DEFAULT 'Uttar Pradesh',
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    distance_from_lucknow INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Crops catalog
CREATE TABLE crops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    variety VARCHAR(50),
    base_price DECIMAL(10, 2) DEFAULT 0,
    unit VARCHAR(20) DEFAULT 'quintal',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Farmer's crop entries (crops they want to sell)
CREATE TABLE farmer_crops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    crop_id INT NOT NULL,
    variety VARCHAR(50),
    quantity DECIMAL(10, 2) NOT NULL,
    quality_grade ENUM('A', 'B', 'C') DEFAULT 'B',
    expected_price DECIMAL(10, 2),
    status ENUM('active', 'sold', 'expired') DEFAULT 'active',
    entry_date DATE DEFAULT (CURRENT_DATE),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE CASCADE
);

-- Sales transactions (completed sales)
CREATE TABLE sales_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    crop_id INT NOT NULL,
    mandi_id INT NOT NULL,
    quantity DECIMAL(10, 2) NOT NULL,
    price_per_quintal DECIMAL(10, 2) NOT NULL,
    transport_cost DECIMAL(10, 2) DEFAULT 0,
    total_amount DECIMAL(12, 2) NOT NULL,
    net_profit DECIMAL(12, 2) NOT NULL,
    sale_date DATE NOT NULL,
    buyer_name VARCHAR(100),
    payment_status ENUM('pending', 'received') DEFAULT 'received',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE CASCADE,
    FOREIGN KEY (mandi_id) REFERENCES mandis(id) ON DELETE CASCADE
);

-- Daily price data (from AGMARKNET)
CREATE TABLE price_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mandi_id INT NOT NULL,
    crop_id INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    arrival_quantity DECIMAL(10, 2) DEFAULT 0,
    demand_level ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
    price_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mandi_id) REFERENCES mandis(id) ON DELETE CASCADE,
    FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE CASCADE,
    UNIQUE KEY unique_price (mandi_id, crop_id, price_date)
);

-- Price predictions
CREATE TABLE predictions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mandi_id INT NOT NULL,
    crop_id INT NOT NULL,
    predicted_price DECIMAL(10, 2) NOT NULL,
    prediction_date DATE NOT NULL,
    confidence_score DECIMAL(3, 2) DEFAULT 0.75,
    trend ENUM('up', 'down', 'stable') DEFAULT 'stable',
    recommendation TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mandi_id) REFERENCES mandis(id) ON DELETE CASCADE,
    FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE CASCADE
);

-- Alerts/Notifications
CREATE TABLE alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    mandi_id INT,
    crop_id INT,
    alert_type ENUM('price_up', 'price_down', 'high_demand', 'best_price', 'system') DEFAULT 'system',
    title VARCHAR(200) NOT NULL,
    message TEXT,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (mandi_id) REFERENCES mandis(id) ON DELETE CASCADE,
    FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE CASCADE
);

-- User activity logs
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- INSERT MANDIS (10 UP Mandis)
-- ============================================
INSERT INTO mandis (id, name, district, distance_from_lucknow, latitude, longitude) VALUES
(1, 'Lucknow Mandi', 'Lucknow', 0, 26.8467, 80.9462),
(2, 'Kanpur Mandi', 'Kanpur', 80, 26.4499, 80.3319),
(3, 'Varanasi Mandi', 'Varanasi', 320, 25.3176, 83.0109),
(4, 'Sitapur Mandi', 'Sitapur', 85, 27.5706, 80.6812),
(5, 'Barabanki Mandi', 'Barabanki', 55, 26.9276, 81.1940),
(6, 'Raebareli Mandi', 'Raebareli', 82, 26.2236, 81.2400),
(7, 'Hardoi Mandi', 'Hardoi', 110, 27.4043, 80.1167),
(8, 'Unnao Mandi', 'Unnao', 50, 26.5403, 80.4883),
(9, 'Faizabad Mandi', 'Faizabad', 128, 26.7735, 82.1442),
(10, 'Gorakhpur Mandi', 'Gorakhpur', 275, 26.7606, 83.3732);

-- ============================================
-- INSERT CROPS
-- ============================================
INSERT INTO crops (id, name, variety, base_price) VALUES
(1, 'Wheat', 'HD-2967', 2400),
(2, 'Wheat', 'PBW-550', 2450),
(3, 'Rice', 'Basmati', 3200),
(4, 'Rice', 'Pusa', 2800),
(5, 'Potato', 'Chipsona', 800),
(6, 'Potato', 'Kufri Jyoti', 750),
(7, 'Onion', 'Red', 1200),
(8, 'Tomato', 'Hybrid', 1500),
(9, 'Mustard', 'Yellow', 4200),
(10, 'Sugarcane', 'Co-0238', 350);

-- ============================================
-- INSERT PRICE DATA (April 16, 2024)
-- ============================================

-- WHEAT (Crop ID 1)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 1, 2445, '2024-04-16', 'High', 3250),
(2, 1, 2470, '2024-04-16', 'High', 2800),
(3, 1, 2395, '2024-04-16', 'Medium', 2100),
(4, 1, 2425, '2024-04-16', 'Medium', 1900),
(5, 1, 2430, '2024-04-16', 'High', 2400),
(6, 1, 2410, '2024-04-16', 'Medium', 1650),
(7, 1, 2400, '2024-04-16', 'Low', 1400),
(8, 1, 2440, '2024-04-16', 'High', 2600),
(9, 1, 2385, '2024-04-16', 'Medium', 1800),
(10, 1, 2375, '2024-04-16', 'Low', 1200);

-- RICE (Crop ID 3)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 3, 3290, '2024-04-16', 'High', 1500),
(2, 3, 3320, '2024-04-16', 'High', 1200),
(3, 3, 3230, '2024-04-16', 'Medium', 900),
(4, 3, 3250, '2024-04-16', 'Medium', 800),
(5, 3, 3270, '2024-04-16', 'High', 1100),
(6, 3, 3240, '2024-04-16', 'Medium', 750),
(7, 3, 3190, '2024-04-16', 'Low', 600),
(8, 3, 3280, '2024-04-16', 'High', 950),
(9, 3, 3210, '2024-04-16', 'Medium', 700),
(10, 3, 3180, '2024-04-16', 'Low', 550);

-- POTATO (Crop ID 5)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 5, 880, '2024-04-16', 'High', 4500),
(2, 5, 915, '2024-04-16', 'High', 5200),
(3, 5, 845, '2024-04-16', 'Medium', 3800),
(4, 5, 865, '2024-04-16', 'High', 4100),
(5, 5, 875, '2024-04-16', 'High', 4300),
(6, 5, 855, '2024-04-16', 'Medium', 3200),
(7, 5, 835, '2024-04-16', 'Low', 2800),
(8, 5, 895, '2024-04-16', 'High', 4800),
(9, 5, 825, '2024-04-16', 'Medium', 3000),
(10, 5, 805, '2024-04-16', 'Low', 2500);

-- ONION (Crop ID 7)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 7, 1280, '2024-04-16', 'High', 2200),
(2, 7, 1310, '2024-04-16', 'High', 2800),
(3, 7, 1245, '2024-04-16', 'Medium', 1900),
(4, 7, 1260, '2024-04-16', 'Medium', 2100),
(5, 7, 1275, '2024-04-16', 'High', 2350),
(6, 7, 1265, '2024-04-16', 'Medium', 2000),
(7, 7, 1235, '2024-04-16', 'Low', 1700),
(8, 7, 1290, '2024-04-16', 'High', 2450),
(9, 7, 1240, '2024-04-16', 'Medium', 1850),
(10, 7, 1225, '2024-04-16', 'Low', 1600);

-- TOMATO (Crop ID 8)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 8, 1520, '2024-04-16', 'Medium', 1800),
(2, 8, 1550, '2024-04-16', 'High', 2200),
(3, 8, 1480, '2024-04-16', 'Medium', 1600),
(4, 8, 1500, '2024-04-16', 'Medium', 1750),
(5, 8, 1515, '2024-04-16', 'High', 1950),
(6, 8, 1495, '2024-04-16', 'Medium', 1700),
(7, 8, 1470, '2024-04-16', 'Low', 1500),
(8, 8, 1535, '2024-04-16', 'High', 2050),
(9, 8, 1485, '2024-04-16', 'Medium', 1650),
(10, 8, 1465, '2024-04-16', 'Low', 1400);

-- MUSTARD (Crop ID 9)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 9, 4320, '2024-04-16', 'High', 850),
(2, 9, 4350, '2024-04-16', 'High', 920),
(3, 9, 4280, '2024-04-16', 'Medium', 650),
(4, 9, 4300, '2024-04-16', 'Medium', 700),
(5, 9, 4315, '2024-04-16', 'High', 800),
(6, 9, 4290, '2024-04-16', 'Medium', 720),
(7, 9, 4260, '2024-04-16', 'Low', 580),
(8, 9, 4330, '2024-04-16', 'High', 880),
(9, 9, 4275, '2024-04-16', 'Medium', 680),
(10, 9, 4250, '2024-04-16', 'Low', 550);

-- SUGARCANE (Crop ID 10)
INSERT INTO price_data (mandi_id, crop_id, price, price_date, demand_level, arrival_quantity) VALUES
(1, 10, 355, '2024-04-16', 'High', 15000),
(2, 10, 358, '2024-04-16', 'High', 18000),
(3, 10, 352, '2024-04-16', 'Medium', 12000),
(4, 10, 354, '2024-04-16', 'Medium', 13500),
(5, 10, 356, '2024-04-16', 'High', 16000),
(6, 10, 353, '2024-04-16', 'Medium', 13000),
(7, 10, 350, '2024-04-16', 'Low', 11000),
(8, 10, 357, '2024-04-16', 'High', 17000),
(9, 10, 351, '2024-04-16', 'Medium', 12500),
(10, 10, 349, '2024-04-16', 'Low', 10500);

-- ============================================
-- INSERT DEMO USER
-- ============================================
INSERT INTO users (id, name, phone, password, village, district, preferred_crop_id, total_sales, total_quantity_sold, registration_date) VALUES
(1, 'Demo Farmer', '9876543210', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Gomti Nagar', 'Lucknow', 1, 125000.00, 50.5, '2024-01-15');

-- ============================================
-- INSERT DEMO CROPS FOR USER
-- ============================================
INSERT INTO farmer_crops (user_id, crop_id, quantity, quality_grade, expected_price, status, entry_date) VALUES
(1, 1, 25.0, 'A', 2500.00, 'active', '2024-04-10'),
(1, 3, 15.0, 'B', 3300.00, 'active', '2024-04-12'),
(1, 5, 50.0, 'A', 900.00, 'sold', '2024-03-15');

-- ============================================
-- INSERT DEMO SALES TRANSACTIONS
-- ============================================
INSERT INTO sales_transactions (user_id, crop_id, mandi_id, quantity, price_per_quintal, transport_cost, total_amount, net_profit, sale_date, buyer_name, payment_status, notes) VALUES
(1, 5, 2, 30.0, 915.00, 160.00, 27450.00, 27290.00, '2024-03-20', 'Aggarwal Traders', 'received', 'Sold at Kanpur Mandi - Best price for potatoes'),
(1, 1, 1, 20.5, 2445.00, 0.00, 50122.50, 50122.50, '2024-02-15', 'Local Buyer', 'received', 'Sold wheat at Lucknow Mandi'),
(1, 3, 2, 10.0, 3320.00, 160.00, 33200.00, 33040.00, '2024-01-25', 'Rice Mill Owner', 'received', 'Premium basmati rice sale');

-- ============================================
-- CREATE INDEXES
-- ============================================
CREATE INDEX idx_price_data_date ON price_data(price_date);
CREATE INDEX idx_price_data_mandi ON price_data(mandi_id);
CREATE INDEX idx_price_data_crop ON price_data(crop_id);
CREATE INDEX idx_predictions_date ON predictions(prediction_date);
CREATE INDEX idx_farmer_crops_user ON farmer_crops(user_id);
CREATE INDEX idx_alerts_user ON alerts(user_id, is_read);
CREATE INDEX idx_sales_user ON sales_transactions(user_id);
CREATE INDEX idx_sales_date ON sales_transactions(sale_date);
