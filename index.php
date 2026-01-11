<?php
// starkmets/index.php
// Home page - Real data only from database

// Set page title
$page_title = 'Home - Premium Products & Projects';

// Include header
require_once 'config.php';
require_once 'includes/db.php';

// Set up page
$show_breadcrumb = false;
$page_css = ['style.css'];
?>

<?php include 'header.php'; ?>

<!-- Hero Section -->
<section class="hero-section bg-primary text-white py-5 mb-5">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h1 class="display-4 fw-bold mb-3">Welcome to <?php echo SITE_NAME; ?></h1>
                <p class="lead mb-4">
                    Discover premium products, digital solutions, and innovative projects. 
                    Quality guaranteed with every purchase.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="products/physical.php" class="btn btn-light btn-lg">
                        <i class="fas fa-shopping-bag me-2"></i>Shop Now
                    </a>
                    <a href="products/project.php" class="btn btn-outline-light btn-lg">
                        <i class="fas fa-project-diagram me-2"></i>View Projects
                    </a>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="hero-image text-center">
                    <img src="https://via.placeholder.com/500x300" alt="Featured Products" class="img-fluid rounded shadow">
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Products -->
<section class="featured-products mb-5">
    <div class="container">
        <div class="row mb-4">
            <div class="col">
                <h2 class="fw-bold border-bottom pb-2">Featured Products</h2>
                <p class="text-muted">Our most popular items this week</p>
            </div>
            <div class="col-auto">
                <a href="products/" class="btn btn-outline-primary">View All</a>
            </div>
        </div>

        <div class="row">
            <?php
            // Get featured products from database
            $query = "
                SELECT p.*, c.category_name, 
                       (SELECT AVG(rating) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as avg_rating,
                       (SELECT COUNT(*) FROM product_ratings WHERE product_id = p.id AND status = 'approved') as rating_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.featured = 1 AND p.status = 'active'
                ORDER BY p.created_at DESC
                LIMIT 4
            ";
            
            $result = $conn->query($query);
            
            if ($result->num_rows > 0):
                while ($product = $result->fetch_assoc()):
                    $image_path = !empty($product['image']) ? 'assets/uploads/products/' . $product['image'] : 'https://via.placeholder.com/300x200';
            ?>
            <div class="col-md-3 col-sm-6 mb-4">
                <div class="card product-card h-100 border-0 shadow-sm">
                    <div class="position-relative">
                        <img src="<?php echo $image_path; ?>" class="card-img-top" alt="<?php echo htmlspecialchars($product['name']); ?>">
                        <?php if ($product['featured']): ?>
                            <span class="badge bg-danger position-absolute top-0 start-0 m-2">Featured</span>
                        <?php endif; ?>
                        <?php if ($product['discount'] > 0): ?>
                            <span class="badge bg-success position-absolute top-0 end-0 m-2">-<?php echo $product['discount']; ?>%</span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <h6 class="card-title fw-bold"><?php echo htmlspecialchars($product['name']); ?></h6>
                        <p class="card-text text-muted small mb-2">
                            <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($product['category_name']); ?>
                        </p>
                        
                        <!-- Rating Stars -->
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
                        
                        <p class="card-text text-primary fw-bold mb-2">
                            $<?php echo number_format($product['price'], 2); ?>
                            <?php if ($product['discount'] > 0): ?>
                                <small class="text-muted text-decoration-line-through ms-2">
                                    $<?php echo number_format($product['price'] / (1 - $product['discount']/100), 2); ?>
                                </small>
                            <?php endif; ?>
                        </p>
                        
                        <p class="card-text small text-muted mb-3">
                            <?php echo substr($product['description'], 0, 80); ?>...
                        </p>
                        
                        <div class="d-flex justify-content-between align-items-center">
                            <a href="products/view.php?id=<?php echo $product['id']; ?>" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-eye me-1"></i>View
                            </a>
                            <a href="cart/add.php?id=<?php echo $product['id']; ?>" class="btn btn-sm btn-primary">
                                <i class="fas fa-cart-plus me-1"></i>Add to Cart
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; else: ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No featured products available at the moment.
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Product Categories -->
<section class="categories mb-5">
    <div class="container">
        <h2 class="fw-bold text-center mb-4">Browse By Category</h2>
        <div class="row">
            <?php
            // Get active categories
            $cat_query = "
                SELECT c.*, COUNT(p.id) as product_count
                FROM categories c
                LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active'
                WHERE c.status = 'active'
                GROUP BY c.id
                ORDER BY c.name
                LIMIT 6
            ";
            
            $cat_result = $conn->query($cat_query);
            
            if ($cat_result->num_rows > 0):
                while ($category = $cat_result->fetch_assoc()):
                    $icon_map = [
                        'electronics' => 'fas fa-laptop',
                        'books' => 'fas fa-book',
                        'software' => 'fas fa-code',
                        'hardware' => 'fas fa-microchip',
                        'templates' => 'fas fa-paint-brush',
                        'courses' => 'fas fa-graduation-cap'
                    ];
                    $icon = $icon_map[strtolower($category['name'])] ?? 'fas fa-box';
            ?>
            <div class="col-md-4 col-sm-6 mb-3">
                <a href="products/?category=<?php echo $category['id']; ?>" class="card category-card text-decoration-none">
                    <div class="card-body text-center">
                        <div class="mb-3">
                            <i class="<?php echo $icon; ?> fa-3x text-primary"></i>
                        </div>
                        <h5 class="card-title fw-bold"><?php echo htmlspecialchars($category['name']); ?></h5>
                        <p class="card-text text-muted">
                            <?php echo $category['product_count']; ?> Products
                        </p>
                    </div>
                </a>
            </div>
            <?php endwhile; else: ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No categories available.
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Recent Projects -->
<section class="recent-projects mb-5">
    <div class="container">
        <div class="row mb-4">
            <div class="col">
                <h2 class="fw-bold border-bottom pb-2">Recent Projects</h2>
                <p class="text-muted">Latest project-based solutions</p>
            </div>
            <div class="col-auto">
                <a href="products/project.php" class="btn btn-outline-primary">View All Projects</a>
            </div>
        </div>

        <div class="row">
            <?php
            // Get recent projects
            $project_query = "
                SELECT p.*, c.category_name,
                       (SELECT COUNT(*) FROM project_bids WHERE project_id = p.id) as bid_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.product_type = 'project' AND p.status = 'active'
                ORDER BY p.created_at DESC
                LIMIT 3
            ";
            
            $project_result = $conn->query($project_query);
            
            if ($project_result->num_rows > 0):
                while ($project = $project_result->fetch_assoc()):
                    $image_path = !empty($project['image']) ? 'assets/uploads/products/' . $project['image'] : 'https://via.placeholder.com/400x250';
            ?>
            <div class="col-md-4 mb-4">
                <div class="card project-card h-100 border-0 shadow-sm">
                    <img src="<?php echo $image_path; ?>" class="card-img-top" alt="<?php echo htmlspecialchars($project['name']); ?>">
                    <div class="card-body">
                        <h5 class="card-title fw-bold"><?php echo htmlspecialchars($project['name']); ?></h5>
                        <p class="card-text text-muted small mb-2">
                            <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($project['category_name']); ?>
                        </p>
                        <p class="card-text mb-3">
                            <?php echo substr($project['description'], 0, 120); ?>...
                        </p>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-primary fw-bold">
                                Budget: $<?php echo number_format($project['price'], 2); ?>
                            </span>
                            <span class="badge bg-info">
                                <i class="fas fa-gavel me-1"></i><?php echo $project['bid_count']; ?> Bids
                            </span>
                        </div>
                    </div>
                    <div class="card-footer bg-transparent">
                        <a href="products/view.php?id=<?php echo $project['id']; ?>" class="btn btn-primary w-100">
                            <i class="fas fa-briefcase me-2"></i>View Project Details
                        </a>
                    </div>
                </div>
            </div>
            <?php endwhile; else: ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No active projects available.
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Statistics -->
<section class="statistics bg-light py-5 mb-5">
    <div class="container">
        <div class="row text-center">
            <?php
            // Get statistics
            $stats = [];
            
            // Total Products
            $stmt = $conn->query("SELECT COUNT(*) FROM products WHERE status = 'active'");
            $stats['products'] = $stmt->fetch_row()[0];
            
            // Total Orders
            $stmt = $conn->query("SELECT COUNT(*) FROM orders WHERE status != 'cancelled'");
            $stats['orders'] = $stmt->fetch_row()[0];
            
            // Happy Customers
            $stmt = $conn->query("SELECT COUNT(DISTINCT user_id) FROM orders WHERE status = 'completed'");
            $stats['customers'] = $stmt->fetch_row()[0];
            
            // Projects Completed
            $stmt = $conn->query("SELECT COUNT(*) FROM products WHERE product_type = 'project' AND status = 'active'");
            $stats['projects'] = $stmt->fetch_row()[0];
            ?>
            <div class="col-md-3 col-sm-6 mb-4">
                <div class="stat-item">
                    <i class="fas fa-box fa-3x text-primary mb-3"></i>
                    <h3 class="fw-bold"><?php echo number_format($stats['products']); ?></h3>
                    <p class="text-muted">Products</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-4">
                <div class="stat-item">
                    <i class="fas fa-shopping-cart fa-3x text-primary mb-3"></i>
                    <h3 class="fw-bold"><?php echo number_format($stats['orders']); ?></h3>
                    <p class="text-muted">Orders</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-4">
                <div class="stat-item">
                    <i class="fas fa-users fa-3x text-primary mb-3"></i>
                    <h3 class="fw-bold"><?php echo number_format($stats['customers']); ?></h3>
                    <p class="text-muted">Happy Customers</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-4">
                <div class="stat-item">
                    <i class="fas fa-project-diagram fa-3x text-primary mb-3"></i>
                    <h3 class="fw-bold"><?php echo number_format($stats['projects']); ?></h3>
                    <p class="text-muted">Projects</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Testimonials -->
<section class="testimonials mb-5">
    <div class="container">
        <h2 class="fw-bold text-center mb-4">What Our Customers Say</h2>
        <div class="row">
            <?php
            // Get approved testimonials/ratings
            $testimonial_query = "
                SELECT pr.*, u.name as user_name, u.profile_pic, p.name as product_name
                FROM product_ratings pr
                JOIN users u ON pr.user_id = u.id
                JOIN products p ON pr.product_id = p.id
                WHERE pr.status = 'approved' AND pr.rating >= 4
                ORDER BY pr.created_at DESC
                LIMIT 3
            ";
            
            $testimonial_result = $conn->query($testimonial_query);
            
            if ($testimonial_result->num_rows > 0):
                while ($testimonial = $testimonial_result->fetch_assoc()):
                    $profile_pic = !empty($testimonial['profile_pic']) ? 
                        'assets/uploads/users/' . $testimonial['profile_pic'] : 
                        'https://ui-avatars.com/api/?name=' . urlencode($testimonial['user_name']) . '&background=007bff&color=fff';
            ?>
            <div class="col-md-4 mb-4">
                <div class="card testimonial-card h-100 border-0 shadow-sm">
                    <div class="card-body">
                        <!-- Stars -->
                        <div class="mb-3">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= $testimonial['rating']): ?>
                                    <i class="fas fa-star text-warning"></i>
                                <?php else: ?>
                                    <i class="far fa-star text-warning"></i>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        
                        <p class="card-text mb-4">
                            "<?php echo substr($testimonial['review'], 0, 150); ?>..."
                        </p>
                        
                        <div class="d-flex align-items-center">
                            <img src="<?php echo $profile_pic; ?>" 
                                 alt="<?php echo htmlspecialchars($testimonial['user_name']); ?>"
                                 class="rounded-circle me-3" width="50" height="50">
                            <div>
                                <h6 class="fw-bold mb-0"><?php echo htmlspecialchars($testimonial['user_name']); ?></h6>
                                <small class="text-muted">Bought: <?php echo htmlspecialchars($testimonial['product_name']); ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; else: ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No testimonials available yet.
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>