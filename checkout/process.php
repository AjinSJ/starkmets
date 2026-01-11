<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: ../user/login.php');
    exit;
}

if (empty($_SESSION['cart'])) {
    $_SESSION['message'] = 'Your cart is empty';
    $_SESSION['message_type'] = 'error';
    header('Location: ../cart/');
    exit;
}

// Validate CSRF token
if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
    $_SESSION['message'] = 'Invalid security token';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

// Get form data
$billing_name = sanitize($_POST['billing_name'] ?? '');
$billing_email = sanitize($_POST['billing_email'] ?? '');
$billing_phone = sanitize($_POST['billing_phone'] ?? '');
$billing_address = sanitize($_POST['billing_address'] ?? '');
$billing_city = sanitize($_POST['billing_city'] ?? '');
$billing_state = sanitize($_POST['billing_state'] ?? '');
$billing_country = sanitize($_POST['billing_country'] ?? '');
$billing_zip = sanitize($_POST['billing_zip'] ?? '');
$payment_method = sanitize($_POST['payment_method'] ?? 'razorpay');
$subtotal = floatval($_POST['subtotal'] ?? 0);
$tax = floatval($_POST['tax'] ?? 0);
$shipping = floatval($_POST['shipping'] ?? 0);
$total = floatval($_POST['total'] ?? 0);

// Validation
if (empty($billing_name) || empty($billing_email) || empty($billing_phone) || 
    empty($billing_address) || empty($billing_city) || empty($billing_state)) {
    $_SESSION['message'] = 'Please fill all required fields';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

// Generate order number
$order_number = 'ORD' . time() . rand(100, 999);

// Create order
$query = "
    INSERT INTO orders (
        order_number, user_id, billing_name, billing_email, billing_phone,
        billing_address, billing_city, billing_state, billing_country, billing_zip,
        subtotal, tax, shipping_cost, total, payment_method, payment_status, status,
        created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', NOW())
";

$stmt = $conn->prepare($query);
$stmt->bind_param(
    "sissssssssddddss", 
    $order_number,
    $_SESSION['user_id'],
    $billing_name,
    $billing_email,
    $billing_phone,
    $billing_address,
    $billing_city,
    $billing_state,
    $billing_country,
    $billing_zip,
    $subtotal,
    $tax,
    $shipping,
    $total,
    $payment_method
);

if (!$stmt->execute()) {
    $_SESSION['message'] = 'Error creating order. Please try again.';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$order_id = $stmt->insert_id;
$stmt->close();

// Save order items
foreach ($_SESSION['cart'] as $product_id => $item) {
    $product_query = "SELECT name, price, product_type FROM products WHERE id = ?";
    $product_stmt = $conn->prepare($product_query);
    $product_stmt->bind_param("i", $product_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    
    if ($product_result->num_rows > 0) {
        $product = $product_result->fetch_assoc();
        $item_total = $product['price'] * $item['quantity'];
        
        $item_query = "
            INSERT INTO order_items (
                order_id, product_id, product_name, product_type,
                unit_price, quantity, total
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ";
        
        $item_stmt = $conn->prepare($item_query);
        $item_stmt->bind_param(
            "iissdii",
            $order_id,
            $product_id,
            $product['name'],
            $product['product_type'],
            $product['price'],
            $item['quantity'],
            $item_total
        );
        $item_stmt->execute();
        $item_stmt->close();
        
        // Update product stock for physical products
        if ($product['product_type'] == 'physical') {
            $update_query = "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("ii", $item['quantity'], $product_id);
            $update_stmt->execute();
            $update_stmt->close();
        }
    }
    $product_stmt->close();
}

// Update user's total spent
$user_query = "UPDATE users SET total_spent = total_spent + ? WHERE id = ?";
$user_stmt = $conn->prepare($user_query);
$user_stmt->bind_param("di", $total, $_SESSION['user_id']);
$user_stmt->execute();
$user_stmt->close();

// Save shipping address if different
if (isset($_POST['same_shipping']) && !$_POST['same_shipping']) {
    $shipping_name = sanitize($_POST['shipping_name'] ?? '');
    $shipping_address = sanitize($_POST['shipping_address'] ?? '');
    $shipping_city = sanitize($_POST['shipping_city'] ?? '');
    $shipping_state = sanitize($_POST['shipping_state'] ?? '');
    $shipping_zip = sanitize($_POST['shipping_zip'] ?? '');
    
    if (!empty($shipping_name)) {
        $shipping_query = "
            UPDATE orders SET 
                shipping_name = ?,
                shipping_address = ?,
                shipping_city = ?,
                shipping_state = ?,
                shipping_zip = ?
            WHERE id = ?
        ";
        
        $shipping_stmt = $conn->prepare($shipping_query);
        $shipping_stmt->bind_param(
            "sssssi",
            $shipping_name,
            $shipping_address,
            $shipping_city,
            $shipping_state,
            $shipping_zip,
            $order_id
        );
        $shipping_stmt->execute();
        $shipping_stmt->close();
    }
}

// Save user address if requested
if (isset($_POST['save_address']) && $_POST['save_address']) {
    $update_user_query = "
        UPDATE users SET 
            address = ?, city = ?, state = ?, country = ?, zip_code = ?, phone = ?
        WHERE id = ?
    ";
    
    $update_user_stmt = $conn->prepare($update_user_query);
    $update_user_stmt->bind_param(
        "ssssssi",
        $billing_address,
        $billing_city,
        $billing_state,
        $billing_country,
        $billing_zip,
        $billing_phone,
        $_SESSION['user_id']
    );
    $update_user_stmt->execute();
    $update_user_stmt->close();
}

// Clear cart
unset($_SESSION['cart']);

// Log activity
log_activity($_SESSION['user_id'], 'place_order', 'Order placed', "Order #$order_id");

// Store order ID in session for payment
$_SESSION['last_order_id'] = $order_id;

// Redirect based on payment method
switch ($payment_method) {
    case 'razorpay':
        header("Location: ../payment/razorpay.php?order_id=$order_id");
        break;
    case 'cod':
        // For COD, mark as pending and redirect to success
        $update_query = "UPDATE orders SET payment_status = 'pending', status = 'processing' WHERE id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("i", $order_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        header("Location: success.php?order_id=$order_id&method=cod");
        break;
    default:
        header("Location: success.php?order_id=$order_id");
        break;
}
exit;
?>