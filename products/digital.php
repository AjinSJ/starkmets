<?php
// starkmets/products/digital.php
// Digital products listing

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

$page_title = 'Digital Products';
$show_breadcrumb = true;
$page_css = ['style.css'];
$page_js = ['script.js'];

$breadcrumbs = [
    ['title' => 'Products', 'link' => 'index.php'],
    ['title' => 'Digital Products', 'link' => '#', 'active' => true]
];

// Get filter parameters
$category_id = isset($_GET['category']) ? intval($_GET['category']) : 0;
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'newest';
$min_price = isset($_GET['min_price']) ? floatval($_GET['min_price']) : 0;
$max_price = isset($_GET['max_price']) ? floatval($_GET['max_price']) : 10000;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Build query for digital products only
$query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active' AND p.product_type = 'digital'
";

$count_query = "SELECT COUNT(*) FROM products p WHERE p.status = 'active' AND p.product_type = 'digital'";

// Add filters
$params = [];
$count_params = [];

if ($category_id > 0) {
    $query .= " AND p.category_id = ?";
    $count_query .= " AND p.category_id = ?";
    $params[] = $category_id;
    $count_params[] = $category_id;
}

if (!empty($search)) {
    $query .= " AND (p.name LIKE ? OR p.description LIKE ? OR p.tags LIKE ? OR c.category_name LIKE ?)";
    $count_query .= " AND (p.name LIKE ? OR p.description LIKE ? OR p.tags LIKE ? OR c.category_name LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $count_params = array_merge($count_params, [$search_term, $search_term, $search_term, $search_term]);
}

// Price filter
$query .= " AND p.price BETWEEN ? AND ?";
$count_query .= " AND p.price BETWEEN ? AND ?";
$params[] = $min_price;
$params[] = $max_price;
$count_params[] = $min_price;
$count_params[] = $max_price;

// Sorting
switch ($sort) {
    case 'price_low':
        $query .= " ORDER BY p.price ASC";
        break;
    case 'price_high':
        $query .= " ORDER BY p.price DESC";
        break;
    case 'rating':
        $query .= " ORDER BY avg_rating DESC";
        break;
    case 'popular':
        $query .= " ORDER BY p.sold_count DESC";
        break;
    case 'name':
        $query .= " ORDER BY p.name ASC";
        break;
    default:
        $query .= " ORDER BY p.created_at DESC";
        break;
}

// Pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Prepare and execute
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Get total count
$count_stmt = $conn->prepare($count_query);
if (!empty($count_params)) {
    $count_types = str_repeat('s', count($count_params));
    $count_stmt->bind_param($count_types, ...$count_params);
}
$count_stmt->execute();
$count_stmt->bind_result($total_products);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_products / $limit);

// Get categories for digital products
$categories_result = $conn->query("
    SELECT c.*, COUNT(p.id) as product_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active' AND p.product_type = 'digital'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY c.name
");
?>

<?php include '../header.php'; ?>

<div class="row mb-4">
    <div class="col">
        <div class="bg-success text-white p-4 rounded">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h3 mb-2">Digital Products</h1>
                    <p class="mb-0">Instant download access to software, templates, e-books, and digital resources. No shipping required!</p>
                </div>
                <div class="col-md-4 text-end">
                    <i class="fas fa-file-download fa-4x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Sidebar -->
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <!-- Categories -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Categories</h6>
                    <div class="list-group list-group-flush">
                        <a href="digital.php" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == 0 ? 'active' : ''; ?>">
                            All Digital Products
                            <span class="badge bg-primary rounded-pill"><?php echo $total_products; ?></span>
                        </a>
                        <?php while($cat = $categories_result->fetch_assoc()): ?>
                        <a href="digital.php?category=<?php echo $cat['id']; ?>" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == $cat['id'] ? 'active' : ''; ?>">
                            <?php echo htmlspecialchars($cat['name']); ?>
                            <span class="badge bg-secondary rounded-pill"><?php echo $cat['product_count']; ?></span>
                        </a>
                        <?php endwhile; ?>
                    </div>
                </div>

                <!-- File Types -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">File Types</h6>
                    <div class="list-group list-group-flush">
                        <a href="#" class="list-group-item list-group-item-action small">
                            <i class="fas fa-file-pdf text-danger me-2"></i>PDF Documents
                        </a>
                        <a href="#" class="list-group-item list-group-item-action small">
                            <i class="fas fa-file-code text-primary me-2"></i>Source Code
                        </a>
                        <a href="#" class="list-group-item list-group-item-action small">
                            <i class="fas fa-file-video text-info me-2"></i>Video Files
                        </a>
                        <a href="#" class="list-group-item list-group-item-action small">
                            <i class="fas fa-file-archive text-warning me-2"></i>ZIP Archives
                        </a>
                    </div>
                </div>

                <!-- Instant Download Notice -->
                <div class="alert alert-info small">
                    <i class="fas fa-bolt me-2"></i>
                    <strong>Instant Access</strong> - Download immediately after purchase
                </div>
            </div>
        </div>
    </div>

    <!-- Products -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Digital Products</h5>
                            <span class="badge bg-success">
                                <?php echo $total_products; ?> items
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <form method="GET" class="d-inline">
                            <?php if ($category_id > 0): ?>
                                <input type="hidden" name="category" value="<?php echo $category_id; ?>">
                            <?php endif; ?>
                            <?php if (!empty($search)): ?>
                                <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                            <?php endif; ?>
                            <select name="sort" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                                <option value="newest" <?php echo $sort == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                                <option value="price_low" <?php echo $sort == 'price_low' ? 'selected' : ''; ?>>Price: Low to High</option>
                                <option value="price_high" <?php echo $sort == 'price_high' ? 'selected' : ''; ?>>Price: High to Low</option>
                                <option value="popular" <?php echo $sort == 'popular' ? 'selected' : ''; ?>>Most Popular</option>
                            </select>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Products Grid -->
        <?php if ($result->num_rows > 0): ?>
            <div class="row">
                <?php while($product = $result->fetch_assoc()): 
                    $image_path = !empty($product['image']) ? '../assets/uploads/products/' . $product['image'] : 'https://via.placeholder.com/300x200';
                    $discounted_price = $product['price'];
                    if ($product['discount'] > 0) {
                        $discounted_price = $product['price'] - ($product['price'] * $product['discount'] / 100);
                    }
                    
                    // Determine file type icon
                    $file_ext = pathinfo($product['digital_file'], PATHINFO_EXTENSION);
                    $file_icons = [
                        'pdf' => 'file-pdf text-danger',
                        'zip' => 'file-archive text-warning',
                        'rar' => 'file-archive text-warning',
                        'doc' => 'file-word text-primary',
                        'docx' => 'file-word text-primary',
                        'txt' => 'file-alt text-secondary',
                        'mp4' => 'file-video text-info',
                        'avi' => 'file-video text-info',
                        'mp3' => 'file-audio text-success',
                        'jpg' => 'file-image text-success',
                        'png' => 'file-image text-success',
                        'js' => 'file-code text-warning',
                        'php' => 'file-code text-primary',
                        'html' => 'file-code text-danger',
                        'css' => 'file-code text-info'
                    ];
                    $file_icon = isset($file_icons[strtolower($file_ext)]) ? $file_icons[strtolower($file_ext)] : 'file text-secondary';
                ?>
                <div class="col-xl-4 col-lg-4 col-md-6 mb-4">
                    <div class="card product-card h-100 border-0 shadow-sm">
                        <div class="position-relative">
                            <a href="view.php?id=<?php echo $product['id']; ?>">
                                <img src="<?php echo $image_path; ?>" class="card-img-top" 
                                     alt="<?php echo htmlspecialchars($product['name']); ?>"
                                     style="height: 200px; object-fit: cover;">
                            </a>
                            <?php if ($product['discount'] > 0): ?>
                                <span class="badge bg-danger position-absolute top-0 end-0 m-2">
                                    -<?php echo $product['discount']; ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <!-- File Type Badge -->
                            <div class="mb-2">
                                <span class="badge bg-light text-dark border">
                                    <i class="fas fa-<?php echo $file_icon; ?> me-1"></i>
                                    <?php echo strtoupper($file_ext ?: 'DIGITAL'); ?>
                                </span>
                            </div>

                            <h6 class="card-title fw-bold">
                                <a href="view.php?id=<?php echo $product['id']; ?>" class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($product['name']); ?>
                                </a>
                            </h6>
                            
                            <div class="mb-2">
                                <a href="digital.php?category=<?php echo $product['category_id']; ?>" 
                                   class="text-muted small text-decoration-none">
                                    <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($product['category_name']); ?>
                                </a>
                            </div>

                            <!-- Rating -->
                            <div class="mb-2">
                                <?php
                                $avg_rating = $product['avg_rating'] ?? 0;
                                $rating_count = $product['rating_count'] ?? 0;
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
                                    <?php echo CURRENCY_SYMBOL . number_format($discounted_price, 2); ?>
                                </span>
                                <?php if ($product['discount'] > 0): ?>
                                    <small class="text-muted text-decoration-line-through ms-2">
                                        <?php echo CURRENCY_SYMBOL . number_format($product['price'], 2); ?>
                                    </small>
                                <?php endif; ?>
                            </div>

                            <!-- Download Info -->
                            <div class="mb-3">
                                <small class="text-muted">
                                    <i class="fas fa-download me-1"></i>
                                    <?php echo $product['download_limit'] == 0 ? 'Unlimited downloads' : $product['download_limit'] . ' downloads'; ?>
                                </small>
                            </div>

                            <!-- File Size (if available in specifications) -->
                            <?php 
                            $specs = !empty($product['specifications']) ? json_decode($product['specifications'], true) : [];
                            if (isset($specs['file_size'])): 
                            ?>
                            <div class="mb-3">
                                <small class="text-muted">
                                    <i class="fas fa-weight-hanging me-1"></i>
                                    File Size: <?php echo $specs['file_size']; ?>
                                </small>
                            </div>
                            <?php endif; ?>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <a href="view.php?id=<?php echo $product['id']; ?>" 
                                   class="btn btn-sm btn-outline-success">
                                    <i class="fas fa-eye me-1"></i>View Details
                                </a>
                                <a href="../cart/add.php?id=<?php echo $product['id']; ?>&return_url=<?php echo urlencode('digital.php' . $_SERVER['QUERY_STRING']); ?>" 
                                   class="btn btn-sm btn-success">
                                    <i class="fas fa-shopping-cart me-1"></i>Add to Cart
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                            Previous
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                        <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                        <li class="page-item disabled">
                            <span class="page-link">...</span>
                        </li>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                            Next
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>

        <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-file-download fa-4x text-muted mb-4"></i>
                <h4>No digital products found</h4>
                <p class="text-muted">Try adjusting your filters or check back later for new additions.</p>
                <a href="digital.php" class="btn btn-success">Clear Filters</a>
            </div>
        <?php endif; ?>

        <?php $stmt->close(); ?>
    </div>
</div>

<?php include '../footer.php'; ?>