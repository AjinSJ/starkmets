<?php
// starkmets/user/profile.php
// User profile management

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Only logged-in users can access
if (!is_logged_in()) {
    $_SESSION['redirect_url'] = 'profile.php';
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'My Profile';
$show_breadcrumb = true;
$page_css = ['style.css'];

$breadcrumbs = [
    ['title' => 'Profile', 'link' => '#', 'active' => true]
];

// Get user data
$query = "
    SELECT u.*, 
           (SELECT COUNT(*) FROM orders WHERE user_id = u.id) as order_count,
           (SELECT COUNT(*) FROM wishlist WHERE user_id = u.id) as wishlist_count,
           (SELECT COUNT(*) FROM product_ratings WHERE user_id = u.id) as rating_count
    FROM users u 
    WHERE u.id = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Initialize messages
$message = '';
$message_type = '';
$errors = [];

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $name = sanitize($_POST['name'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $city = sanitize($_POST['city'] ?? '');
        $state = sanitize($_POST['state'] ?? '');
        $country = sanitize($_POST['country'] ?? '');
        $zip_code = sanitize($_POST['zip_code'] ?? '');
        
        // Validation
        if (empty($name)) {
            $errors[] = 'Name is required.';
        }
        
        if (!empty($phone) && !preg_match('/^[0-9\-\+\s\(\)]{10,20}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        
        // Handle profile picture upload
        $profile_pic = $user['profile_pic'];
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_pic'];
            
            // Validate file
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $max_size = 2 * 1024 * 1024; // 2MB
            $file_type = mime_content_type($file['tmp_name']);
            
            if (!in_array($file_type, $allowed_types)) {
                $errors[] = 'Only JPG, PNG, GIF, and WebP images are allowed.';
            } elseif ($file['size'] > $max_size) {
                $errors[] = 'Profile picture must be less than 2MB.';
            } else {
                // Create upload directory if it doesn't exist
                $upload_dir = '../assets/uploads/users/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Generate unique filename
                $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $new_filename = 'user_' . $user_id . '_' . time() . '.' . $file_ext;
                $destination = $upload_dir . $new_filename;
                
                // Delete old profile picture if exists
                if (!empty($profile_pic) && file_exists($upload_dir . $profile_pic)) {
                    unlink($upload_dir . $profile_pic);
                }
                
                // Move uploaded file
                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    $profile_pic = $new_filename;
                } else {
                    $errors[] = 'Failed to upload profile picture.';
                }
            }
        }
        
        if (empty($errors)) {
            // Update user profile
            $update_query = "
                UPDATE users SET 
                    name = ?, 
                    phone = ?, 
                    address = ?, 
                    city = ?, 
                    state = ?, 
                    country = ?, 
                    zip_code = ?, 
                    profile_pic = ?,
                    updated_at = NOW()
                WHERE id = ?
            ";
            
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param(
                "ssssssssi", 
                $name, $phone, $address, $city, $state, $country, $zip_code, $profile_pic, $user_id
            );
            
            if ($update_stmt->execute()) {
                // Update session variables
                $_SESSION['user_name'] = $name;
                if ($profile_pic !== $user['profile_pic']) {
                    $_SESSION['profile_pic'] = $profile_pic;
                }
                
                // Log activity
                log_activity($user_id, 'update_profile', 'Updated profile information');
                
                $message = 'Profile updated successfully!';
                $message_type = 'success';
                
                // Refresh user data
                $stmt = $conn->prepare($query);
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();
                $stmt->close();
            } else {
                $errors[] = 'Failed to update profile. Please try again.';
            }
            $update_stmt->close();
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validation
        if (empty($current_password)) {
            $errors[] = 'Current password is required.';
        } elseif (empty($new_password)) {
            $errors[] = 'New password is required.';
        } elseif (strlen($new_password) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $errors[] = 'New passwords do not match.';
        }
        
        if (empty($errors)) {
            // Verify current password
            $check_query = "SELECT password FROM users WHERE id = ?";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param("i", $user_id);
            $check_stmt->execute();
            $check_stmt->bind_result($current_hash);
            $check_stmt->fetch();
            $check_stmt->close();
            
            if (password_verify($current_password . PEPPER_KEY, $current_hash)) {
                // Update password
                $new_hash = password_hash($new_password . PEPPER_KEY, PASSWORD_DEFAULT);
                $update_query = "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("si", $new_hash, $user_id);
                
                if ($update_stmt->execute()) {
                    // Log activity
                    log_activity($user_id, 'change_password', 'Changed password');
                    
                    $message = 'Password changed successfully!';
                    $message_type = 'success';
                    
                    // Send email notification
                    $subject = "Password Changed - " . SITE_NAME;
                    $body = "
                        <h3>Password Changed Successfully</h3>
                        <p>Your password was changed on " . date('F j, Y \a\t g:i A') . ".</p>
                        <p>If you did not make this change, please contact support immediately.</p>
                        <p>IP Address: " . $_SERVER['REMOTE_ADDR'] . "</p>
                    ";
                    // send_email($user['email'], $subject, $body);
                    
                } else {
                    $errors[] = 'Failed to change password. Please try again.';
                }
                $update_stmt->close();
            } else {
                $errors[] = 'Current password is incorrect.';
            }
        }
    }
}
?>

<?php include '../header.php'; ?>

<div class="row">
    <!-- Sidebar -->
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card border-0 shadow-sm">
            <!-- Profile Summary -->
            <div class="card-body text-center">
                <!-- Profile Picture -->
                <div class="mb-3">
                    <div class="position-relative d-inline-block">
                        <?php
                        $profile_pic_url = !empty($user['profile_pic']) 
                            ? '../assets/uploads/users/' . $user['profile_pic'] 
                            : 'https://ui-avatars.com/api/?name=' . urlencode($user['name']) . '&background=007bff&color=fff&size=150';
                        ?>
                        <img src="<?php echo $profile_pic_url; ?>" 
                             alt="Profile Picture" 
                             class="rounded-circle border" 
                             width="120" height="120"
                             style="object-fit: cover;">
                        <button class="btn btn-sm btn-primary position-absolute bottom-0 end-0 rounded-circle" 
                                style="width: 35px; height: 35px;"
                                data-bs-toggle="modal" data-bs-target="#profilePicModal">
                            <i class="fas fa-camera"></i>
                        </button>
                    </div>
                </div>
                
                <!-- User Info -->
                <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($user['name']); ?></h5>
                <p class="text-muted small mb-3">
                    <i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($user['email']); ?>
                </p>
                
                <!-- Member Since -->
                <div class="mb-3">
                    <small class="text-muted">
                        <i class="fas fa-calendar-alt me-1"></i>
                        Member since <?php echo date('M Y', strtotime($user['created_at'])); ?>
                    </small>
                </div>
            </div>
            
            <!-- Navigation -->
            <div class="list-group list-group-flush">
                <a href="profile.php" 
                   class="list-group-item list-group-item-action active">
                    <i class="fas fa-user-circle me-2"></i>My Profile
                </a>
                <a href="orders.php" 
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-shopping-bag me-2"></i>My Orders</span>
                    <span class="badge bg-primary rounded-pill"><?php echo $user['order_count']; ?></span>
                </a>
                <a href="wishlist.php" 
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-heart me-2"></i>Wishlist</span>
                    <span class="badge bg-danger rounded-pill"><?php echo $user['wishlist_count']; ?></span>
                </a>
                <a href="ratings.php" 
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-star me-2"></i>My Reviews</span>
                    <span class="badge bg-warning rounded-pill"><?php echo $user['rating_count']; ?></span>
                </a>
                <a href="notifications.php" 
                   class="list-group-item list-group-item-action">
                    <i class="fas fa-bell me-2"></i>Notifications
                </a>
                <a href="../cart/" 
                   class="list-group-item list-group-item-action">
                    <i class="fas fa-shopping-cart me-2"></i>Shopping Cart
                </a>
            </div>
            
            <!-- Account Stats -->
            <div class="card-footer bg-white">
                <div class="row text-center">
                    <div class="col-6">
                        <div class="text-primary fw-bold">$<?php echo number_format($user['total_spent'], 2); ?></div>
                        <small class="text-muted">Total Spent</small>
                    </div>
                    <div class="col-6">
                        <div class="text-primary fw-bold"><?php echo $user['order_count']; ?></div>
                        <small class="text-muted">Orders</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="col-lg-9 col-md-8">
        <!-- Messages -->
        <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <h5 class="alert-heading"><i class="fas fa-exclamation-triangle me-2"></i>Please fix the following errors:</h5>
            <ul class="mb-0">
                <?php foreach($errors as $error): ?>
                <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <!-- Profile Information Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-user-edit me-2"></i>Profile Information</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div class="row">
                        <!-- Basic Information -->
                        <div class="col-md-6">
                            <h6 class="fw-bold mb-3 border-bottom pb-2">Basic Information</h6>
                            
                            <!-- Name -->
                            <div class="mb-3">
                                <label for="name" class="form-label fw-bold">Full Name</label>
                                <input type="text" class="form-control" 
                                       id="name" name="name" 
                                       value="<?php echo htmlspecialchars($user['name']); ?>" 
                                       required>
                            </div>
                            
                            <!-- Email -->
                            <div class="mb-3">
                                <label class="form-label fw-bold">Email Address</label>
                                <input type="email" class="form-control" 
                                       value="<?php echo htmlspecialchars($user['email']); ?>" 
                                       readonly disabled>
                                <small class="text-muted">Email cannot be changed</small>
                            </div>
                            
                            <!-- Phone -->
                            <div class="mb-3">
                                <label for="phone" class="form-label fw-bold">Phone Number</label>
                                <input type="tel" class="form-control" 
                                       id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" 
                                       placeholder="Enter phone number">
                            </div>
                        </div>
                        
                        <!-- Address Information -->
                        <div class="col-md-6">
                            <h6 class="fw-bold mb-3 border-bottom pb-2">Address Information</h6>
                            
                            <!-- Address -->
                            <div class="mb-3">
                                <label for="address" class="form-label fw-bold">Address</label>
                                <textarea class="form-control" id="address" name="address" 
                                          rows="2"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                            </div>
                            
                            <!-- City & State -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="city" class="form-label fw-bold">City</label>
                                    <input type="text" class="form-control" 
                                           id="city" name="city" 
                                           value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="state" class="form-label fw-bold">State/Province</label>
                                    <input type="text" class="form-control" 
                                           id="state" name="state" 
                                           value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <!-- Country & ZIP -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="country" class="form-label fw-bold">Country</label>
                                    <select class="form-select" id="country" name="country">
                                        <option value="">Select Country</option>
                                        <option value="US" <?php echo ($user['country'] ?? '') == 'US' ? 'selected' : ''; ?>>United States</option>
                                        <option value="CA" <?php echo ($user['country'] ?? '') == 'CA' ? 'selected' : ''; ?>>Canada</option>
                                        <option value="UK" <?php echo ($user['country'] ?? '') == 'UK' ? 'selected' : ''; ?>>United Kingdom</option>
                                        <option value="AU" <?php echo ($user['country'] ?? '') == 'AU' ? 'selected' : ''; ?>>Australia</option>
                                        <option value="IN" <?php echo ($user['country'] ?? '') == 'IN' ? 'selected' : ''; ?>>India</option>
                                        <!-- Add more countries as needed -->
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="zip_code" class="form-label fw-bold">ZIP/Postal Code</label>
                                    <input type="text" class="form-control" 
                                           id="zip_code" name="zip_code" 
                                           value="<?php echo htmlspecialchars($user['zip_code'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Hidden file input for profile picture -->
                    <input type="file" id="profilePicInput" name="profile_pic" 
                           accept="image/*" class="d-none" 
                           onchange="this.form.submit()">
                    
                    <!-- Submit Button -->
                    <div class="text-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Account Security Card -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-shield-alt me-2"></i>Account Security</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="passwordForm">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="change_password" value="1">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <!-- Current Password -->
                            <div class="mb-3">
                                <label for="current_password" class="form-label fw-bold">Current Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" 
                                           id="current_password" name="current_password" 
                                           placeholder="Enter current password" required>
                                    <button type="button" class="btn btn-outline-secondary" 
                                            onclick="togglePassword('current_password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <!-- Last Password Change -->
                            <div class="mb-3">
                                <label class="form-label fw-bold">Last Password Change</label>
                                <input type="text" class="form-control" 
                                       value="<?php echo $user['updated_at'] ? date('F j, Y', strtotime($user['updated_at'])) : 'Never'; ?>" 
                                       readonly disabled>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <!-- New Password -->
                            <div class="mb-3">
                                <label for="new_password" class="form-label fw-bold">New Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" 
                                           id="new_password" name="new_password" 
                                           placeholder="Enter new password" required>
                                    <button type="button" class="btn btn-outline-secondary" 
                                            onclick="togglePassword('new_password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="form-text">
                                    <small>Must be at least 8 characters with mixed case, numbers, and symbols</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <!-- Confirm New Password -->
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label fw-bold">Confirm New Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" 
                                           id="confirm_password" name="confirm_password" 
                                           placeholder="Confirm new password" required>
                                    <button type="button" class="btn btn-outline-secondary" 
                                            onclick="togglePassword('confirm_password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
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
                    
                    <!-- Security Actions -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="d-grid">
                                <button type="submit" class="btn btn-warning">
                                    <i class="fas fa-key me-2"></i>Change Password
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-grid">
                                <a href="reset.php" class="btn btn-outline-danger">
                                    <i class="fas fa-question-circle me-2"></i>Forgot Password?
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
                
                <!-- Account Status -->
                <div class="mt-4 pt-3 border-top">
                    <h6 class="fw-bold mb-3">Account Status</h6>
                    <div class="row">
                        <div class="col-md-4 mb-2">
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    <i class="fas fa-check-circle fa-2x text-success"></i>
                                </div>
                                <div>
                                    <small class="text-muted">Email Verification</small>
                                    <div class="fw-bold">
                                        <?php echo $user['email_verified'] ? 'Verified' : 'Pending'; ?>
                                        <?php if (!$user['email_verified']): ?>
                                            <a href="#" class="small text-decoration-none">Resend</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    <i class="fas fa-user-shield fa-2x text-primary"></i>
                                </div>
                                <div>
                                    <small class="text-muted">Account Status</small>
                                    <div class="fw-bold text-capitalize"><?php echo $user['status']; ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    <i class="fas fa-calendar-alt fa-2x text-info"></i>
                                </div>
                                <div>
                                    <small class="text-muted">Last Login</small>
                                    <div class="fw-bold">
                                        <?php echo $user['last_login'] ? date('M j, Y', strtotime($user['last_login'])) : 'Never'; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Danger Zone -->
        <div class="card border-danger border-2 mt-4">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Danger Zone</h5>
            </div>
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h6 class="fw-bold">Delete Account</h6>
                        <p class="text-muted small mb-0">
                            Once you delete your account, there is no going back. All your data will be permanently removed.
                        </p>
                    </div>
                    <div class="col-md-4 text-end">
                        <button class="btn btn-outline-danger" 
                                data-bs-toggle="modal" data-bs-target="#deleteAccountModal">
                            <i class="fas fa-trash-alt me-2"></i>Delete Account
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Profile Picture Modal -->
<div class="modal fade" id="profilePicModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Change Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <div class="mb-4">
                    <div class="position-relative d-inline-block">
                        <img id="profilePreview" 
                             src="<?php echo $profile_pic_url; ?>" 
                             alt="Profile Preview" 
                             class="rounded-circle border" 
                             width="150" height="150"
                             style="object-fit: cover;">
                    </div>
                </div>
                
                <form method="POST" action="" enctype="multipart/form-data" id="profilePicForm">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div class="mb-3">
                        <input type="file" class="form-control" 
                               id="profilePicModalInput" name="profile_pic" 
                               accept="image/*" required>
                        <div class="form-text">
                            Maximum file size: 2MB. Allowed formats: JPG, PNG, GIF, WebP.
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload me-2"></i>Upload Picture
                        </button>
                        <?php if (!empty($user['profile_pic'])): ?>
                        <button type="button" class="btn btn-outline-danger" 
                                onclick="removeProfilePicture()">
                            <i class="fas fa-trash-alt me-2"></i>Remove Picture
                        </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Account Modal -->
<div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Delete Account</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <h6 class="alert-heading">Warning: This action cannot be undone!</h6>
                    <p class="mb-0">All your data including orders, reviews, and personal information will be permanently deleted.</p>
                </div>
                
                <form method="POST" action="delete-account.php" id="deleteAccountForm">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    
                    <div class="mb-3">
                        <label for="deletePassword" class="form-label fw-bold">
                            Enter your password to confirm:
                        </label>
                        <input type="password" class="form-control" 
                               id="deletePassword" name="password" required>
                    </div>
                    
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" 
                               id="confirmDelete" name="confirm_delete" required>
                        <label class="form-check-label" for="confirmDelete">
                            I understand that this action is irreversible
                        </label>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash-alt me-2"></i>Permanently Delete My Account
                        </button>
                    </div>
                </form>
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
document.getElementById('new_password')?.addEventListener('input', function(e) {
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

// Profile picture preview
document.getElementById('profilePicModalInput')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('profilePreview').src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
});

// Remove profile picture
function removeProfilePicture() {
    if (confirm('Are you sure you want to remove your profile picture?')) {
        fetch('remove-profile-pic.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'csrf_token=' + encodeURIComponent('<?php echo csrf_token(); ?>')
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Error removing profile picture.');
            }
        });
    }
}

// Form validation
document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
    const currentPassword = document.getElementById('current_password').value;
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = document.getElementById('confirm_password').value;
    
    if (newPassword.length < 8) {
        e.preventDefault();
        alert('New password must be at least 8 characters long.');
        return false;
    }
    
    if (newPassword !== confirmPassword) {
        e.preventDefault();
        alert('New passwords do not match.');
        return false;
    }
    
    return true;
});
</script>

<?php include '../footer.php'; ?>