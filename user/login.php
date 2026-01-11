<?php
// starkmets/user/login.php
// User login page

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Redirect if already logged in
if (is_logged_in()) {
    header('Location: ' . ($_SESSION['redirect_url'] ?? 'profile.php'));
    exit;
}

$page_title = 'Login';
$show_breadcrumb = true;
$page_css = ['style.css'];

$breadcrumbs = [
    ['title' => 'Login', 'link' => '#', 'active' => true]
];

// Handle login form submission
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $email = sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        // Validate input
        if (empty($email) || empty($password)) {
            $error = 'Please enter both email and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if user exists
            $query = "SELECT id, name, email, password, role, status, login_attempts, last_login 
                     FROM users WHERE email = ? LIMIT 1";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // Check account status
                if ($user['status'] === 'suspended') {
                    $error = 'Your account has been suspended. Please contact support.';
                } elseif ($user['status'] === 'pending') {
                    $error = 'Your account is pending approval. Please check your email.';
                } elseif ($user['status'] === 'inactive') {
                    $error = 'Your account is inactive. Please contact support.';
                } else {
                    // Check password
                    if (password_verify($password, $user['password'])) {
                        // Check if password needs rehash
                        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                            $new_hash = password_hash($password, PASSWORD_DEFAULT);
                            $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                            $update_stmt->bind_param("si", $new_hash, $user['id']);
                            $update_stmt->execute();
                            $update_stmt->close();
                        }
                        
                        // Reset login attempts
                        $reset_stmt = $conn->prepare("UPDATE users SET login_attempts = 0, last_login = NOW() WHERE id = ?");
                        $reset_stmt->bind_param("i", $user['id']);
                        $reset_stmt->execute();
                        $reset_stmt->close();
                        
                        // Set session variables
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_name'] = $user['name'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['user_role'] = $user['role'];
                        $_SESSION['logged_in'] = true;
                        $_SESSION['login_time'] = time();
                        
                        // Set remember me cookie
                        if ($remember) {
                            $token = bin2hex(random_bytes(32));
                            $expires = time() + (86400 * 30); // 30 days
                            
                            setcookie('remember_token', $token, $expires, '/', '', true, true);
                            
                            // Store token in database
                            $token_hash = password_hash($token, PASSWORD_DEFAULT);
                            $token_stmt = $conn->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                            $token_stmt->bind_param("si", $token_hash, $user['id']);
                            $token_stmt->execute();
                            $token_stmt->close();
                        }
                        
                        // Log activity
                        log_activity($user['id'], 'login', 'User logged in', "IP: {$_SERVER['REMOTE_ADDR']}");
                        
                        // Redirect to intended page or profile
                        $redirect_url = $_SESSION['redirect_url'] ?? 'profile.php';
                        unset($_SESSION['redirect_url']);
                        
                        $_SESSION['message'] = 'Login successful! Welcome back, ' . htmlspecialchars($user['name']) . '!';
                        $_SESSION['message_type'] = 'success';
                        header('Location: ' . $redirect_url);
                        exit;
                        
                    } else {
                        // Increment login attempts
                        $attempts = $user['login_attempts'] + 1;
                        $update_stmt = $conn->prepare("UPDATE users SET login_attempts = ? WHERE id = ?");
                        $update_stmt->bind_param("ii", $attempts, $user['id']);
                        $update_stmt->execute();
                        $update_stmt->close();
                        
                        // Check if account should be locked
                        if ($attempts >= 5) {
                            $lock_stmt = $conn->prepare("UPDATE users SET status = 'suspended' WHERE id = ?");
                            $lock_stmt->bind_param("i", $user['id']);
                            $lock_stmt->execute();
                            $lock_stmt->close();
                            
                            $error = 'Too many failed login attempts. Account has been suspended. Please contact support.';
                        } else {
                            $remaining = 5 - $attempts;
                            $error = "Invalid email or password. {$remaining} attempts remaining.";
                        }
                    }
                }
            } else {
                $error = 'Invalid email or password.';
            }
            
            $stmt->close();
        }
    }
}

// Get redirect URL if provided
$redirect = isset($_GET['redirect']) ? urldecode($_GET['redirect']) : '';
if ($redirect && !str_contains($redirect, 'logout.php')) {
    $_SESSION['redirect_url'] = $redirect;
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <!-- Login Header -->
                <div class="text-center mb-4">
                    <h2 class="fw-bold">Welcome Back</h2>
                    <p class="text-muted">Sign in to your account to continue</p>
                </div>
                
                <!-- Error Alert -->
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <form method="POST" action="" id="loginForm">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    
                    <!-- Email -->
                    <div class="mb-3">
                        <label for="email" class="form-label fw-bold">
                            <i class="fas fa-envelope me-2"></i>Email Address
                        </label>
                        <input type="email" class="form-control form-control-lg" 
                               id="email" name="email" 
                               value="<?php echo htmlspecialchars($email); ?>" 
                               placeholder="you@example.com" required>
                    </div>
                    
                    <!-- Password -->
                    <div class="mb-3">
                        <label for="password" class="form-label fw-bold">
                            <i class="fas fa-lock me-2"></i>Password
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control form-control-lg" 
                                   id="password" name="password" 
                                   placeholder="Enter your password" required>
                            <button type="button" class="btn btn-outline-secondary" 
                                    onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="text-end mt-2">
                            <a href="reset.php" class="text-decoration-none small">
                                <i class="fas fa-key me-1"></i>Forgot Password?
                            </a>
                        </div>
                    </div>
                    
                    <!-- Remember Me -->
                    <div class="mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" 
                                   id="remember" name="remember">
                            <label class="form-check-label" for="remember">
                                Remember me for 30 days
                            </label>
                        </div>
                    </div>
                    
                    <!-- Submit Button -->
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-sign-in-alt me-2"></i>Sign In
                        </button>
                    </div>
                </form>
                
                <!-- Divider -->
                <div class="text-center my-4">
                    <span class="text-muted">or continue with</span>
                </div>
                
                <!-- Social Login (Optional) -->
                <div class="row g-2 mb-4">
                    <div class="col-6">
                        <a href="#" class="btn btn-outline-dark w-100">
                            <i class="fab fa-google me-2"></i>Google
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="#" class="btn btn-outline-primary w-100">
                            <i class="fab fa-facebook-f me-2"></i>Facebook
                        </a>
                    </div>
                </div>
                
                <!-- Sign Up Link -->
                <div class="text-center mt-4">
                    <p class="text-muted mb-0">Don't have an account?</p>
                    <a href="register.php" class="fw-bold text-decoration-none">
                        Create an account
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Security Notice -->
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body p-3">
                <div class="d-flex">
                    <i class="fas fa-shield-alt text-primary me-3 fs-4"></i>
                    <div>
                        <h6 class="fw-bold mb-1">Secure Login</h6>
                        <p class="small text-muted mb-0">
                            Your login information is encrypted and secure. We never share your data.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle password visibility
function togglePassword(fieldId) {
    const field = document.getElementById(fieldId);
    const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
    field.setAttribute('type', type);
}

// Form validation
document.getElementById('loginForm').addEventListener('submit', function(e) {
    const email = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value.trim();
    
    if (!email || !password) {
        e.preventDefault();
        alert('Please fill in all required fields.');
    }
});
</script>

<?php include '../footer.php'; ?>