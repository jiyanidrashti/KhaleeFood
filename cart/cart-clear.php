<?php
// api/cart-clear.php — wipe entire cart for a user
session_start();
require_once '../db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) { echo json_encode(['success'=>false]); exit(); }
$user_id = (int)$_SESSION['user_id'];
mysqli_query($conn, "DELETE FROM cart WHERE user_id=$user_id");
echo json_encode(['success'=>true]);
