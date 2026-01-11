<?php
// starkmets/products/filter.php
// AJAX filtering for products

require_once '../config.php';
require_once '../includes/db.php';

// Only allow AJAX requests
if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    http_response_code(403);
    die('Direct access not allowed');
}

// Get filter parameters from POST
$category_id = isset($_POST['category']) ? intval($_POST['category']) : 0;
$min_price = isset($_POST['min_price']) ? floatval($_POST['min_price']) : 0;
$max_price = isset($_POST['max_price']) ? floatval($_POST['max_price']) : 10000;
$product_type = isset($_POST['product_type']) ? sanitize($_POST['product_type']) : '';
$sort = isset($_POST['sort']) ? sanitize($_POST['sort']) : 'newest';
$search = isset($_POST['search']) ? sanitize($_POST['search']) : '';
$page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
$limit = isset($_POST['limit']) ? intval($_POST['limit']) : ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Build base query
$query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active'
";

$count_query = "SELECT COUNT(*) FROM products p WHERE p.status = 'active'";

$params = [];
$count_params = [];

// Apply filters
if ($category_id > 0) {
    $query .= " AND p.category_id = ?";
    $count_query .= " AND p.category_id = ?";
    $params[] = $category_id;
    $count_params[] = $category_id;
}

if (!empty($product_type)) {
    $query .= " AND p.product_type = ?";
    $count_query .= " AND p.product_type = ?";
    $params[] = $product_type;
    $count_params[] = $product_type;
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
$count_stmt->bind_result($total_items);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_items / $limit);

// Prepare response
$response = [
    'success' => true,
    'total_items' => $total_items,
    'total_pages' => $total_pages,
    'current_page' => $page,
    'html' => ''
];

// Generate HTML
if ($result->num_rows > 0) {
    ob_start();
    while($product = $result->fetch_assoc()): 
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
            </div>
            <div class="card-body">
                <h6 class="card-title fw-bold">
                    <a href="view.php?id=<?php echo $product['id']; ?>" 
                       class="text-dark text-decoration-none">
                        <?php echo htmlspecialchars($product['name']); ?>
                    </a>
                </h6>
                
                <div class="mb-2">
                    <a href="index.php?category=<?php echo $product['category_id']; ?>" 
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
                        <a href="../cart/add.php?id=<?php echo $product['id']; ?>" 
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
    <?php endwhile;
    
    $response['html'] = ob_get_clean();
} else {
    $response['html'] = '
    <div class="col-12">
        <div class="text-center py-5">
            <i class="fas fa-search fa-4x text-muted mb-4"></i>
            <h4>No products found</h4>
            <p class="text-muted">Try adjusting your filters to find what you\'re looking for.</p>
        </div>
    </div>';
}

// Close statement
$stmt->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
exit;