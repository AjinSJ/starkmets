<?php
// starkmets/products/project.php
// Projects listing page

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

$page_title = 'Projects';
$show_breadcrumb = true;
$page_css = ['style.css'];
$page_js = ['script.js'];

$breadcrumbs = [
    ['title' => 'Products', 'link' => 'index.php'],
    ['title' => 'Projects', 'link' => '#', 'active' => true]
];

// Get filter parameters
$category_id = isset($_GET['category']) ? intval($_GET['category']) : 0;
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'newest';
$min_budget = isset($_GET['min_budget']) ? floatval($_GET['min_budget']) : 0;
$max_budget = isset($_GET['max_budget']) ? floatval($_GET['max_budget']) : 100000;
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Build query for projects only
$query = "
    SELECT p.*, c.category_name,
           (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
           (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count,
           (SELECT COUNT(*) FROM project_bids WHERE project_id = p.id AND status = 'pending') as bid_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active' AND p.product_type = 'project'
";

$count_query = "SELECT COUNT(*) FROM products p WHERE p.status = 'active' AND p.product_type = 'project'";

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

// Budget filter
$query .= " AND p.price BETWEEN ? AND ?";
$count_query .= " AND p.price BETWEEN ? AND ?";
$params[] = $min_budget;
$params[] = $max_budget;
$count_params[] = $min_budget;
$count_params[] = $max_budget;

// Status filter (project deadlines)
if ($status_filter == 'urgent') {
    $query .= " AND p.project_deadline <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    $count_query .= " AND p.project_deadline <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
} elseif ($status_filter == 'expiring') {
    $query .= " AND p.project_deadline <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)";
    $count_query .= " AND p.project_deadline <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)";
}

// Sorting
switch ($sort) {
    case 'budget_low':
        $query .= " ORDER BY p.price ASC";
        break;
    case 'budget_high':
        $query .= " ORDER BY p.price DESC";
        break;
    case 'deadline':
        $query .= " ORDER BY p.project_deadline ASC";
        break;
    case 'bids':
        $query .= " ORDER BY bid_count DESC";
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
$count_stmt->bind_result($total_projects);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_projects / $limit);

// Get categories for projects
$categories_result = $conn->query("
    SELECT c.*, COUNT(p.id) as project_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active' AND p.product_type = 'project'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY c.name
");
?>

<?php include '../header.php'; ?>

<div class="row mb-4">
    <div class="col">
        <div class="bg-info text-white p-4 rounded">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h3 mb-2">Projects</h1>
                    <p class="mb-0">Browse available projects, submit your proposals, and collaborate with clients worldwide.</p>
                </div>
                <div class="col-md-4 text-end">
                    <i class="fas fa-project-diagram fa-4x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (is_logged_in() && $_SESSION['user_role'] != 'admin'): ?>
<div class="row mb-4">
    <div class="col">
        <div class="alert alert-warning">
            <div class="d-flex align-items-center">
                <i class="fas fa-lightbulb fa-2x me-3"></i>
                <div>
                    <h5 class="alert-heading mb-1">Ready to submit a proposal?</h5>
                    <p class="mb-0">Make sure your profile is complete and you have relevant portfolio items to increase your chances of winning projects.</p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <!-- Sidebar -->
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <!-- Project Status -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Project Status</h6>
                    <div class="list-group list-group-flush">
                        <a href="project.php?status=active" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'active' ? 'active' : ''; ?>">
                            All Active Projects
                            <span class="badge bg-primary rounded-pill"><?php echo $total_projects; ?></span>
                        </a>
                        <a href="project.php?status=urgent" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'urgent' ? 'active' : ''; ?>">
                            <span class="text-danger">
                                <i class="fas fa-clock me-1"></i>Urgent (7 days)
                            </span>
                        </a>
                        <a href="project.php?status=expiring" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'expiring' ? 'active' : ''; ?>">
                            <span class="text-warning">
                                <i class="fas fa-exclamation-circle me-1"></i>Expiring Soon (3 days)
                            </span>
                        </a>
                    </div>
                </div>

                <!-- Categories -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Categories</h6>
                    <div class="list-group list-group-flush">
                        <a href="project.php" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == 0 ? 'active' : ''; ?>">
                            All Categories
                            <span class="badge bg-primary rounded-pill"><?php echo $total_projects; ?></span>
                        </a>
                        <?php while($cat = $categories_result->fetch_assoc()): ?>
                        <a href="project.php?category=<?php echo $cat['id']; ?>" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $category_id == $cat['id'] ? 'active' : ''; ?>">
                            <?php echo htmlspecialchars($cat['name']); ?>
                            <span class="badge bg-secondary rounded-pill"><?php echo $cat['project_count']; ?></span>
                        </a>
                        <?php endwhile; ?>
                    </div>
                </div>

                <!-- Budget Range -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Budget Range</h6>
                    <form method="GET" action="">
                        <div class="row g-2 mb-3">
                            <div class="col">
                                <input type="number" class="form-control form-control-sm" 
                                       name="min_budget" min="0" step="1" 
                                       value="<?php echo $min_budget; ?>" placeholder="Min Budget">
                            </div>
                            <div class="col">
                                <input type="number" class="form-control form-control-sm" 
                                       name="max_budget" min="0" step="1" 
                                       value="<?php echo $max_budget; ?>" placeholder="Max Budget">
                            </div>
                        </div>
                        <?php if ($category_id > 0): ?>
                            <input type="hidden" name="category" value="<?php echo $category_id; ?>">
                        <?php endif; ?>
                        <?php if (!empty($search)): ?>
                            <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn btn-sm btn-primary w-100">
                            Apply Budget Filter
                        </button>
                    </form>
                </div>

                <!-- Project Stats -->
                <div class="card border-0 bg-light mt-4">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3"><i class="fas fa-chart-line me-2"></i>Project Stats</h6>
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <div class="text-primary fw-bold"><?php echo $total_projects; ?></div>
                                <small class="text-muted">Active Projects</small>
                            </div>
                            <div class="col-6 mb-3">
                                <?php
                                $avg_bid_stmt = $conn->query("
                                    SELECT AVG(price) as avg_budget 
                                    FROM products 
                                    WHERE product_type = 'project' AND status = 'active'
                                ");
                                $avg_budget = $avg_bid_stmt->fetch_assoc()['avg_budget'] ?? 0;
                                $avg_bid_stmt->close();
                                ?>
                                <div class="text-primary fw-bold">$<?php echo number_format($avg_budget, 0); ?></div>
                                <small class="text-muted">Avg. Budget</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Projects -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Available Projects</h5>
                            <span class="badge bg-info">
                                <?php echo $total_projects; ?> projects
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
                                <option value="budget_low" <?php echo $sort == 'budget_low' ? 'selected' : ''; ?>>Budget: Low to High</option>
                                <option value="budget_high" <?php echo $sort == 'budget_high' ? 'selected' : ''; ?>>Budget: High to Low</option>
                                <option value="deadline" <?php echo $sort == 'deadline' ? 'selected' : ''; ?>>Deadline (Soonest)</option>
                                <option value="bids" <?php echo $sort == 'bids' ? 'selected' : ''; ?>>Most Bids</option>
                            </select>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Projects Grid -->
        <?php if ($result->num_rows > 0): ?>
            <div class="row">
                <?php while($project = $result->fetch_assoc()): 
                    $image_path = !empty($project['image']) ? '../assets/uploads/products/' . $project['image'] : 'https://via.placeholder.com/400x250';
                    $bid_count = $project['bid_count'] ?? 0;
                    
                    // Calculate days remaining
                    $deadline = new DateTime($project['project_deadline']);
                    $today = new DateTime();
                    $days_remaining = $today->diff($deadline)->days;
                    $is_urgent = $days_remaining <= 7;
                    $is_expiring = $days_remaining <= 3;
                ?>
                <div class="col-xl-6 col-lg-6 col-md-12 mb-4">
                    <div class="card project-card h-100 border-0 shadow-sm">
                        <div class="row g-0">
                            <div class="col-md-4">
                                <img src="<?php echo $image_path; ?>" class="img-fluid h-100 w-100" 
                                     alt="<?php echo htmlspecialchars($project['name']); ?>"
                                     style="object-fit: cover;">
                            </div>
                            <div class="col-md-8">
                                <div class="card-body">
                                    <!-- Deadline Badge -->
                                    <div class="mb-2">
                                        <?php if ($is_expiring): ?>
                                            <span class="badge bg-danger">
                                                <i class="fas fa-fire me-1"></i>Expiring in <?php echo $days_remaining; ?> days
                                            </span>
                                        <?php elseif ($is_urgent): ?>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fas fa-clock me-1"></i><?php echo $days_remaining; ?> days left
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">
                                                <i class="fas fa-calendar me-1"></i><?php echo $days_remaining; ?> days left
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h5 class="card-title fw-bold">
                                        <a href="view.php?id=<?php echo $project['id']; ?>" class="text-dark text-decoration-none">
                                            <?php echo htmlspecialchars($project['name']); ?>
                                        </a>
                                    </h5>
                                    
                                    <div class="mb-2">
                                        <a href="project.php?category=<?php echo $project['category_id']; ?>" 
                                           class="text-muted small text-decoration-none">
                                            <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($project['category_name']); ?>
                                        </a>
                                    </div>

                                    <!-- Project Description -->
                                    <p class="card-text small text-muted mb-3">
                                        <?php 
                                        $desc = strip_tags($project['description']);
                                        echo strlen($desc) > 120 ? substr($desc, 0, 120) . '...' : $desc;
                                        ?>
                                    </p>

                                    <!-- Project Details -->
                                    <div class="row mb-3">
                                        <div class="col-6">
                                            <div class="text-primary fw-bold">
                                                <?php echo CURRENCY_SYMBOL . number_format($project['price'], 0); ?>
                                            </div>
                                            <small class="text-muted">Budget</small>
                                        </div>
                                        <div class="col-6">
                                            <div class="text-primary fw-bold">
                                                <?php echo $bid_count; ?>
                                            </div>
                                            <small class="text-muted">Bids</small>
                                        </div>
                                    </div>

                                    <!-- Deadline -->
                                    <div class="mb-3">
                                        <small class="text-muted">
                                            <i class="fas fa-calendar-alt me-1"></i>
                                            Deadline: <?php echo date('M d, Y', strtotime($project['project_deadline'])); ?>
                                        </small>
                                    </div>

                                    <!-- Client Rating -->
                                    <?php if ($project['avg_rating'] > 0): ?>
                                    <div class="mb-3">
                                        <small class="text-muted">
                                            <i class="fas fa-star text-warning me-1"></i>
                                            Client Rating: <?php echo number_format($project['avg_rating'], 1); ?>/5 
                                            (<?php echo $project['rating_count']; ?> reviews)
                                        </small>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Actions -->
                                    <div class="d-flex justify-content-between">
                                        <a href="view.php?id=<?php echo $project['id']; ?>" 
                                           class="btn btn-sm btn-outline-info">
                                            <i class="fas fa-info-circle me-1"></i>View Details
                                        </a>
                                        <?php if (is_logged_in()): ?>
                                            <a href="view.php?id=<?php echo $project['id']; ?>#bid-section" 
                                               class="btn btn-sm btn-info">
                                                <i class="fas fa-gavel me-1"></i>Submit Bid
                                            </a>
                                        <?php else: ?>
                                            <a href="../user/login.php?redirect=<?php echo urlencode('project.php'); ?>" 
                                               class="btn btn-sm btn-info">
                                                <i class="fas fa-sign-in-alt me-1"></i>Login to Bid
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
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
                <i class="fas fa-project-diagram fa-4x text-muted mb-4"></i>
                <h4>No projects available</h4>
                <p class="text-muted">Check back later for new project opportunities or try adjusting your filters.</p>
                <a href="project.php" class="btn btn-info">Clear Filters</a>
            </div>
        <?php endif; ?>

        <?php $stmt->close(); ?>

        <!-- How It Works Section -->
        <div class="card border-0 shadow-sm mt-5">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-question-circle me-2"></i>How Project Bidding Works</h5>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-md-3 mb-3">
                        <div class="bg-light rounded-circle p-3 mx-auto mb-2" style="width: 80px; height: 80px;">
                            <i class="fas fa-search fa-2x text-primary"></i>
                        </div>
                        <h6>1. Browse Projects</h6>
                        <p class="small text-muted">Find projects that match your skills</p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="bg-light rounded-circle p-3 mx-auto mb-2" style="width: 80px; height: 80px;">
                            <i class="fas fa-file-alt fa-2x text-primary"></i>
                        </div>
                        <h6>2. Submit Proposal</h6>
                        <p class="small text-muted">Submit your detailed proposal and bid</p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="bg-light rounded-circle p-3 mx-auto mb-2" style="width: 80px; height: 80px;">
                            <i class="fas fa-handshake fa-2x text-primary"></i>
                        </div>
                        <h6>3. Get Selected</h6>
                        <p class="small text-muted">Client selects the best proposal</p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="bg-light rounded-circle p-3 mx-auto mb-2" style="width: 80px; height: 80px;">
                            <i class="fas fa-money-check-alt fa-2x text-primary"></i>
                        </div>
                        <h6>4. Get Paid</h6>
                        <p class="small text-muted">Complete project and receive payment</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../footer.php'; ?>