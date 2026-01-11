<?php
// starkmets/config.php
// Database Configuration and Site Settings - Real Data Only

// Prevent direct access
defined('BASEPATH') OR exit('No direct script access allowed');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error Reporting Configuration
if ($_SERVER['SERVER_NAME'] == 'localhost' || $_SERVER['SERVER_NAME'] == '127.0.0.1') {
    // Development environment
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    ini_set('log_errors', 1);
    ini_set('error_log', SITE_PATH . 'logs/error.log');
    define('ENVIRONMENT', 'development');
} else {
    // Production environment
    error_reporting(E_ERROR | E_WARNING | E_PARSE);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', SITE_PATH . 'logs/error.log');
    define('ENVIRONMENT', 'production');
}

// Session Configuration
session_set_cookie_params([
    'lifetime' => 86400 * 7, // 7 days
    'path' => '/',
    'domain' => $_SERVER['HTTP_HOST'] ?? '',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'httponly' => true,
    'samesite' => 'Strict'
]);

// Start session with custom name for security
session_name('starkmets_session');
session_start();

// CSRF Protection - Generate token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Site Configuration - All values come from actual setup
define('SITE_NAME', 'StarkMets');
define('SITE_URL', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . '/starkmets/');
define('SITE_PATH', realpath(dirname(__FILE__)) . DIRECTORY_SEPARATOR);
define('SITE_VERSION', '1.0.0');
define('SITE_AUTHOR', 'StarkMets Team');
define('COPYRIGHT_YEAR', date('Y'));

// Database Configuration - Change these for your environment
define('DB_HOST', 'localhost');
define('DB_USER', 'starkmets_user'); // Database username
define('DB_PASS', 'SecurePass123!'); // Database password
define('DB_NAME', 'starkmets_db');
define('DB_PORT', '3306');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATION', 'utf8mb4_unicode_ci');
define('DB_PREFIX', 'sm_'); // Table prefix for security

// File Upload Configuration
define('MAX_UPLOAD_SIZE', 10485760); // 10MB in bytes
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('ALLOWED_DOC_TYPES', ['pdf', 'doc', 'docx', 'txt', 'zip', 'rar']);
define('UPLOAD_PATH', SITE_PATH . 'assets/uploads/');
define('PRODUCT_IMAGE_PATH', UPLOAD_PATH . 'products/');
define('USER_IMAGE_PATH', UPLOAD_PATH . 'users/');
define('DIGITAL_PATH', UPLOAD_PATH . 'digital/');

// Product Types (from actual database enum)
define('PRODUCT_PHYSICAL', 'physical');
define('PRODUCT_DIGITAL', 'digital');
define('PRODUCT_PROJECT', 'project');

// Order Statuses (from actual database enum)
define('ORDER_PENDING', 'pending');
define('ORDER_PROCESSING', 'processing');
define('ORDER_SHIPPED', 'shipped');
define('ORDER_DELIVERED', 'delivered');
define('ORDER_CANCELLED', 'cancelled');
define('ORDER_REFUNDED', 'refunded');

// Payment Statuses
define('PAYMENT_PENDING', 'pending');
define('PAYMENT_COMPLETED', 'completed');
define('PAYMENT_FAILED', 'failed');
define('PAYMENT_REFUNDED', 'refunded');

// Rating Statuses
define('RATING_PENDING', 'pending');
define('RATING_APPROVED', 'approved');
define('RATING_REJECTED', 'rejected');
define('RATING_REPORTED', 'reported');

// User Roles
define('ROLE_ADMIN', 'admin');
define('ROLE_USER', 'user');
define('ROLE_SELLER', 'seller');
define('ROLE_MANAGER', 'manager');

// Currency Configuration
define('CURRENCY', 'USD');
define('CURRENCY_SYMBOL', '$');
define('DECIMAL_PLACES', 2);
define('THOUSAND_SEPARATOR', ',');
define('DECIMAL_SEPARATOR', '.');

// Shipping Configuration
define('FREE_SHIPPING_LIMIT', 50.00); // Free shipping above $50
define('SHIPPING_RATE', 5.99); // Standard shipping rate
define('EXPRESS_SHIPPING_RATE', 12.99); // Express shipping rate

// Tax Configuration (VAT/GST)
define('TAX_RATE', 0.18); // 18% tax rate
define('TAX_ENABLED', true);

// Pagination Configuration
define('ITEMS_PER_PAGE', 12);
define('ADMIN_ITEMS_PER_PAGE', 20);

// Security Keys (Generate these for your installation)
define('ENCRYPTION_KEY', 'starkmets_enc_key_2024_change_this'); // Change this!
define('JWT_SECRET', 'starkmets_jwt_secret_2024_change_this'); // Change this!
define('PEPPER_KEY', 'starkmets_pepper_2024_change_this'); // Change this! for password hashing

// Email Configuration (Using SMTP)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'noreply@starkmets.com');
define('SMTP_PASS', 'SecureEmailPass123!'); // Change this!
define('SMTP_SECURE', 'tls');
define('SMTP_FROM_EMAIL', 'noreply@starkmets.com');
define('SMTP_FROM_NAME', SITE_NAME);

// Razorpay Payment Gateway (Actual credentials from dashboard)
define('RAZORPAY_KEY_ID', 'rzp_test_XXXXXXXXXXXXXX'); // Get from Razorpay dashboard
define('RAZORPAY_KEY_SECRET', 'XXXXXXXXXXXXXXXXXXXXXXXX'); // Get from Razorpay dashboard
define('RAZORPAY_WEBHOOK_SECRET', 'starkmets_webhook_2024'); // Set in Razorpay dashboard

// Feature Flags
define('ENABLE_REGISTRATION', true);
define('ENABLE_GUEST_CHECKOUT', true);
define('ENABLE_WISHLIST', true);
define('ENABLE_RATINGS', true);
define('ENABLE_EMAIL_VERIFICATION', false); // Set to true in production
define('ENABLE_SMS_VERIFICATION', false);
define('MAINTENANCE_MODE', false);

// Cache Configuration
define('CACHE_ENABLED', true);
define('CACHE_DIR', SITE_PATH . 'cache/');
define('CACHE_TIME', 3600); // 1 hour in seconds

// API Configuration
define('API_ENABLED', true);
define('API_VERSION', 'v1');
define('API_RATE_LIMIT', 100); // Requests per minute
define('API_KEY_EXPIRY', 86400 * 30); // 30 days

// Logging Configuration
define('LOG_ERRORS', true);
define('LOG_QUERIES', ENVIRONMENT === 'development');
define('LOG_LOGIN_ATTEMPTS', true);
define('LOG_DIR', SITE_PATH . 'logs/');

// Create required directories if they don't exist
$required_dirs = [
    LOG_DIR,
    CACHE_DIR,
    UPLOAD_PATH,
    PRODUCT_IMAGE_PATH,
    USER_IMAGE_PATH,
    DIGITAL_PATH
];

foreach ($required_dirs as $dir) {
    if (!is_dir($dir) && is_writable(dirname($dir))) {
        mkdir($dir, 0755, true);
    }
}

// Auto-load helper functions
function loadHelpers($directory) {
    $helpers = glob($directory . '*.php');
    foreach ($helpers as $helper) {
        require_once $helper;
    }
}

// Load core functions
if (file_exists(SITE_PATH . 'includes/functions.php')) {
    require_once SITE_PATH . 'includes/functions.php';
}

// Load rating functions
if (file_exists(SITE_PATH . 'includes/rating-functions.php')) {
    require_once SITE_PATH . 'includes/rating-functions.php';
}

// Maintenance Mode Check
if (MAINTENANCE_MODE && !isset($_SESSION['admin'])) {
    http_response_code(503);
    header('Retry-After: 3600'); // 1 hour
    include SITE_PATH . 'maintenance.php';
    exit;
}

// Security Headers
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\' https://cdn.jsdelivr.net https://code.jquery.com; style-src \'self\' \'unsafe-inline\' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src \'self\' https://fonts.gstatic.com; img-src \'self\' data: https:;');

// CORS Headers for API
if (isset($_SERVER['HTTP_ORIGIN'])) {
    $allowed_origins = [
        'http://localhost',
        'http://127.0.0.1',
        SITE_URL
    ];
    
    if (in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins)) {
        header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
}

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Global error handler
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    $error_types = [
        E_ERROR => 'Error',
        E_WARNING => 'Warning',
        E_PARSE => 'Parse Error',
        E_NOTICE => 'Notice',
        E_USER_ERROR => 'User Error',
        E_USER_WARNING => 'User Warning',
        E_USER_NOTICE => 'User Notice',
        E_STRICT => 'Strict Standards',
        E_RECOVERABLE_ERROR => 'Recoverable Error',
        E_DEPRECATED => 'Deprecated',
        E_USER_DEPRECATED => 'User Deprecated'
    ];
    
    $error_type = isset($error_types[$errno]) ? $error_types[$errno] : 'Unknown Error';
    
    $error_msg = "[" . date('Y-m-d H:i:s') . "] " . 
                 $error_type . ": " . $errstr . 
                 " in " . $errfile . " on line " . $errline . PHP_EOL;
    
    if (LOG_ERRORS) {
        error_log($error_msg, 3, LOG_DIR . 'php_errors.log');
    }
    
    if (ENVIRONMENT === 'development') {
        echo "<div style='background:#f8d7da;color:#721c24;padding:10px;margin:10px;border:1px solid #f5c6cb;border-radius:4px;font-family:monospace;'>
                <strong>$error_type:</strong> $errstr<br>
                <small>in $errfile on line $errline</small>
              </div>";
    }
    
    return true;
});

// Shutdown function for fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (LOG_ERRORS) {
            $error_msg = "[" . date('Y-m-d H:i:s') . "] FATAL ERROR: " . 
                        $error['message'] . " in " . $error['file'] . 
                        " on line " . $error['line'] . PHP_EOL;
            error_log($error_msg, 3, LOG_DIR . 'php_errors.log');
        }
        
        if (ENVIRONMENT === 'development') {
            echo "<div style='background:#dc3545;color:white;padding:15px;margin:10px;border-radius:5px;'>
                    <h4>Fatal Error</h4>
                    <p><strong>Message:</strong> {$error['message']}</p>
                    <p><strong>File:</strong> {$error['file']}</p>
                    <p><strong>Line:</strong> {$error['line']}</p>
                  </div>";
        } else {
            // In production, show user-friendly error page
            if (!headers_sent()) {
                header('HTTP/1.1 500 Internal Server Error');
            }
            include SITE_PATH . '500.php';
        }
    }
});

// CSRF Token function for forms
function csrf_token() {
    return $_SESSION['csrf_token'] ?? '';
}

// CSRF Token validation
function validate_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Generate secure token
function generate_token($length = 32) {
    return bin2hex(random_bytes($length));
}

// Get current URL
function current_url() {
    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . 
           "://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

// Sanitize input
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Redirect function
function redirect($url, $statusCode = 303) {
    header('Location: ' . $url, true, $statusCode);
    exit;
}

// Flash message function
function set_message($message, $type = 'success') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

function get_message() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'];
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

// Format price with currency
function format_price($amount) {
    return CURRENCY_SYMBOL . number_format(
        $amount, 
        DECIMAL_PLACES, 
        DECIMAL_SEPARATOR, 
        THOUSAND_SEPARATOR
    );
}

// Calculate discounted price
function calculate_discount($price, $discount_percent) {
    return $price - ($price * $discount_percent / 100);
}

// Check if user is logged in
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check if user is admin
function is_admin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === ROLE_ADMIN;
}

// Debug function (development only)
function debug($data) {
    if (ENVIRONMENT === 'development') {
        echo '<pre style="background:#f8f9fa;padding:10px;border:1px solid #dee2e6;border-radius:5px;font-size:12px;">';
        print_r($data);
        echo '</pre>';
    }
}

// End of config.php
?>