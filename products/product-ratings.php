<?php
// starkmets/products/product-ratings.php
// Display all ratings for a specific product

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Check if product ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['message'] = 'Product not specified';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product_id = intval($_GET['id']);

// Get product details
$product_query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = ? AND p.status = 'active'
";

$product_stmt = $conn->prepare($product_query);
$product_stmt->bind_param("i", $product_id);
$product_stmt->execute();
$product_result = $product_stmt->get_result();

if ($product_result->num_rows === 0) {
    $product_stmt->close();
    $_SESSION['message'] = 'Product not found';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

$product = $product_result->fetch_assoc();
$product_stmt->close();

// Set page title and breadcrumbs
$page_title = 'Reviews for ' . htmlspecialchars($product['name']);
$show_breadcrumb = true;
$page_css = ['style.css', 'ratings.css'];
$page_js = ['ratings.js'];

$breadcrumbs = [
    ['title' => 'Products', 'link' => 'index.php'],
    ['title' => htmlspecialchars($product['category_name']), 'link' => 'index.php?category=' . $product['category_id']],
    ['title' => htmlspecialchars($product['name']), 'link' => 'view.php?id=' . $product_id],
    ['title' => 'Reviews', 'link' => '#', 'active' => true]
];

// Get filter parameters
$filter_rating = isset($_GET['rating']) ? intval($_GET['rating']) : 0;
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'newest';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build ratings query
$query = "
    SELECT pr.*, u.name as user_name, u.profile_pic,
           DATE_FORMAT(pr.created_at, '%M %d, %Y') as review_date,
           (SELECT COUNT(*) FROM rating_helpful WHERE rating_id = pr.id AND is_helpful = 1) as helpful_count,
           (SELECT COUNT(*) FROM rating_helpful WHERE rating_id = pr.id AND is_helpful = 0) as not_helpful_count
    FROM product_ratings pr
    JOIN users u ON pr.user_id = u.id
    WHERE pr.product_id = ? AND pr.status = 'approved'
";

$count_query = "SELECT COUNT(*) FROM product_ratings WHERE product_id = ? AND status = 'approved'";

$params = [$product_id];
$count_params = [$product_id];

// Apply rating filter
if ($filter_rating > 0 && $filter_rating <= 5) {
    $query .= " AND pr.rating = ?";
    $count_query .= " AND rating = ?";
    $params[] = $filter_rating;
    $count_params[] = $filter_rating;
}

// Apply sorting
switch ($sort) {
    case 'helpful':
        $query .= " ORDER BY helpful_count DESC";
        break;
    case 'rating_high':
        $query .= " ORDER BY pr.rating DESC";
        break;
    case 'rating_low':
        $query .= " ORDER BY pr.rating ASC";
        break;
    case 'oldest':
        $query .= " ORDER BY pr.created_at ASC";
        break;
    default: // newest
        $query .= " ORDER BY pr.created_at DESC";
        break;
}

// Add pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Prepare and execute ratings query
$stmt = $conn->prepare($query);
$types = str_repeat('i', count($params));
$stmt->bind_param($types, ...$params);
$stmt->execute();
$ratings_result = $stmt->get_result();

// Get total count
$count_stmt = $conn->prepare($count_query);
$count_types = str_repeat('i', count($count_params));
$count_stmt->bind_param($count_types, ...$count_params);
$count_stmt->execute();
$count_stmt->bind_result($total_ratings);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_ratings / $limit);

// Get rating distribution
$distribution_query = "
    SELECT rating, COUNT(*) as count
    FROM product_ratings
    WHERE product_id = ? AND status = 'approved'
    GROUP BY rating
    ORDER BY rating DESC
";

$dist_stmt = $conn->prepare($distribution_query);
$dist_stmt->bind_param("i", $product_id);
$dist_stmt->execute();
$distribution_result = $dist_stmt->get_result();

$rating_distribution = [];
$total_approved = 0;
while ($dist = $distribution_result->fetch_assoc()) {
    $rating_distribution[$dist['rating']] = $dist['count'];
    $total_approved += $dist['count'];
}
$dist_stmt->close();

// Calculate percentages
foreach ($rating_distribution as $rating => $count) {
    $rating_distribution[$rating . '_percent'] = $total_approved > 0 ? round(($count / $total_approved) * 100) : 0;
}
?>

<?php include '../header.php'; ?>

<div class="row mb-4">
    <div class="col">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-2 text-center">
                        <div class="display-4 fw-bold text-primary">
                            <?php echo number_format($product['avg_rating'], 1); ?>
                        </div>
                        <div class="mb-2">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= floor($product['avg_rating'])): ?>
                                    <i class="fas fa-star text-warning"></i>
                                <?php elseif ($i == ceil($product['avg_rating']) && fmod($product['avg_rating'], 1) >= 0.5): ?>
                                    <i class="fas fa-star-half-alt text-warning"></i>
                                <?php else: ?>
                                    <i class="far fa-star text-warning"></i>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <small class="text-muted"><?php echo $total_approved; ?> reviews</small>
                    </div>
                    
                    <div class="col-md-8">
                        <h4 class="fw-bold mb-3">
                            <a href="view.php?id=<?php echo $product_id; ?>" class="text-dark text-decoration-none">
                                <?php echo htmlspecialchars($product['name']); ?>
                            </a>
                        </h4>
                        <p class="text-muted mb-0">
                            <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($product['category_name']); ?>
                        </p>
                    </div>
                    
                    <div class="col-md-2 text-end">
                        <a href="view.php?id=<?php echo $product_id; ?>" class="btn btn-primary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Product
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Rating Distribution -->
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Rating Distribution</h5>
            </div>
            <div class="card-body">
                <?php for ($i = 5; $i >= 1; $i--): 
                    $count = $rating_distribution[$i] ?? 0;
                    $percent = $rating_distribution[$i . '_percent'] ?? 0;
                ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between mb-1">
                        <div>
                            <?php for ($j = 1; $j <= $i; $j++): ?>
                                <i class="fas fa-star text-warning small"></i>
                            <?php endfor; ?>
                            <?php for ($j = $i + 1; $j <= 5; $j++): ?>
                                <i class="far fa-star text-warning small"></i>
                            <?php endfor; ?>
                        </div>
                        <small class="text-muted"><?php echo $count; ?> (<?php echo $percent; ?>%)</small>
                    </div>
                    <div class="progress" style="height: 8px;">
                        <div class="progress-bar bg-warning" 
                             role="progressbar" 
                             style="width: <?php echo $percent; ?>%"
                             aria-valuenow="<?php echo $percent; ?>" 
                             aria-valuemin="0" 
                             aria-valuemax="100"></div>
                    </div>
                </div>
                <?php endfor; ?>
                
                <!-- Rating Filter -->
                <div class="mt-4">
                    <h6 class="fw-bold mb-3">Filter by Rating</h6>
                    <div class="list-group list-group-flush">
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_rating == 0 ? 'active' : ''; ?>">
                            All Ratings
                            <span class="badge bg-primary rounded-pill"><?php echo $total_approved; ?></span>
                        </a>
                        <?php for ($i = 5; $i >= 1; $i--): 
                            $count = $rating_distribution[$i] ?? 0;
                        ?>
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&rating=<?php echo $i; ?>" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_rating == $i ? 'active' : ''; ?>">
                            <?php echo $i; ?> Star<?php echo $i > 1 ? 's' : ''; ?>
                            <span class="badge bg-secondary rounded-pill"><?php echo $count; ?></span>
                        </a>
                        <?php endfor; ?>
                    </div>
                </div>
                
                <!-- Sorting -->
                <div class="mt-4">
                    <h6 class="fw-bold mb-3">Sort By</h6>
                    <div class="list-group list-group-flush">
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&sort=newest" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'newest' ? 'active' : ''; ?>">
                            <i class="fas fa-clock me-2"></i>Most Recent
                        </a>
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&sort=oldest" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'oldest' ? 'active' : ''; ?>">
                            <i class="fas fa-history me-2"></i>Oldest First
                        </a>
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&sort=helpful" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'helpful' ? 'active' : ''; ?>">
                            <i class="fas fa-thumbs-up me-2"></i>Most Helpful
                        </a>
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&sort=rating_high" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'rating_high' ? 'active' : ''; ?>">
                            <i class="fas fa-sort-amount-up me-2"></i>Highest Rated
                        </a>
                        <a href="product-ratings.php?id=<?php echo $product_id; ?>&sort=rating_low" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'rating_low' ? 'active' : ''; ?>">
                            <i class="fas fa-sort-amount-down me-2"></i>Lowest Rated
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Stats -->
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="fas fa-chart-pie me-2"></i>Quick Stats</h6>
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $total_approved; ?></div>
                        <small class="text-muted">Total Reviews</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo number_format($product['avg_rating'], 1); ?></div>
                        <small class="text-muted">Average Rating</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Reviews List -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Customer Reviews</h5>
                            <span class="badge bg-primary">
                                <?php echo $total_approved; ?> reviews
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <?php if (is_logged_in()): ?>
                            <?php
                            // Check if user can rate
                            $can_rate = false;
                            $user_id = $_SESSION['user_id'];
                            
                            if ($product['product_type'] != 'project') {
                                $purchase_check = $conn->prepare("
                                    SELECT COUNT(*) 
                                    FROM order_items oi
                                    JOIN orders o ON oi.order_id = o.id
                                    WHERE o.user_id = ? AND oi.product_id = ?
                                      AND o.status = 'delivered' AND o.payment_status = 'completed'
                                ");
                                $purchase_check->bind_param("ii", $user_id, $product_id);
                                $purchase_check->execute();
                                $purchase_check->bind_result($purchase_count);
                                $purchase_check->fetch();
                                $purchase_check->close();
                                
                                $has_purchased = $purchase_count > 0;
                                
                                $rating_check = "SELECT id FROM product_ratings WHERE user_id = ? AND product_id = ?";
                                $rating_stmt = $conn->prepare($rating_check);
                                $rating_stmt->bind_param("ii", $user_id, $product_id);
                                $rating_stmt->execute();
                                $rating_stmt->store_result();
                                $has_rated = $rating_stmt->num_rows > 0;
                                $rating_stmt->close();
                                
                                $can_rate = $has_purchased && !$has_rated;
                            }
                            
                            if ($can_rate): ?>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ratingModal">
                                    <i class="fas fa-star me-2"></i>Write a Review
                                </button>
                            <?php elseif (!$has_purchased && is_logged_in()): ?>
                                <a href="view.php?id=<?php echo $product_id; ?>" class="btn btn-outline-primary">
                                    <i class="fas fa-shopping-cart me-2"></i>Purchase to Review
                                </a>
                            <?php endif; ?>
                        <?php else: ?>
                            <a href="../user/login.php?redirect=<?php echo urlencode('product-ratings.php?id=' . $product_id); ?>" 
                               class="btn btn-outline-primary">
                                <i class="fas fa-sign-in-alt me-2"></i>Login to Review
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Reviews -->
        <?php if ($ratings_result->num_rows > 0): ?>
            <?php while($review = $ratings_result->fetch_assoc()): 
                $profile_pic = !empty($review['profile_pic']) ? 
                    '../assets/uploads/users/' . $review['profile_pic'] : 
                    'https://ui-avatars.com/api/?name=' . urlencode($review['user_name']) . '&background=007bff&color=fff';
                
                // Check if current user has voted
                $user_vote = null;
                if (is_logged_in()) {
                    $vote_check = $conn->prepare("
                        SELECT is_helpful 
                        FROM rating_helpful 
                        WHERE rating_id = ? AND user_id = ?
                    ");
                    $vote_check->bind_param("ii", $review['id'], $_SESSION['user_id']);
                    $vote_check->execute();
                    $vote_result = $vote_check->get_result();
                    if ($vote_result->num_rows > 0) {
                        $user_vote = $vote_result->fetch_assoc()['is_helpful'];
                    }
                    $vote_check->close();
                }
            ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <!-- Review Header -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center">
                            <img src="<?php echo $profile_pic; ?>" 
                                 alt="<?php echo htmlspecialchars($review['user_name']); ?>"
                                 class="rounded-circle me-3" width="50" height="50">
                            <div>
                                <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($review['user_name']); ?></h6>
                                <small class="text-muted"><?php echo $review['review_date']; ?></small>
                            </div>
                        </div>
                        <div>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= $review['rating']): ?>
                                    <i class="fas fa-star text-warning"></i>
                                <?php else: ?>
                                    <i class="far fa-star text-warning"></i>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                    
                    <!-- Review Content -->
                    <p class="mb-3"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                    
                    <!-- Review Images -->
                    <?php if (!empty($review['images'])): 
                        $review_images = json_decode($review['images'], true);
                        if (is_array($review_images) && count($review_images) > 0):
                    ?>
                    <div class="mb-3">
                        <div class="row g-2">
                            <?php foreach($review_images as $index => $img): ?>
                            <div class="col-3">
                                <img src="../assets/uploads/ratings/<?php echo $img; ?>" 
                                     class="img-thumbnail cursor-pointer"
                                     style="height: 80px; object-fit: cover;"
                                     onclick="openImageModal(this.src)"
                                     alt="Review image <?php echo $index + 1; ?>">
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; endif; ?>
                    
                    <!-- Helpful Votes -->
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <small class="text-muted me-3">
                                <i class="fas fa-thumbs-up text-success me-1"></i>
                                <?php echo $review['helpful_count']; ?> found this helpful
                            </small>
                            <small class="text-muted">
                                <i class="fas fa-thumbs-down text-danger me-1"></i>
                                <?php echo $review['not_helpful_count']; ?> did not
                            </small>
                        </div>
                        
                        <?php if (is_logged_in()): ?>
                        <div>
                            <!-- Helpful Button -->
                            <button class="btn btn-sm btn-outline-success me-2" 
                                    onclick="voteHelpful(<?php echo $review['id']; ?>, 1)"
                                    <?php echo $user_vote === 1 ? 'disabled' : ''; ?>>
                                <i class="fas fa-thumbs-up me-1"></i>
                                Helpful <?php echo $user_vote === 1 ? '✓' : ''; ?>
                            </button>
                            
                            <!-- Not Helpful Button -->
                            <button class="btn btn-sm btn-outline-danger me-2" 
                                    onclick="voteHelpful(<?php echo $review['id']; ?>, 0)"
                                    <?php echo $user_vote === 0 ? 'disabled' : ''; ?>>
                                <i class="fas fa-thumbs-down me-1"></i>
                                Not Helpful <?php echo $user_vote === 0 ? '✓' : ''; ?>
                            </button>
                            
                            <!-- Report Button -->
                            <button class="btn btn-sm btn-outline-secondary" 
                                    onclick="reportReview(<?php echo $review['id']; ?>)">
                                <i class="fas fa-flag me-1"></i>Report
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Reviews pagination" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?id=<?php echo $product_id; ?>&page=<?php echo $page - 1; ?><?php echo $filter_rating ? '&rating=' . $filter_rating : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?id=' . $product_id . '&page=1' . ($filter_rating ? '&rating=' . $filter_rating : '') . ($sort != 'newest' ? '&sort=' . $sort : '') . '">1</a></li>';
                        if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" 
                           href="?id=<?php echo $product_id; ?>&page=<?php echo $i; ?><?php echo $filter_rating ? '&rating=' . $filter_rating : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?id=' . $product_id . '&page=' . $total_pages . ($filter_rating ? '&rating=' . $filter_rating : '') . ($sort != 'newest' ? '&sort=' . $sort : '') . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?id=<?php echo $product_id; ?>&page=<?php echo $page + 1; ?><?php echo $filter_rating ? '&rating=' . $filter_rating : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
            
        <?php else: ?>
            <!-- No Reviews -->
            <div class="text-center py-5">
                <i class="fas fa-star fa-4x text-muted mb-4"></i>
                <h4>No reviews yet</h4>
                <p class="text-muted">Be the first to review this product!</p>
                
                <?php if (is_logged_in()): ?>
                    <?php if (isset($can_rate) && $can_rate): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ratingModal">
                            <i class="fas fa-star me-2"></i>Write First Review
                        </button>
                    <?php elseif (!isset($has_purchased) || !$has_purchased): ?>
                        <a href="view.php?id=<?php echo $product_id; ?>" class="btn btn-primary">
                            <i class="fas fa-shopping-cart me-2"></i>Purchase to Review
                        </a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="../user/login.php?redirect=<?php echo urlencode('product-ratings.php?id=' . $product_id); ?>" 
                       class="btn btn-primary">
                        <i class="fas fa-sign-in-alt me-2"></i>Login to Review
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Rating Modal (Same as in view.php) -->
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
                    <?php if (ENABLE_RATINGS): ?>
                    <div class="mb-4">
                        <label class="form-label fw-bold">Upload Images (Optional)</label>
                        <div class="mb-3">
                            <input type="file" class="form-control" name="review_images[]" 
                                   accept="image/*" multiple id="reviewImages">
                            <div class="form-text">You can upload up to 3 images (max 5MB each)</div>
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
// Initialize rating stars
document.querySelectorAll('.rating-star').forEach((star, index) => {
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
    
    // Set initial state
    if (index < 5) {
        star.classList.add('text-warning');
    }
});

// Vote helpful/not helpful
function voteHelpful(reviewId, isHelpful) {
    fetch('../includes/rating-functions.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=vote&review_id=' + reviewId + '&is_helpful=' + isHelpful + '&csrf_token=' + '<?php echo csrf_token(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('Thank you for your feedback!', 'success');
            location.reload(); // Reload to update counts
        } else {
            showAlert(data.message || 'Error submitting vote', 'error');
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

// Image preview
document.getElementById('reviewImages')?.addEventListener('change', function(e) {
    const preview = document.getElementById('imagePreview');
    preview.innerHTML = '';
    
    const files = e.target.files;
    const maxFiles = 3;
    
    if (files.length > maxFiles) {
        showAlert(`You can only upload up to ${maxFiles} images`, 'error');
        this.value = '';
        return;
    }
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        if (file.size > 5 * 1024 * 1024) {
            showAlert('Image size must be less than 5MB', 'error');
            continue;
        }
        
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
$stmt->close();
$ratings_result->close();

include '../footer.php'; 
?>