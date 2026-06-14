<?php
// api/cart-add.php — AJAX endpoint to add items to cart
session_start();
require_once '../db.php';

header('Content-Type: application/json');

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success'=>false,'message'=>'Please login first']);
    exit();
}

// Must be POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request']);
    exit();
}

$data    = json_decode(file_get_contents('php://input'), true);
$item_id = (int)($data['item_id'] ?? 0);
$qty     = max(1, (int)($data['quantity'] ?? 1));
$user_id = (int)$_SESSION['user_id'];

if (!$item_id) {
    echo json_encode(['success'=>false,'message'=>'Invalid item']);
    exit();
}

// Get item + restaurant info
$item = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT mi.*, r.id AS rest_id, r.name AS rest_name, r.status
     FROM menu_items mi
     JOIN restaurants r ON mi.restaurant_id = r.id
     WHERE mi.id = $item_id AND mi.is_available = 1 AND r.status = 'approved'
     LIMIT 1"));

if (!$item) {
    echo json_encode(['success'=>false,'message'=>'Item not available']);
    exit();
}

// Check if cart has items from a DIFFERENT restaurant
$existing = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT c.restaurant_id, r.name AS rest_name
     FROM cart c
     JOIN restaurants r ON c.restaurant_id = r.id
     WHERE c.user_id = $user_id LIMIT 1"));

if ($existing && (int)$existing['restaurant_id'] !== (int)$item['rest_id']) {
    echo json_encode([
        'success'  => false,
        'conflict' => true,
        'message'  => "Your cart has items from {$existing['rest_name']}. Clear cart to order from {$item['rest_name']}?",
        'rest_name'=> $item['rest_name']
    ]);
    exit();
}

// Upsert into cart
$sql = "INSERT INTO cart (user_id, menu_item_id, restaurant_id, quantity)
        VALUES ($user_id, $item_id, {$item['rest_id']}, $qty)
        ON DUPLICATE KEY UPDATE quantity = quantity + $qty";

if (mysqli_query($conn, $sql)) {
    // Get new cart total
    $cnt = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT SUM(quantity) as cnt FROM cart WHERE user_id = $user_id"));

    echo json_encode([
        'success'    => true,
        'message'    => "{$item['name']} added to cart!",
        'cart_count' => (int)($cnt['cnt'] ?? 0)
    ]);
} else {
    echo json_encode(['success'=>false,'message'=>'Could not add to cart']);
}
?>
