<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = (int)$_SESSION['user_id'];

// ── FETCH ALL ORDERS ──────────────────────────────────────────
$orders = mysqli_query($conn,
    "SELECT o.id, o.status, o.total_amount, o.placed_at, r.name AS rest_name
     FROM orders o
     JOIN restaurants r ON o.restaurant_id = r.id
     WHERE o.user_id = $user_id
     ORDER BY o.placed_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Orders — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Montserrat',sans-serif;background:#FFF4E6;color:#2D2D2D;min-height:100vh}
.container{max-width:1100px;margin:0 auto;padding:28px 20px}
nav{display:flex;align-items:center;justify-content:space-between;padding-bottom:18px}
.logo{font-size:1.5rem;font-weight:800;color:#FF6B35;text-decoration:none}
.logo span{color:#FFB300}
.nav-links a{margin-left:18px;text-decoration:none;color:#666;font-size:.95rem}
.section-title{font-size:2rem;font-weight:800;margin-bottom:8px}
.section-sub{color:#666;margin-bottom:24px}
.order-card{background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:12px;padding:20px;margin-bottom:16px}
.order-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}
.order-id{font-weight:700;color:#FF6B35}
.order-status{padding:4px 12px;border-radius:20px;font-size:.8rem;font-weight:600;text-transform:uppercase}
.order-status.placed{background:#FFF3CD;color:#856404}
.order-status.confirmed{background:#D1ECF1;color:#0C5460}
.order-status.preparing{background:#D4EDDA;color:#155724}
.order-status.out_for_delivery{background:#CCE5FF;color:#004085}
.order-status.delivered{background:#D4EDDA;color:#155724}
.order-status.cancelled{background:#F8D7DA;color:#721C24}
.order-meta{font-size:.9rem;color:#777;margin-bottom:8px}
.order-total{font-size:1.1rem;font-weight:700;color:#FF6B35}
.track-btn{background:#FF6B35;color:#fff;border:none;border-radius:8px;padding:8px 16px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-block}
.track-btn:hover{background:#E55A2B}
.empty{text-align:center;padding:48px 24px;color:#666}
.empty a{color:#FF6B35;text-decoration:none;font-weight:700}
</style>
</head>
<body>
<div class="container">
  <nav>
    <a class="logo" href="<?= BASE_URL ?>/index.php">Khalee<span>Food</span></a>
    <div class="nav-links">
      <a href="<?= BASE_URL ?>/index.php">Home</a>
      <a href="<?= BASE_URL ?>/cart/cart.php">Cart</a>
      <a href="<?= BASE_URL ?>/logout.php">Logout</a>
    </div>
  </nav>

  <h1 class="section-title">My Orders</h1>
  <p class="section-sub">Track and manage your food orders.</p>

  <?php if (mysqli_num_rows($orders) === 0): ?>
    <div class="empty">
      <p>You haven't placed any orders yet.</p>
      <p><a href="<?= BASE_URL ?>/index.php">Start ordering</a></p>
    </div>
  <?php else: ?>
    <?php while ($order = mysqli_fetch_assoc($orders)): ?>
      <div class="order-card">
        <div class="order-header">
          <div>
            <div class="order-id">Order #<?= $order['id'] ?></div>
            <div class="order-meta"><?= htmlspecialchars($order['rest_name']) ?> · <?= date('M j, Y g:i A', strtotime($order['placed_at'])) ?></div>
          </div>
          <div class="order-status <?= $order['status'] ?>"><?= str_replace('_', ' ', $order['status']) ?></div>
        </div>
        <div class="order-total">Total: ₹<?= number_format($order['total_amount'], 2) ?></div>
        <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $order['id'] ?>" class="track-btn">Track Order</a>
      </div>
    <?php endwhile; ?>
  <?php endif; ?>
</div>
</body>
</html>