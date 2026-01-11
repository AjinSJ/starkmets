<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Redirect if not logged in
if (!is_logged_in()) {
    $_SESSION['redirect_url'] = 'cart/checkout.php';
    header('Location: ../user/login.php');
    exit;
}

// Check if cart is empty
if (empty($_SESSION['cart'])) {
    $_SESSION['message'] = 'Your cart is empty';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'Checkout';
$show_breadcrumb = true;

// Get user info
$query = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Calculate totals
$cart_total = 0;
$cart_items = 0;

foreach ($_SESSION['cart'] as $product_id => $item) {
    $product_query = "SELECT price FROM products WHERE id = ?";
    $product_stmt = $conn->prepare($product_query);
    $product_stmt->bind_param("i", $product_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    
    if ($product_result->num_rows > 0) {
        $product = $product_result->fetch_assoc();
        $cart_total += $product['price'] * $item['quantity'];
        $cart_items += $item['quantity'];
    }
    $product_stmt->close();
}

$tax = $cart_total * TAX_RATE;
$shipping = $cart_total > FREE_SHIPPING_LIMIT ? 0 : SHIPPING_RATE;
$grand_total = $cart_total + $tax + $shipping;
?>

<?php include '../header.php'; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-user me-2"></i>Shipping Information</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="process-checkout.php">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" class="form-control" name="name" 
                                   value="<?php echo htmlspecialchars($user['name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" 
                                   value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="tel" class="form-control" name="phone" 
                                   value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Country</label>
                            <select class="form-select" name="country" required>
                                <option value="">Select Country</option>
                                <option value="US" <?php echo ($user['country'] ?? '') == 'US' ? 'selected' : ''; ?>>United States</option>
                                <option value="IN" <?php echo ($user['country'] ?? '') == 'IN' ? 'selected' : ''; ?>>India</option>
                                <!-- Add more countries -->
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" rows="3" required><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control" name="city" 
                                   value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">State</label>
                            <input type="text" class="form-control" name="state" 
                                   value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">ZIP Code</label>
                            <input type="text" class="form-control" name="zip_code" 
                                   value="<?php echo htmlspecialchars($user['zip_code'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="save_address">
                        <label class="form-check-label" for="save_address">
                            Save this address for future orders
                        </label>
                    </div>
                    
                    <h5 class="mb-3"><i class="fas fa-truck me-2"></i>Shipping Method</h5>
                    <div class="mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="shipping" value="standard" checked>
                            <label class="form-check-label">
                                Standard Shipping (5-7 business days) - $<?php echo number_format(SHIPPING_RATE, 2); ?>
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="shipping" value="express">
                            <label class="form-check-label">
                                Express Shipping (2-3 business days) - $<?php echo number_format(SHIPPING_RATE * 2, 2); ?>
                            </label>
                        </div>
                    </div>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <div class="card shadow-sm sticky-top" style="top: 20px;">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-shopping-bag me-2"></i>Order Summary</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <h6>Items (<?php echo $cart_items; ?>):</h6>
                    <?php foreach($_SESSION['cart'] as $product_id => $item): 
                        $product_query = "SELECT name FROM products WHERE id = ?";
                        $product_stmt = $conn->prepare($product_query);
                        $product_stmt->bind_param("i", $product_id);
                        $product_stmt->execute();
                        $product_result = $product_stmt->get_result();
                        $product = $product_result->fetch_assoc();
                        $product_stmt->close();
                    ?>
                    <div class="d-flex justify-content-between small mb-1">
                        <span><?php echo htmlspecialchars($product['name']); ?> x <?php echo $item['quantity']; ?></span>
                        <span>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="d-flex justify-content-between mb-2">
                    <span>Subtotal:</span>
                    <span>$<?php echo number_format($cart_total, 2); ?></span>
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
                <div class="d-flex justify-content-between fw-bold fs-5">
                    <span>Total:</span>
                    <span class="text-primary">$<?php echo number_format($grand_total, 2); ?></span>
                </div>
                
                <h5 class="mt-4 mb-3"><i class="fas fa-credit-card me-2"></i>Payment Method</h5>
                <div class="mb-4">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="payment_method" value="razorpay" checked>
                        <label class="form-check-label">
                            <i class="fas fa-rupee-sign me-2"></i>Razorpay (Credit/Debit Card)
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="payment_method" value="cod">
                        <label class="form-check-label">
                            <i class="fas fa-money-bill-alt me-2"></i>Cash on Delivery
                        </label>
                    </div>
                </div>
                
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="terms" required>
                    <label class="form-check-label" for="terms">
                        I agree to the <a href="#" class="text-decoration-none">Terms & Conditions</a>
                    </label>
                </div>
                
                <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                <input type="hidden" name="grand_total" value="<?php echo $grand_total; ?>">
                
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-lock me-2"></i>Place Order
                    </button>
                </div>
                
                <div class="mt-3 text-center">
                    <small class="text-muted">
                        <i class="fas fa-lock text-success me-1"></i>
                        Secure SSL encrypted payment
                    </small>
                </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>