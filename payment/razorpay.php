<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: ../user/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'Razorpay Payment';
$show_breadcrumb = true;

// Get cart total
$total = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $product_id => $item) {
        $total += $item['price'] * $item['quantity'];
    }
}

// Add tax and shipping if needed
$tax = $total * TAX_RATE;
$shipping = $total > FREE_SHIPPING_LIMIT ? 0 : SHIPPING_RATE;
$grand_total = $total + $tax + $shipping;

// Generate order if not exists
$order_id = $_SESSION['current_order_id'] ?? 0;
if (!$order_id) {
    $order_number = 'ORD' . time() . rand(100, 999);
    
    $query = "INSERT INTO orders (order_number, user_id, billing_name, billing_email, 
              billing_phone, subtotal, tax, shipping_cost, total, payment_method, 
              created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'razorpay', NOW())";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sisssdddd", 
        $order_number,
        $user_id,
        $_SESSION['user_name'],
        $_SESSION['user_email'],
        $_SESSION['user_phone'] ?? '',
        $total,
        $tax,
        $shipping,
        $grand_total
    );
    
    if ($stmt->execute()) {
        $order_id = $stmt->insert_id;
        $_SESSION['current_order_id'] = $order_id;
        
        // Save cart items as order items
        if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
            foreach ($_SESSION['cart'] as $product_id => $item) {
                $product_query = "SELECT name, price, product_type FROM products WHERE id = ?";
                $product_stmt = $conn->prepare($product_query);
                $product_stmt->bind_param("i", $product_id);
                $product_stmt->execute();
                $product_result = $product_stmt->get_result();
                
                if ($product_result->num_rows > 0) {
                    $product = $product_result->fetch_assoc();
                    $item_total = $product['price'] * $item['quantity'];
                    
                    $order_item_query = "INSERT INTO order_items (order_id, product_id, product_name, 
                                        product_type, unit_price, quantity, total) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                    $order_item_stmt = $conn->prepare($order_item_query);
                    $order_item_stmt->bind_param("iissdii", 
                        $order_id,
                        $product_id,
                        $product['name'],
                        $product['product_type'],
                        $product['price'],
                        $item['quantity'],
                        $item_total
                    );
                    $order_item_stmt->execute();
                    $order_item_stmt->close();
                }
                $product_stmt->close();
            }
        }
    }
    $stmt->close();
}

$razorpay_key = RAZORPAY_KEY_ID;
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-lock me-2"></i>Secure Payment</h5>
            </div>
            <div class="card-body">
                <div class="text-center mb-4">
                    <i class="fas fa-rupee-sign fa-4x text-primary mb-3"></i>
                    <h3>Pay $<?php echo number_format($grand_total, 2); ?></h3>
                    <p class="text-muted">Order #<?php echo $order_id; ?></p>
                </div>
                
                <div class="mb-4">
                    <h6>Order Summary</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <span>$<?php echo number_format($total, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Tax (<?php echo (TAX_RATE * 100); ?>%):</span>
                        <span>$<?php echo number_format($tax, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span>Shipping:</span>
                        <span>$<?php echo number_format($shipping, 2); ?></span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-bold">
                        <span>Total:</span>
                        <span>$<?php echo number_format($grand_total, 2); ?></span>
                    </div>
                </div>
                
                <form action="process-payment.php" method="POST" id="payment-form">
                    <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                    <input type="hidden" name="amount" value="<?php echo $grand_total * 100; ?>"> <!-- In paise -->
                    
                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="fas fa-lock me-2"></i>Pay $<?php echo number_format($grand_total, 2); ?>
                    </button>
                </form>
                
                <div class="mt-3 text-center">
                    <small class="text-muted">
                        <i class="fas fa-shield-alt me-1"></i>
                        Your payment is secured with 256-bit SSL encryption
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>