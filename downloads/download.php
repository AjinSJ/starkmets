<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!is_logged_in()) {
    header('Location: ../user/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$user_id = $_SESSION['user_id'];
$order_item_id = $_GET['id'] ?? 0;
$file_id = $_GET['file'] ?? '';

if (!$order_item_id || !$file_id) {
    die('Invalid download request');
}

// Verify user has access to this download
$query = "
    SELECT oi.*, p.digital_file, p.download_limit, p.name as product_name
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    JOIN products p ON oi.product_id = p.id
    WHERE oi.id = ? AND o.user_id = ? 
    AND o.status = 'delivered' AND o.payment_status = 'completed'
    AND oi.product_type = 'digital'
    LIMIT 1
";

$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $order_item_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die('You do not have permission to download this file.');
}

$item = $result->fetch_assoc();
$stmt->close();

// Check download limit
if ($item['download_limit'] > 0 && $item['download_count'] >= $item['download_limit']) {
    die('Download limit reached for this file.');
}

// Verify file exists
$file_path = DIGITAL_PATH . $item['digital_file'];
if (!file_exists($file_path)) {
    die('File not found on server.');
}

// Increment download count
$update_query = "UPDATE order_items SET download_count = download_count + 1 WHERE id = ?";
$update_stmt = $conn->prepare($update_query);
$update_stmt->bind_param("i", $order_item_id);
$update_stmt->execute();
$update_stmt->close();

// Log download
log_activity($user_id, 'download_file', 'Downloaded digital product', "File: {$item['digital_file']}");

// Set headers for download
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($file_path) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($file_path));

// Clear output buffer
flush();

// Read file and output
readfile($file_path);
exit;
?>