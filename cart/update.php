<?php
require_once '../config.php';
require_once '../includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
$quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 0;

if ($product_id <= 0) {
    $_SESSION['message'] = 'Invalid product';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

// Check product exists
$query = "SELECT stock_quantity, product_type FROM products WHERE id = ? AND status = 'active'";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['message'] = 'Product not available';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product = $result->fetch_assoc();
$stmt->close();

// Update cart
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($quantity <= 0) {
    // Remove item
    unset($_SESSION['cart'][$product_id]);
    $action = 'removed';
} else {
    // Check stock for physical products
    if ($quantity > $product['stock_quantity'] && $product['product_type'] == 'physical') {
        $_SESSION['message'] = 'Insufficient stock available';
        $_SESSION['message_type'] = 'error';
        header('Location: index.php');
        exit;
    }
    
    // Update quantity
    $_SESSION['cart'][$product_id]['quantity'] = $quantity;
    $action = 'updated';
}

// Log activity if user is logged in
if (isset($_SESSION['user_id'])) {
    log_activity($_SESSION['user_id'], 'update_cart', "Cart $action", "Product ID: $product_id");
}

$_SESSION['message'] = "Cart $action successfully";
$_SESSION['message_type'] = 'success';
header('Location: index.php');
exit;
?>