<?php
// starkmets/includes/auth.php
// Authentication functions

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check if user is admin
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'admin';
}

// Check if user is seller
function isSeller() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'seller';
}

// Get current user ID
function getUserId() {
    return $_SESSION['user_id'] ?? 0;
}

// Get current user role
function getUserRole() {
    return $_SESSION['user_role'] ?? 'guest';
}

// Get current user name
function getUserName() {
    return $_SESSION['user_name'] ?? 'Guest';
}

// Get current user email
function getUserEmail() {
    return $_SESSION['user_email'] ?? '';
}

// Require login
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        redirect('../user/login.php', 'Please login to continue', 'warning');
    }
}

// Require admin
function requireAdmin() {
    requireLogin();
    
    if (!isAdmin()) {
        redirect('../index.php', 'Access denied', 'error');
    }
}

// Require seller
function requireSeller() {
    requireLogin();
    
    if (!isSeller() && !isAdmin()) {
        redirect('../index.php', 'Access denied', 'error');
    }
}

// Login user
function loginUser($user_id, $name, $email, $role = 'user') {
    $_SESSION['user_id'] = $user_id;
    $_SESSION['user_name'] = $name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_role'] = $role;
    $_SESSION['logged_in'] = true;
    $_SESSION['login_time'] = time();
}

// Logout user
function logoutUser() {
    // Clear all session data
    $_SESSION = array();
    
    // Destroy session
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
}

// Check if user has purchased product
function hasPurchasedProduct($user_id, $product_id) {
    global $conn;
    
    $query = "
        SELECT COUNT(*) 
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? 
          AND oi.product_id = ?
          AND o.status = 'delivered'
          AND o.payment_status = 'completed'
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $user_id, $product_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count > 0;
}

// Check if user can rate product
function canRateProduct($user_id, $product_id) {
    // Check if already rated
    global $conn;
    
    $check_query = "SELECT id FROM product_ratings WHERE user_id = ? AND product_id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("ii", $user_id, $product_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    $has_rated = $check_stmt->num_rows > 0;
    $check_stmt->close();
    
    if ($has_rated) {
        return false;
    }
    
    // Check if purchased
    return hasPurchasedProduct($user_id, $product_id);
}

// Get user permissions
function getUserPermissions() {
    $role = getUserRole();
    
    $permissions = [
        'view_dashboard' => true,
        'purchase_products' => true,
        'rate_products' => true,
        'view_orders' => true,
        'manage_wishlist' => true,
    ];
    
    if ($role == 'admin') {
        $permissions['manage_products'] = true;
        $permissions['manage_orders'] = true;
        $permissions['manage_users'] = true;
        $permissions['manage_settings'] = true;
        $permissions['view_reports'] = true;
    }
    
    if ($role == 'seller' || $role == 'admin') {
        $permissions['add_products'] = true;
        $permissions['manage_own_products'] = true;
        $permissions['view_sales'] = true;
    }
    
    return $permissions;
}

// Check permission
function hasPermission($permission) {
    $permissions = getUserPermissions();
    return isset($permissions[$permission]) && $permissions[$permission];
}

// Update user profile
function updateUserProfile($user_id, $data) {
    global $conn;
    
    $fields = [];
    $values = [];
    $types = '';
    
    $allowed_fields = ['name', 'phone', 'address', 'city', 'state', 'country', 'zip_code', 'profile_pic'];
    
    foreach ($data as $key => $value) {
        if (in_array($key, $allowed_fields)) {
            $fields[] = "$key = ?";
            $values[] = $value;
            $types .= 's';
        }
    }
    
    if (empty($fields)) {
        return false;
    }
    
    $values[] = $user_id;
    $types .= 'i';
    
    $query = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$values);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($result && isset($data['name'])) {
        $_SESSION['user_name'] = $data['name'];
    }
    
    return $result;
}

// Change password
function changePassword($user_id, $current_password, $new_password) {
    global $conn;
    
    // Get current password hash
    $query = "SELECT password FROM users WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($current_hash);
    $stmt->fetch();
    $stmt->close();
    
    // Verify current password
    if (!password_verify($current_password . PEPPER_KEY, $current_hash)) {
        return false;
    }
    
    // Hash new password
    $new_hash = password_hash($new_password . PEPPER_KEY, PASSWORD_DEFAULT);
    
    // Update password
    $update_query = "UPDATE users SET password = ? WHERE id = ?";
    $update_stmt = $conn->prepare($update_query);
    $update_stmt->bind_param("si", $new_hash, $user_id);
    $result = $update_stmt->execute();
    $update_stmt->close();
    
    return $result;
}

// Get user stats
function getUserStats($user_id) {
    global $conn;
    
    $stats = [
        'order_count' => 0,
        'total_spent' => 0,
        'wishlist_count' => 0,
        'rating_count' => 0,
    ];
    
    // Order count and total spent
    $order_query = "SELECT COUNT(*), COALESCE(SUM(total), 0) FROM orders WHERE user_id = ? AND status != 'cancelled'";
    $order_stmt = $conn->prepare($order_query);
    $order_stmt->bind_param("i", $user_id);
    $order_stmt->execute();
    $order_stmt->bind_result($stats['order_count'], $stats['total_spent']);
    $order_stmt->fetch();
    $order_stmt->close();
    
    // Wishlist count
    $wishlist_query = "SELECT COUNT(*) FROM wishlist WHERE user_id = ?";
    $wishlist_stmt = $conn->prepare($wishlist_query);
    $wishlist_stmt->bind_param("i", $user_id);
    $wishlist_stmt->execute();
    $wishlist_stmt->bind_result($stats['wishlist_count']);
    $wishlist_stmt->fetch();
    $wishlist_stmt->close();
    
    // Rating count
    $rating_query = "SELECT COUNT(*) FROM product_ratings WHERE user_id = ?";
    $rating_stmt = $conn->prepare($rating_query);
    $rating_stmt->bind_param("i", $user_id);
    $rating_stmt->execute();
    $rating_stmt->bind_result($stats['rating_count']);
    $rating_stmt->fetch();
    $rating_stmt->close();
    
    return $stats;
}
?>