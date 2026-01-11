<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

$page_title = 'Payment Successful';
$show_breadcrumb = false;

// Get payment details from session or URL
$order_id = $_GET['order_id'] ?? $_SESSION['last_order_id'] ?? 0;
$transaction_id = $_GET['payment_id'] ?? '';

if ($order_id > 0) {
    // Update order status
    $query = "UPDATE orders SET 
              payment_status = 'completed', 
              status = 'processing',
              transaction_id = ?
              WHERE id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $transaction_id, $order_id);
    $stmt->execute();
    $stmt->close();
    
    // Clear cart
    unset($_SESSION['cart']);
    unset($_SESSION['current_order_id']);
    
    // Save transaction
    $txn_query = "INSERT INTO transactions (order_id, transaction_id, payment_method, 
                  amount, status, created_at) VALUES (?, ?, 'razorpay', 
                  (SELECT total FROM orders WHERE id = ?), 'completed', NOW())";
    
    $txn_stmt = $conn->prepare($txn_query);
    $txn_stmt->bind_param("isi", $order_id, $transaction_id, $order_id);
    $txn_stmt->execute();
    $txn_stmt->close();
    
    // Log activity
    if (is_logged_in()) {
        log_activity($_SESSION['user_id'], 'payment_success', 'Payment completed', "Order: $order_id");
    }
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6 text-center">
        <div class="card border-success shadow-sm">
            <div class="card-body py-5">
                <div class="mb-4">
                    <i class="fas fa-check-circle fa-5x text-success"></i>
                </div>
                
                <h2 class="fw-bold mb-3">Payment Successful!</h2>
                <p class="text-muted mb-4">
                    Thank you for your order. Your payment has been processed successfully.
                </p>
                
                <?php if ($order_id): ?>
                <div class="alert alert-info">
                    <i class="fas fa-receipt me-2"></i>
                    Order Number: <strong>#<?php echo $order_id; ?></strong>
                    <?php if ($transaction_id): ?>
                    <br>
                    Transaction ID: <strong><?php echo substr($transaction_id, 0, 20); ?>...</strong>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="d-grid gap-2 col-md-8 mx-auto">
                    <a href="../user/orders.php" class="btn btn-primary">
                        <i class="fas fa-shopping-bag me-2"></i>View Orders
                    </a>
                    <a href="../products/" class="btn btn-outline-primary">
                        <i class="fas fa-shopping-cart me-2"></i>Continue Shopping
                    </a>
                </div>
                
                <div class="mt-4">
                    <small class="text-muted">
                        A confirmation email has been sent to your registered email address.
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>