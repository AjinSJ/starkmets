<?php
// starkmets/user/orders.php
// User orders management

require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Only logged-in users can access
if (!is_logged_in()) {
    $_SESSION['redirect_url'] = 'orders.php';
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'My Orders';
$show_breadcrumb = true;
$page_css = ['style.css'];

$breadcrumbs = [
    ['title' => 'Account', 'link' => 'profile.php'],
    ['title' => 'My Orders', 'link' => '#', 'active' => true]
];

// Get filter parameters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'all';
$date_from = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$query = "
    SELECT o.*, 
           COUNT(oi.id) as item_count,
           SUM(oi.total) as items_total,
           (SELECT name FROM users WHERE id = o.user_id) as customer_name
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ?
";

$count_query = "SELECT COUNT(*) FROM orders WHERE user_id = ?";

$params = [$user_id];
$count_params = [$user_id];

// Apply status filter
if ($status_filter !== 'all') {
    $query .= " AND o.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $status_filter;
    $count_params[] = $status_filter;
}

// Apply date filter
if (!empty($date_from)) {
    $query .= " AND DATE(o.created_at) >= ?";
    $count_query .= " AND DATE(created_at) >= ?";
    $params[] = $date_from;
    $count_params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(o.created_at) <= ?";
    $count_query .= " AND DATE(created_at) <= ?";
    $params[] = $date_to;
    $count_params[] = $date_to;
}

// Apply search
if (!empty($search)) {
    $query .= " AND (o.order_number LIKE ? OR o.billing_name LIKE ?)";
    $count_query .= " AND (order_number LIKE ? OR billing_name LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $count_params[] = $search_term;
    $count_params[] = $search_term;
}

// Group and sort
$query .= " GROUP BY o.id ORDER BY o.created_at DESC";

// Add pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Prepare and execute
$stmt = $conn->prepare($query);
$types = str_repeat('s', count($params));
$stmt->bind_param($types, ...$params);
$stmt->execute();
$orders_result = $stmt->get_result();

// Get total count
$count_stmt = $conn->prepare($count_query);
$count_types = str_repeat('s', count($count_params));
$count_stmt->bind_param($count_types, ...$count_params);
$count_stmt->execute();
$count_stmt->bind_result($total_orders);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_orders / $limit);

// Get order statistics
$stats_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
        SUM(CASE WHEN status = 'shipped' THEN 1 ELSE 0 END) as shipped,
        SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
        SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as payment_pending,
        SUM(total) as total_spent
    FROM orders 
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
                        <h1 class="h3 fw-bold mb-2">My Orders</h1>
                        <p class="text-muted mb-0">Track and manage all your purchases in one place</p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="text-primary display-6 fw-bold">
                            <?php echo $total_orders; ?>
                        </div>
                        <small class="text-muted">Total Orders</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Sidebar -->
    <div class="col-lg-3 col-md-4 mb-4">
        <!-- Order Stats -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Order Stats</h5>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold">$<?php echo number_format($stats['total_spent'] ?? 0, 2); ?></div>
                        <small class="text-muted">Total Spent</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-primary fw-bold"><?php echo $stats['total'] ?? 0; ?></div>
                        <small class="text-muted">Total Orders</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-warning fw-bold"><?php echo $stats['payment_pending'] ?? 0; ?></div>
                        <small class="text-muted">Payment Pending</small>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="text-success fw-bold"><?php echo $stats['delivered'] ?? 0; ?></div>
                        <small class="text-muted">Delivered</small>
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
                    <h6 class="fw-bold mb-3">Order Status</h6>
                    <div class="list-group list-group-flush">
                        <a href="orders.php?status=all" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'all' ? 'active' : ''; ?>">
                            All Orders
                            <span class="badge bg-primary rounded-pill"><?php echo $stats['total'] ?? 0; ?></span>
                        </a>
                        <a href="orders.php?status=pending" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'pending' ? 'active' : ''; ?>">
                            <span class="text-warning">
                                <i class="fas fa-clock me-1"></i>Pending
                            </span>
                            <span class="badge bg-warning rounded-pill"><?php echo $stats['pending'] ?? 0; ?></span>
                        </a>
                        <a href="orders.php?status=processing" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'processing' ? 'active' : ''; ?>">
                            <span class="text-info">
                                <i class="fas fa-cog me-1"></i>Processing
                            </span>
                            <span class="badge bg-info rounded-pill"><?php echo $stats['processing'] ?? 0; ?></span>
                        </a>
                        <a href="orders.php?status=shipped" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'shipped' ? 'active' : ''; ?>">
                            <span class="text-primary">
                                <i class="fas fa-shipping-fast me-1"></i>Shipped
                            </span>
                            <span class="badge bg-primary rounded-pill"><?php echo $stats['shipped'] ?? 0; ?></span>
                        </a>
                        <a href="orders.php?status=delivered" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'delivered' ? 'active' : ''; ?>">
                            <span class="text-success">
                                <i class="fas fa-check-circle me-1"></i>Delivered
                            </span>
                            <span class="badge bg-success rounded-pill"><?php echo $stats['delivered'] ?? 0; ?></span>
                        </a>
                        <a href="orders.php?status=cancelled" 
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $status_filter == 'cancelled' ? 'active' : ''; ?>">
                            <span class="text-danger">
                                <i class="fas fa-times-circle me-1"></i>Cancelled
                            </span>
                            <span class="badge bg-danger rounded-pill"><?php echo $stats['cancelled'] ?? 0; ?></span>
                        </a>
                    </div>
                </div>
                
                <!-- Date Filter -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Date Range</h6>
                    <form method="GET" action="" class="row g-2">
                        <div class="col-12">
                            <input type="date" class="form-control form-control-sm" 
                                   name="date_from" value="<?php echo $date_from; ?>"
                                   placeholder="From Date">
                        </div>
                        <div class="col-12">
                            <input type="date" class="form-control form-control-sm" 
                                   name="date_to" value="<?php echo $date_to; ?>"
                                   placeholder="To Date">
                        </div>
                        <?php if ($status_filter != 'all'): ?>
                            <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                        <?php endif; ?>
                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary w-100">
                                <i class="fas fa-filter me-1"></i>Apply Date Filter
                            </button>
                        </div>
                        <?php if ($date_from || $date_to): ?>
                        <div class="col-12">
                            <a href="orders.php<?php echo $status_filter != 'all' ? '?status=' . $status_filter : ''; ?>" 
                               class="btn btn-sm btn-outline-danger w-100">
                                <i class="fas fa-times me-1"></i>Clear Date Filter
                            </a>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- Search -->
                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Search Orders</h6>
                    <form method="GET" action="" class="d-flex">
                        <input type="text" class="form-control form-control-sm me-2" 
                               name="search" value="<?php echo htmlspecialchars($search); ?>"
                               placeholder="Order # or Name">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fas fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                <div class="d-grid gap-2">
                    <a href="../products/" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-shopping-bag me-2"></i>Continue Shopping
                    </a>
                    <a href="../cart/" class="btn btn-outline-success btn-sm">
                        <i class="fas fa-shopping-cart me-2"></i>View Cart
                    </a>
                    <a href="wishlist.php" class="btn btn-outline-danger btn-sm">
                        <i class="fas fa-heart me-2"></i>View Wishlist
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Orders List -->
    <div class="col-lg-9 col-md-8">
        <!-- Header -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <h5 class="mb-0 me-3">Order History</h5>
                            <span class="badge bg-primary">
                                <?php echo $total_orders; ?> orders
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <a href="../checkout/" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Place New Order
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Orders -->
        <?php if ($orders_result->num_rows > 0): ?>
            <?php while($order = $orders_result->fetch_assoc()): 
                // Status badge styling
                $status_badges = [
                    'pending' => ['color' => 'warning', 'icon' => 'clock', 'text' => 'Pending'],
                    'processing' => ['color' => 'info', 'icon' => 'cog', 'text' => 'Processing'],
                    'shipped' => ['color' => 'primary', 'icon' => 'shipping-fast', 'text' => 'Shipped'],
                    'delivered' => ['color' => 'success', 'icon' => 'check-circle', 'text' => 'Delivered'],
                    'cancelled' => ['color' => 'danger', 'icon' => 'times-circle', 'text' => 'Cancelled'],
                    'refunded' => ['color' => 'secondary', 'icon' => 'undo', 'text' => 'Refunded']
                ];
                $status_badge = $status_badges[$order['status']] ?? ['color' => 'secondary', 'icon' => 'question-circle', 'text' => ucfirst($order['status'])];
                
                // Payment status badge
                $payment_badges = [
                    'pending' => ['color' => 'warning', 'icon' => 'clock', 'text' => 'Pending'],
                    'completed' => ['color' => 'success', 'icon' => 'check-circle', 'text' => 'Paid'],
                    'failed' => ['color' => 'danger', 'icon' => 'times-circle', 'text' => 'Failed'],
                    'refunded' => ['color' => 'secondary', 'icon' => 'undo', 'text' => 'Refunded']
                ];
                $payment_badge = $payment_badges[$order['payment_status']] ?? ['color' => 'secondary', 'icon' => 'question-circle', 'text' => ucfirst($order['payment_status'])];
            ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <!-- Order Header -->
                    <div class="row align-items-center mb-3">
                        <div class="col-md-8">
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    <i class="fas fa-receipt fa-2x text-primary"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-1">
                                        Order #<?php echo htmlspecialchars($order['order_number']); ?>
                                    </h5>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar-alt me-1"></i>
                                        <?php echo date('F j, Y', strtotime($order['created_at'])); ?>
                                        at <?php echo date('g:i A', strtotime($order['created_at'])); ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="fw-bold fs-4 text-primary">
                                $<?php echo number_format($order['total'], 2); ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Order Status -->
                    <div class="row mb-3">
                        <div class="col-md-6 mb-2">
                            <span class="badge bg-<?php echo $status_badge['color']; ?> p-2">
                                <i class="fas fa-<?php echo $status_badge['icon']; ?> me-2"></i>
                                <?php echo $status_badge['text']; ?>
                            </span>
                            <?php if ($order['tracking_number']): ?>
                                <span class="badge bg-info p-2 ms-2">
                                    <i class="fas fa-truck me-2"></i>
                                    Tracking: <?php echo htmlspecialchars($order['tracking_number']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 text-end">
                            <span class="badge bg-<?php echo $payment_badge['color']; ?> p-2">
                                <i class="fas fa-<?php echo $payment_badge['icon']; ?> me-2"></i>
                                <?php echo $payment_badge['text']; ?>
                            </span>
                        </div>
                    </div>
                    
                    <!-- Order Items -->
                    <?php
                    $items_query = "
                        SELECT oi.*, p.name as product_name, p.image as product_image
                        FROM order_items oi
                        LEFT JOIN products p ON oi.product_id = p.id
                        WHERE oi.order_id = ?
                    ";
                    $items_stmt = $conn->prepare($items_query);
                    $items_stmt->bind_param("i", $order['id']);
                    $items_stmt->execute();
                    $items_result = $items_stmt->get_result();
                    ?>
                    
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-hover">
                            <thead class="bg-light">
                                <tr>
                                    <th>Product</th>
                                    <th class="text-center">Quantity</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($item = $items_result->fetch_assoc()): 
                                    $product_image = !empty($item['product_image']) 
                                        ? '../assets/uploads/products/' . $item['product_image'] 
                                        : 'https://via.placeholder.com/50x50';
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="<?php echo $product_image; ?>" 
                                                 alt="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                 class="rounded me-3" width="40" height="40"
                                                 style="object-fit: cover;">
                                            <div>
                                                <div class="fw-bold"><?php echo htmlspecialchars($item['product_name']); ?></div>
                                                <small class="text-muted">SKU: <?php echo htmlspecialchars($item['product_id']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center"><?php echo $item['quantity']; ?></td>
                                    <td class="text-end">$<?php echo number_format($item['unit_price'], 2); ?></td>
                                    <td class="text-end">$<?php echo number_format($item['total'], 2); ?></td>
                                </tr>
                                <?php endwhile; ?>
                                <?php $items_stmt->close(); ?>
                                
                                <!-- Order Totals -->
                                <tr class="bg-light">
                                    <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                    <td class="text-end">$<?php echo number_format($order['subtotal'], 2); ?></td>
                                </tr>
                                <?php if ($order['discount'] > 0): ?>
                                <tr class="bg-light">
                                    <td colspan="3" class="text-end fw-bold">Discount:</td>
                                    <td class="text-end text-danger">-$<?php echo number_format($order['discount'], 2); ?></td>
                                </tr>
                                <?php endif; ?>
                                <?php if ($order['shipping_cost'] > 0): ?>
                                <tr class="bg-light">
                                    <td colspan="3" class="text-end fw-bold">Shipping:</td>
                                    <td class="text-end">$<?php echo number_format($order['shipping_cost'], 2); ?></td>
                                </tr>
                                <?php endif; ?>
                                <?php if ($order['tax'] > 0): ?>
                                <tr class="bg-light">
                                    <td colspan="3" class="text-end fw-bold">Tax:</td>
                                    <td class="text-end">$<?php echo number_format($order['tax'], 2); ?></td>
                                </tr>
                                <?php endif; ?>
                                <tr class="bg-light fw-bold">
                                    <td colspan="3" class="text-end">Total:</td>
                                    <td class="text-end">$<?php echo number_format($order['total'], 2); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Order Actions -->
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <small class="text-muted">
                                <i class="fas fa-box me-1"></i>
                                <?php echo $order['item_count']; ?> item<?php echo $order['item_count'] != 1 ? 's' : ''; ?>
                                • 
                                <i class="fas fa-credit-card me-1"></i>
                                Paid via <?php echo ucfirst($order['payment_method']); ?>
                            </small>
                        </div>
                        <div>
                            <!-- View Details -->
                            <a href="order-details.php?id=<?php echo $order['id']; ?>" 
                               class="btn btn-sm btn-outline-primary me-2">
                                <i class="fas fa-eye me-1"></i>View Details
                            </a>
                            
                            <!-- Reorder -->
                            <?php if ($order['status'] == 'delivered'): ?>
                                <a href="../cart/reorder.php?id=<?php echo $order['id']; ?>" 
                                   class="btn btn-sm btn-outline-success me-2">
                                    <i class="fas fa-redo me-1"></i>Reorder
                                </a>
                            <?php endif; ?>
                            
                            <!-- Download Invoice -->
                            <a href="../checkout/invoice.php?id=<?php echo $order['id']; ?>" 
                               class="btn btn-sm btn-outline-info">
                                <i class="fas fa-file-invoice me-1"></i>Invoice
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Orders pagination" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?page=<?php echo $page - 1; ?><?php echo $status_filter != 'all' ? '&status=' . $status_filter : ''; ?><?php echo $date_from ? '&date_from=' . $date_from : ''; ?><?php echo $date_to ? '&date_to=' . $date_to : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?page=1' . ($status_filter != 'all' ? '&status=' . $status_filter : '') . ($date_from ? '&date_from=' . $date_from : '') . ($date_to ? '&date_to=' . $date_to : '') . ($search ? '&search=' . urlencode($search) : '') . '">1</a></li>';
                        if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" 
                           href="?page=<?php echo $i; ?><?php echo $status_filter != 'all' ? '&status=' . $status_filter : ''; ?><?php echo $date_from ? '&date_from=' . $date_from : ''; ?><?php echo $date_to ? '&date_to=' . $date_to : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . ($status_filter != 'all' ? '&status=' . $status_filter : '') . ($date_from ? '&date_from=' . $date_from : '') . ($date_to ? '&date_to=' . $date_to : '') . ($search ? '&search=' . urlencode($search) : '') . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="?page=<?php echo $page + 1; ?><?php echo $status_filter != 'all' ? '&status=' . $status_filter : ''; ?><?php echo $date_from ? '&date_from=' . $date_from : ''; ?><?php echo $date_to ? '&date_to=' . $date_to : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
            
        <?php else: ?>
            <!-- No Orders -->
            <div class="text-center py-5">
                <i class="fas fa-shopping-bag fa-4x text-muted mb-4"></i>
                <h4>No orders yet</h4>
                <p class="text-muted">You haven't placed any orders yet. Start shopping now!</p>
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
        
        <!-- Recent Activity -->
        <?php if ($orders_result->num_rows > 0): ?>
        <div class="card border-0 shadow-sm mt-5">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Activity</h5>
            </div>
            <div class="card-body">
                <div class="timeline">
                    <?php
                    $activity_query = "
                        SELECT * FROM activity_logs 
                        WHERE user_id = ? 
                        ORDER BY created_at DESC 
                        LIMIT 5
                    ";
                    $activity_stmt = $conn->prepare($activity_query);
                    $activity_stmt->bind_param("i", $user_id);
                    $activity_stmt->execute();
                    $activity_result = $activity_stmt->get_result();
                    
                    while($activity = $activity_result->fetch_assoc()):
                    ?>
                    <div class="timeline-item mb-3">
                        <div class="timeline-marker bg-primary"></div>
                        <div class="timeline-content">
                            <div class="d-flex justify-content-between">
                                <h6 class="mb-1 fw-bold"><?php echo ucfirst(str_replace('_', ' ', $activity['action'])); ?></h6>
                                <small class="text-muted"><?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?></small>
                            </div>
                            <p class="mb-0 small text-muted"><?php echo htmlspecialchars($activity['description']); ?></p>
                        </div>
                    </div>
                    <?php endwhile; ?>
                    <?php $activity_stmt->close(); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.timeline {
    position: relative;
    padding-left: 30px;
}

.timeline-item {
    position: relative;
    padding-bottom: 10px;
}

.timeline-marker {
    position: absolute;
    left: -30px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.timeline-content {
    padding-left: 15px;
}
</style>

<?php 
// Close database connections
$stmt->close();
$orders_result->close();

include '../footer.php'; 
?>