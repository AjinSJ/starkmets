<?php
// starkmets/products/view.php
// Product detail page

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Check if product ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['message'] = 'Product not found';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product_id = intval($_GET['id']);

// Get product details
$query = "
    SELECT p.*, c.category_name, c.slug as category_slug,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count,
           u.name as seller_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.id = ? AND p.status = 'active'
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    $_SESSION['message'] = 'Product not found or no longer available';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product = $result->fetch_assoc();
$stmt->close();

// Update view count
$update_view = $conn->prepare("UPDATE products SET view_count = view_count + 1 WHERE id = ?");
$update_view->bind_param("i", $product_id);
$update_view->execute();
$update_view->close();

// Set page title and breadcrumbs
$page_title = $product['name'];
$show_breadcrumb = true;
$page_css = ['style.css', 'ratings.css'];
$page_js = ['script.js', 'ratings.js'];

$breadcrumbs = [
    ['title' => 'Products', 'link' => 'index.php'],
    ['title' => htmlspecialchars($product['category_name']), 'link' => 'index.php?category=' . $product['category_id']],
    ['title' => htmlspecialchars($product['name']), 'link' => '#', 'active' => true]
];

// Calculate discounted price
$discounted_price = $product['price'];
if ($product['discount'] > 0) {
    $discounted_price = $product['price'] - ($product['price'] * $product['discount'] / 100);
}

// Get product images
$images = [];
if (!empty($product['image'])) {
    $images[] = '../assets/uploads/products/' . $product['image'];
}
if (!empty($product['images'])) {
    $additional_images = json_decode($product['images'], true);
    if (is_array($additional_images)) {
        foreach ($additional_images as $img) {
            if (!empty($img)) {
                $images[] = '../assets/uploads/products/' . $img;
            }
        }
    }
}

// Get specifications
$specifications = [];
if (!empty($product['specifications'])) {
    $specifications = json_decode($product['specifications'], true);
}

// Get related products
$related_query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.category_id = ? AND p.id != ? AND p.status = 'active'
    ORDER BY RAND()
    LIMIT 4
";

$related_stmt = $conn->prepare($related_query);
$related_stmt->bind_param("ii", $product['category_id'], $product_id);
$related_stmt->execute();
$related_products = $related_stmt->get_result();

// Get ratings for this product
$ratings_query = "
    SELECT pr.*, u.name as user_name, u.profile_pic,
           DATE_FORMAT(pr.created_at, '%M %d, %Y') as review_date
    FROM product_ratings pr
    JOIN users u ON pr.user_id = u.id
    WHERE pr.product_id = ? AND pr.status = 'approved'
    ORDER BY pr.created_at DESC
    LIMIT 10
";

$ratings_stmt = $conn->prepare($ratings_query);
$ratings_stmt->bind_param("i", $product_id);
$ratings_stmt->execute();
$ratings_result = $ratings_stmt->get_result();

// Check if user has purchased this product (for rating eligibility)
$has_purchased = false;
$can_rate = false;
if (is_logged_in()) {
    $user_id = $_SESSION['user_id'];
    
    // Check purchase
    $purchase_check = "
        SELECT COUNT(*) 
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? 
          AND oi.product_id = ?
          AND o.status = 'delivered'
          AND o.payment_status = 'completed'
    ";
    
    $purchase_stmt = $conn->prepare($purchase_check);
    $purchase_stmt->bind_param("ii", $user_id, $product_id);
    $purchase_stmt->execute();
    $purchase_stmt->bind_result($purchase_count);
    $purchase_stmt->fetch();
    $purchase_stmt->close();
    
    $has_purchased = $purchase_count > 0;
    
    // Check if already rated
    $rating_check = "SELECT id FROM product_ratings WHERE user_id = ? AND product_id = ?";
    $rating_stmt = $conn->prepare($rating_check);
    $rating_stmt->bind_param("ii", $user_id, $product_id);
    $rating_stmt->execute();
    $rating_stmt->store_result();
    $has_rated = $rating_stmt->num_rows > 0;
    $rating_stmt->close();
    
    $can_rate = $has_purchased && !$has_rated;
}

// For projects, get bids
$bids = [];
if ($product['product_type'] == 'project' && is_logged_in()) {
    $bids_query = "
        SELECT pb.*, u.name as bidder_name, u.profile_pic,
               DATE_FORMAT(pb.created_at, '%M %d, %Y') as bid_date
        FROM project_bids pb
        JOIN users u ON pb.user_id = u.id
        WHERE pb.project_id = ? AND pb.status = 'pending'
        ORDER BY pb.bid_amount ASC
        LIMIT 10
    ";
    
    $bids_stmt = $conn->prepare($bids_query);
    $bids_stmt->bind_param("i", $product_id);
    $bids_stmt->execute();
    $bids_result = $bids_stmt->get_result();
    
    // Check if user has already bid
    $user_bid_check = "
        SELECT id, bid_amount, status 
        FROM project_bids 
        WHERE project_id = ? AND user_id = ?
    ";
    $user_bid_stmt = $conn->prepare($user_bid_check);
    $user_bid_stmt->bind_param("ii", $product_id, $_SESSION['user_id']);
    $user_bid_stmt->execute();
    $user_bid_result = $user_bid_stmt->get_result();
    $user_bid = $user_bid_result->fetch_assoc();
    $user_bid_stmt->close();
}
?>

<?php include '../header.php'; ?>

<!-- Product Details -->
<div class="row mb-5">
    <!-- Product Images -->
    <div class="col-lg-6 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <!-- Main Image -->
                <div class="text-center mb-3">
                    <img id="mainProductImage" 
                         src="<?php echo $images[0] ?? 'https://via.placeholder.com/500x500'; ?>" 
                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                         class="img-fluid rounded" 
                         style="max-height: 400px; object-fit: contain;">
                </div>
                
                <!-- Thumbnail Images -->
                <?php if (count($images) > 1): ?>
                <div class="row g-2">
                    <?php foreach($images as $index => $image): ?>
                    <div class="col-3">
                        <img src="<?php echo $image; ?>" 
                             alt="Thumbnail <?php echo $index + 1; ?>"
                             class="img-thumbnail cursor-pointer <?php echo $index == 0 ? 'active' : ''; ?>"
                             style="height: 80px; object-fit: cover;"
                             onclick="changeMainImage(this, '<?php echo $image; ?>')">
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Product Type Badge -->
                <div class="mt-3">
                    <?php
                    $type_badges = [
                        'physical' => ['color' => 'primary', 'icon' => 'cube', 'text' => 'Physical Product'],
                        'digital' => ['color' => 'success', 'icon' => 'file-download', 'text' => 'Digital Product'],
                        'project' => ['color' => 'info', 'icon' => 'project-diagram', 'text' => 'Project']
                    ];
                    $badge = $type_badges[$product['product_type']];
                    ?>
                    <span class="badge bg-<?php echo $badge['color']; ?> fs-6 p-2">
                        <i class="fas fa-<?php echo $badge['icon']; ?> me-2"></i><?php echo $badge['text']; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Info -->
    <div class="col-lg-6 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <!-- Category -->
                <div class="mb-3">
                    <a href="index.php?category=<?php echo $product['category_id']; ?>" 
                       class="text-decoration-none text-muted">
                        <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($product['category_name']); ?>
                    </a>
                </div>

                <!-- Product Name -->
                <h1 class="h2 fw-bold mb-3"><?php echo htmlspecialchars($product['name']); ?></h1>

                <!-- Rating -->
                <div class="mb-3">
                    <div class="d-flex align-items-center">
                        <div class="me-3">
                            <?php
                            $avg_rating = $product['avg_rating'] ?? 0;
                            $rating_count = $product['rating_count'] ?? 0;
                            for ($i = 1; $i <= 5; $i++):
                                if ($i <= floor($avg_rating)):
                            ?>
                                <i class="fas fa-star text-warning fs-5"></i>
                            <?php elseif ($i == ceil($avg_rating) && fmod($avg_rating, 1) >= 0.5): ?>
                                <i class="fas fa-star-half-alt text-warning fs-5"></i>
                            <?php else: ?>
                                <i class="far fa-star text-warning fs-5"></i>
                            <?php endif; endfor; ?>
                        </div>
                        <span class="text-muted">(<?php echo $rating_count; ?> ratings)</span>
                        <a href="#reviews" class="ms-3 text-decoration-none">View all reviews</a>
                    </div>
                </div>

                <!-- Price -->
                <div class="mb-4">
                    <div class="d-flex align-items-center">
                        <span class="text-primary fw-bold fs-2">
                            <?php echo CURRENCY_SYMBOL . number_format($discounted_price, 2); ?>
                        </span>
                        <?php if ($product['discount'] > 0): ?>
                            <span class="text-muted text-decoration-line-through fs-4 ms-3">
                                <?php echo CURRENCY_SYMBOL . number_format($product['price'], 2); ?>
                            </span>
                            <span class="badge bg-danger ms-3 fs-6 p-2">
                                Save <?php echo $product['discount']; ?>%
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- SKU and Stock -->
                <div class="mb-4">
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">SKU:</span>
                            <strong><?php echo htmlspecialchars($product['sku']); ?></strong>
                        </div>
                        <?php if ($product['product_type'] == 'physical'): ?>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Stock:</span>
                            <?php if ($product['stock_quantity'] > 10): ?>
                                <span class="badge bg-success">In Stock (<?php echo $product['stock_quantity']; ?> units)</span>
                            <?php elseif ($product['stock_quantity'] > 0): ?>
                                <span class="badge bg-warning text-dark">Low Stock (<?php echo $product['stock_quantity']; ?> units)</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Out of Stock</span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Short Description -->
                <?php if (!empty($product['short_description'])): ?>
                <div class="mb-4">
                    <h5 class="h6 fw-bold">Quick Overview</h5>
                    <p class="text-muted"><?php echo nl2br(htmlspecialchars($product['short_description'])); ?></p>
                </div>
                <?php endif; ?>

                <!-- Project Specific Info -->
                <?php if ($product['product_type'] == 'project'): ?>
                <div class="mb-4 border-top pt-3">
                    <h5 class="h6 fw-bold mb-3">Project Details</h5>
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Budget:</span>
                            <strong class="text-primary"><?php echo CURRENCY_SYMBOL . number_format($product['price'], 2); ?></strong>
                        </div>
                        <?php if (!empty($product['project_deadline'])): ?>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Deadline:</span>
                            <strong><?php echo date('M d, Y', strtotime($product['project_deadline'])); ?></strong>
                            <?php
                            $deadline = new DateTime($product['project_deadline']);
                            $today = new DateTime();
                            $days_left = $today->diff($deadline)->days;
                            if ($days_left <= 3): ?>
                                <span class="badge bg-danger ms-2">Urgent</span>
                            <?php elseif ($days_left <= 7): ?>
                                <span class="badge bg-warning text-dark ms-2"><?php echo $days_left; ?> days left</span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Digital Product Info -->
                <?php if ($product['product_type'] == 'digital'): ?>
                <div class="mb-4 border-top pt-3">
                    <h5 class="h6 fw-bold mb-3">Digital Product Info</h5>
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">File Type:</span>
                            <strong><?php echo strtoupper(pathinfo($product['digital_file'], PATHINFO_EXTENSION)); ?></strong>
                        </div>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Downloads:</span>
                            <strong><?php echo $product['download_limit'] == 0 ? 'Unlimited' : $product['download_limit']; ?></strong>
                        </div>
                    </div>
                    <div class="alert alert-info mt-2">
                        <i class="fas fa-bolt me-2"></i>
                        <strong>Instant Access</strong> - Download immediately after purchase
                    </div>
                </div>
                <?php endif; ?>

                <!-- Actions -->
                <div class="mb-4">
                    <div class="row g-2">
                        <?php if ($product['product_type'] == 'project'): ?>
                            <!-- Project Actions -->
                            <div class="col-12 mb-3">
                                <?php if (is_logged_in()): ?>
                                    <?php if (isset($user_bid)): ?>
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle me-2"></i>
                                            You have already submitted a bid of <?php echo CURRENCY_SYMBOL . number_format($user_bid['bid_amount'], 2); ?>
                                            <?php if ($user_bid['status'] == 'pending'): ?>
                                                <span class="badge bg-warning ms-2">Pending Review</span>
                                            <?php elseif ($user_bid['status'] == 'accepted'): ?>
                                                <span class="badge bg-success ms-2">Accepted</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <button class="btn btn-info w-100 btn-lg" data-bs-toggle="modal" data-bs-target="#bidModal">
                                            <i class="fas fa-gavel me-2"></i>Submit Bid Proposal
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="../user/login.php?redirect=<?php echo urlencode($_SERVER['REQUEST_URI']); ?>" 
                                       class="btn btn-info w-100 btn-lg">
                                        <i class="fas fa-sign-in-alt me-2"></i>Login to Submit Bid
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <!-- Regular Product Actions -->
                            <?php if ($product['stock_quantity'] > 0 || $product['product_type'] == 'digital'): ?>
                            <div class="col-md-6">
                                <form action="../cart/add.php" method="POST">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                    <input type="hidden" name="return_url" value="<?php echo urlencode($_SERVER['REQUEST_URI']); ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                    
                                    <?php if ($product['product_type'] == 'physical'): ?>
                                    <div class="input-group mb-3">
                                        <span class="input-group-text">Qty</span>
                                        <input type="number" name="quantity" class="form-control" 
                                               value="1" min="1" max="<?php echo min(10, $product['stock_quantity']); ?>">
                                    </div>
                                    <?php endif; ?>
                                    
                                    <button type="submit" class="btn btn-primary w-100 btn-lg">
                                        <i class="fas fa-cart-plus me-2"></i>Add to Cart
                                    </button>
                                </form>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        
                        <div class="<?php echo $product['product_type'] == 'project' ? 'col-12' : 'col-md-6'; ?>">
                            <button class="btn btn-outline-primary w-100 btn-lg" onclick="addToWishlist(<?php echo $product['id']; ?>)">
                                <i class="fas fa-heart me-2"></i>Add to Wishlist
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Share Product -->
                <div class="border-top pt-3">
                    <h6 class="fw-bold mb-2">Share this product:</h6>
                    <div class="d-flex gap-2">
                        <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode(SITE_URL . 'products/view.php?id=' . $product['id']); ?>" 
                           target="_blank" class="btn btn-sm btn-outline-primary">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode(SITE_URL . 'products/view.php?id=' . $product['id']); ?>&text=<?php echo urlencode($product['name']); ?>" 
                           target="_blank" class="btn btn-sm btn-outline-info">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="https://wa.me/?text=<?php echo urlencode('Check out this product: ' . SITE_URL . 'products/view.php?id=' . $product['id']); ?>" 
                           target="_blank" class="btn btn-sm btn-outline-success">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tabs Section -->
<div class="row mb-5">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <ul class="nav nav-tabs" id="productTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="description-tab" data-bs-toggle="tab" data-bs-target="#description" type="button">
                            <i class="fas fa-file-alt me-2"></i>Description
                        </button>
                    </li>
                    <?php if (!empty($specifications)): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="specifications-tab" data-bs-toggle="tab" data-bs-target="#specifications" type="button">
                            <i class="fas fa-list-alt me-2"></i>Specifications
                        </button>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="reviews-tab" data-bs-toggle="tab" data-bs-target="#reviews" type="button">
                            <i class="fas fa-star me-2"></i>Reviews (<?php echo $rating_count; ?>)
                        </button>
                    </li>
                    <?php if ($product['product_type'] == 'project' && isset($bids_result) && $bids_result->num_rows > 0): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="bids-tab" data-bs-toggle="tab" data-bs-target="#bids" type="button">
                            <i class="fas fa-gavel me-2"></i>Bids (<?php echo $bids_result->num_rows; ?>)
                        </button>
                    </li>
                    <?php endif; ?>
                </ul>
                
                <div class="tab-content p-3" id="productTabsContent">
                    <!-- Description Tab -->
                    <div class="tab-pane fade show active" id="description" role="tabpanel">
                        <div class="product-description">
                            <?php echo nl2br(htmlspecialchars($product['description'])); ?>
                        </div>
                    </div>
                    
                    <!-- Specifications Tab -->
                    <?php if (!empty($specifications)): ?>
                    <div class="tab-pane fade" id="specifications" role="tabpanel">
                        <div class="row">
                            <?php foreach($specifications as $key => $value): ?>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex justify-content-between border-bottom pb-2">
                                    <span class="text-muted"><?php echo htmlspecialchars($key); ?>:</span>
                                    <strong><?php echo htmlspecialchars($value); ?></strong>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Reviews Tab -->
                    <div class="tab-pane fade" id="reviews" role="tabpanel">
                        <div class="row">
                            <!-- Rating Summary -->
                            <div class="col-md-4 mb-4">
                                <div class="card border-0 bg-light">
                                    <div class="card-body text-center">
                                        <h3 class="fw-bold text-primary"><?php echo number_format($avg_rating, 1); ?></h3>
                                        <div class="mb-2">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <?php if ($i <= floor($avg_rating)): ?>
                                                    <i class="fas fa-star text-warning"></i>
                                                <?php elseif ($i == ceil($avg_rating) && fmod($avg_rating, 1) >= 0.5): ?>
                                                    <i class="fas fa-star-half-alt text-warning"></i>
                                                <?php else: ?>
                                                    <i class="far fa-star text-warning"></i>
                                                <?php endif; ?>
                                            <?php endfor; ?>
                                        </div>
                                        <p class="text-muted mb-0">Based on <?php echo $rating_count; ?> reviews</p>
                                        
                                        <!-- Add Review Button -->
                                        <?php if ($can_rate): ?>
                                        <button class="btn btn-primary mt-3 w-100" data-bs-toggle="modal" data-bs-target="#ratingModal">
                                            <i class="fas fa-star me-2"></i>Add Your Review
                                        </button>
                                        <?php elseif (is_logged_in() && $has_purchased): ?>
                                        <div class="alert alert-info mt-3 small">
                                            <i class="fas fa-info-circle me-2"></i>
                                            You have already reviewed this product
                                        </div>
                                        <?php elseif (is_logged_in()): ?>
                                        <div class="alert alert-warning mt-3 small">
                                            <i class="fas fa-exclamation-circle me-2"></i>
                                            Purchase this product to leave a review
                                        </div>
                                        <?php else: ?>
                                        <a href="../user/login.php?redirect=<?php echo urlencode($_SERVER['REQUEST_URI'] . '#reviews'); ?>" 
                                           class="btn btn-outline-primary mt-3 w-100">
                                            <i class="fas fa-sign-in-alt me-2"></i>Login to Review
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Reviews List -->
                            <div class="col-md-8">
                                <?php if ($ratings_result->num_rows > 0): ?>
                                    <?php while($review = $ratings_result->fetch_assoc()): 
                                        $profile_pic = !empty($review['profile_pic']) ? 
                                            '../assets/uploads/users/' . $review['profile_pic'] : 
                                            'https://ui-avatars.com/api/?name=' . urlencode($review['user_name']) . '&background=007bff&color=fff';
                                    ?>
                                    <div class="card border-0 shadow-sm mb-3">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <div class="d-flex align-items-center">
                                                    <img src="<?php echo $profile_pic; ?>" 
                                                         alt="<?php echo htmlspecialchars($review['user_name']); ?>"
                                                         class="rounded-circle me-3" width="45" height="45">
                                                    <div>
                                                        <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($review['user_name']); ?></h6>
                                                        <small class="text-muted"><?php echo $review['review_date']; ?></small>
                                                    </div>
                                                </div>
                                                <div>
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <?php if ($i <= $review['rating']): ?>
                                                            <i class="fas fa-star text-warning small"></i>
                                                        <?php else: ?>
                                                            <i class="far fa-star text-warning small"></i>
                                                        <?php endif; ?>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                                            
                                            <!-- Review Images -->
                                            <?php if (!empty($review['images'])): 
                                                $review_images = json_decode($review['images'], true);
                                                if (is_array($review_images) && count($review_images) > 0):
                                            ?>
                                            <div class="mt-3">
                                                <div class="row g-2">
                                                    <?php foreach($review_images as $img): ?>
                                                    <div class="col-3">
                                                        <img src="../assets/uploads/ratings/<?php echo $img; ?>" 
                                                             class="img-thumbnail cursor-pointer"
                                                             style="height: 80px; object-fit: cover;"
                                                             onclick="openImageModal(this.src)">
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <?php endif; endif; ?>
                                            
                                            <!-- Helpful Votes -->
                                            <div class="mt-3 d-flex justify-content-between align-items-center">
                                                <small class="text-muted">
                                                    <?php echo $review['helpful']; ?> people found this helpful
                                                </small>
                                                <?php if (is_logged_in()): ?>
                                                <div>
                                                    <button class="btn btn-sm btn-outline-success" 
                                                            onclick="markHelpful(<?php echo $review['id']; ?>)">
                                                        <i class="fas fa-thumbs-up me-1"></i>Helpful
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger" 
                                                            onclick="reportReview(<?php echo $review['id']; ?>)">
                                                        <i class="fas fa-flag me-1"></i>Report
                                                    </button>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                    
                                    <!-- View All Reviews Link -->
                                    <div class="text-center mt-4">
                                        <a href="product-ratings.php?id=<?php echo $product_id; ?>" class="btn btn-outline-primary">
                                            <i class="fas fa-list me-2"></i>View All Reviews
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-star fa-4x text-muted mb-4"></i>
                                        <h4>No reviews yet</h4>
                                        <p class="text-muted">Be the first to review this product!</p>
                                        <?php if ($can_rate): ?>
                                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ratingModal">
                                                <i class="fas fa-star me-2"></i>Write First Review
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Bids Tab (Projects Only) -->
                    <?php if ($product['product_type'] == 'project' && isset($bids_result) && $bids_result->num_rows > 0): ?>
                    <div class="tab-pane fade" id="bids" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Bidder</th>
                                        <th>Bid Amount</th>
                                        <th>Timeline</th>
                                        <th>Submitted</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($bid = $bids_result->fetch_assoc()): 
                                        $profile_pic = !empty($bid['profile_pic']) ? 
                                            '../assets/uploads/users/' . $bid['profile_pic'] : 
                                            'https://ui-avatars.com/api/?name=' . urlencode($bid['bidder_name']) . '&background=007bff&color=fff';
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="<?php echo $profile_pic; ?>" 
                                                     alt="<?php echo htmlspecialchars($bid['bidder_name']); ?>"
                                                     class="rounded-circle me-2" width="30" height="30">
                                                <span><?php echo htmlspecialchars($bid['bidder_name']); ?></span>
                                            </div>
                                        </td>
                                        <td class="fw-bold text-primary">
                                            <?php echo CURRENCY_SYMBOL . number_format($bid['bid_amount'], 2); ?>
                                        </td>
                                        <td><?php echo $bid['timeline_days']; ?> days</td>
                                        <td><?php echo $bid['bid_date']; ?></td>
                                        <td>
                                            <?php if ($bid['status'] == 'pending'): ?>
                                                <span class="badge bg-warning">Pending</span>
                                            <?php elseif ($bid['status'] == 'accepted'): ?>
                                                <span class="badge bg-success">Accepted</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?php echo ucfirst($bid['status']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php if (is_logged_in() && !isset($user_bid)): ?>
                        <div class="text-center mt-4">
                            <button class="btn btn-info" data-bs-toggle="modal" data-bs-target="#bidModal">
                                <i class="fas fa-gavel me-2"></i>Submit Your Bid
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Related Products -->
<?php if ($related_products->num_rows > 0): ?>
<div class="row mb-5">
    <div class="col-12">
        <h3 class="fw-bold mb-4">Related Products</h3>
        <div class="row">
            <?php while($related = $related_products->fetch_assoc()): 
                $related_image = !empty($related['image']) ? '../assets/uploads/products/' . $related['image'] : 'https://via.placeholder.com/300x200';
                $related_discounted = $related['price'];
                if ($related['discount'] > 0) {
                    $related_discounted = $related['price'] - ($related['price'] * $related['discount'] / 100);
                }
            ?>
            <div class="col-xl-3 col-lg-4 col-md-6 mb-4">
                <div class="card product-card h-100 border-0 shadow-sm">
                    <div class="position-relative">
                        <a href="view.php?id=<?php echo $related['id']; ?>">
                            <img src="<?php echo $related_image; ?>" class="card-img-top" 
                                 alt="<?php echo htmlspecialchars($related['name']); ?>"
                                 style="height: 200px; object-fit: cover;">
                        </a>
                    </div>
                    <div class="card-body">
                        <h6 class="card-title fw-bold">
                            <a href="view.php?id=<?php echo $related['id']; ?>" class="text-dark text-decoration-none">
                                <?php echo htmlspecialchars($related['name']); ?>
                            </a>
                        </h6>
                        
                        <!-- Rating -->
                        <div class="mb-2">
                            <?php
                            $related_rating = $related['avg_rating'] ?? 0;
                            for ($i = 1; $i <= 5; $i++):
                                if ($i <= floor($related_rating)):
                            ?>
                                <i class="fas fa-star text-warning small"></i>
                            <?php elseif ($i == ceil($related_rating) && fmod($related_rating, 1) >= 0.5): ?>
                                <i class="fas fa-star-half-alt text-warning small"></i>
                            <?php else: ?>
                                <i class="far fa-star text-warning small"></i>
                            <?php endif; endfor; ?>
                        </div>

                        <!-- Price -->
                        <div class="mb-3">
                            <span class="text-primary fw-bold">
                                <?php echo CURRENCY_SYMBOL . number_format($related_discounted, 2); ?>
                            </span>
                            <?php if ($related['discount'] > 0): ?>
                                <small class="text-muted text-decoration-line-through ms-2">
                                    <?php echo CURRENCY_SYMBOL . number_format($related['price'], 2); ?>
                                </small>
                            <?php endif; ?>
                        </div>

                        <!-- Actions -->
                        <div class="d-flex justify-content-between">
                            <a href="view.php?id=<?php echo $related['id']; ?>" 
                               class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-eye me-1"></i>View
                            </a>
                            <a href="../cart/add.php?id=<?php echo $related['id']; ?>" 
                               class="btn btn-sm btn-primary">
                                <i class="fas fa-cart-plus me-1"></i>Add to Cart
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Rating Modal -->
<div class="modal fade" id="ratingModal" tabindex="-1" aria-labelledby="ratingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ratingModalLabel">Add Your Review</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="add-rating.php" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    
                    <!-- Rating Stars -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Overall Rating</label>
                        <div class="rating-stars" id="ratingStars">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star fa-2x rating-star" data-rating="<?php echo $i; ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="rating" id="selectedRating" value="5" required>
                    </div>
                    
                    <!-- Review Text -->
                    <div class="mb-4">
                        <label for="reviewText" class="form-label fw-bold">Your Review</label>
                        <textarea class="form-control" id="reviewText" name="review" rows="5" 
                                  placeholder="Share your experience with this product..." 
                                  minlength="10" maxlength="1000" required></textarea>
                        <div class="form-text">Minimum 10 characters, maximum 1000 characters</div>
                    </div>
                    
                    <!-- Upload Images -->
                    <?php if (ENABLE_RATINGS && isset($site_settings['max_rating_images'])): ?>
                    <div class="mb-4">
                        <label class="form-label fw-bold">Upload Images (Optional)</label>
                        <div class="mb-3">
                            <input type="file" class="form-control" name="review_images[]" 
                                   accept="image/*" multiple id="reviewImages">
                            <div class="form-text">You can upload up to <?php echo $site_settings['max_rating_images'] ?? 3; ?> images</div>
                        </div>
                        <div id="imagePreview" class="row g-2"></div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Verification -->
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Your review will be verified and may take 24-48 hours to appear publicly.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bid Modal (Projects Only) -->
<?php if ($product['product_type'] == 'project'): ?>
<div class="modal fade" id="bidModal" tabindex="-1" aria-labelledby="bidModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="bidModalLabel">Submit Bid Proposal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="../includes/submit_bid.php" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="project_id" value="<?php echo $product_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    
                    <!-- Bid Amount -->
                    <div class="mb-4">
                        <label for="bidAmount" class="form-label fw-bold">Your Bid Amount</label>
                        <div class="input-group">
                            <span class="input-group-text"><?php echo CURRENCY_SYMBOL; ?></span>
                            <input type="number" class="form-control" id="bidAmount" name="bid_amount" 
                                   min="<?php echo $product['project_budget_min'] ?? 1; ?>" 
                                   max="<?php echo $product['project_budget_max'] ?? 100000; ?>" 
                                   step="0.01" required>
                        </div>
                        <div class="form-text">
                            Project Budget: <?php echo CURRENCY_SYMBOL . number_format($product['price'], 2); ?>
                        </div>
                    </div>
                    
                    <!-- Timeline -->
                    <div class="mb-4">
                        <label for="timeline" class="form-label fw-bold">Estimated Timeline</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="timeline" name="timeline_days" 
                                   min="1" max="365" required>
                            <span class="input-group-text">days</span>
                        </div>
                        <div class="form-text">
                            Project Deadline: <?php echo date('M d, Y', strtotime($product['project_deadline'])); ?>
                        </div>
                    </div>
                    
                    <!-- Proposal -->
                    <div class="mb-4">
                        <label for="proposal" class="form-label fw-bold">Your Proposal</label>
                        <textarea class="form-control" id="proposal" name="proposal" rows="6" 
                                  placeholder="Describe your approach, experience, and why you're the best fit for this project..." 
                                  minlength="50" maxlength="2000" required></textarea>
                        <div class="form-text">Minimum 50 characters</div>
                    </div>
                    
                    <!-- Terms -->
                    <div class="alert alert-warning">
                        <h6 class="alert-heading"><i class="fas fa-exclamation-triangle me-2"></i>Important</h6>
                        <ul class="mb-0 small">
                            <li>Your bid is binding and cannot be changed after submission</li>
                            <li>You will be contacted if your bid is accepted</li>
                            <li>Ensure your profile and portfolio are up to date</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info">Submit Bid</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" alt="">
            </div>
        </div>
    </div>
</div>

<script>
// Change main product image
function changeMainImage(thumb, mainSrc) {
    document.getElementById('mainProductImage').src = mainSrc;
    document.querySelectorAll('.img-thumbnail').forEach(img => img.classList.remove('active'));
    thumb.classList.add('active');
}

// Rating stars interaction
document.querySelectorAll('.rating-star').forEach(star => {
    star.addEventListener('click', function() {
        const rating = parseInt(this.dataset.rating);
        document.getElementById('selectedRating').value = rating;
        
        document.querySelectorAll('.rating-star').forEach(s => {
            if (parseInt(s.dataset.rating) <= rating) {
                s.classList.add('text-warning');
                s.classList.remove('text-muted');
            } else {
                s.classList.remove('text-warning');
                s.classList.add('text-muted');
            }
        });
    });
});

// Initialize rating stars
document.querySelectorAll('.rating-star').forEach((star, index) => {
    if (index < 5) {
        star.classList.add('text-warning');
    }
});

// Add to wishlist
function addToWishlist(productId) {
    fetch('../includes/wishlist.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=add&product_id=' + productId + '&csrf_token=' + '<?php echo csrf_token(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('Product added to wishlist!', 'success');
        } else {
            showAlert(data.message || 'Error adding to wishlist', 'error');
        }
    });
}

// Mark review as helpful
function markHelpful(reviewId) {
    fetch('../includes/rating-functions.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=helpful&review_id=' + reviewId + '&csrf_token=' + '<?php echo csrf_token(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('Thank you for your feedback!', 'success');
        }
    });
}

// Report review
function reportReview(reviewId) {
    const reason = prompt('Please briefly explain why you are reporting this review:');
    if (reason && reason.trim().length > 0) {
        fetch('../includes/rating-functions.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=report&review_id=' + reviewId + '&reason=' + encodeURIComponent(reason) + '&csrf_token=' + '<?php echo csrf_token(); ?>'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showAlert('Review reported. Thank you for helping maintain quality.', 'success');
            }
        });
    }
}

// Image preview for review uploads
document.getElementById('reviewImages')?.addEventListener('change', function(e) {
    const preview = document.getElementById('imagePreview');
    preview.innerHTML = '';
    
    const files = e.target.files;
    const maxFiles = <?php echo $site_settings['max_rating_images'] ?? 3; ?>;
    
    if (files.length > maxFiles) {
        showAlert(`You can only upload up to ${maxFiles} images`, 'error');
        this.value = '';
        return;
    }
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const col = document.createElement('div');
            col.className = 'col-4';
            
            const img = document.createElement('img');
            img.src = e.target.result;
            img.className = 'img-thumbnail';
            img.style.height = '100px';
            img.style.objectFit = 'cover';
            
            col.appendChild(img);
            preview.appendChild(col);
        }
        
        reader.readAsDataURL(file);
    }
});

// Open image modal
function openImageModal(src) {
    document.getElementById('modalImage').src = src;
    new bootstrap.Modal(document.getElementById('imageModal')).show();
}

// Show alert
function showAlert(message, type) {
    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show`;
    alert.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.querySelector('main .container').prepend(alert);
    
    setTimeout(() => {
        alert.remove();
    }, 5000);
}
</script>

<?php 
// Close database connections
if (isset($ratings_stmt)) $ratings_stmt->close();
if (isset($bids_stmt)) $bids_stmt->close();
if (isset($related_stmt)) $related_stmt->close();
if (isset($bids_result)) $bids_result->close();

include '../footer.php'; 
?>