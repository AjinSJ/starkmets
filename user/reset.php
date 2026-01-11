<?php
require_once '../config.php';
require_once '../includes/db.php';

$page_title = 'Reset Password';
$show_breadcrumb = true;
$message = '';
$message_type = '';

// Handle password reset
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    $token = bin2hex(random_bytes(32));
    
    if (empty($email)) {
        $message = 'Please enter your email address';
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Invalid email address';
        $message_type = 'error';
    } else {
        // Check if user exists
        $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Save reset token
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
            $update = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
            $update->bind_param("ssi", $token, $expires, $user['id']);
            $update->execute();
            $update->close();
            
            // Send reset email (in production)
            $reset_link = SITE_URL . "user/reset-confirm.php?token=" . $token;
            // send_email($email, 'Password Reset', "Reset link: $reset_link");
            
            $message = 'Password reset link sent to your email';
            $message_type = 'success';
        } else {
            $message = 'Email not found';
            $message_type = 'error';
        }
        $stmt->close();
    }
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h2 class="text-center mb-4">Reset Password</h2>
                
                <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type == 'error' ? 'danger' : 'success'; ?>">
                    <?php echo $message; ?>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" name="email" required>
                        <div class="form-text">Enter your registered email address</div>
                    </div>
                    
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">Send Reset Link</button>
                    </div>
                </form>
                
                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none">Back to Login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>