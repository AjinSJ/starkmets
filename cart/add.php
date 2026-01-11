<?php
require_once '../config.php';
require_once '../includes/db.php';

$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$quantity = isset($_GET['quantity']) ? intval($_GET['quantity']) : 1;
$return_url = $_GET['return_url'] ?? '../products/';

if ($product_id <= 0 || $quantity <= 0) {
    $_SESSION['message'] = 'Invalid product or quantity';
    $_SESSION['message_type'] = 'error';
    header("Location: $return_url");
    exit;
}

// Check product exists and is active
$query = "SELECT id, name, price, stock_quantity FROM products WHERE id = ? AND status = 'active'";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['message'] = 'Product not available';
    $_SESSION['message_type'] = 'error';
    header("Location: $return_url");
    exit;
}

$product = $result->fetch_assoc();
$stmt->close();

// Check stock for physical products
if ($quantity > $product['stock_quantity']) {
    $_SESSION['message'] = 'Insufficient stock available';
    $_SESSION['message_type'] = 'error';
    header("Location: $return_url");
    exit;
}

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Add or update item in cart
if (isset($_SESSION['cart'][$product_id])) {
    $_SESSION['cart'][$product_id]['quantity'] += $quantity;
} else {
    $_SESSION['cart'][$product_id] = [
        'quantity' => $quantity,
        'price' => $product['price']
    ];
}

// Log activity if user is logged in
if (isset($_SESSION['user_id'])) {
    log_activity($_SESSION['user_id'], 'add_to_cart', 'Added product to cart', "Product: {$product['name']}");
}

$_SESSION['message'] = 'Product added to cart successfully!';
$_SESSION['message_type'] = 'success';
header("Location: $return_url");
exit;
?>