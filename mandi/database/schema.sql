-- Smart Mandi Intelligence System - Database Schema
-- Run this in phpMyAdmin to create all tables

CREATE DATABASE IF NOT EXISTS mandi_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mandi_system;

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
    preferred_crop VARCHAR(50),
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

-- Farmer's crop entries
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

-- Insert sample mandis
INSERT INTO mandis (name, district, distance_from_lucknow, latitude, longitude) VALUES
('Lucknow Mandi', 'Lucknow', 0, 26.8467, 80.9462),
('Kanpur Mandi', 'Kanpur', 80, 26.4499, 80.3319),
('Varanasi Mandi', 'Varanasi', 320, 25.3176, 83.0109),
('Sitapur Mandi', 'Sitapur', 85, 27.5706, 80.6812),
('Barabanki Mandi', 'Barabanki', 55, 26.9276, 81.1940),
('Raebareli Mandi', 'Raebareli', 82, 26.2236, 81.2400),
('Hardoi Mandi', 'Hardoi', 110, 27.4043, 80.1167),
('Unnao Mandi', 'Unnao', 50, 26.5403, 80.4883),
('Faizabad Mandi', 'Faizabad', 128, 26.7735, 82.1442),
('Gorakhpur Mandi', 'Gorakhpur', 275, 26.7606, 83.3732);

-- Insert sample crops
INSERT INTO crops (name, variety, base_price) VALUES
('Wheat', 'HD-2967', 2400),
('Wheat', 'PBW-550', 2450),
('Rice', 'Basmati', 3200),
('Rice', 'Pusa', 2800),
('Potato', 'Chipsona', 800),
('Potato', 'Kufri Jyoti', 750),
('Onion', 'Red', 1200),
('Tomato', 'Hybrid', 1500),
('Mustard', 'Yellow', 4200),
('Sugarcane', 'Co-0238', 350);

-- Create indexes for better performance
CREATE INDEX idx_price_data_date ON price_data(price_date);
CREATE INDEX idx_price_data_mandi ON price_data(mandi_id);
CREATE INDEX idx_price_data_crop ON price_data(crop_id);
CREATE INDEX idx_predictions_date ON predictions(prediction_date);
CREATE INDEX idx_farmer_crops_user ON farmer_crops(user_id);
CREATE INDEX idx_alerts_user ON alerts(user_id, is_read);
