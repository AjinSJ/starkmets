<?php
// starkmets/user/register.php
// User registration page

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Redirect if already logged in
if (is_logged_in()) {
    header('Location: profile.php');
    exit;
}

$page_title = 'Create Account';
$show_breadcrumb = true;
$page_css = ['style.css'];

$breadcrumbs = [
    ['title' => 'Register', 'link' => '#', 'active' => true]
];

// Check if registration is enabled
if (!ENABLE_REGISTRATION) {
    $_SESSION['message'] = 'Registration is temporarily disabled. Please try again later.';
    $_SESSION['message_type'] = 'error';
    header('Location: login.php');
    exit;
}

// Handle registration form submission
$errors = [];
$success = false;
$form_data = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'address' => '',
    'city' => '',
    'state' => '',
    'country' => '',
    'zip_code' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        // Get form data
        $form_data['name'] = sanitize($_POST['name'] ?? '');
        $form_data['email'] = sanitize($_POST['email'] ?? '');
        $form_data['phone'] = sanitize($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $terms = isset($_POST['terms']);
        
        // Validation
        if (empty($form_data['name'])) {
            $errors[] = 'Full name is required.';
        } elseif (strlen($form_data['name']) < 2 || strlen($form_data['name']) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        
        if (empty($form_data['email'])) {
            $errors[] = 'Email address is required.';
        } elseif (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            // Check if email already exists
            $check_email = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $check_email->bind_param("s", $form_data['email']);
            $check_email->execute();
            $check_email->store_result();
            
            if ($check_email->num_rows > 0) {
                $errors[] = 'This email is already registered. Please use a different email or try logging in.';
            }
            $check_email->close();
        }
        
        if (!empty($form_data['phone'])) {
            // Simple phone validation
            if (!preg_match('/^[0-9\-\+\s\(\)]{10,20}$/', $form_data['phone'])) {
                $errors[] = 'Please enter a valid phone number.';
            }
        }
        
        if (empty($password)) {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        } elseif (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        } elseif (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number.';
        } elseif (!preg_match('/[\W_]/', $password)) {
            $errors[] = 'Password must contain at least one special character.';
        }
        
        if ($password !== $confirm_password) {
            $errors[] = 'Passwords do not match.';
        }
        
        if (!$terms) {
            $errors[] = 'You must agree to the Terms and Conditions.';
        }
        
        // If no errors, create account
        if (empty($errors)) {
            // Generate verification token
            $verification_token = bin2hex(random_bytes(32));
            
            // Hash password with pepper
            $password_hash = password_hash($password . PEPPER_KEY, PASSWORD_DEFAULT);
            
            // Prepare user data
            $status = 'active'; // Change to 'pending' if email verification required
            $email_verified = ENABLE_EMAIL_VERIFICATION ? 0 : 1;
            
            // Insert user
            $query = "
                INSERT INTO users (name, email, phone, password, verification_token, 
                                  status, email_verified, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ssssssi", 
                $form_data['name'],
                $form_data['email'],
                $form_data['phone'],
                $password_hash,
                $verification_token,
                $status,
                $email_verified
            );
            
            if ($stmt->execute()) {
                $user_id = $stmt->insert_id;
                
                // Log activity
                log_activity($user_id, 'register', 'New user registered', "Email: {$form_data['email']}");
                
                // Send welcome email
                if (ENABLE_EMAIL_VERIFICATION) {
                    // Send verification email
                    $verification_link = SITE_URL . "user/verify.php?token=" . $verification_token;
                    $subject = "Verify Your Email - " . SITE_NAME;
                    $message = "
                        <h2>Welcome to " . SITE_NAME . "!</h2>
                        <p>Thank you for registering. Please verify your email address by clicking the link below:</p>
                        <p><a href='{$verification_link}' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>Verify Email</a></p>
                        <p>Or copy this link: {$verification_link}</p>
                        <p>This link will expire in 24 hours.</p>
                    ";
                    
                    // In production, use proper email sending function
                    // send_email($form_data['email'], $subject, $message);
                } else {
                    // Send welcome email
                    $subject = "Welcome to " . SITE_NAME . "!";
                    $message = "
                        <h2>Welcome to " . SITE_NAME . "!</h2>
                        <p>Thank you for registering. Your account has been created successfully.</p>
                        <p>You can now login and start shopping.</p>
                        <p><a href='" . SITE_URL . "user/login.php'>Login to Your Account</a></p>
                    ";
                    
                    // In production, use proper email sending function
                    // send_email($form_data['email'], $subject, $message);
                }
                
                // Auto-login if email verification not required
                if (!$email_verified) {
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['user_name'] = $form_data['name'];
                    $_SESSION['user_email'] = $form_data['email'];
                    $_SESSION['user_role'] = 'user';
                    $_SESSION['logged_in'] = true;
                    $_SESSION['login_time'] = time();
                    
                    $_SESSION['message'] = 'Registration successful! Welcome to ' . SITE_NAME . '!';
                    $_SESSION['message_type'] = 'success';
                    
                    header('Location: profile.php');
                    exit;
                } else {
                    $success = true;
                }
                
                $stmt->close();
            } else {
                $errors[] = 'Registration failed. Please try again later.';
                error_log("Registration error: " . $stmt->error);
            }
        }
    }
}
?>

<?php include '../header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <!-- Registration Header -->
                <div class="text-center mb-4">
                    <h2 class="fw-bold">Create Your Account</h2>
                    <p class="text-muted">Join thousands of satisfied customers</p>
                </div>
                
                <!-- Success Message -->
                <?php if ($success): ?>
                <div class="alert alert-success">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-check-circle fa-2x me-3"></i>
                        <div>
                            <h4 class="alert-heading">Registration Successful!</h4>
                            <p class="mb-0">
                                Thank you for registering. <?php echo ENABLE_EMAIL_VERIFICATION ? 'Please check your email to verify your account.' : 'You can now login to your account.'; ?>
                            </p>
                            <div class="mt-3">
                                <a href="login.php" class="btn btn-success me-2">
                                    <i class="fas fa-sign-in-alt me-2"></i>Login Now
                                </a>
                                <a href="../index.php" class="btn btn-outline-success">
                                    <i class="fas fa-home me-2"></i>Go to Home
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                
                <!-- Error Alerts -->
                <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <h5 class="alert-heading"><i class="fas fa-exclamation-triangle me-2"></i>Please fix the following errors:</h5>
                    <ul class="mb-0">
                        <?php foreach($errors as $error): ?>
                        <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                
                <!-- Registration Form -->
                <form method="POST" action="" id="registerForm">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    
                    <div class="row">
                        <!-- Personal Information -->
                        <div class="col-md-6">
                            <h5 class="fw-bold mb-3 border-bottom pb-2">
                                <i class="fas fa-user me-2"></i>Personal Information
                            </h5>
                            
                            <!-- Full Name -->
                            <div class="mb-3">
                                <label for="name" class="form-label fw-bold">
                                    Full Name <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" 
                                       id="name" name="name" 
                                       value="<?php echo htmlspecialchars($form_data['name']); ?>" 
                                       placeholder="Enter your full name" required>
                                <div class="form-text">As it appears on your ID</div>
                            </div>
                            
                            <!-- Email -->
                            <div class="mb-3">
                                <label for="email" class="form-label fw-bold">
                                    Email Address <span class="text-danger">*</span>
                                </label>
                                <input type="email" class="form-control" 
                                       id="email" name="email" 
                                       value="<?php echo htmlspecialchars($form_data['email']); ?>" 
                                       placeholder="you@example.com" required>
                                <div class="form-text">We'll never share your email</div>
                            </div>
                            
                            <!-- Phone -->
                            <div class="mb-3">
                                <label for="phone" class="form-label fw-bold">
                                    Phone Number
                                </label>
                                <input type="tel" class="form-control" 
                                       id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($form_data['phone']); ?>" 
                                       placeholder="+1 (123) 456-7890">
                                <div class="form-text">Optional - for order updates</div>
                            </div>
                        </div>
                        
                        <!-- Account Security -->
                        <div class="col-md-6">
                            <h5 class="fw-bold mb-3 border-bottom pb-2">
                                <i class="fas fa-lock me-2"></i>Account Security
                            </h5>
                            
                            <!-- Password -->
                            <div class="mb-3">
                                <label for="password" class="form-label fw-bold">
                                    Password <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control" 
                                           id="password" name="password" 
                                           placeholder="Create a strong password" required>
                                    <button type="button" class="btn btn-outline-secondary" 
                                            onclick="togglePassword('password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="form-text">
                                    <small>
                                        <i class="fas fa-info-circle me-1"></i>
                                        Must be at least 8 characters with uppercase, lowercase, number, and special character
                                    </small>
                                </div>
                            </div>
                            
                            <!-- Confirm Password -->
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label fw-bold">
                                    Confirm Password <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control" 
                                           id="confirm_password" name="confirm_password" 
                                           placeholder="Confirm your password" required>
                                    <button type="button" class="btn btn-outline-secondary" 
                                            onclick="togglePassword('confirm_password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Password Strength -->
                            <div class="mb-4">
                                <div class="progress mb-2" style="height: 5px;">
                                    <div id="passwordStrength" class="progress-bar" 
                                         role="progressbar" style="width: 0%"></div>
                                </div>
                                <small id="passwordStrengthText" class="text-muted">
                                    Password strength: None
                                </small>
                            </div>
                            
                            <!-- Terms Agreement -->
                            <div class="mb-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" 
                                           id="terms" name="terms" required>
                                    <label class="form-check-label" for="terms">
                                        I agree to the 
                                        <a href="#" class="text-decoration-none">Terms & Conditions</a> 
                                        and 
                                        <a href="#" class="text-decoration-none">Privacy Policy</a>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Submit Button -->
                    <div class="d-grid gap-2 mt-3">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-user-plus me-2"></i>Create Account
                        </button>
                    </div>
                </form>
                
                <!-- Already Have Account -->
                <div class="text-center mt-4">
                    <p class="text-muted mb-0">Already have an account?</p>
                    <a href="login.php" class="fw-bold text-decoration-none">
                        <i class="fas fa-sign-in-alt me-1"></i>Sign In Here
                    </a>
                </div>
                
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Benefits -->
        <div class="row mt-4">
            <div class="col-md-4 mb-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body text-center">
                        <i class="fas fa-shopping-cart fa-2x text-primary mb-3"></i>
                        <h6 class="fw-bold">Easy Shopping</h6>
                        <p class="small text-muted mb-0">Fast checkout and order tracking</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body text-center">
                        <i class="fas fa-heart fa-2x text-primary mb-3"></i>
                        <h6 class="fw-bold">Wishlist</h6>
                        <p class="small text-muted mb-0">Save your favorite products</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body text-center">
                        <i class="fas fa-star fa-2x text-primary mb-3"></i>
                        <h6 class="fw-bold">Exclusive Offers</h6>
                        <p class="small text-muted mb-0">Member-only discounts & deals</p>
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

// Password strength checker
document.getElementById('password').addEventListener('input', function(e) {
    const password = e.target.value;
    const strengthBar = document.getElementById('passwordStrength');
    const strengthText = document.getElementById('passwordStrengthText');
    
    let strength = 0;
    let text = '';
    let color = '';
    
    // Check criteria
    if (password.length >= 8) strength += 20;
    if (/[A-Z]/.test(password)) strength += 20;
    if (/[a-z]/.test(password)) strength += 20;
    if (/[0-9]/.test(password)) strength += 20;
    if (/[\W_]/.test(password)) strength += 20;
    
    // Set strength level
    if (strength <= 20) {
        text = 'Very Weak';
        color = 'bg-danger';
    } else if (strength <= 40) {
        text = 'Weak';
        color = 'bg-warning';
    } else if (strength <= 60) {
        text = 'Fair';
        color = 'bg-info';
    } else if (strength <= 80) {
        text = 'Good';
        color = 'bg-primary';
    } else {
        text = 'Strong';
        color = 'bg-success';
    }
    
    // Update UI
    strengthBar.style.width = strength + '%';
    strengthBar.className = 'progress-bar ' + color;
    strengthText.textContent = 'Password strength: ' + text;
});

// Form validation
document.getElementById('registerForm')?.addEventListener('submit', function(e) {
    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm_password').value;
    const terms = document.getElementById('terms').checked;
    
    // Password match check
    if (password !== confirmPassword) {
        e.preventDefault();
        alert('Passwords do not match. Please check and try again.');
        document.getElementById('confirm_password').focus();
        return false;
    }
    
    // Terms check
    if (!terms) {
        e.preventDefault();
        alert('You must agree to the Terms and Conditions.');
        return false;
    }
    
    // Password strength check
    if (password.length < 8) {
        e.preventDefault();
        alert('Password must be at least 8 characters long.');
        return false;
    }
    
    return true;
});
</script>

<?php include '../footer.php'; ?>