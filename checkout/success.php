<?php
require_once '../config.php';
require_once '../includes/db.php';

$page_title = 'Order Confirmed';
$show_breadcrumb = false;

$order_id = $_GET['order_id'] ?? $_SESSION['last_order_id'] ?? 0;
$payment_method = $_GET['method'] ?? '';

// Get order details
$order = [];
$items = [];

if ($order_id > 0) {
    $order_query = "SELECT * FROM orders WHERE id = ?";
    $order_stmt = $conn->prepare($order_query);
    $order_stmt->bind_param("i", $order_id);
    $order_stmt->execute();
    $order_result = $order_stmt->get_result();
    
    if ($order_result->num_rows > 0) {
        $order = $order_result->fetch_assoc();
    }
    $order_stmt->close();
    
    // Get order items
    $items_query = "SELECT * FROM order_items WHERE order_id = ?";
    $items_stmt = $conn->prepare($items_query);
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $items_result = $items_stmt->get_result();
    
    while ($item = $items_result->fetch_assoc()) {
        $items[] = $item;
    }
    $items_stmt->close();
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card border-success shadow-sm">
            <div class="card-body p-5 text-center">
                <div class="mb-4">
                    <i class="fas fa-check-circle fa-5x text-success"></i>
                </div>
                
                <h1 class="fw-bold mb-3">Order Confirmed!</h1>
                <p class="lead mb-4">
                    Thank you for your order. We've received it and are processing it now.
                </p>
                
                <?php if (!empty($order)): ?>
                <div class="alert alert-info">
                    <div class="row">
                        <div class="col-md-6">
                            <strong>Order Number:</strong><br>
                            <span class="fs-5">#<?php echo htmlspecialchars($order['order_number']); ?></span>
                        </div>
                        <div class="col-md-6">
                            <strong>Order Date:</strong><br>
                            <span class="fs-5"><?php echo date('F j, Y', strtotime($order['created_at'])); ?></span>
                        </div>
                    </div>
                </div>
                
                <?php if ($payment_method == 'cod'): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-money-bill-wave me-2"></i>
                    <strong>Cash on Delivery Selected</strong><br>
                    Please have $<?php echo number_format($order['total'], 2); ?> ready when your order arrives.
                </div>
                <?php endif; ?>
                
                <div class="card shadow-sm mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-receipt me-2"></i>Order Details</h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <h6>Shipping Address</h6>
                                <p class="mb-1">
                                    <?php echo htmlspecialchars($order['billing_name']); ?><br>
                                    <?php echo htmlspecialchars($order['billing_address']); ?><br>
                                    <?php echo htmlspecialchars($order['billing_city']); ?>, 
                                    <?php echo htmlspecialchars($order['billing_state']); ?> 
                                    <?php echo htmlspecialchars($order['billing_zip']); ?><br>
                                    <?php echo htmlspecialchars($order['billing_country']); ?>
                                </p>
                            </div>
                            <div class="col-md-6">
                                <h6>Contact Information</h6>
                                <p class="mb-1">
                                    <i class="fas fa-envelope me-2"></i>
                                    <?php echo htmlspecialchars($order['billing_email']); ?><br>
                                    <i class="fas fa-phone me-2"></i>
                                    <?php echo htmlspecialchars($order['billing_phone']); ?>
                                </p>
                            </div>
                        </div>
                        
                        <h6>Order Items</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Price</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($items as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                        <td class="text-center"><?php echo $item['quantity']; ?></td>
                                        <td class="text-end">$<?php echo number_format($item['unit_price'], 2); ?></td>
                                        <td class="text-end">$<?php echo number_format($item['total'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                        <td class="text-end">$<?php echo number_format($order['subtotal'], 2); ?></td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">Tax:</td>
                                        <td class="text-end">$<?php echo number_format($order['tax'], 2); ?></td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">Shipping:</td>
                                        <td class="text-end">$<?php echo number_format($order['shipping_cost'], 2); ?></td>
                                    </tr>
                                    <tr class="fw-bold">
                                        <td colspan="3" class="text-end">Total:</td>
                                        <td class="text-end">$<?php echo number_format($order['total'], 2); ?></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="d-grid gap-2 d-md-flex justify-content-center">
                    <a href="../user/orders.php" class="btn btn-primary me-2">
                        <i class="fas fa-shopping-bag me-2"></i>View My Orders
                    </a>
                    <a href="../products/" class="btn btn-outline-primary">
                        <i class="fas fa-shopping-cart me-2"></i>Continue Shopping
                    </a>
                </div>
                
                <div class="mt-4">
                    <small class="text-muted">
                        A confirmation email has been sent to your email address.<br>
                        Need help? <a href="../contact/" class="text-decoration-none">Contact Support</a>
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// Clear last order ID from session
unset($_SESSION['last_order_id']);
include '../footer.php'; 
?>