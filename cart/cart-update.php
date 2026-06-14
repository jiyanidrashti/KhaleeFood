<?php
// api/cart-update.php — update item quantity
session_start();
require_once '../db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) { echo json_encode(['success'=>false]); exit(); }

$data    = json_decode(file_get_contents('php://input'), true);
$item_id = (int)($data['item_id']  ?? 0);
$qty     = max(1,(int)($data['quantity'] ?? 1));
$user_id = (int)$_SESSION['user_id'];

mysqli_query($conn, "UPDATE cart SET quantity=$qty WHERE user_id=$user_id AND menu_item_id=$item_id");
$cnt = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(quantity) as cnt FROM cart WHERE user_id=$user_id"));
echo json_encode(['success'=>true, 'cart_count'=>(int)($cnt['cnt']??0)]);
