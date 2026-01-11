<?php
require_once '../config.php';
require_once '../includes/db.php';

$page_title = 'Payment Failed';
$show_breadcrumb = false;

$order_id = $_GET['order_id'] ?? 0;
$error = $_GET['error'] ?? 'Payment processing failed';

if ($order_id > 0) {
    // Update order status
    $query = "UPDATE orders SET payment_status = 'failed', status = 'pending' WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();
    
    // Save failed transaction
    $txn_query = "INSERT INTO transactions (order_id, transaction_id, payment_method, 
                  amount, status, created_at) VALUES (?, ?, 'razorpay', 
                  (SELECT total FROM orders WHERE id = ?), 'failed', NOW())";
    
    $txn_stmt = $conn->prepare($txn_query);
    $txn_id = 'FAIL_' . time();
    $txn_stmt->bind_param("isi", $order_id, $txn_id, $order_id);
    $txn_stmt->execute();
    $txn_stmt->close();
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6 text-center">
        <div class="card border-danger shadow-sm">
            <div class="card-body py-5">
                <div class="mb-4">
                    <i class="fas fa-times-circle fa-5x text-danger"></i>
                </div>
                
                <h2 class="fw-bold mb-3">Payment Failed</h2>
                <p class="text-muted mb-4">
                    <?php echo htmlspecialchars($error); ?>
                </p>
                
                <?php if ($order_id): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Order #<?php echo $order_id; ?> is still pending. Please try again.
                </div>
                <?php endif; ?>
                
                <div class="d-grid gap-2 col-md-8 mx-auto">
                    <a href="razorpay.php" class="btn btn-primary">
                        <i class="fas fa-redo me-2"></i>Try Again
                    </a>
                    <a href="../checkout/" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Checkout
                    </a>
                </div>
                
                <div class="mt-4">
                    <small class="text-muted">
                        Need help? <a href="../contact/" class="text-decoration-none">Contact Support</a>
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>