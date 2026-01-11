<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: login.php?redirect=' . urlencode('ratings.php'));
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'My Ratings';
$show_breadcrumb = true;

// Get user ratings
$query = "
    SELECT pr.*, p.name as product_name, p.image as product_image,
           DATE_FORMAT(pr.created_at, '%M %d, %Y') as review_date
    FROM product_ratings pr
    JOIN products p ON pr.product_id = p.id
    WHERE pr.user_id = ?
    ORDER BY pr.created_at DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Get stats
$stats_query = "
    SELECT COUNT(*) as total,
           SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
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

<div class="row">
    <div class="col-lg-3 col-md-4 mb-4">
        <div class="card shadow-sm">
            <div class="card-body text-center">
                <div class="display-4 fw-bold text-primary mb-2">
                    <?php echo number_format($stats['avg_rating'] ?? 0, 1); ?>
                </div>
                <p class="text-muted">Average Rating</p>
                <div class="row">
                    <div class="col-6">
                        <div class="fw-bold"><?php echo $stats['total'] ?? 0; ?></div>
                        <small>Total</small>
                    </div>
                    <div class="col-6">
                        <div class="fw-bold text-success"><?php echo $stats['approved'] ?? 0; ?></div>
                        <small>Approved</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-9 col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-star me-2"></i>My Reviews</h5>
            </div>
            <div class="card-body">
                <?php if ($result->num_rows > 0): ?>
                    <?php while($review = $result->fetch_assoc()): ?>
                    <div class="border-bottom pb-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="fw-bold mb-1">
                                    <a href="../products/view.php?id=<?php echo $review['product_id']; ?>" 
                                       class="text-decoration-none">
                                        <?php echo htmlspecialchars($review['product_name']); ?>
                                    </a>
                                </h6>
                                <div class="mb-2">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <?php if ($i <= $review['rating']): ?>
                                            <i class="fas fa-star text-warning"></i>
                                        <?php else: ?>
                                            <i class="far fa-star text-warning"></i>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                    <small class="text-muted ms-2"><?php echo $review['review_date']; ?></small>
                                </div>
                                <p class="mb-2"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                                <span class="badge bg-<?php 
                                    echo $review['status'] == 'approved' ? 'success' : 
                                           ($review['status'] == 'pending' ? 'warning' : 'secondary'); 
                                ?>">
                                    <?php echo ucfirst($review['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-star fa-3x text-muted mb-3"></i>
                        <p>No reviews yet.</p>
                        <a href="../products/" class="btn btn-primary">Browse Products</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php 
$stmt->close();
include '../footer.php'; 
?>