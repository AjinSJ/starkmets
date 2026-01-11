<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: ../user/login.php?redirect=' . urlencode('payment/'));
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'Payment Methods';
$show_breadcrumb = true;

// Get user's payment methods (if any)
$query = "SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$transactions = $stmt->get_result();
$stmt->close();
?>

<?php include '../header.php'; ?>

<div class="row">
    <div class="col-md-8 mx-auto">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-credit-card me-2"></i>Payment Methods</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card border">
                            <div class="card-body text-center">
                                <i class="fas fa-rupee-sign fa-3x text-primary mb-3"></i>
                                <h5>Razorpay</h5>
                                <p class="text-muted">Secure online payments</p>
                                <a href="razorpay.php" class="btn btn-primary">Pay with Razorpay</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border">
                            <div class="card-body text-center">
                                <i class="fas fa-money-bill-alt fa-3x text-success mb-3"></i>
                                <h5>Cash on Delivery</h5>
                                <p class="text-muted">Pay when you receive</p>
                                <a href="../checkout/?method=cod" class="btn btn-success">Select COD</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($transactions->num_rows > 0): ?>
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Transactions</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Transaction ID</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($txn = $transactions->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($txn['created_at'])); ?></td>
                                <td><small><?php echo substr($txn['transaction_id'], 0, 15) . '...'; ?></small></td>
                                <td class="fw-bold">$<?php echo number_format($txn['amount'], 2); ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $txn['status'] == 'completed' ? 'success' : 
                                               ($txn['status'] == 'pending' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($txn['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../footer.php'; ?>