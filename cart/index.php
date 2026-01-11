<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

$page_title = 'Shopping Cart';
$show_breadcrumb = true;

// Calculate cart totals
$cart_total = 0;
$cart_items = 0;
$cart_data = [];

if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $product_id => $item) {
        $query = "SELECT id, name, price, stock_quantity, image, product_type, discount FROM products WHERE id = ? AND status = 'active'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $product = $result->fetch_assoc();
            $item_total = $product['price'] * $item['quantity'];
            $cart_total += $item_total;
            $cart_items += $item['quantity'];
            
            $cart_data[$product_id] = [
                'product' => $product,
                'quantity' => $item['quantity'],
                'total' => $item_total
            ];
        }
        $stmt->close();
    }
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
                <h5 class="mb-0"><i class="fas fa-shopping-cart me-2"></i>Shopping Cart</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($cart_data)): ?>
                    <?php foreach($cart_data as $product_id => $item): 
                        $product = $item['product'];
                        $image = !empty($product['image']) ? '../assets/uploads/products/' . $product['image'] : 'https://via.placeholder.com/100';
                    ?>
                    <div class="row align-items-center mb-3 pb-3 border-bottom">
                        <div class="col-md-2">
                            <img src="<?php echo $image; ?>" class="img-fluid rounded" alt="<?php echo htmlspecialchars($product['name']); ?>">
                        </div>
                        <div class="col-md-4">
                            <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($product['name']); ?></h6>
                            <small class="text-muted">SKU: <?php echo $product_id; ?></small><br>
                            <span class="badge bg-<?php 
                                echo $product['product_type'] == 'physical' ? 'primary' : 
                                       ($product['product_type'] == 'digital' ? 'success' : 'info');
                            ?>">
                                <?php echo ucfirst($product['product_type']); ?>
                            </span>
                        </div>
                        <div class="col-md-2">
                            <div class="input-group input-group-sm">
                                <form method="POST" action="update.php" class="d-flex">
                                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                    <input type="number" name="quantity" value="<?php echo $item['quantity']; ?>" 
                                           min="1" max="<?php echo min(10, $product['stock_quantity']); ?>" 
                                           class="form-control" style="width: 70px;">
                                    <button type="submit" class="btn btn-sm btn-outline-primary ms-2">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="col-md-2 text-center">
                            <div class="fw-bold">$<?php echo number_format($product['price'], 2); ?></div>
                            <?php if ($product['discount'] > 0): ?>
                                <small class="text-danger">Save <?php echo $product['discount']; ?>%</small>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-2 text-end">
                            <div class="fw-bold">$<?php echo number_format($item['total'], 2); ?></div>
                            <form method="POST" action="update.php" class="d-inline">
                                <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                <input type="hidden" name="quantity" value="0">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <div class="text-end">
                        <a href="?clear_cart=1" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-trash-alt me-2"></i>Clear Cart
                        </a>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-shopping-cart fa-3x text-muted mb-3"></i>
                        <h5>Your cart is empty</h5>
                        <p class="text-muted">Add some products to get started</p>
                        <a href="../products/" class="btn btn-primary">
                            <i class="fas fa-shopping-bag me-2"></i>Browse Products
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if (!empty($cart_data)): ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <h6><i class="fas fa-tags me-2"></i>Apply Coupon</h6>
                <form class="row g-2">
                    <div class="col">
                        <input type="text" class="form-control" placeholder="Enter coupon code">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Apply</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="col-lg-4">
        <div class="card shadow-sm sticky-top" style="top: 20px;">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-receipt me-2"></i>Order Summary</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span>Items (<?php echo $cart_items; ?>):</span>
                    <span>$<?php echo number_format($cart_total, 2); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span>Tax:</span>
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
                
                <?php if (!empty($cart_data)): ?>
                <div class="d-grid gap-2 mt-4">
                    <a href="checkout.php" class="btn btn-primary btn-lg">
                        <i class="fas fa-lock me-2"></i>Proceed to Checkout
                    </a>
                    <a href="../products/" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-left me-2"></i>Continue Shopping
                    </a>
                </div>
                <?php endif; ?>
                
                <div class="mt-4">
                    <h6 class="fw-bold"><i class="fas fa-shield-alt me-2"></i>Secure Checkout</h6>
                    <small class="text-muted">
                        <i class="fas fa-lock text-success me-1"></i>
                        All transactions are secure and encrypted
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// Handle clear cart
if (isset($_GET['clear_cart'])) {
    unset($_SESSION['cart']);
    header('Location: index.php');
    exit;
}

include '../footer.php'; 
?>