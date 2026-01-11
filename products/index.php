<?php
// starkmets/products/index.php
// Main products listing page

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

$page_title = 'All Products';
$show_breadcrumb = true;
$page_css = ['style.css'];
$page_js = ['script.js', 'ratings.js'];

// Breadcrumbs
$breadcrumbs = [
    ['title' => 'Products', 'link' => '#', 'active' => true]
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

// Build query
$query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active'
";

$count_query = "SELECT COUNT(*) FROM products p WHERE p.status = 'active'";

// Add filters
$params = [];
$count_params = [];

if ($category_id > 0) {
    $query .= " AND p.category_id = ?";
    $count_query .= " AND p.category_id = ?";
    $params[] = $category_id;
    $count_params[] = $category_id;
    
    // Get category info for breadcrumb
    $cat_stmt = $conn->prepare("SELECT name FROM categories WHERE id = ?");
    $cat_stmt->bind_param("i", $category_id);
    $cat_stmt->execute();
    $cat_stmt->bind_result($category_name);
    if ($cat_stmt->fetch()) {
        $breadcrumbs[0] = ['title' => 'Products', 'link' => 'index.php'];
        $breadcrumbs[] = ['title' => $category_name, 'link' => '#', 'active' => true];
    }
    $cat_stmt->close();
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
    
    $breadcrumbs[0] = ['title' => 'Products', 'link' => 'index.php'];
    $breadcrumbs[] = ['title' => "Search: {$search}", 'link' => '#', 'active' => true];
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
    default: // newest
        $query .= " ORDER BY p.created_at DESC";
        break;
}

// Pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Prepare and execute main query
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Get total count for pagination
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

// Get categories for filter
$categories_result = $conn->query("
    SELECT c.*, COUNT(p.id) as product_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY c.name
");
?>

<?php include '../header.php'; ?>

<div class="row">
    <!-- Sidebar Filters -->
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <!-- Search -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Search</h6>
                    <form method="GET" action="">
                        <div class="input-group">
                            <input type="text" class="form-control form-control-sm" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Search products...">
                            <button class="btn btn-primary btn-sm" type="submit">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Categories -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Categories</h6>
                    <div class="list-group list-group-flush">
                        <a href="index.php" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == 0 ? 'active' : ''; ?>">
                            All Products
                            <span class="badge bg-primary rounded-pill"><?php echo $total_products; ?></span>
                        </a>
                        <?php while($cat = $categories_result->fetch_assoc()): ?>
                        <a href="index.php?category=<?php echo $cat['id']; ?>" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == $cat['id'] ? 'active' : ''; ?>">
                            <?php echo htmlspecialchars($cat['name']); ?>
                            <span class="badge bg-secondary rounded-pill"><?php echo $cat['product_count']; ?></span>
                        </a>
                        <?php endwhile; ?>
                    </div>
                </div>

                <!-- Price Range -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Price Range</h6>
                    <form method="GET" action="" id="priceFilterForm">
                        <div class="row g-2 mb-3">
                            <div class="col">
                                <input type="number" class="form-control form-control-sm" 
                                       name="min_price" min="0" step="0.01" 
                                       value="<?php echo $min_price; ?>" placeholder="Min">
                            </div>
                            <div class="col">
                                <input type="number" class="form-control form-control-sm" 
                                       name="max_price" min="0" step="0.01" 
                                       value="<?php echo $max_price; ?>" placeholder="Max">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">
                            Apply Price Filter
                        </button>
                    </form>
                </div>

                <!-- Product Types -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Product Type</h6>
                    <div class="d-flex flex-column">
                        <a href="physical.php" class="btn btn-outline-primary btn-sm mb-2">
                            <i class="fas fa-cube me-2"></i>Physical Products
                        </a>
                        <a href="digital.php" class="btn btn-outline-primary btn-sm mb-2">
                            <i class="fas fa-file-download me-2"></i>Digital Products
                        </a>
                        <a href="project.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-project-diagram me-2"></i>Projects
                        </a>
                    </div>
                </div>

                <!-- Clear Filters -->
                <?php if ($category_id > 0 || !empty($search) || $min_price > 0 || $max_price < 10000): ?>
                <div class="mb-3">
                    <a href="index.php" class="btn btn-outline-danger btn-sm w-100">
                        <i class="fas fa-times-circle me-2"></i>Clear All Filters
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="fas fa-chart-bar me-2"></i>Quick Stats</h6>
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $total_products; ?></div>
                        <small class="text-muted">Products</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $categories_result->num_rows; ?></div>
                        <small class="text-muted">Categories</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Products Listing -->
    <div class="col-lg-9 col-md-8">
        <!-- Header with sort and stats -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Products</h5>
                            <span class="badge bg-primary">
                                <?php echo $total_products; ?> items found
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <div class="d-flex justify-content-end align-items-center">
                            <span class="me-3">Sort by:</span>
                            <form method="GET" action="" class="d-inline">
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
                                    <option value="rating" <?php echo $sort == 'rating' ? 'selected' : ''; ?>>Highest Rated</option>
                                    <option value="popular" <?php echo $sort == 'popular' ? 'selected' : ''; ?>>Most Popular</option>
                                    <option value="name" <?php echo $sort == 'name' ? 'selected' : ''; ?>>Name A-Z</option>
                                </select>
                            </form>
                        </div>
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
                ?>
                <div class="col-xl-3 col-lg-4 col-md-6 mb-4">
                    <div class="card product-card h-100 border-0 shadow-sm">
                        <div class="position-relative">
                            <a href="view.php?id=<?php echo $product['id']; ?>">
                                <img src="<?php echo $image_path; ?>" 
                                     class="card-img-top" 
                                     alt="<?php echo htmlspecialchars($product['name']); ?>"
                                     style="height: 200px; object-fit: cover;">
                            </a>
                            <?php if ($product['discount'] > 0): ?>
                                <span class="badge bg-danger position-absolute top-0 end-0 m-2">
                                    -<?php echo $product['discount']; ?>%
                                </span>
                            <?php endif; ?>
                            <?php if ($product['featured']): ?>
                                <span class="badge bg-warning text-dark position-absolute top-0 start-0 m-2">
                                    <i class="fas fa-star me-1"></i>Featured
                                </span>
                            <?php endif; ?>
                            <?php if ($product['stock_quantity'] <= 0): ?>
                                <span class="badge bg-secondary position-absolute bottom-0 start-0 m-2">
                                    Out of Stock
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <!-- Category -->
                            <div class="mb-2">
                                <a href="index.php?category=<?php echo $product['category_id']; ?>" 
                                   class="text-muted small text-decoration-none">
                                    <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($product['category_name']); ?>
                                </a>
                            </div>

                            <!-- Product Name -->
                            <h6 class="card-title fw-bold">
                                <a href="view.php?id=<?php echo $product['id']; ?>" 
                                   class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($product['name']); ?>
                                </a>
                            </h6>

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

                            <!-- Short Description -->
                            <p class="card-text small text-muted mb-3">
                                <?php 
                                $desc = strip_tags($product['short_description'] ?: $product['description']);
                                echo strlen($desc) > 80 ? substr($desc, 0, 80) . '...' : $desc;
                                ?>
                            </p>

                            <!-- Product Type Badge -->
                            <div class="mb-3">
                                <?php
                                $type_badges = [
                                    'physical' => ['color' => 'primary', 'icon' => 'cube', 'text' => 'Physical'],
                                    'digital' => ['color' => 'success', 'icon' => 'file-download', 'text' => 'Digital'],
                                    'project' => ['color' => 'info', 'icon' => 'project-diagram', 'text' => 'Project']
                                ];
                                $badge = $type_badges[$product['product_type']];
                                ?>
                                <span class="badge bg-<?php echo $badge['color']; ?>">
                                    <i class="fas fa-<?php echo $badge['icon']; ?> me-1"></i><?php echo $badge['text']; ?>
                                </span>
                            </div>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between align-items-center">
                                <a href="view.php?id=<?php echo $product['id']; ?>" 
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-eye me-1"></i>View
                                </a>
                                <?php if ($product['stock_quantity'] > 0): ?>
                                    <a href="../cart/add.php?id=<?php echo $product['id']; ?>&return_url=<?php echo urlencode($_SERVER['REQUEST_URI']); ?>" 
                                       class="btn btn-sm btn-primary">
                                        <i class="fas fa-cart-plus me-1"></i>Add to Cart
                                    </a>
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

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Products pagination" class="mt-5">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['page' => 1])) . '">1</a></li>';
                        if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" 
                           href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>

        <?php else: ?>
            <!-- No Products Found -->
            <div class="text-center py-5">
                <div class="mb-4">
                    <i class="fas fa-search fa-4x text-muted"></i>
                </div>
                <h4 class="mb-3">No products found</h4>
                <p class="text-muted mb-4">Try adjusting your search or filter to find what you're looking for.</p>
                <a href="index.php" class="btn btn-primary">
                    <i class="fas fa-redo me-2"></i>Clear All Filters
                </a>
            </div>
        <?php endif; ?>

        <?php $stmt->close(); ?>
    </div>
</div>

<?php include '../footer.php'; ?>