<?php
// starkmets/products/add-rating.php
// Handle adding/editing product ratings

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Only logged-in users can rate
if (!is_logged_in()) {
    $_SESSION['message'] = 'Please login to rate products';
    $_SESSION['message_type'] = 'error';
    header('Location: ../user/login.php?redirect=' . urlencode($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validate CSRF token
if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
    $_SESSION['message'] = 'Invalid security token';
    $_SESSION['message_type'] = 'error';
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}

// Get and validate input
$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
$rating = isset($_POST['rating']) ? intval($_POST['rating']) : 0;
$review = isset($_POST['review']) ? sanitize($_POST['review']) : '';
$user_id = $_SESSION['user_id'];

// Validate required fields
if ($product_id <= 0) {
    $_SESSION['message'] = 'Invalid product';
    $_SESSION['message_type'] = 'error';
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}

if ($rating < 1 || $rating > 5) {
    $_SESSION['message'] = 'Please select a rating between 1 and 5 stars';
    $_SESSION['message_type'] = 'error';
    header('Location: view.php?id=' . $product_id);
    exit;
}

if (empty($review) || strlen($review) < 10) {
    $_SESSION['message'] = 'Review must be at least 10 characters long';
    $_SESSION['message_type'] = 'error';
    header('Location: view.php?id=' . $product_id);
    exit;
}

if (strlen($review) > 1000) {
    $_SESSION['message'] = 'Review cannot exceed 1000 characters';
    $_SESSION['message_type'] = 'error';
    header('Location: view.php?id=' . $product_id);
    exit;
}

// Check if product exists and is active
$product_check = $conn->prepare("
    SELECT id, name, product_type 
    FROM products 
    WHERE id = ? AND status = 'active'
");
$product_check->bind_param("i", $product_id);
$product_check->execute();
$product_result = $product_check->get_result();

if ($product_result->num_rows === 0) {
    $product_check->close();
    $_SESSION['message'] = 'Product not found or unavailable';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product = $product_result->fetch_assoc();
$product_check->close();

// Check if user has purchased this product (for physical/digital products)
if ($product['product_type'] != 'project') {
    $purchase_check = $conn->prepare("
        SELECT COUNT(*) as purchase_count
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? 
          AND oi.product_id = ?
          AND o.status = 'delivered'
          AND o.payment_status = 'completed'
        LIMIT 1
    ");
    $purchase_check->bind_param("ii", $user_id, $product_id);
    $purchase_check->execute();
    $purchase_check->bind_result($purchase_count);
    $purchase_check->fetch();
    $purchase_check->close();
    
    if ($purchase_count === 0) {
        $_SESSION['message'] = 'You must purchase this product before rating it';
        $_SESSION['message_type'] = 'error';
        header('Location: view.php?id=' . $product_id);
        exit;
    }
}

// Check if user has already rated this product
$existing_check = $conn->prepare("
    SELECT id, status 
    FROM product_ratings 
    WHERE user_id = ? AND product_id = ?
    LIMIT 1
");
$existing_check->bind_param("ii", $user_id, $product_id);
$existing_check->execute();
$existing_result = $existing_check->get_result();

$is_update = false;
$existing_id = 0;

if ($existing_result->num_rows > 0) {
    $existing = $existing_result->fetch_assoc();
    $existing_id = $existing['id'];
    
    // Check if rating can be updated
    if ($existing['status'] == 'approved') {
        $_SESSION['message'] = 'You have already submitted a review for this product';
        $_SESSION['message_type'] = 'error';
        $existing_check->close();
        header('Location: view.php?id=' . $product_id);
        exit;
    }
    
    $is_update = true;
}

$existing_check->close();

// Handle image uploads
$uploaded_images = [];
$max_images = 3; // From site settings
$allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_size = 5 * 1024 * 1024; // 5MB

if (isset($_FILES['review_images']) && ENABLE_RATINGS) {
    $images = $_FILES['review_images'];
    
    // Create upload directory if it doesn't exist
    $upload_dir = '../assets/uploads/ratings/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Process each uploaded file
    for ($i = 0; $i < count($images['name']); $i++) {
        if ($images['error'][$i] === UPLOAD_ERR_OK) {
            // Check file count limit
            if (count($uploaded_images) >= $max_images) {
                break;
            }
            
            $file_name = $images['name'][$i];
            $file_tmp = $images['tmp_name'][$i];
            $file_size = $images['size'][$i];
            $file_type = mime_content_type($file_tmp);
            
            // Validate file
            if (!in_array($file_type, $allowed_types)) {
                $_SESSION['message'] = 'Only JPG, PNG, GIF, and WebP images are allowed';
                $_SESSION['message_type'] = 'error';
                continue;
            }
            
            if ($file_size > $max_size) {
                $_SESSION['message'] = 'Image size must be less than 5MB';
                $_SESSION['message_type'] = 'error';
                continue;
            }
            
            // Generate unique filename
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $new_filename = 'rating_' . time() . '_' . uniqid() . '.' . $file_ext;
            $destination = $upload_dir . $new_filename;
            
            // Move uploaded file
            if (move_uploaded_file($file_tmp, $destination)) {
                $uploaded_images[] = $new_filename;
            }
        }
    }
}

// Convert images array to JSON for storage
$images_json = !empty($uploaded_images) ? json_encode($uploaded_images) : null;

// Get user's order for this product (for verification)
$order_check = $conn->prepare("
    SELECT o.id 
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ? AND oi.product_id = ?
    ORDER BY o.created_at DESC
    LIMIT 1
");
$order_check->bind_param("ii", $user_id, $product_id);
$order_check->execute();
$order_check->bind_result($order_id);
$order_check->fetch();
$order_check->close();

// Determine rating status (pending approval or auto-approve)
$rating_status = RATING_PENDING; // Default to pending approval

// Auto-approve conditions (modify as needed)
$auto_approve = false;
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'admin') {
    $auto_approve = true;
}

// For now, all ratings go through approval
if ($auto_approve) {
    $rating_status = RATING_APPROVED;
}

// Insert or update rating
if ($is_update) {
    // Update existing rating
    $update_query = "
        UPDATE product_ratings 
        SET rating = ?, review = ?, images = ?, status = ?, updated_at = NOW()
        WHERE id = ?
    ";
    
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("isssi", $rating, $review, $images_json, $rating_status, $existing_id);
} else {
    // Insert new rating
    $insert_query = "
        INSERT INTO product_ratings 
        (product_id, user_id, order_id, rating, review, images, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ";
    
    $stmt = $conn->prepare($insert_query);
    $stmt->bind_param("iiissss", $product_id, $user_id, $order_id, $rating, $review, $images_json, $rating_status);
}

// Execute query
if ($stmt->execute()) {
    $rating_id = $is_update ? $existing_id : $stmt->insert_id;
    
    // Log activity
    log_activity($user_id, $is_update ? 'update_rating' : 'add_rating', 
        $is_update ? 'Updated product rating' : 'Added product rating', 
        "Rating ID: $rating_id, Product: {$product['name']}");
    
    // Send notification to admin if pending approval
    if ($rating_status == RATING_PENDING) {
        // Get admin users
        $admin_query = "SELECT id, email, name FROM users WHERE role = 'admin' AND status = 'active'";
        $admin_result = $conn->query($admin_query);
        
        while ($admin = $admin_result->fetch_assoc()) {
            // Create notification
            $notif_query = "
                INSERT INTO notifications (user_id, title, message, type, related_id, related_type)
                VALUES (?, 'New Rating Pending Approval', 'A new rating for \"{$product['name']}\" requires your approval', 'rating', ?, 'product_rating')
            ";
            $notif_stmt = $conn->prepare($notif_query);
            $notif_stmt->bind_param("ii", $admin['id'], $rating_id);
            $notif_stmt->execute();
            $notif_stmt->close();
            
            // Send email notification (optional)
            // send_email_notification($admin['email'], 'New Rating Pending', $email_content);
        }
        $admin_result->close();
    }
    
    // Success message
    if ($rating_status == RATING_APPROVED) {
        $_SESSION['message'] = $is_update ? 'Review updated successfully!' : 'Thank you for your review! It has been published.';
    } else {
        $_SESSION['message'] = 'Thank you for your review! It will be visible after approval.';
    }
    $_SESSION['message_type'] = 'success';
    
} else {
    $_SESSION['message'] = 'Error saving your review. Please try again.';
    $_SESSION['message_type'] = 'error';
    error_log("Rating save error: " . $stmt->error);
}

$stmt->close();

// Redirect back to product page
header('Location: view.php?id=' . $product_id . '#reviews');
exit;