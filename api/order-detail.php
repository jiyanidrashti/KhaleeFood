<?php
// api/order-detail.php — returns full order JSON for profile modal
session_start();
require_once '../db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

$user_id  = (int)$_SESSION['user_id'];
$order_id = (int)($_GET['id'] ?? 0);

if (!$order_id) {
    echo json_encode(['error' => 'Invalid order']);
    exit();
}

// Fetch order (only if it belongs to this user OR user is admin)
$is_admin = ($_SESSION['role'] ?? '') === 'admin';
$user_check = $is_admin ? '' : "AND o.user_id = $user_id";

$order = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT o.*, r.name AS rname, r.delivery_time
     FROM orders o
     JOIN restaurants r ON o.restaurant_id = r.id
     WHERE o.id = $order_id $user_check
     LIMIT 1"));

if (!$order) {
    echo json_encode(['error' => 'Order not found']);
    exit();
}

// Fetch items
$items_res = mysqli_query($conn,
    "SELECT oi.name, oi.price, oi.quantity, mi.image, mi.is_veg
     FROM order_items oi
     LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
     WHERE oi.order_id = $order_id");

$items = [];
while ($it = mysqli_fetch_assoc($items_res)) $items[] = $it;

$order['items'] = $items;
echo json_encode($order);
