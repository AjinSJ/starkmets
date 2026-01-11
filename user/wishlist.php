<?php
// starkmets/user/wishlist.php
// User wishlist management

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Only logged-in users can access
if (!is_logged_in()) {
    $_SESSION['redirect_url'] = 'wishlist.php';
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'My Wishlist';
$show_breadcrumb = true;
$page_css = ['style.css'];

$breadcrumbs = [
    ['title' => 'Account', 'link' => 'profile.php'],
    ['title' => 'Wishlist', 'link' => '#', 'active' => true]
];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validate_csrf($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Invalid security token';
        $_SESSION['message_type'] = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
        
        switch ($action) {
            case 'add_to_cart':
                // Add wishlist item to cart
                if ($product_id > 0) {
                    // Get product price
                    $price_query = "SELECT price FROM products WHERE id = ? AND status = 'active'";
                    $price_stmt = $conn->prepare($price_query);
                    $price_stmt->bind_param("i", $product_id);
                    $price_stmt->execute();
                    $price_result = $price_stmt->get_result();
                    
                    if ($price_result->num_rows > 0) {
                        $product = $price_result->fetch_assoc();
                        
                        // Add to cart
                        if (!isset($_SESSION['cart'])) {
                            $_SESSION['cart'] = [];
                        }
                        
                        $_SESSION['cart'][$product_id] = [
                            'quantity' => 1,
                            'price' => $product['price']
                        ];
                        
                        // Remove from wishlist
                        $delete_query = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
                        $delete_stmt = $conn->prepare($delete_query);
                        $delete_stmt->bind_param("ii", $user_id, $product_id);
                        $delete_stmt->execute();
                        $delete_stmt->close();
                        
                        $_SESSION['message'] = 'Product moved to cart successfully!';
                        $_SESSION['message_type'] = 'success';
                        
                        log_activity($user_id, 'wishlist_to_cart', 'Moved product from wishlist to cart', "Product ID: $product_id");
                    }
                    $price_stmt->close();
                }
                break;
                
            case 'remove':
                // Remove from wishlist
                if ($product_id > 0) {
                    $delete_query = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
                    $delete_stmt = $conn->prepare($delete_query);
                    $delete_stmt->bind_param("ii", $user_id, $product_id);
                    
                    if ($delete_stmt->execute()) {
                        $_SESSION['message'] = 'Product removed from wishlist';
                        $_SESSION['message_type'] = 'success';
                        
                        log_activity($user_id, 'remove_wishlist', 'Removed product from wishlist', "Product ID: $product_id");
                    }
                    $delete_stmt->close();
                }
                break;
                
            case 'clear_all':
                // Clear entire wishlist
                $clear_query = "DELETE FROM wishlist WHERE user_id = ?";
                $clear_stmt = $conn->prepare($clear_query);
                $clear_stmt->bind_param("i", $user_id);
                
                if ($clear_stmt->execute()) {
                    $_SESSION['message'] = 'Wishlist cleared successfully';
                    $_SESSION['message_type'] = 'success';
                    
                    log_activity($user_id, 'clear_wishlist', 'Cleared entire wishlist');
                }
                $clear_stmt->close();
                break;
        }
    }
    
    header('Location: wishlist.php');
    exit;
}

// Get wishlist items
$query = "
    SELECT w.*, p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
    FROM wishlist w
    JOIN products p ON w.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE w.user_id = ? AND p.status = 'active'
    ORDER BY w.added_at DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$wishlist_result = $stmt->get_result();

// Count wishlist items
$count_query = "SELECT COUNT(*) FROM wishlist WHERE user_id = ?";
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$count_stmt->bind_result($wishlist_count);
$count_stmt->fetch();
$count_stmt->close();
?>

<?php include '../header.php'; ?>

<div class="row mb-4">
    <div class="col">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h3 fw-bold mb-2">My Wishlist</h1>
                        <p class="text-muted mb-0">Save products you love for later</p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="text-danger display-6 fw-bold">
                            <?php echo $wishlist_count; ?>
                        </div>
                        <small class="text-muted">Saved Items</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Sidebar -->
    <div class="col-lg-3 col-md-4 mb-4">
        <!-- Wishlist Stats -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-heart me-2"></i>Wishlist Stats</h5>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <div class="text-danger fw-bold"><?php echo $wishlist_count; ?></div>
                        <small class="text-muted">Total Items</small>
                    </div>
                    <div class="col-6 mb-3">
                        <?php
                        $total_value_query = "
                            SELECT SUM(p.price) as total_value
                            FROM wishlist w
                            JOIN products p ON w.product_id = p.id
                            WHERE w.user_id = ?
                        ";
                        $value_stmt = $conn->prepare($total_value_query);
                        $value_stmt->bind_param("i", $user_id);
                        $value_stmt->execute();
                        $value_result = $value_stmt->get_result();
                        $total_value = $value_result->fetch_assoc()['total_value'] ?? 0;
                        $value_stmt->close();
                        ?>
                        <div class="text-danger fw-bold">$<?php echo number_format($total_value, 2); ?></div>
                        <small class="text-muted">Total Value</small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Actions -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="fas fa-cog me-2"></i>Quick Actions</h6>
                <div class="d-grid gap-2">
                    <?php if ($wishlist_count > 0): ?>
                    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#clearWishlistModal">
                        <i class="fas fa-trash-alt me-2"></i>Clear Wishlist
                    </button>
                    <button class="btn btn-primary btn-sm" id="addAllToCartBtn">
                        <i class="fas fa-cart-plus me-2"></i>Add All to Cart
                    </button>
                    <?php endif; ?>
                    <a href="../products/" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-plus me-2"></i>Add More Items
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Categories -->
        <?php if ($wishlist_count > 0): ?>
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-tags me-2"></i>Wishlist by Category</h5>
            </div>
            <div class="card-body">
                <?php
                $category_query = "
                    SELECT c.name, COUNT(w.product_id) as item_count
                    FROM wishlist w
                    JOIN products p ON w.product_id = p.id
                    JOIN categories c ON p.category_id = c.id
                    WHERE w.user_id = ?
                    GROUP BY c.id
                    ORDER BY item_count DESC
                ";
                $category_stmt = $conn->prepare($category_query);
                $category_stmt->bind_param("i", $user_id);
                $category_stmt->execute();
                $category_result = $category_stmt->get_result();
                
                while($category = $category_result->fetch_assoc()):
                ?>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted"><?php echo htmlspecialchars($category['name']); ?></span>
                    <span class="badge bg-primary rounded-pill"><?php echo $category['item_count']; ?></span>
                </div>
                <?php endwhile; ?>
                <?php $category_stmt->close(); ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Wishlist Items -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Saved Products</h5>
                            <span class="badge bg-danger">
                                <?php echo $wishlist_count; ?> items
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <?php if ($wishlist_count > 0): ?>
                        <a href="../cart/" class="btn btn-primary">
                            <i class="fas fa-shopping-cart me-2"></i>View Cart
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Wishlist Items -->
        <?php if ($wishlist_result->num_rows > 0): ?>
            <div class="row">
                <?php while($item = $wishlist_result->fetch_assoc()): 
                    $image_path = !empty($item['image']) ? '../assets/uploads/products/' . $item['image'] : 'https://via.placeholder.com/300x200';
                    $discounted_price = $item['price'];
                    if ($item['discount'] > 0) {
                        $discounted_price = $item['price'] - ($item['price'] * $item['discount'] / 100);
                    }
                ?>
                <div class="col-xl-4 col-lg-4 col-md-6 mb-4">
                    <div class="card product-card h-100 border-0 shadow-sm">
                        <div class="position-relative">
                            <a href="../products/view.php?id=<?php echo $item['id']; ?>">
                                <img src="<?php echo $image_path; ?>" 
                                     class="card-img-top" 
                                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                                     style="height: 200px; object-fit: cover;">
                            </a>
                            <?php if ($item['discount'] > 0): ?>
                                <span class="badge bg-danger position-absolute top-0 end-0 m-2">
                                    -<?php echo $item['discount']; ?>%
                                </span>
                            <?php endif; ?>
                            <?php if ($item['featured']): ?>
                                <span class="badge bg-warning text-dark position-absolute top-0 start-0 m-2">
                                    <i class="fas fa-star me-1"></i>Featured
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <h6 class="card-title fw-bold">
                                <a href="../products/view.php?id=<?php echo $item['id']; ?>" 
                                   class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($item['name']); ?>
                                </a>
                            </h6>
                            
                            <div class="mb-2">
                                <a href="../products/index.php?category=<?php echo $item['category_id']; ?>" 
                                   class="text-muted small text-decoration-none">
                                    <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($item['category_name']); ?>
                                </a>
                            </div>

                            <!-- Rating -->
                            <div class="mb-2">
                                <?php
                                $avg_rating = $item['avg_rating'] ?? 0;
                                $rating_count = $item['rating_count'] ?? 0;
                                for ($i = 1; $i <= 5; $i++):
                                    if ($i <= floor($avg_rating)):
                                ?>
                                    <i class="fas fa-star text-warning small"></i>
                                <?php elseif ($i == ceil($avg_rating) && fmod($avg_rating, 1) >= 0.5): ?>
                                    <i class="fas fa-star-half-alt text-warning small"></i>
                                <?php else: ?>
                                    <i class="far fa-star text-warning small"></i>
                                <?php endif; endfor; ?>
                                <small class="text-muted">(<?php echo $rating_count; ?>)</small>
                            </div>

                            <!-- Price -->
                            <div class="mb-3">
                                <span class="text-primary fw-bold fs-5">
                                    $<?php echo number_format($discounted_price, 2); ?>
                                </span>
                                <?php if ($item['discount'] > 0): ?>
                                    <small class="text-muted text-decoration-line-through ms-2">
                                        $<?php echo number_format($item['price'], 2); ?>
                                    </small>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Stock Status -->
                            <?php if ($item['product_type'] == 'physical'): ?>
                            <div class="mb-3">
                                <?php if ($item['stock_quantity'] > 10): ?>
                                    <span class="badge bg-success">
                                        <i class="fas fa-check-circle me-1"></i>In Stock
                                    </span>
                                <?php elseif ($item['stock_quantity'] > 0): ?>
                                    <span class="badge bg-warning text-dark">
                                        <i class="fas fa-exclamation-circle me-1"></i>Low Stock
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">
                                        <i class="fas fa-times-circle me-1"></i>Out of Stock
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <form method="POST" action="" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                    <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash-alt me-1"></i>Remove
                                    </button>
                                </form>
                                
                                <?php if ($item['stock_quantity'] > 0 || $item['product_type'] != 'physical'): ?>
                                <form method="POST" action="" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                    <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action" value="add_to_cart">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fas fa-cart-plus me-1"></i>Add to Cart
                                    </button>
                                </form>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-secondary" disabled>
                                        <i class="fas fa-ban me-1"></i>Out of Stock
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
            
            <!-- Share Wishlist -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body text-center">
                    <h5 class="fw-bold mb-3">Share Your Wishlist</h5>
                    <p class="text-muted mb-4">Let friends and family know what you want</p>
                    <div class="d-flex justify-content-center gap-3">
                        <button class="btn btn-outline-primary">
                            <i class="fab fa-facebook-f me-2"></i>Share on Facebook
                        </button>
                        <button class="btn btn-outline-info">
                            <i class="fab fa-twitter me-2"></i>Share on Twitter
                        </button>
                        <button class="btn btn-outline-success">
                            <i class="fab fa-whatsapp me-2"></i>Share on WhatsApp
                        </button>
                    </div>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Empty Wishlist -->
            <div class="text-center py-5">
                <i class="fas fa-heart fa-4x text-muted mb-4"></i>
                <h4>Your wishlist is empty</h4>
                <p class="text-muted">Save products you love by clicking the heart icon</p>
                <div class="mt-4">
                    <a href="../products/" class="btn btn-primary me-3">
                        <i class="fas fa-shopping-bag me-2"></i>Browse Products
                    </a>
                    <a href="../products/physical.php" class="btn btn-outline-primary">
                        <i class="fas fa-cube me-2"></i>Physical Products
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Clear Wishlist Modal -->
<div class="modal fade" id="clearWishlistModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Clear Wishlist</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to clear your entire wishlist? This action cannot be undone.</p>
                <p class="text-muted small">All <?php echo $wishlist_count; ?> items will be removed.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="action" value="clear_all">
                    <button type="submit" class="btn btn-danger">Clear All</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Add all to cart
document.getElementById('addAllToCartBtn')?.addEventListener('click', function() {
    if (confirm('Add all wishlist items to cart?')) {
        // Create form with all product IDs
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = 'csrf_token';
        csrfInput.value = '<?php echo csrf_token(); ?>';
        form.appendChild(csrfInput);
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'add_all_to_cart';
        form.appendChild(actionInput);
        
        <?php
        // Add all product IDs
        $wishlist_result->data_seek(0);
        while($item = $wishlist_result->fetch_assoc()):
        ?>
        const input<?php echo $item['id']; ?> = document.createElement('input');
        input<?php echo $item['id']; ?>.type = 'hidden';
        input<?php echo $item['id']; ?>.name = 'product_ids[]';
        input<?php echo $item['id']; ?>.value = '<?php echo $item['id']; ?>';
        form.appendChild(input<?php echo $item['id']; ?>);
        <?php endwhile; ?>
        
        document.body.appendChild(form);
        form.submit();
    }
});

// Share wishlist
function shareWishlist(platform) {
    const title = 'My Wishlist from <?php echo SITE_NAME; ?>';
    const url = window.location.href;
    const text = 'Check out my wishlist!';
    
    let shareUrl = '';
    
    switch(platform) {
        case 'facebook':
            shareUrl = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`;
            break;
        case 'twitter':
            shareUrl = `https://twitter.com/intent/tweet?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`;
            break;
        case 'whatsapp':
            shareUrl = `https://wa.me/?text=${encodeURIComponent(text + ' ' + url)}`;
            break;
    }
    
    if (shareUrl) {
        window.open(shareUrl, '_blank', 'width=600,height=400');
    }
}
</script>

<?php 
// Close database connections
$stmt->close();
$wishlist_result->close();

include '../footer.php'; 
?>