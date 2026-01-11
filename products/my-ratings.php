<?php
// starkmets/products/my-ratings.php
// User's own ratings and reviews

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Only logged-in users can access
if (!is_logged_in()) {
    $_SESSION['message'] = 'Please login to view your ratings';
    $_SESSION['message_type'] = 'error';
    header('Location: ../user/login.php?redirect=' . urlencode('products/my-ratings.php'));
    exit;
}

$user_id = $_SESSION['user_id'];

$page_title = 'My Ratings & Reviews';
$show_breadcrumb = true;
$page_css = ['style.css', 'ratings.css'];
$page_js = ['ratings.js'];

$breadcrumbs = [
    ['title' => 'Account', 'link' => '../user/profile.php'],
    ['title' => 'My Ratings', 'link' => '#', 'active' => true]
];

// Get filter parameters
$filter_status = isset($_GET['status']) ? sanitize($_GET['status']) : 'all';
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'newest';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$query = "
    SELECT pr.*, p.name as product_name, p.image as product_image, p.slug as product_slug,
           c.category_name, 
           DATE_FORMAT(pr.created_at, '%M %d, %Y') as review_date,
           DATE_FORMAT(pr.updated_at, '%M %d, %Y') as updated_date
    FROM product_ratings pr
    JOIN products p ON pr.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE pr.user_id = ?
";

$count_query = "SELECT COUNT(*) FROM product_ratings WHERE user_id = ?";

$params = [$user_id];
$count_params = [$user_id];

// Apply status filter
if ($filter_status !== 'all') {
    $query .= " AND pr.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

// Apply sorting
switch ($sort) {
    case 'oldest':
        $query .= " ORDER BY pr.created_at ASC";
        break;
    case 'product':
        $query .= " ORDER BY p.name ASC";
        break;
    case 'rating_high':
        $query .= " ORDER BY pr.rating DESC";
        break;
    case 'rating_low':
        $query .= " ORDER BY pr.rating ASC";
        break;
    default: // newest
        $query .= " ORDER BY pr.created_at DESC";
        break;
}

// Add pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Prepare and execute
$stmt = $conn->prepare($query);
$types = str_repeat('s', count($params));
$stmt->bind_param($types, ...$params);
$stmt->execute();
$ratings_result = $stmt->get_result();

// Get total count
$count_stmt = $conn->prepare($count_query);
$count_types = str_repeat('s', count($count_params));
$count_stmt->bind_param($count_types, ...$count_params);
$count_stmt->execute();
$count_stmt->bind_result($total_ratings);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_ratings / $limit);

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'reported' THEN 1 ELSE 0 END) as reported,
        AVG(rating) as avg_rating
    FROM product_ratings
    WHERE user_id = ?
";

$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();
?>

<?php include '../header.php'; ?>

<div class="row mb-4">
    <div class="col">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h3 fw-bold mb-2">My Ratings & Reviews</h1>
                        <p class="text-muted mb-0">Manage all your product reviews and ratings in one place.</p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="text-primary display-6 fw-bold">
                            <?php echo number_format($stats['avg_rating'] ?? 0, 1); ?>
                        </div>
                        <small class="text-muted">Average Rating</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Stats & Filters -->
    <div class="col-lg-3 col-md-4 mb-4">
        <!-- Stats -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>My Review Stats</h5>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $stats['total'] ?? 0; ?></div>
                        <small class="text-muted">Total Reviews</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $stats['approved'] ?? 0; ?></div>
                        <small class="text-muted">Approved</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-warning fw-bold"><?php echo $stats['pending'] ?? 0; ?></div>
                        <small class="text-muted">Pending</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-danger fw-bold"><?php echo $stats['rejected'] ?? 0; ?></div>
                        <small class="text-muted">Rejected</small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filters -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <!-- Status Filter -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Status</h6>
                    <div class="list-group list-group-flush">
                        <a href="my-ratings.php?status=all" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_status == 'all' ? 'active' : ''; ?>">
                            All Reviews
                            <span class="badge bg-primary rounded-pill"><?php echo $stats['total'] ?? 0; ?></span>
                        </a>
                        <a href="my-ratings.php?status=approved" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_status == 'approved' ? 'active' : ''; ?>">
                            <span class="text-success">
                                <i class="fas fa-check-circle me-1"></i>Approved
                            </span>
                            <span class="badge bg-success rounded-pill"><?php echo $stats['approved'] ?? 0; ?></span>
                        </a>
                        <a href="my-ratings.php?status=pending" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_status == 'pending' ? 'active' : ''; ?>">
                            <span class="text-warning">
                                <i class="fas fa-clock me-1"></i>Pending
                            </span>
                            <span class="badge bg-warning rounded-pill"><?php echo $stats['pending'] ?? 0; ?></span>
                        </a>
                        <a href="my-ratings.php?status=rejected" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $filter_status == 'rejected' ? 'active' : ''; ?>">
                            <span class="text-danger">
                                <i class="fas fa-times-circle me-1"></i>Rejected
                            </span>
                            <span class="badge bg-danger rounded-pill"><?php echo $stats['rejected'] ?? 0; ?></span>
                        </a>
                    </div>
                </div>
                
                <!-- Sorting -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Sort By</h6>
                    <div class="list-group list-group-flush">
                        <a href="my-ratings.php?sort=newest" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'newest' ? 'active' : ''; ?>">
                            <i class="fas fa-clock me-2"></i>Most Recent
                        </a>
                        <a href="my-ratings.php?sort=oldest" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'oldest' ? 'active' : ''; ?>">
                            <i class="fas fa-history me-2"></i>Oldest First
                        </a>
                        <a href="my-ratings.php?sort=product" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'product' ? 'active' : ''; ?>">
                            <i class="fas fa-box me-2"></i>Product Name
                        </a>
                        <a href="my-ratings.php?sort=rating_high" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'rating_high' ? 'active' : ''; ?>">
                            <i class="fas fa-sort-amount-up me-2"></i>Highest Rated
                        </a>
                        <a href="my-ratings.php?sort=rating_low" 
                           class="list-group-item list-group-item-action <?php echo $sort == 'rating_low' ? 'active' : ''; ?>">
                            <i class="fas fa-sort-amount-down me-2"></i>Lowest Rated
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Ratings List -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">My Reviews</h5>
                            <span class="badge bg-primary">
                                <?php echo $total_ratings; ?> reviews
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <a href="../user/ratings.php" class="btn btn-outline-primary">
                            <i class="fas fa-user-circle me-2"></i>View in Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Reviews -->
        <?php if ($ratings_result->num_rows > 0): ?>
            <?php while($review = $ratings_result->fetch_assoc()): 
                $product_image = !empty($review['product_image']) ? 
                    '../assets/uploads/products/' . $review['product_image'] : 
                    'https://via.placeholder.com/100x100';
                    
                // Status badge styling
                $status_badges = [
                    'approved' => ['color' => 'success', 'icon' => 'check-circle', 'text' => 'Approved'],
                    'pending' => ['color' => 'warning', 'icon' => 'clock', 'text' => 'Pending Approval'],
                    'rejected' => ['color' => 'danger', 'icon' => 'times-circle', 'text' => 'Rejected'],
                    'reported' => ['color' => 'secondary', 'icon' => 'flag', 'text' => 'Reported']
                ];
                $status_badge = $status_badges[$review['status']] ?? ['color' => 'secondary', 'icon' => 'question-circle', 'text' => ucfirst($review['status'])];
            ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="row">
                        <!-- Product Image -->
                        <div class="col-md-2 mb-3 mb-md-0">
                            <a href="view.php?id=<?php echo $review['product_id']; ?>">
                                <img src="<?php echo $product_image; ?>" 
                                     class="img-fluid rounded" 
                                     alt="<?php echo htmlspecialchars($review['product_name']); ?>"
                                     style="height: 100px; object-fit: cover;">
                            </a>
                        </div>
                        
                        <!-- Review Details -->
                        <div class="col-md-10">
                            <!-- Review Header -->
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h6 class="fw-bold mb-1">
                                        <a href="view.php?id=<?php echo $review['product_id']; ?>" 
                                           class="text-dark text-decoration-none">
                                            <?php echo htmlspecialchars($review['product_name']); ?>
                                        </a>
                                    </h6>
                                    <small class="text-muted">
                                        <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($review['category_name']); ?>
                                        • Reviewed on <?php echo $review['review_date']; ?>
                                        <?php if ($review['updated_at'] != $review['created_at']): ?>
                                            • Updated on <?php echo $review['updated_date']; ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                                
                                <div>
                                    <!-- Rating Stars -->
                                    <div class="mb-1 text-end">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <?php if ($i <= $review['rating']): ?>
                                                <i class="fas fa-star text-warning"></i>
                                            <?php else: ?>
                                                <i class="far fa-star text-warning"></i>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                    
                                    <!-- Status Badge -->
                                    <span class="badge bg-<?php echo $status_badge['color']; ?>">
                                        <i class="fas fa-<?php echo $status_badge['icon']; ?> me-1"></i>
                                        <?php echo $status_badge['text']; ?>
                                    </span>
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
                                    <div class="col-2">
                                        <img src="../assets/uploads/ratings/<?php echo $img; ?>" 
                                             class="img-thumbnail cursor-pointer"
                                             style="height: 60px; object-fit: cover;"
                                             onclick="openImageModal(this.src)"
                                             alt="Review image <?php echo $index + 1; ?>">
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; endif; ?>
                            
                            <!-- Admin Notes (if rejected/reported) -->
                            <?php if (!empty($review['admin_notes']) && in_array($review['status'], ['rejected', 'reported'])): ?>
                            <div class="alert alert-<?php echo $review['status'] == 'rejected' ? 'danger' : 'warning'; ?> small">
                                <strong><i class="fas fa-info-circle me-2"></i>Admin Note:</strong>
                                <?php echo nl2br(htmlspecialchars($review['admin_notes'])); ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Actions -->
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <?php if ($review['status'] == 'pending'): ?>
                                        <small class="text-muted">
                                            <i class="fas fa-info-circle me-1"></i>
                                            Your review is pending approval. It will be visible after verification.
                                        </small>
                                    <?php elseif ($review['status'] == 'approved'): ?>
                                        <small class="text-muted">
                                            <i class="fas fa-check-circle me-1"></i>
                                            Your review is publicly visible.
                                        </small>
                                    <?php endif; ?>
                                </div>
                                
                                <div>
                                    <!-- View on Product Page -->
                                    <a href="view.php?id=<?php echo $review['product_id']; ?>#reviews" 
                                       class="btn btn-sm btn-outline-primary me-2">
                                        <i class="fas fa-external-link-alt me-1"></i>View on Product
                                    </a>
                                    
                                    <!-- Edit Button (only for pending reviews) -->
                                    <?php if ($review['status'] == 'pending'): ?>
                                    <button class="btn btn-sm btn-outline-warning me-2" 
                                            onclick="editReview(<?php echo $review['id']; ?>)">
                                        <i class="fas fa-edit me-1"></i>Edit
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- Delete Button -->
                                    <button class="btn btn-sm btn-outline-danger" 
                                            onclick="deleteReview(<?php echo $review['id']; ?>)">
                                        <i class="fas fa-trash me-1"></i>Delete
                                    </button>
                                </div>
                            </div>
                        </div>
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
                           href="?page=<?php echo $page - 1; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?page=1' . ($filter_status != 'all' ? '&status=' . $filter_status : '') . ($sort != 'newest' ? '&sort=' . $sort : '') . '">1</a></li>';
                        if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" 
                           href="?page=<?php echo $i; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . ($filter_status != 'all' ? '&status=' . $filter_status : '') . ($sort != 'newest' ? '&sort=' . $sort : '') . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?page=<?php echo $page + 1; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?><?php echo $sort != 'newest' ? '&sort=' . $sort : ''; ?>">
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
                <p class="text-muted">You haven't reviewed any products yet.</p>
                <a href="../products/" class="btn btn-primary">
                    <i class="fas fa-shopping-bag me-2"></i>Browse Products
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Review Modal -->
<div class="modal fade" id="editReviewModal" tabindex="-1" aria-labelledby="editReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editReviewModalLabel">Edit Review</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editReviewForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="review_id" id="editReviewId">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="action" value="edit">
                    
                    <!-- Rating Stars -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Overall Rating</label>
                        <div class="rating-stars" id="editRatingStars">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star fa-2x edit-rating-star" data-rating="<?php echo $i; ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="rating" id="editSelectedRating" required>
                    </div>
                    
                    <!-- Review Text -->
                    <div class="mb-4">
                        <label for="editReviewText" class="form-label fw-bold">Your Review</label>
                        <textarea class="form-control" id="editReviewText" name="review" rows="5" 
                                  minlength="10" maxlength="1000" required></textarea>
                        <div class="form-text">Minimum 10 characters, maximum 1000 characters</div>
                    </div>
                    
                    <!-- Current Images -->
                    <div class="mb-4" id="currentImagesContainer">
                        <label class="form-label fw-bold">Current Images</label>
                        <div class="row g-2" id="currentImages"></div>
                    </div>
                    
                    <!-- Upload New Images -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Add New Images (Optional)</label>
                        <div class="mb-3">
                            <input type="file" class="form-control" name="new_images[]" 
                                   accept="image/*" multiple id="newReviewImages">
                            <div class="form-text">You can upload up to 3 images (max 5MB each)</div>
                        </div>
                        <div id="newImagePreview" class="row g-2"></div>
                    </div>
                    
                    <!-- Delete Existing Images -->
                    <div class="mb-4" id="deleteImagesContainer">
                        <label class="form-label fw-bold">Remove Existing Images</label>
                        <div id="deleteImagesCheckboxes"></div>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Editing your review will reset its approval status to pending.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Review</button>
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

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this review? This action cannot be undone.</p>
                <input type="hidden" id="deleteReviewId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="confirmDelete()">Delete Review</button>
            </div>
        </div>
    </div>
</div>

<script>
// Edit review
function editReview(reviewId) {
    fetch('../includes/rating-functions.php?action=get_review&id=' + reviewId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const review = data.review;
                
                // Set form values
                document.getElementById('editReviewId').value = reviewId;
                document.getElementById('editSelectedRating').value = review.rating;
                document.getElementById('editReviewText').value = review.review;
                
                // Set rating stars
                document.querySelectorAll('.edit-rating-star').forEach(star => {
                    const rating = parseInt(star.dataset.rating);
                    if (rating <= review.rating) {
                        star.classList.add('text-warning');
                        star.classList.remove('text-muted');
                    } else {
                        star.classList.remove('text-warning');
                        star.classList.add('text-muted');
                    }
                });
                
                // Display current images
                const currentImages = document.getElementById('currentImages');
                const deleteImagesCheckboxes = document.getElementById('deleteImagesCheckboxes');
                currentImages.innerHTML = '';
                deleteImagesCheckboxes.innerHTML = '';
                
                if (review.images && review.images.length > 0) {
                    document.getElementById('currentImagesContainer').style.display = 'block';
                    document.getElementById('deleteImagesContainer').style.display = 'block';
                    
                    review.images.forEach((image, index) => {
                        // Image preview
                        const col = document.createElement('div');
                        col.className = 'col-4';
                        
                        const img = document.createElement('img');
                        img.src = '../assets/uploads/ratings/' + image;
                        img.className = 'img-thumbnail';
                        img.style.height = '80px';
                        img.style.objectFit = 'cover';
                        
                        col.appendChild(img);
                        currentImages.appendChild(col);
                        
                        // Delete checkbox
                        const div = document.createElement('div');
                        div.className = 'form-check';
                        
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.className = 'form-check-input';
                        checkbox.name = 'delete_images[]';
                        checkbox.value = image;
                        checkbox.id = 'delete_' + index;
                        
                        const label = document.createElement('label');
                        label.className = 'form-check-label small';
                        label.htmlFor = 'delete_' + index;
                        label.textContent = ' Remove this image';
                        
                        div.appendChild(checkbox);
                        div.appendChild(label);
                        deleteImagesCheckboxes.appendChild(div);
                    });
                } else {
                    document.getElementById('currentImagesContainer').style.display = 'none';
                    document.getElementById('deleteImagesContainer').style.display = 'none';
                }
                
                // Show modal
                new bootstrap.Modal(document.getElementById('editReviewModal')).show();
            } else {
                showAlert('Error loading review data', 'error');
            }
        });
}

// Delete review confirmation
function deleteReview(reviewId) {
    document.getElementById('deleteReviewId').value = reviewId;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

// Confirm delete
function confirmDelete() {
    const reviewId = document.getElementById('deleteReviewId').value;
    
    fetch('../includes/rating-functions.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=delete&review_id=' + reviewId + '&csrf_token=' + '<?php echo csrf_token(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('Review deleted successfully', 'success');
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            showAlert(data.message || 'Error deleting review', 'error');
        }
    });
}

// Edit form submission
document.getElementById('editReviewForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    
    fetch('../includes/rating-functions.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('Review updated successfully', 'success');
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            showAlert(data.message || 'Error updating review', 'error');
        }
    });
});

// Edit rating stars interaction
document.querySelectorAll('.edit-rating-star').forEach(star => {
    star.addEventListener('click', function() {
        const rating = parseInt(this.dataset.rating);
        document.getElementById('editSelectedRating').value = rating;
        
        document.querySelectorAll('.edit-rating-star').forEach(s => {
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

// Image preview for new images
document.getElementById('newReviewImages')?.addEventListener('change', function(e) {
    const preview = document.getElementById('newImagePreview');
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
            img.style.height = '80px';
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