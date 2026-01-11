<?php
// Rating and review functions

// Add rating
function add_rating($product_id, $user_id, $rating, $review, $images = [], $order_id = null) {
    global $conn;
    
    // Check if user has already rated this product
    $check = $conn->prepare("SELECT id FROM product_ratings WHERE product_id = ? AND user_id = ?");
    $check->bind_param("ii", $product_id, $user_id);
    $check->execute();
    $check->store_result();
    
    if ($check->num_rows > 0) {
        $check->close();
        return ['success' => false, 'message' => 'You have already rated this product'];
    }
    $check->close();
    
    // Check if user purchased the product (for physical/digital)
    $purchase_check = $conn->prepare("
        SELECT COUNT(*) FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? AND oi.product_id = ?
        AND o.status = 'delivered' AND o.payment_status = 'completed'
    ");
    $purchase_check->bind_param("ii", $user_id, $product_id);
    $purchase_check->execute();
    $purchase_check->bind_result($purchase_count);
    $purchase_check->fetch();
    $purchase_check->close();
    
    if ($purchase_count == 0) {
        return ['success' => false, 'message' => 'You must purchase this product before rating'];
    }
    
    // Prepare images JSON
    $images_json = !empty($images) ? json_encode($images) : null;
    
    // Determine status (pending approval by default)
    $status = RATING_PENDING;
    
    // Insert rating
    $query = "
        INSERT INTO product_ratings (product_id, user_id, order_id, rating, review, images, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiissss", $product_id, $user_id, $order_id, $rating, $review, $images_json, $status);
    
    if ($stmt->execute()) {
        $rating_id = $stmt->insert_id;
        
        // Log activity
        log_activity($user_id, 'add_rating', 'Added product rating', "Rating ID: $rating_id");
        
        // Send notification to admin if pending
        if ($status == RATING_PENDING) {
            notify_admin_new_rating($rating_id);
        }
        
        $stmt->close();
        return ['success' => true, 'rating_id' => $rating_id];
    }
    
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to add rating'];
}

// Update rating
function update_rating($rating_id, $user_id, $rating, $review, $images = [], $delete_images = []) {
    global $conn;
    
    // Verify ownership
    $check = $conn->prepare("SELECT id, images FROM product_ratings WHERE id = ? AND user_id = ?");
    $check->bind_param("ii", $rating_id, $user_id);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows == 0) {
        $check->close();
        return ['success' => false, 'message' => 'Rating not found'];
    }
    
    $current = $result->fetch_assoc();
    $current_images = !empty($current['images']) ? json_decode($current['images'], true) : [];
    
    // Remove deleted images
    if (!empty($delete_images) && !empty($current_images)) {
        $current_images = array_diff($current_images, $delete_images);
        
        // Delete image files
        foreach ($delete_images as $image) {
            $file_path = '../assets/uploads/ratings/' . $image;
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
    }
    
    // Add new images
    if (!empty($images)) {
        $current_images = array_merge($current_images, $images);
    }
    
    // Limit to max images
    $max_images = 3;
    if (count($current_images) > $max_images) {
        $current_images = array_slice($current_images, 0, $max_images);
    }
    
    $images_json = !empty($current_images) ? json_encode($current_images) : null;
    
    // Update rating
    $query = "
        UPDATE product_ratings 
        SET rating = ?, review = ?, images = ?, status = ?, updated_at = NOW()
        WHERE id = ? AND user_id = ?
    ";
    
    // Reset to pending when updated
    $status = RATING_PENDING;
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("isssii", $rating, $review, $images_json, $status, $rating_id, $user_id);
    
    if ($stmt->execute()) {
        // Log activity
        log_activity($user_id, 'update_rating', 'Updated product rating', "Rating ID: $rating_id");
        
        // Notify admin
        notify_admin_new_rating($rating_id);
        
        $stmt->close();
        return ['success' => true];
    }
    
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to update rating'];
}

// Delete rating
function delete_rating($rating_id, $user_id) {
    global $conn;
    
    // Verify ownership (or admin)
    $check = $conn->prepare("SELECT id, images FROM product_ratings WHERE id = ? AND (user_id = ? OR ? IN (SELECT id FROM users WHERE role = 'admin'))");
    $check->bind_param("iii", $rating_id, $user_id, $user_id);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows == 0) {
        $check->close();
        return ['success' => false, 'message' => 'Rating not found or permission denied'];
    }
    
    $rating = $result->fetch_assoc();
    $check->close();
    
    // Delete associated images
    if (!empty($rating['images'])) {
        $images = json_decode($rating['images'], true);
        foreach ($images as $image) {
            $file_path = '../assets/uploads/ratings/' . $image;
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
    }
    
    // Delete rating
    $query = "DELETE FROM product_ratings WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $rating_id);
    
    if ($stmt->execute()) {
        // Log activity
        log_activity($user_id, 'delete_rating', 'Deleted product rating', "Rating ID: $rating_id");
        
        $stmt->close();
        return ['success' => true];
    }
    
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to delete rating'];
}

// Mark rating as helpful/not helpful
function rate_helpful($rating_id, $user_id, $is_helpful) {
    global $conn;
    
    // Check if already voted
    $check = $conn->prepare("SELECT id FROM rating_helpful WHERE rating_id = ? AND user_id = ?");
    $check->bind_param("ii", $rating_id, $user_id);
    $check->execute();
    $check->store_result();
    
    if ($check->num_rows > 0) {
        $check->close();
        return ['success' => false, 'message' => 'You have already voted'];
    }
    $check->close();
    
    // Insert vote
    $query = "INSERT INTO rating_helpful (rating_id, user_id, is_helpful) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $rating_id, $user_id, $is_helpful);
    
    if ($stmt->execute()) {
        // Update helpful counts in ratings table
        $update_query = "
            UPDATE product_ratings 
            SET helpful = helpful + ?,
                not_helpful = not_helpful + ?
            WHERE id = ?
        ";
        
        $helpful_inc = $is_helpful ? 1 : 0;
        $not_helpful_inc = $is_helpful ? 0 : 1;
        
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("iii", $helpful_inc, $not_helpful_inc, $rating_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        $stmt->close();
        return ['success' => true];
    }
    
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to submit vote'];
}

// Report rating
function report_rating($rating_id, $user_id, $reason, $description = '') {
    global $conn;
    
    // Check if already reported by this user
    $check = $conn->prepare("SELECT id FROM rating_reports WHERE rating_id = ? AND user_id = ?");
    $check->bind_param("ii", $rating_id, $user_id);
    $check->execute();
    $check->store_result();
    
    if ($check->num_rows > 0) {
        $check->close();
        return ['success' => false, 'message' => 'You have already reported this rating'];
    }
    $check->close();
    
    // Insert report
    $query = "INSERT INTO rating_reports (rating_id, user_id, reason, description, status) VALUES (?, ?, ?, ?, 'pending')";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiss", $rating_id, $user_id, $reason, $description);
    
    if ($stmt->execute()) {
        // Update reported count in ratings table
        $update_query = "UPDATE product_ratings SET reported_count = reported_count + 1, status = 'reported' WHERE id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $rating_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        // Notify admin
        notify_admin_reported_rating($rating_id, $reason);
        
        $stmt->close();
        return ['success' => true];
    }
    
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to submit report'];
}

// Get product rating summary
function get_product_rating_summary($product_id) {
    global $conn;
    
    $query = "
        SELECT 
            COUNT(*) as total_ratings,
            AVG(rating) as average_rating,
            SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
            SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
            SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
            SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
            SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
        FROM product_ratings
        WHERE product_id = ? AND status = 'approved'
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $summary = $result->fetch_assoc();
    $stmt->close();
    
    return $summary ?: [
        'total_ratings' => 0,
        'average_rating' => 0,
        'five_star' => 0,
        'four_star' => 0,
        'three_star' => 0,
        'two_star' => 0,
        'one_star' => 0
    ];
}

// Get user's rating
function get_user_product_rating($user_id, $product_id) {
    global $conn;
    
    $query = "SELECT * FROM product_ratings WHERE user_id = ? AND product_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $user_id, $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $rating = $result->fetch_assoc();
    $stmt->close();
    
    return $rating;
}

// Check if user can rate product
function can_user_rate_product($user_id, $product_id) {
    global $conn;
    
    // Check if already rated
    $rating_check = $conn->prepare("SELECT id FROM product_ratings WHERE user_id = ? AND product_id = ?");
    $rating_check->bind_param("ii", $user_id, $product_id);
    $rating_check->execute();
    $rating_check->store_result();
    $has_rated = $rating_check->num_rows > 0;
    $rating_check->close();
    
    if ($has_rated) {
        return ['can_rate' => false, 'reason' => 'already_rated'];
    }
    
    // Check purchase
    $purchase_check = $conn->prepare("
        SELECT COUNT(*) FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? AND oi.product_id = ?
        AND o.status = 'delivered' AND o.payment_status = 'completed'
    ");
    $purchase_check->bind_param("ii", $user_id, $product_id);
    $purchase_check->execute();
    $purchase_check->bind_result($purchase_count);
    $purchase_check->fetch();
    $purchase_check->close();
    
    if ($purchase_count == 0) {
        return ['can_rate' => false, 'reason' => 'not_purchased'];
    }
    
    return ['can_rate' => true];
}

// Upload rating images
function upload_rating_images($files) {
    $uploaded = [];
    $max_size = 5 * 1024 * 1024; // 5MB
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_files = 3;
    
    $upload_dir = '../assets/uploads/ratings/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    if (!is_array($files['name'])) {
        $files = [
            'name' => [$files['name']],
            'type' => [$files['type']],
            'tmp_name' => [$files['tmp_name']],
            'error' => [$files['error']],
            'size' => [$files['size']]
        ];
    }
    
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            continue;
        }
        
        if (count($uploaded) >= $max_files) {
            break;
        }
        
        // Validate file
        if (!in_array($files['type'][$i], $allowed_types)) {
            continue;
        }
        
        if ($files['size'][$i] > $max_size) {
            continue;
        }
        
        // Generate unique filename
        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        $filename = 'rating_' . time() . '_' . uniqid() . '.' . $ext;
        $destination = $upload_dir . $filename;
        
        if (move_uploaded_file($files['tmp_name'][$i], $destination)) {
            $uploaded[] = $filename;
        }
    }
    
    return $uploaded;
}

// Notify admin about new rating
function notify_admin_new_rating($rating_id) {
    global $conn;
    
    $query = "
        SELECT pr.*, p.name as product_name, u.name as user_name
        FROM product_ratings pr
        JOIN products p ON pr.product_id = p.id
        JOIN users u ON pr.user_id = u.id
        WHERE pr.id = ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $rating = $result->fetch_assoc();
    $stmt->close();
    
    if (!$rating) return;
    
    // Get all admins
    $admins = $conn->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
    
    while ($admin = $admins->fetch_assoc()) {
        $notif_query = "
            INSERT INTO notifications (user_id, title, message, type, related_id, related_type)
            VALUES (?, 'New Rating Pending Approval', ?, 'rating', ?, 'product_rating')
        ";
        
        $message = "New rating for '{$rating['product_name']}' by {$rating['user_name']} requires approval.";
        
        $notif_stmt = $conn->prepare($notif_query);
        $notif_stmt->bind_param("isi", $admin['id'], $message, $rating_id);
        $notif_stmt->execute();
        $notif_stmt->close();
    }
}

// Notify admin about reported rating
function notify_admin_reported_rating($rating_id, $reason) {
    global $conn;
    
    $query = "
        SELECT pr.*, p.name as product_name, u.name as user_name
        FROM product_ratings pr
        JOIN products p ON pr.product_id = p.id
        JOIN users u ON pr.user_id = u.id
        WHERE pr.id = ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $rating = $result->fetch_assoc();
    $stmt->close();
    
    if (!$rating) return;
    
    // Get all admins
    $admins = $conn->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
    
    while ($admin = $admins->fetch_assoc()) {
        $notif_query = "
            INSERT INTO notifications (user_id, title, message, type, related_id, related_type)
            VALUES (?, 'Rating Reported', ?, 'rating', ?, 'product_rating')
        ";
        
        $message = "Rating for '{$rating['product_name']}' reported for: $reason";
        
        $notif_stmt = $conn->prepare($notif_query);
        $notif_stmt->bind_param("isi", $admin['id'], $message, $rating_id);
        $notif_stmt->execute();
        $notif_stmt->close();
    }
}

// Handle AJAX rating actions
if (isset($_POST['action'])) {
    require_once '../config.php';
    require_once 'db.php';
    require_once 'auth.php';
    
    header('Content-Type: application/json');
    
    if (!is_logged_in()) {
        echo json_encode(['success' => false, 'message' => 'Please login']);
        exit;
    }
    
    $user_id = $_SESSION['user_id'];
    $action = $_POST['action'];
    
    switch ($action) {
        case 'get_review':
            $rating_id = intval($_POST['id'] ?? 0);
            
            $query = "SELECT * FROM product_ratings WHERE id = ? AND user_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ii", $rating_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $review = $result->fetch_assoc();
                $review['images'] = !empty($review['images']) ? json_decode($review['images'], true) : [];
                echo json_encode(['success' => true, 'review' => $review]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Review not found']);
            }
            $stmt->close();
            break;
            
        case 'vote':
            $review_id = intval($_POST['review_id'] ?? 0);
            $is_helpful = intval($_POST['is_helpful'] ?? 1);
            
            $result = rate_helpful($review_id, $user_id, $is_helpful);
            echo json_encode($result);
            break;
            
        case 'report':
            $review_id = intval($_POST['review_id'] ?? 0);
            $reason = sanitize($_POST['reason'] ?? '');
            
            $result = report_rating($review_id, $user_id, $reason);
            echo json_encode($result);
            break;
            
        case 'delete':
            $review_id = intval($_POST['review_id'] ?? 0);
            
            $result = delete_rating($review_id, $user_id);
            echo json_encode($result);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    exit;
}
?>