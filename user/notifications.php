<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page_title = 'Notifications';
$show_breadcrumb = true;

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    $conn->query("UPDATE notifications SET is_read = 1 WHERE user_id = $user_id");
    $_SESSION['message'] = 'All notifications marked as read';
    $_SESSION['message_type'] = 'success';
    header('Location: notifications.php');
    exit;
}

// Delete all read
if (isset($_GET['delete_read'])) {
    $conn->query("DELETE FROM notifications WHERE user_id = $user_id AND is_read = 1");
    $_SESSION['message'] = 'Read notifications deleted';
    $_SESSION['message_type'] = 'success';
    header('Location: notifications.php');
    exit;
}

// Get notifications
$query = "
    SELECT * FROM notifications 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 50
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Count unread
$unread_count = $conn->query("SELECT COUNT(*) FROM notifications WHERE user_id = $user_id AND is_read = 0")->fetch_row()[0];
?>

<?php include '../header.php'; ?>

<div class="row">
    <div class="col-md-8 mx-auto">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Notifications</h5>
                <div>
                    <?php if ($unread_count > 0): ?>
                    <a href="?mark_all_read" class="btn btn-sm btn-outline-primary me-2">
                        Mark All Read
                    </a>
                    <?php endif; ?>
                    <a href="?delete_read" class="btn btn-sm btn-outline-danger">
                        Clear Read
                    </a>
                </div>
            </div>
            
            <div class="card-body">
                <?php if ($result->num_rows > 0): ?>
                    <div class="list-group list-group-flush">
                        <?php while($notification = $result->fetch_assoc()): ?>
                        <div class="list-group-item <?php echo !$notification['is_read'] ? 'bg-light' : ''; ?>">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="mb-1 fw-bold"><?php echo htmlspecialchars($notification['title']); ?></h6>
                                    <p class="mb-1"><?php echo htmlspecialchars($notification['message']); ?></p>
                                    <small class="text-muted">
                                        <?php echo date('M d, Y g:i A', strtotime($notification['created_at'])); ?>
                                    </small>
                                </div>
                                <?php if (!$notification['is_read']): ?>
                                <span class="badge bg-primary">New</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                        <p>No notifications</p>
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