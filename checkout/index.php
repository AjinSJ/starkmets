<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Check if user is logged in
if (!is_logged_in()) {
    $_SESSION['redirect_url'] = 'checkout/';
    header('Location: ../user/login.php');
    exit;
}

// Check if cart is empty
if (empty($_SESSION['cart'])) {
    $_SESSION['message'] = 'Your cart is empty';
    $_SESSION['message_type'] = 'error';
    header('Location: ../cart/');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'Checkout';
$show_breadcrumb = true;

// Get user details
$query = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Calculate cart totals
$subtotal = 0;
$items_count = 0;

foreach ($_SESSION['cart'] as $product_id => $item) {
    $product_query = "SELECT price FROM products WHERE id = ?";
    $product_stmt = $conn->prepare($product_query);
    $product_stmt->bind_param("i", $product_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    
    if ($product_result->num_rows > 0) {
        $product = $product_result->fetch_assoc();
        $subtotal += $product['price'] * $item['quantity'];
        $items_count += $item['quantity'];
    }
    $product_stmt->close();
}

$tax = $subtotal * TAX_RATE;
$shipping = $subtotal > FREE_SHIPPING_LIMIT ? 0 : SHIPPING_RATE;
$total = $subtotal + $tax + $shipping;
?>

<?php include '../header.php'; ?>

<div class="row">
    <div class="col-lg-8">
        <!-- Checkout Steps -->
        <div class="mb-4">
            <div class="d-flex justify-content-between align-items-center">
                <div class="text-center">
                    <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" 
                         style="width: 40px; height: 40px;">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="mt-2 small">Cart</div>
                </div>
                <div class="flex-grow-1 border-top"></div>
                <div class="text-center">
                    <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" 
                         style="width: 40px; height: 40px;">
                        <i class="fas fa-user"></i>
                    </div>
                    <div class="mt-2 small">Information</div>
                </div>
                <div class="flex-grow-1 border-top"></div>
                <div class="text-center">
                    <div class="rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center" 
                         style="width: 40px; height: 40px;">
                        <i class="fas fa-truck"></i>
                    </div>
                    <div class="mt-2 small">Shipping</div>
                </div>
                <div class="flex-grow-1 border-top"></div>
                <div class="text-center">
                    <div class="rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center" 
                         style="width: 40px; height: 40px;">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div class="mt-2 small">Payment</div>
                </div>
            </div>
        </div>

        <!-- Billing Information -->
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-user me-2"></i>Billing Information</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="process.php">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="billing_name" 
                                   value="<?php echo htmlspecialchars($user['name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" class="form-control" name="billing_email" 
                                   value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone *</label>
                            <input type="tel" class="form-control" name="billing_phone" 
                                   value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Country *</label>
                            <select class="form-select" name="billing_country" required>
                                <option value="">Select Country</option>
                                <option value="US" <?php echo ($user['country'] ?? '') == 'US' ? 'selected' : ''; ?>>United States</option>
                                <option value="IN" <?php echo ($user['country'] ?? '') == 'IN' ? 'selected' : ''; ?>>India</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Address *</label>
                            <textarea class="form-control" name="billing_address" rows="3" required><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">City *</label>
                            <input type="text" class="form-control" name="billing_city" 
                                   value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">State *</label>
                            <input type="text" class="form-control" name="billing_state" 
                                   value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">ZIP Code *</label>
                            <input type="text" class="form-control" name="billing_zip" 
                                   value="<?php echo htmlspecialchars($user['zip_code'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="same_shipping" name="same_shipping" checked>
                        <label class="form-check-label" for="same_shipping">
                            Shipping address same as billing
                        </label>
                    </div>
                    
                    <div id="shipping_address" style="display: none;">
                        <h5 class="mb-3">Shipping Address</h5>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" name="shipping_name">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" name="shipping_address" rows="3"></textarea>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">City</label>
                                <input type="text" class="form-control" name="shipping_city">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">State</label>
                                <input type="text" class="form-control" name="shipping_state">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">ZIP Code</label>
                                <input type="text" class="form-control" name="shipping_zip">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="save_address" name="save_address">
                        <label class="form-check-label" for="save_address">
                            Save this address for future orders
                        </label>
                    </div>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <!-- Order Summary -->
        <div class="card shadow-sm sticky-top" style="top: 20px;">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-shopping-bag me-2"></i>Order Summary</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <h6>Items (<?php echo $items_count; ?>):</h6>
                    <?php foreach($_SESSION['cart'] as $product_id => $item): 
                        $product_query = "SELECT name, price FROM products WHERE id = ?";
                        $product_stmt = $conn->prepare($product_query);
                        $product_stmt->bind_param("i", $product_id);
                        $product_stmt->execute();
                        $product_result = $product_stmt->get_result();
                        $product = $product_result->fetch_assoc();
                        $product_stmt->close();
                    ?>
                    <div class="d-flex justify-content-between small mb-2">
                        <span><?php echo htmlspecialchars($product['name']); ?> x <?php echo $item['quantity']; ?></span>
                        <span>$<?php echo number_format($product['price'] * $item['quantity'], 2); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="d-flex justify-content-between mb-2">
                    <span>Subtotal:</span>
                    <span>$<?php echo number_format($subtotal, 2); ?></span>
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
                    <span class="text-primary">$<?php echo number_format($total, 2); ?></span>
                </div>
                
                <!-- Payment Method -->
                <h5 class="mt-4 mb-3"><i class="fas fa-credit-card me-2"></i>Payment Method</h5>
                <div class="mb-4">
                    <select class="form-select" name="payment_method" required>
                        <option value="razorpay">Credit/Debit Card (Razorpay)</option>
                        <option value="cod">Cash on Delivery</option>
                        <option value="bank_transfer">Bank Transfer</option>
                    </select>
                </div>
                
                <!-- Terms -->
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="terms" required>
                    <label class="form-check-label" for="terms">
                        I agree to the <a href="#" class="text-decoration-none">Terms & Conditions</a>
                    </label>
                </div>
                
                <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                <input type="hidden" name="subtotal" value="<?php echo $subtotal; ?>">
                <input type="hidden" name="tax" value="<?php echo $tax; ?>">
                <input type="hidden" name="shipping" value="<?php echo $shipping; ?>">
                <input type="hidden" name="total" value="<?php echo $total; ?>">
                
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

<script>
// Toggle shipping address
document.getElementById('same_shipping').addEventListener('change', function() {
    const shippingDiv = document.getElementById('shipping_address');
    shippingDiv.style.display = this.checked ? 'none' : 'block';
});
</script>

<?php include '../footer.php'; ?>