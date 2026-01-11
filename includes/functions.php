<?php
// starkmets/includes/functions.php
// General utility functions

// Sanitize input data
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Generate random string
function generateRandomString($length = 10) {
    return bin2hex(random_bytes($length));
}

// Format price
function formatPrice($amount) {
    return CURRENCY_SYMBOL . number_format($amount, DECIMAL_PLACES, DECIMAL_SEPARATOR, THOUSAND_SEPARATOR);
}

// Calculate discounted price
function calculateDiscount($price, $discount) {
    return $price - ($price * $discount / 100);
}

// Get current URL
function currentUrl() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    return $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

// Redirect with message
function redirect($url, $message = '', $type = 'success') {
    if ($message) {
        $_SESSION['message'] = $message;
        $_SESSION['message_type'] = $type;
    }
    header("Location: $url");
    exit;
}

// Log activity
function logActivity($user_id, $action, $description, $details = '') {
    global $conn;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $query = "INSERT INTO activity_logs (user_id, action, description, details, ip_address, user_agent) 
              VALUES (?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("isssss", $user_id, $action, $description, $details, $ip, $user_agent);
    $stmt->execute();
    $stmt->close();
}

// Send email
function sendEmail($to, $subject, $body, $is_html = true) {
    // This is a basic implementation. In production, use PHPMailer or similar.
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: " . ($is_html ? "text/html" : "text/plain") . "; charset=UTF-8\r\n";
    $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n";
    $headers .= "Reply-To: " . SMTP_FROM_EMAIL . "\r\n";
    
    return mail($to, $subject, $body, $headers);
}

// Get user by ID
function getUserById($id) {
    global $conn;
    
    $query = "SELECT * FROM users WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    
    return $user;
}

// Get product by ID
function getProductById($id) {
    global $conn;
    
    $query = "SELECT p.*, c.name as category_name FROM products p 
              LEFT JOIN categories c ON p.category_id = c.id 
              WHERE p.id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    
    return $product;
}

// Check if product is in stock
function isInStock($product_id, $quantity = 1) {
    global $conn;
    
    $query = "SELECT stock_quantity FROM products WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $stmt->bind_result($stock);
    $stmt->fetch();
    $stmt->close();
    
    return $stock >= $quantity;
}

// Get cart count
function getCartCount() {
    if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        return count($_SESSION['cart']);
    }
    return 0;
}

// Get cart total
function getCartTotal() {
    $total = 0;
    
    if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        global $conn;
        
        foreach ($_SESSION['cart'] as $product_id => $item) {
            $query = "SELECT price FROM products WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $stmt->bind_result($price);
            $stmt->fetch();
            $stmt->close();
            
            $total += $price * $item['quantity'];
        }
    }
    
    return $total;
}

// Get wishlist count
function getWishlistCount($user_id = null) {
    global $conn;
    
    if (!$user_id && isset($_SESSION['user_id'])) {
        $user_id = $_SESSION['user_id'];
    }
    
    if (!$user_id) return 0;
    
    $query = "SELECT COUNT(*) FROM wishlist WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count;
}

// Get order count
function getOrderCount($user_id = null) {
    global $conn;
    
    if (!$user_id && isset($_SESSION['user_id'])) {
        $user_id = $_SESSION['user_id'];
    }
    
    if (!$user_id) return 0;
    
    $query = "SELECT COUNT(*) FROM orders WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count;
}

// Generate order number
function generateOrderNumber() {
    return 'ORD' . date('Ymd') . strtoupper(substr(uniqid(), -6));
}

// Validate email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate phone
function isValidPhone($phone) {
    return preg_match('/^[0-9\-\+\s\(\)]{10,20}$/', $phone);
}

// Get file extension
function getFileExtension($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

// Format date
function formatDate($date, $format = 'F j, Y') {
    return date($format, strtotime($date));
}

// Get site setting
function getSetting($key, $default = '') {
    global $conn;
    
    $query = "SELECT setting_value FROM site_settings WHERE setting_key = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $stmt->bind_result($value);
    $stmt->fetch();
    $stmt->close();
    
    return $value ?: $default;
}

// Update site setting
function updateSetting($key, $value) {
    global $conn;
    
    $query = "UPDATE site_settings SET setting_value = ? WHERE setting_key = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $value, $key);
    $result = $stmt->execute();
    $stmt->close();
    
    return $result;
}

// Check if file is image
function isImage($file) {
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $type = mime_content_type($file);
    return in_array($type, $allowed);
}

// Upload file
function uploadFile($file, $target_dir, $allowed_types = [], $max_size = 5242880) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Upload error'];
    }
    
    if ($file['size'] > $max_size) {
        return ['success' => false, 'error' => 'File too large'];
    }
    
    $ext = getFileExtension($file['name']);
    if (!empty($allowed_types) && !in_array($ext, $allowed_types)) {
        return ['success' => false, 'error' => 'Invalid file type'];
    }
    
    $filename = uniqid() . '.' . $ext;
    $target_path = $target_dir . $filename;
    
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }
    
    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        return ['success' => true, 'filename' => $filename, 'path' => $target_path];
    }
    
    return ['success' => false, 'error' => 'Upload failed'];
}

// Get pagination links
function getPagination($total_items, $per_page, $current_page, $url) {
    $total_pages = ceil($total_items / $per_page);
    
    if ($total_pages <= 1) return '';
    
    $pagination = '<nav><ul class="pagination">';
    
    // Previous link
    if ($current_page > 1) {
        $pagination .= '<li class="page-item">
            <a class="page-link" href="' . $url . '&page=' . ($current_page - 1) . '">Previous</a>
        </li>';
    }
    
    // Page links
    $start = max(1, $current_page - 2);
    $end = min($total_pages, $current_page + 2);
    
    for ($i = $start; $i <= $end; $i++) {
        $active = $i == $current_page ? ' active' : '';
        $pagination .= '<li class="page-item' . $active . '">
            <a class="page-link" href="' . $url . '&page=' . $i . '">' . $i . '</a>
        </li>';
    }
    
    // Next link
    if ($current_page < $total_pages) {
        $pagination .= '<li class="page-item">
            <a class="page-link" href="' . $url . '&page=' . ($current_page + 1) . '">Next</a>
        </li>';
    }
    
    $pagination .= '</ul></nav>';
    return $pagination;
}
?>