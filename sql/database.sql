-- starkmets Database Schema
-- Version: 1.0.0
-- Created: 2024-01-15

-- Drop database if exists (for fresh installation)
DROP DATABASE IF EXISTS `starkmets_db`;

-- Create database
CREATE DATABASE IF NOT EXISTS `starkmets_db` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `starkmets_db`;

-- Table structure for `users`
CREATE TABLE `users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `city` VARCHAR(50) DEFAULT NULL,
  `state` VARCHAR(50) DEFAULT NULL,
  `country` VARCHAR(50) DEFAULT NULL,
  `zip_code` VARCHAR(20) DEFAULT NULL,
  `profile_pic` VARCHAR(255) DEFAULT NULL,
  `role` ENUM('admin','user','seller','manager') DEFAULT 'user',
  `status` ENUM('active','inactive','suspended','pending') DEFAULT 'active',
  `email_verified` BOOLEAN DEFAULT FALSE,
  `verification_token` VARCHAR(100) DEFAULT NULL,
  `reset_token` VARCHAR(100) DEFAULT NULL,
  `reset_expires` DATETIME DEFAULT NULL,
  `last_login` DATETIME DEFAULT NULL,
  `login_attempts` INT(11) DEFAULT 0,
  `account_balance` DECIMAL(10,2) DEFAULT 0.00,
  `total_spent` DECIMAL(10,2) DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_email` (`email`),
  INDEX `idx_status` (`status`),
  INDEX `idx_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `categories`
CREATE TABLE `categories` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `description` TEXT DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `parent_id` INT(11) DEFAULT NULL,
  `sort_order` INT(11) DEFAULT 0,
  `status` ENUM('active','inactive') DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`parent_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
  INDEX `idx_slug` (`slug`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `products`
CREATE TABLE `products` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(200) NOT NULL UNIQUE,
  `sku` VARCHAR(50) NOT NULL UNIQUE,
  `description` TEXT NOT NULL,
  `short_description` VARCHAR(500) DEFAULT NULL,
  `category_id` INT(11) NOT NULL,
  `product_type` ENUM('physical','digital','project') NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `discount` DECIMAL(5,2) DEFAULT 0.00,
  `stock_quantity` INT(11) DEFAULT 0,
  `min_stock` INT(11) DEFAULT 5,
  `weight` DECIMAL(8,2) DEFAULT NULL,
  `dimensions` VARCHAR(100) DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `images` TEXT DEFAULT NULL, -- JSON array of additional images
  `digital_file` VARCHAR(255) DEFAULT NULL,
  `download_limit` INT(11) DEFAULT 1,
  `project_deadline` DATE DEFAULT NULL,
  `project_budget_min` DECIMAL(10,2) DEFAULT NULL,
  `project_budget_max` DECIMAL(10,2) DEFAULT NULL,
  `featured` BOOLEAN DEFAULT FALSE,
  `hot` BOOLEAN DEFAULT FALSE,
  `view_count` INT(11) DEFAULT 0,
  `sold_count` INT(11) DEFAULT 0,
  `tags` TEXT DEFAULT NULL,
  `specifications` TEXT DEFAULT NULL, -- JSON format
  `meta_title` VARCHAR(200) DEFAULT NULL,
  `meta_description` TEXT DEFAULT NULL,
  `meta_keywords` TEXT DEFAULT NULL,
  `status` ENUM('active','inactive','draft','out_of_stock') DEFAULT 'active',
  `created_by` INT(11) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_slug` (`slug`),
  INDEX `idx_sku` (`sku`),
  INDEX `idx_category` (`category_id`),
  INDEX `idx_type` (`product_type`),
  INDEX `idx_status` (`status`),
  INDEX `idx_featured` (`featured`),
  INDEX `idx_price` (`price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `product_ratings`
CREATE TABLE `product_ratings` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `product_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `order_id` INT(11) DEFAULT NULL,
  `rating` TINYINT(1) NOT NULL CHECK (`rating` >= 1 AND `rating` <= 5),
  `review` TEXT DEFAULT NULL,
  `images` TEXT DEFAULT NULL, -- JSON array of review images
  `helpful` INT(11) DEFAULT 0,
  `not_helpful` INT(11) DEFAULT 0,
  `reported_count` INT(11) DEFAULT 0,
  `status` ENUM('pending','approved','rejected','reported') DEFAULT 'pending',
  `admin_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE SET NULL,
  UNIQUE KEY `unique_user_product` (`user_id`, `product_id`), -- One rating per user per product
  INDEX `idx_product` (`product_id`),
  INDEX `idx_user` (`user_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_rating` (`rating`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `rating_reports`
CREATE TABLE `rating_reports` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `rating_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `reason` ENUM('spam','inappropriate','false_information','other') NOT NULL,
  `description` TEXT DEFAULT NULL,
  `status` ENUM('pending','reviewed','dismissed') DEFAULT 'pending',
  `admin_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`rating_id`) REFERENCES `product_ratings`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_rating` (`rating_id`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `rating_helpful`
CREATE TABLE `rating_helpful` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `rating_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `is_helpful` BOOLEAN NOT NULL, -- true = helpful, false = not helpful
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`rating_id`) REFERENCES `product_ratings`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_user_rating` (`user_id`, `rating_id`), -- One vote per user per rating
  INDEX `idx_rating` (`rating_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `orders`
CREATE TABLE `orders` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(50) NOT NULL UNIQUE,
  `user_id` INT(11) DEFAULT NULL,
  `guest_email` VARCHAR(100) DEFAULT NULL,
  `guest_name` VARCHAR(100) DEFAULT NULL,
  `billing_name` VARCHAR(100) NOT NULL,
  `billing_email` VARCHAR(100) NOT NULL,
  `billing_phone` VARCHAR(20) NOT NULL,
  `billing_address` TEXT NOT NULL,
  `billing_city` VARCHAR(50) NOT NULL,
  `billing_state` VARCHAR(50) NOT NULL,
  `billing_country` VARCHAR(50) NOT NULL,
  `billing_zip` VARCHAR(20) NOT NULL,
  `shipping_name` VARCHAR(100) DEFAULT NULL,
  `shipping_address` TEXT DEFAULT NULL,
  `shipping_city` VARCHAR(50) DEFAULT NULL,
  `shipping_state` VARCHAR(50) DEFAULT NULL,
  `shipping_country` VARCHAR(50) DEFAULT NULL,
  `shipping_zip` VARCHAR(20) DEFAULT NULL,
  `subtotal` DECIMAL(10,2) NOT NULL,
  `discount` DECIMAL(10,2) DEFAULT 0.00,
  `tax` DECIMAL(10,2) DEFAULT 0.00,
  `shipping_cost` DECIMAL(10,2) DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL,
  `payment_method` ENUM('razorpay','cod','bank_transfer','stripe') DEFAULT 'razorpay',
  `payment_status` ENUM('pending','completed','failed','refunded') DEFAULT 'pending',
  `transaction_id` VARCHAR(100) DEFAULT NULL,
  `status` ENUM('pending','processing','shipped','delivered','cancelled','refunded') DEFAULT 'pending',
  `tracking_number` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `admin_notes` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_order_number` (`order_number`),
  INDEX `idx_user` (`user_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_payment_status` (`payment_status`),
  INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `order_items`
CREATE TABLE `order_items` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL,
  `product_id` INT(11) NOT NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `product_type` ENUM('physical','digital','project') NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `quantity` INT(11) NOT NULL,
  `discount` DECIMAL(10,2) DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL,
  `digital_file` VARCHAR(255) DEFAULT NULL,
  `download_count` INT(11) DEFAULT 0,
  `download_expires` DATE DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  INDEX `idx_order` (`order_id`),
  INDEX `idx_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `cart`
CREATE TABLE `cart` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `session_id` VARCHAR(100) NOT NULL,
  `user_id` INT(11) DEFAULT NULL,
  `product_id` INT(11) NOT NULL,
  `quantity` INT(11) NOT NULL DEFAULT 1,
  `price` DECIMAL(10,2) NOT NULL,
  `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_cart_item` (`session_id`, `product_id`, `user_id`),
  INDEX `idx_session` (`session_id`),
  INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `wishlist`
CREATE TABLE `wishlist` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `product_id` INT(11) NOT NULL,
  `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_wishlist` (`user_id`, `product_id`),
  INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `project_bids`
CREATE TABLE `project_bids` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `project_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `bid_amount` DECIMAL(10,2) NOT NULL,
  `proposal` TEXT NOT NULL,
  `timeline_days` INT(11) NOT NULL,
  `status` ENUM('pending','accepted','rejected','cancelled') DEFAULT 'pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`project_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_project` (`project_id`),
  INDEX `idx_user` (`user_id`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `coupons`
CREATE TABLE `coupons` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL UNIQUE,
  `description` TEXT DEFAULT NULL,
  `discount_type` ENUM('percentage','fixed') NOT NULL,
  `discount_value` DECIMAL(10,2) NOT NULL,
  `min_order` DECIMAL(10,2) DEFAULT 0.00,
  `max_discount` DECIMAL(10,2) DEFAULT NULL,
  `usage_limit` INT(11) DEFAULT NULL,
  `used_count` INT(11) DEFAULT 0,
  `user_limit` INT(11) DEFAULT 1, -- Times a user can use this coupon
  `category_ids` TEXT DEFAULT NULL, -- JSON array
  `product_ids` TEXT DEFAULT NULL, -- JSON array
  `exclude_product_ids` TEXT DEFAULT NULL, -- JSON array
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` ENUM('active','inactive','expired') DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_code` (`code`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `coupon_usage`
CREATE TABLE `coupon_usage` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `coupon_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `order_id` INT(11) NOT NULL,
  `discount_amount` DECIMAL(10,2) NOT NULL,
  `used_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`coupon_id`) REFERENCES `coupons`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  INDEX `idx_coupon` (`coupon_id`),
  INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `notifications`
CREATE TABLE `notifications` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `message` TEXT NOT NULL,
  `type` ENUM('order','payment','rating','system','promotion') DEFAULT 'system',
  `is_read` BOOLEAN DEFAULT FALSE,
  `related_id` INT(11) DEFAULT NULL,
  `related_type` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_user` (`user_id`),
  INDEX `idx_read` (`is_read`),
  INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `transactions`
CREATE TABLE `transactions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL,
  `transaction_id` VARCHAR(100) NOT NULL,
  `payment_method` VARCHAR(50) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `currency` VARCHAR(10) DEFAULT 'USD',
  `status` ENUM('pending','completed','failed','refunded') NOT NULL,
  `gateway_response` TEXT DEFAULT NULL, -- JSON response from payment gateway
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  INDEX `idx_order` (`order_id`),
  INDEX `idx_transaction` (`transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `email_templates`
CREATE TABLE `email_templates` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `template_key` VARCHAR(100) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `content` TEXT NOT NULL,
  `variables` TEXT DEFAULT NULL, -- JSON array of available variables
  `status` BOOLEAN DEFAULT TRUE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `site_settings`
CREATE TABLE `site_settings` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT DEFAULT NULL,
  `setting_type` ENUM('text','number','boolean','json','textarea') DEFAULT 'text',
  `setting_group` VARCHAR(50) DEFAULT 'general',
  `description` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for `activity_logs`
CREATE TABLE `activity_logs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_user` (`user_id`),
  INDEX `idx_action` (`action`),
  INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default categories
INSERT INTO `categories` (`name`, `slug`, `description`, `sort_order`, `status`) VALUES
('Electronics', 'electronics', 'Electronic gadgets and devices', 1, 'active'),
('Books & Media', 'books-media', 'Physical and digital books', 2, 'active'),
('Software', 'software', 'Software applications and tools', 3, 'active'),
('Hardware', 'hardware', 'Computer hardware components', 4, 'active'),
('Templates', 'templates', 'Website and design templates', 5, 'active'),
('Online Courses', 'online-courses', 'Digital learning courses', 6, 'active'),
('Web Development', 'web-development', 'Web development projects', 7, 'active'),
('Mobile Apps', 'mobile-apps', 'Mobile application projects', 8, 'active'),
('Design', 'design', 'Design and creative projects', 9, 'active');

-- Insert default admin user (password: Admin@123)
-- Change this password immediately after installation
INSERT INTO `users` (`name`, `email`, `password`, `role`, `status`, `email_verified`) VALUES
('Administrator', 'admin@starkmets.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', TRUE);

-- Insert default site settings
INSERT INTO `site_settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`, `description`) VALUES
('site_name', 'StarkMets', 'text', 'general', 'Website name'),
('site_email', 'support@starkmets.com', 'text', 'general', 'Default email address'),
('site_phone', '+1 234 567 8900', 'text', 'general', 'Contact phone number'),
('site_address', '123 Business Street, City, Country', 'textarea', 'general', 'Business address'),
('currency', 'USD', 'text', 'general', 'Default currency'),
('currency_symbol', '$', 'text', 'general', 'Currency symbol'),
('tax_rate', '18', 'number', 'tax', 'Tax rate in percentage'),
('shipping_cost', '5.99', 'number', 'shipping', 'Standard shipping cost'),
('free_shipping_min', '50', 'number', 'shipping', 'Minimum order for free shipping'),
('maintenance_mode', '0', 'boolean', 'general', 'Enable maintenance mode'),
('enable_registration', '1', 'boolean', 'general', 'Enable user registration'),
('enable_ratings', '1', 'boolean', 'general', 'Enable product ratings'),
('rating_approval', '1', 'boolean', 'ratings', 'Require admin approval for ratings'),
('max_rating_images', '3', 'number', 'ratings', 'Maximum images per rating'),
('razorpay_key_id', '', 'text', 'payment', 'Razorpay Key ID'),
('razorpay_key_secret', '', 'text', 'payment', 'Razorpay Key Secret'),
('smtp_host', '', 'text', 'email', 'SMTP Host'),
('smtp_port', '587', 'number', 'email', 'SMTP Port'),
('smtp_user', '', 'text', 'email', 'SMTP Username'),
('smtp_pass', '', 'text', 'email', 'SMTP Password');

-- Insert default email templates
INSERT INTO `email_templates` (`template_key`, `name`, `subject`, `content`, `variables`) VALUES
('user_registration', 'User Registration', 'Welcome to {site_name}!', '<p>Dear {user_name},</p><p>Thank you for registering at {site_name}. Your account has been created successfully.</p><p>You can now login and start shopping.</p><p><a href="{login_url}">Click here to login</a></p><p>Best regards,<br>{site_name} Team</p>', '["site_name","user_name","login_url"]'),
('order_confirmation', 'Order Confirmation', 'Order #{order_number} Confirmed', '<p>Dear {customer_name},</p><p>Thank you for your order! Your order has been received and is being processed.</p><p><strong>Order Details:</strong></p><p>Order Number: {order_number}<br>Order Date: {order_date}<br>Total Amount: {order_total}</p><p>You can track your order from your account.</p><p><a href="{order_url}">View Order Details</a></p><p>Best regards,<br>{site_name} Team</p>', '["site_name","customer_name","order_number","order_date","order_total","order_url"]'),
('rating_approved', 'Rating Approved', 'Your rating has been approved', '<p>Dear {user_name},</p><p>Your rating for {product_name} has been approved and published on our website.</p><p>Thank you for sharing your feedback!</p><p><a href="{product_url}">View Product</a></p><p>Best regards,<br>{site_name} Team</p>', '["site_name","user_name","product_name","product_url"]'),
('rating_reported', 'Rating Reported', 'A rating has been reported', '<p>A rating has been reported and requires your attention.</p><p><strong>Rating Details:</strong></p><p>Product: {product_name}<br>User: {user_name}<br>Rating: {rating}/5<br>Reason: {report_reason}</p><p><a href="{admin_rating_url}">Review Reported Rating</a></p>', '["product_name","user_name","rating","report_reason","admin_rating_url"]');

-- Create stored procedures for statistics
DELIMITER $$

-- Procedure to get product rating summary
CREATE PROCEDURE `GetProductRatingSummary`(IN product_id INT)
BEGIN
    SELECT 
        COUNT(*) as total_ratings,
        AVG(rating) as average_rating,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
    FROM product_ratings
    WHERE product_id = product_id AND status = 'approved';
END$$

-- Procedure to update product rating cache
CREATE PROCEDURE `UpdateProductRatingCache`(IN product_id INT)
BEGIN
    DECLARE avg_rating DECIMAL(3,2);
    DECLARE rating_count INT;
    
    SELECT AVG(rating), COUNT(*)
    INTO avg_rating, rating_count
    FROM product_ratings
    WHERE product_id = product_id AND status = 'approved';
    
    -- Note: In a real implementation, you might want to store this in a cache table
    SELECT avg_rating as average_rating, rating_count as total_ratings;
END$$

-- Procedure to get user's rating activity
CREATE PROCEDURE `GetUserRatingActivity`(IN user_id INT)
BEGIN
    SELECT 
        COUNT(*) as total_ratings,
        AVG(rating) as average_given,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count
    FROM product_ratings
    WHERE user_id = user_id;
END$$

DELIMITER ;

-- Create triggers

-- Trigger to update product sold count
DELIMITER $$
CREATE TRIGGER `UpdateProductSoldCount` 
AFTER INSERT ON `order_items`
FOR EACH ROW
BEGIN
    UPDATE products 
    SET sold_count = sold_count + NEW.quantity,
        stock_quantity = stock_quantity - NEW.quantity
    WHERE id = NEW.product_id;
END$$
DELIMITER ;

-- Trigger to update user total spent
DELIMITER $$
CREATE TRIGGER `UpdateUserTotalSpent`
AFTER UPDATE ON `orders`
FOR EACH ROW
BEGIN
    IF NEW.status = 'delivered' AND OLD.status != 'delivered' AND NEW.user_id IS NOT NULL THEN
        UPDATE users 
        SET total_spent = total_spent + NEW.total
        WHERE id = NEW.user_id;
    END IF;
END$$
DELIMITER ;

-- Trigger to prevent duplicate ratings
DELIMITER $$
CREATE TRIGGER `PreventDuplicateRating`
BEFORE INSERT ON `product_ratings`
FOR EACH ROW
BEGIN
    DECLARE existing_count INT;
    
    SELECT COUNT(*) INTO existing_count
    FROM product_ratings
    WHERE user_id = NEW.user_id AND product_id = NEW.product_id;
    
    IF existing_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'User has already rated this product';
    END IF;
END$$
DELIMITER ;

-- Trigger to check rating is from actual buyer
DELIMITER $$
CREATE TRIGGER `VerifyRatingPurchase`
BEFORE INSERT ON `product_ratings`
FOR EACH ROW
BEGIN
    DECLARE purchase_count INT;
    
    -- Check if user has purchased this product
    SELECT COUNT(*) INTO purchase_count
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    WHERE o.user_id = NEW.user_id 
      AND oi.product_id = NEW.product_id
      AND o.status = 'delivered'
      AND o.payment_status = 'completed';
    
    IF purchase_count = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'User must purchase the product before rating';
    END IF;
END$$
DELIMITER ;

-- Create indexes for better performance
CREATE INDEX `idx_products_search` ON `products` (`name`, `description`(255), `tags`(255));
CREATE INDEX `idx_orders_date_status` ON `orders` (`created_at`, `status`);
CREATE INDEX `idx_ratings_product_status` ON `product_ratings` (`product_id`, `status`, `created_at`);
CREATE INDEX `idx_users_email_verified` ON `users` (`email`, `status`, `email_verified`);
CREATE FULLTEXT INDEX `idx_products_fulltext` ON `products` (`name`, `description`, `tags`);

-- Create views for reporting

-- View for product ratings with user details
CREATE VIEW `product_rating_details` AS
SELECT 
    pr.*,
    p.name as product_name,
    p.image as product_image,
    u.name as user_name,
    u.profile_pic as user_profile,
    o.order_number
FROM product_ratings pr
JOIN products p ON pr.product_id = p.id
JOIN users u ON pr.user_id = u.id
LEFT JOIN orders o ON pr.order_id = o.id;

-- View for daily sales report
CREATE VIEW `daily_sales_report` AS
SELECT 
    DATE(created_at) as sale_date,
    COUNT(*) as total_orders,
    SUM(total) as total_sales,
    AVG(total) as average_order_value
FROM orders
WHERE status NOT IN ('cancelled', 'refunded')
GROUP BY DATE(created_at);

-- View for product performance
CREATE VIEW `product_performance` AS
SELECT 
    p.id,
    p.name,
    p.sku,
    p.price,
    p.sold_count,
    p.view_count,
    COALESCE(AVG(pr.rating), 0) as average_rating,
    COUNT(pr.id) as total_ratings,
    SUM(CASE WHEN pr.rating >= 4 THEN 1 ELSE 0 END) as positive_ratings
FROM products p
LEFT JOIN product_ratings pr ON p.id = pr.product_id AND pr.status = 'approved'
GROUP BY p.id;

-- Add comments to tables
ALTER TABLE `users` COMMENT = 'Website users and administrators';
ALTER TABLE `products` COMMENT = 'Products, digital items, and projects';
ALTER TABLE `product_ratings` COMMENT = 'Product ratings and reviews system';
ALTER TABLE `orders` COMMENT = 'Customer orders and transactions';
ALTER TABLE `site_settings` COMMENT = 'Dynamic site configuration settings';

-- End of database schema

-- Database user creation (run separately)
/*
CREATE USER 'starkmets_user'@'localhost' IDENTIFIED BY 'SecurePass123!';
GRANT ALL PRIVILEGES ON starkmets_db.* TO 'starkmets_user'@'localhost';
FLUSH PRIVILEGES;
*/