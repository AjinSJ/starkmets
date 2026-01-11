<?php
// starkmets/header.php
// Main website header with navigation

// Start output buffering
ob_start();

// Check if config is loaded
if (!defined('SITE_NAME')) {
    require_once 'config.php';
}

// Include database connection
require_once 'includes/db.php';
require_once 'includes/auth.php';

// Get current page
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo SITE_NAME; ?> - <?php echo isset($page_title) ? $page_title : 'Premium Products & Projects'; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <!-- Page-specific CSS -->
    <?php if (isset($page_css)): ?>
        <?php foreach($page_css as $css): ?>
            <link href="assets/css/<?php echo $css; ?>" rel="stylesheet">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>
    <!-- Header Section -->
    <header class="bg-white shadow-sm sticky-top">
        <div class="container">
            <!-- Top Bar -->
            <div class="top-bar py-2 border-bottom d-none d-md-block">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="contact-info">
                            <span class="me-3"><i class="fas fa-phone me-1"></i> +1 234 567 8900</span>
                            <span><i class="fas fa-envelope me-1"></i> support@starkmets.com</span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <div class="social-links">
                            <a href="#" class="text-dark me-2"><i class="fab fa-facebook-f"></i></a>
                            <a href="#" class="text-dark me-2"><i class="fab fa-twitter"></i></a>
                            <a href="#" class="text-dark me-2"><i class="fab fa-instagram"></i></a>
                            <a href="#" class="text-dark"><i class="fab fa-linkedin-in"></i></a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Navigation -->
            <nav class="navbar navbar-expand-lg navbar-light py-3">
                <div class="container-fluid">
                    <!-- Logo -->
                    <a class="navbar-brand fw-bold fs-3 text-primary" href="index.php">
                        <i class="fas fa-bolt me-2"></i><?php echo SITE_NAME; ?>
                    </a>

                    <!-- Mobile Toggle -->
                    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                        <span class="navbar-toggler-icon"></span>
                    </button>

                    <!-- Navigation Links -->
                    <div class="collapse navbar-collapse" id="navbarNav">
                        <ul class="navbar-nav mx-auto">
                            <li class="nav-item">
                                <a class="nav-link <?php echo $current_page == 'index.php' ? 'active fw-bold' : ''; ?>" href="index.php">
                                    <i class="fas fa-home me-1"></i> Home
                                </a>
                            </li>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle <?php echo in_array($current_page, ['physical.php', 'digital.php', 'project.php']) ? 'active fw-bold' : ''; ?>" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-box me-1"></i> Products
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="products/physical.php"><i class="fas fa-cube me-2"></i>Physical Products</a></li>
                                    <li><a class="dropdown-item" href="products/digital.php"><i class="fas fa-file-download me-2"></i>Digital Products</a></li>
                                    <li><a class="dropdown-item" href="products/project.php"><i class="fas fa-project-diagram me-2"></i>Projects</a></li>
                                </ul>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#">
                                    <i class="fas fa-info-circle me-1"></i> About
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#">
                                    <i class="fas fa-headset me-1"></i> Support
                                </a>
                            </li>
                        </ul>

                        <!-- User Actions -->
                        <div class="d-flex align-items-center">
                            <!-- Search -->
                            <div class="search-box me-3 d-none d-md-block">
                                <form action="products/" method="GET" class="d-flex">
                                    <input type="text" class="form-control form-control-sm" placeholder="Search products..." name="search">
                                    <button type="submit" class="btn btn-primary btn-sm ms-1">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </form>
                            </div>

                            <!-- Wishlist -->
                            <a href="user/wishlist.php" class="btn btn-outline-primary btn-sm me-2 position-relative">
                                <i class="fas fa-heart"></i>
                                <?php if (isset($_SESSION['user_id'])): ?>
                                    <?php
                                    $wishlist_count = 0;
                                    $user_id = $_SESSION['user_id'];
                                    $stmt = $conn->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
                                    $stmt->bind_param("i", $user_id);
                                    $stmt->execute();
                                    $stmt->bind_result($wishlist_count);
                                    $stmt->fetch();
                                    $stmt->close();
                                    ?>
                                    <?php if ($wishlist_count > 0): ?>
                                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                            <?php echo $wishlist_count; ?>
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </a>

                            <!-- Cart -->
                            <a href="cart/" class="btn btn-outline-primary btn-sm me-3 position-relative">
                                <i class="fas fa-shopping-cart"></i>
                                <?php
                                $cart_count = 0;
                                if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
                                    $cart_count = count($_SESSION['cart']);
                                }
                                ?>
                                <?php if ($cart_count > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                        <?php echo $cart_count; ?>
                                    </span>
                                <?php endif; ?>
                            </a>

                            <!-- User Profile -->
                            <div class="dropdown">
                                <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-user me-1"></i>
                                    <?php if (isLoggedIn()): ?>
                                        <?php echo htmlspecialchars($_SESSION['user_name']); ?>
                                    <?php else: ?>
                                        Account
                                    <?php endif; ?>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <?php if (isLoggedIn()): ?>
                                        <li><a class="dropdown-item" href="user/profile.php"><i class="fas fa-user-circle me-2"></i>My Profile</a></li>
                                        <li><a class="dropdown-item" href="user/orders.php"><i class="fas fa-shopping-bag me-2"></i>My Orders</a></li>
                                        <li><a class="dropdown-item" href="user/wishlist.php"><i class="fas fa-heart me-2"></i>Wishlist</a></li>
                                        <li><a class="dropdown-item" href="user/ratings.php"><i class="fas fa-star me-2"></i>My Ratings</a></li>
                                        <li><a class="dropdown-item" href="user/notifications.php"><i class="fas fa-bell me-2"></i>Notifications</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="user/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                    <?php else: ?>
                                        <li><a class="dropdown-item" href="user/login.php"><i class="fas fa-sign-in-alt me-2"></i>Login</a></li>
                                        <li><a class="dropdown-item" href="user/register.php"><i class="fas fa-user-plus me-2"></i>Register</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="user/reset.php"><i class="fas fa-key me-2"></i>Reset Password</a></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main class="py-4">
        <div class="container">
            <!-- Breadcrumbs -->
            <?php if (isset($show_breadcrumb) && $show_breadcrumb): ?>
                <nav aria-label="breadcrumb" class="mb-4">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                        <?php if (isset($breadcrumbs)): ?>
                            <?php foreach($breadcrumbs as $crumb): ?>
                                <?php if (isset($crumb['active']) && $crumb['active']): ?>
                                    <li class="breadcrumb-item active"><?php echo $crumb['title']; ?></li>
                                <?php else: ?>
                                    <li class="breadcrumb-item"><a href="<?php echo $crumb['link']; ?>"><?php echo $crumb['title']; ?></a></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ol>
                </nav>
            <?php endif; ?>

            <!-- Messages/Alerts -->
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message_type']; ?> alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['message'], $_SESSION['message_type']); ?>
            <?php endif; ?>