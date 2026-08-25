-- DagTrack POS System Database Schema (3NF Normalized)
-- Refactored for data integrity and performance

-- Create Database (if not exists)
CREATE DATABASE IF NOT EXISTS pos_db;
USE pos_db;

-- ============================================
-- LOOKUP/REFERENCE TABLES (3NF Normalization)
-- ============================================

-- Payment Methods Table (Normalized from redundant columns)
CREATE TABLE IF NOT EXISTS payment_methods (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_name (name)
);

-- Categories Table
CREATE TABLE IF NOT EXISTS categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ============================================
-- MAIN TABLES (3NF Normalized)
-- ============================================

-- Users Table (Staff Accounts)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    fullname VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'cashier', 'barista', 'supervisor') DEFAULT 'cashier',
    status ENUM('active', 'inactive') DEFAULT 'active',
    phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_status (status)
);

-- Products Table (FK to categories, removed redundant category text)
CREATE TABLE IF NOT EXISTS products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,
    category_id INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL CHECK (price > 0),
    stock INT NOT NULL DEFAULT 0 CHECK (stock >= 0),
    description TEXT,
    image_url VARCHAR(255),
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    INDEX idx_category_id (category_id),
    INDEX idx_status (status),
    INDEX idx_name (name)
);

-- Orders Table (Removed redundant payment_method, added FK to payment_methods, removed customer_name)
CREATE TABLE IF NOT EXISTS orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_number VARCHAR(50) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    payment_method_id INT NOT NULL,
    total_amount DECIMAL(10, 2) NOT NULL CHECK (total_amount >= 0),
    tax_amount DECIMAL(10, 2) DEFAULT 0 CHECK (tax_amount >= 0),
    discount_amount DECIMAL(10, 2) DEFAULT 0 CHECK (discount_amount >= 0),
    status ENUM('completed', 'pending', 'cancelled') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id),
    INDEX idx_order_number (order_number),
    INDEX idx_status (status),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
);

-- Order Items Table
CREATE TABLE IF NOT EXISTS order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL CHECK (quantity > 0),
    unit_price DECIMAL(10, 2) NOT NULL CHECK (unit_price > 0),
    subtotal DECIMAL(10, 2) NOT NULL CHECK (subtotal > 0),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_order_id (order_id),
    INDEX idx_product_id (product_id)
);

-- Transactions Table (Removed redundant payment_method, aligned with orders)
CREATE TABLE IF NOT EXISTS transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL UNIQUE,
    amount DECIMAL(10, 2) NOT NULL CHECK (amount > 0),
    transaction_status ENUM('success', 'failed', 'pending') DEFAULT 'pending',
    reference_number VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order_id (order_id),
    INDEX idx_transaction_status (transaction_status)
);

-- Settings Table
CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Inventory Log Table (Stock audit trail)
CREATE TABLE IF NOT EXISTS inventory_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    previous_quantity INT NOT NULL CHECK (previous_quantity >= 0),
    new_quantity INT NOT NULL CHECK (new_quantity >= 0),
    change_type VARCHAR(50),
    reason TEXT,
    user_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_product_id (product_id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
);

-- ============================================
-- SAMPLE DATA
-- ============================================

-- Insert payment methods
INSERT INTO payment_methods (name, description, status) VALUES
('Cash', 'Cash payment', 'active'),
('Card', 'Debit/Credit card payment', 'active'),
('Digital Wallet', 'Mobile payment (GCash, PayMaya)', 'active'),
('Bank Transfer', 'Bank transfer payment', 'active');

-- Insert admin user (password: Admin123)
INSERT INTO users (fullname, email, password, role, status, phone) VALUES
('Admin User', 'admin@dagkopi.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcg7b3XeKeUxWdeS86E36gZvQm6', 'admin', 'active', '555-0001');

-- Insert categories
INSERT INTO categories (name, description) VALUES
('Coffee', 'Hot and cold coffee beverages'),
('Tea', 'Various tea options'),
('Pastries', 'Baked goods and pastries'),
('Desserts', 'Cakes and sweet treats'),
('Beverages', 'Smoothies and other drinks');

-- Insert sample products (using category_id FK)
INSERT INTO products (name, category_id, price, stock, description, status) VALUES
('Espresso', 1, 3.50, 50, 'Strong single shot of espresso', 'active'),
('Americano', 1, 4.00, 50, 'Espresso with hot water', 'active'),
('Latte', 1, 5.00, 40, 'Espresso with steamed milk', 'active'),
('Cappuccino', 1, 5.00, 45, 'Equal parts espresso, steam, and foam', 'active'),
('Macchiato', 1, 4.50, 35, 'Espresso with small amount of foam', 'active'),
('Green Tea', 2, 3.50, 30, 'Fresh brewed green tea', 'active'),
('Black Tea', 2, 3.50, 25, 'Traditional black tea', 'active'),
('Oolong Tea', 2, 4.00, 20, 'Premium oolong tea', 'active'),
('Croissant', 3, 4.50, 15, 'Buttery French croissant', 'active'),
('Chocolate Cake', 4, 6.00, 8, 'Rich chocolate layer cake', 'active'),
('Cheesecake', 4, 6.50, 6, 'Classic New York cheesecake', 'active'),
('Blueberry Muffin', 3, 4.00, 12, 'Fresh blueberry muffin', 'active'),
('Iced Coffee', 5, 4.50, 50, 'Chilled espresso with ice', 'active'),
('Smoothie', 5, 5.50, 20, 'Fruit smoothie blend', 'active');

-- Insert settings
INSERT INTO settings (setting_key, setting_value) VALUES
('shop_name', 'DagKopi Coffee Shop'),
('tax_rate', '12.0'),
('currency', 'PHP'),
('currency_symbol', '₱');
