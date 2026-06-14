<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id  = (int)$_SESSION['user_id'];
$order_id = (int)($_GET['id'] ?? 0);

// ── AJAX: status poll ─────────────────────────────────────────
if (isset($_GET['poll']) && $order_id) {
    header('Content-Type: application/json');
    $row = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT status, placed_at, delivered_at FROM orders
         WHERE id=$order_id AND user_id=$user_id LIMIT 1"));
    echo json_encode($row ?: ['status'=>'unknown']);
    exit();
}

if (!$order_id) redirect('/');

// ── FETCH ORDER ───────────────────────────────────────────────
$order = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT o.*, r.name AS rname, r.phone AS rphone,
            r.address AS raddress, r.delivery_time,
            u.name AS uname, u.phone AS uphone
     FROM orders o
     JOIN restaurants r ON o.restaurant_id = r.id
     JOIN users u        ON o.user_id = u.id
     WHERE o.id = $order_id AND o.user_id = $user_id
     LIMIT 1"));

if (!$order) redirect('/');

// ── ORDER ITEMS ───────────────────────────────────────────────
$items_res = mysqli_query($conn,
    "SELECT oi.*, mi.image, mi.is_veg
     FROM order_items oi
     LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
     WHERE oi.order_id = $order_id");
$items = [];
while ($it = mysqli_fetch_assoc($items_res)) $items[] = $it;

// ── ALL ORDERS for sidebar ────────────────────────────────────
$all_orders = mysqli_query($conn,
    "SELECT o.id, o.status, o.total_amount, o.placed_at, r.name AS rname
     FROM orders o JOIN restaurants r ON o.restaurant_id=r.id
     WHERE o.user_id=$user_id
     ORDER BY o.placed_at DESC LIMIT 8");

// ── STATUS META ───────────────────────────────────────────────
$status_steps = [
    'placed'           => 0,
    'confirmed'        => 1,
    'preparing'        => 2,
    'out_for_delivery' => 3,
    'delivered'        => 4,
];
$cancelled = ($order['status'] === 'cancelled');
$current   = $cancelled ? -1 : ($status_steps[$order['status']] ?? 0);

$steps_meta = [
    ['key'=>'placed',           'icon'=>'📋', 'label'=>'Order placed',       'desc'=>'Restaurant notified'],
    ['key'=>'confirmed',        'icon'=>'✅', 'label'=>'Order confirmed',    'desc'=>'Restaurant accepted'],
    ['key'=>'preparing',        'icon'=>'👨‍🍳', 'label'=>'Preparing',          'desc'=>'Being cooked fresh'],
    ['key'=>'out_for_delivery', 'icon'=>'🛵', 'label'=>'Out for delivery',   'desc'=>'Partner heading your way'],
    ['key'=>'delivered',        'icon'=>'🎉', 'label'=>'Delivered',           'desc'=>'Enjoy your meal!'],
];

$placed_ts = strtotime($order['placed_at']);
$eta_mins  = max(0, (int)$order['delivery_time'] + 5 - (int)floor((time()-$placed_ts)/60));
$eta_time  = date('h:i A', time() + $eta_mins * 60);

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];

$status_colors = [
    'placed'           => '#60A5FA',
    'confirmed'        => '#C084FC',
    'preparing'        => '#FBBF24',
    'out_for_delivery' => '#FF7A3D',
    'delivered'        => '#4ADE80',
    'cancelled'        => '#F87171',
];
$sc = $status_colors[$order['status']] ?? '#60A5FA';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Track Order #<?= $order_id ?> — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.2);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --suc:#22C55E;--err:#EF4444;
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none;overflow-x:hidden}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:300;display:flex;align-items:center;gap:14px;padding:14px 5%;background:rgba(8,6,4,.95);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.nav-back{display:flex;align-items:center;gap:6px;color:var(--muted);text-decoration:none;font-size:.85rem;transition:color .2s;cursor:none}
.nav-back:hover{color:var(--text)}
.nav-right{margin-left:auto;display:flex;gap:10px;align-items:center}
.nav-link{font-size:.84rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none}
.nav-link:hover{color:var(--text)}

/* LAYOUT */
.layout{display:grid;grid-template-columns:260px 1fr 300px;gap:0;max-width:1400px;margin:0 auto;min-height:calc(100vh - 57px)}

/* ── LEFT SIDEBAR: past orders ── */
.left-sidebar{border-right:1px solid var(--border);padding:24px 0}
.sidebar-title{font-size:.72rem;font-weight:600;color:var(--muted);letter-spacing:1px;text-transform:uppercase;padding:0 20px 12px}
.past-order{display:flex;align-items:center;gap:10px;padding:12px 20px;border-left:2px solid transparent;text-decoration:none;transition:background .2s,border-color .2s;cursor:none}
.past-order:hover{background:var(--dk2)}
.past-order.active{background:rgba(255,79,0,.06);border-left-color:var(--or)}
.po-icon{font-size:1.2rem;width:36px;height:36px;background:var(--dk3);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.po-info{flex:1;min-width:0}
.po-name{font-size:.82rem;font-weight:500;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.po-meta{font-size:.72rem;color:var(--muted);margin-top:2px}
.po-status{font-size:.68rem;font-weight:600;padding:2px 8px;border-radius:50px;flex-shrink:0}

/* ── CENTER: tracking ── */
.center{padding:32px 4%;overflow-y:auto}

/* STATUS HERO */
.status-hero{background:var(--card);border:1px solid var(--border);border-radius:24px;padding:28px;margin-bottom:24px;position:relative;overflow:hidden}
.status-hero::before{content:'';position:absolute;top:-60px;right:-60px;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,<?= str_replace('#','rgba(',substr($sc,1)).', .08)' ?>,transparent 70%);pointer-events:none}
.order-id-row{display:flex;align-items:center;gap:10px;margin-bottom:20px;flex-wrap:wrap}
.order-id-badge{font-family:var(--fd);font-size:.82rem;font-weight:700;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);color:var(--or2);padding:5px 14px;border-radius:50px}
.live-badge{display:flex;align-items:center;gap:6px;font-size:.75rem;color:var(--muted)}
.live-dot{width:7px;height:7px;border-radius:50%;background:var(--or);animation:livePulse 1.2s infinite}
@keyframes livePulse{0%,100%{opacity:1;box-shadow:0 0 0 0 var(--or-glow)}50%{opacity:.6;box-shadow:0 0 0 5px transparent}}

/* Big status display */
.big-status{display:flex;align-items:center;gap:20px;margin-bottom:24px}
.big-icon{font-size:3rem;width:72px;height:72px;border-radius:18px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:rgba(255,79,0,.08);border:1px solid rgba(255,79,0,.15);animation:iconBob 2.5s ease-in-out infinite}
@keyframes iconBob{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
.big-status-text{flex:1}
.big-status-label{font-family:var(--fd);font-size:1.8rem;font-weight:800;letter-spacing:-1px;margin-bottom:6px}
.big-status-sub{font-size:.9rem;color:var(--muted);line-height:1.6}

/* ETA bar */
.eta-bar{display:flex;gap:20px;flex-wrap:wrap}
.eta-chip{display:flex;flex-direction:column;gap:3px;background:var(--dk2);border:1px solid var(--border);padding:12px 18px;border-radius:12px;flex:1;min-width:100px}
.eta-chip-val{font-family:var(--fd);font-size:1.1rem;font-weight:700}
.eta-chip-label{font-size:.72rem;color:var(--muted)}
.eta-chip.highlight{background:rgba(255,79,0,.08);border-color:rgba(255,79,0,.2)}
.eta-chip.highlight .eta-chip-val{color:var(--or2)}

/* PROGRESS TRACK */
.progress-card{background:var(--card);border:1px solid var(--border);border-radius:20px;padding:28px;margin-bottom:24px}
.progress-title{font-family:var(--fd);font-size:.95rem;font-weight:700;margin-bottom:28px}

/* Horizontal stepper */
.h-stepper{display:flex;align-items:flex-start;gap:0;position:relative}
.h-step{flex:1;display:flex;flex-direction:column;align-items:center;gap:10px;position:relative;z-index:1}
.h-step:not(:last-child)::after{content:'';position:absolute;top:20px;left:50%;width:100%;height:2px;background:var(--border);z-index:0}
.h-step.done:not(:last-child)::after{background:var(--suc)}
.h-step.active:not(:last-child)::after{background:linear-gradient(to right,var(--or),var(--border))}
.h-circle{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1rem;z-index:1;position:relative;transition:all .4s;flex-shrink:0}
.h-circle.done{background:var(--suc);border:2px solid var(--suc);color:#fff}
.h-circle.active{background:rgba(255,79,0,.15);border:2px solid var(--or);animation:stepPulse 1.5s infinite}
@keyframes stepPulse{0%,100%{box-shadow:0 0 0 0 var(--or-glow)}50%{box-shadow:0 0 0 8px transparent}}
.h-circle.inactive{background:var(--dk3);border:2px solid var(--border);color:var(--muted)}
.h-label{font-size:.74rem;font-weight:500;text-align:center;line-height:1.4;padding:0 4px}
.h-label.done{color:var(--suc)}
.h-label.active{color:var(--or2);font-weight:600}
.h-label.inactive{color:var(--muted)}
.h-time{font-size:.68rem;color:var(--muted);text-align:center}

/* Cancelled bar */
.cancelled-bar{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:14px;padding:16px 20px;display:flex;align-items:center;gap:12px;margin-bottom:24px}
.cancelled-icon{font-size:1.4rem}
.cancelled-text{font-size:.88rem;color:#F87171;line-height:1.5}

/* MAP PLACEHOLDER */
.map-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;margin-bottom:24px}
.map-area{height:220px;background:var(--dk2);position:relative;overflow:hidden}
.map-grid{position:absolute;inset:0;opacity:.06;background-image:linear-gradient(var(--text) 1px,transparent 1px),linear-gradient(90deg,var(--text) 1px,transparent 1px);background-size:30px 30px}
.map-road-h{position:absolute;height:3px;background:rgba(255,79,0,.2);border-radius:2px}
.map-road-v{position:absolute;width:3px;background:rgba(255,79,0,.15);border-radius:2px}
.map-label{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center}
.map-label-icon{font-size:2.5rem;display:block;animation:mapPing 2s ease-in-out infinite}
@keyframes mapPing{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.map-label-text{font-size:.78rem;color:var(--muted);margin-top:8px;background:rgba(8,6,4,.8);padding:4px 12px;border-radius:50px}
.map-ping{position:absolute;border-radius:50%;border:2px solid var(--or);animation:pingRipple 2s ease-out infinite}
@keyframes pingRipple{0%{width:20px;height:20px;opacity:.8;transform:translate(-50%,-50%)}100%{width:80px;height:80px;opacity:0;transform:translate(-50%,-50%)}}
.map-footer{padding:14px 20px;display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--border)}
.map-footer-text{font-size:.82rem;color:var(--muted)}
.map-footer-btn{font-size:.78rem;color:var(--or);background:none;border:none;cursor:none;transition:color .2s}
.map-footer-btn:hover{color:var(--or2)}

/* DELIVERY PARTNER */
.partner-card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:18px;margin-bottom:24px;display:flex;align-items:center;gap:14px}
.partner-avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,var(--or),var(--or2));display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0}
.partner-info{flex:1}
.partner-name{font-size:.9rem;font-weight:600;margin-bottom:2px}
.partner-sub{font-size:.76rem;color:var(--muted)}
.partner-actions{display:flex;gap:8px}
.partner-btn{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1rem;border:1px solid var(--border);background:var(--dk2);cursor:none;transition:border-color .2s,background .2s}
.partner-btn:hover{border-color:rgba(255,79,0,.3);background:var(--dk3)}

/* ── RIGHT SIDEBAR ── */
.right-sidebar{border-left:1px solid var(--border);padding:24px}

/* Order summary card */
.sum-card{background:var(--card);border:1px solid var(--border);border-radius:18px;overflow:hidden;margin-bottom:20px}
.sum-card-head{padding:14px 18px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px}
.sum-card-icon{font-size:.9rem;width:30px;height:30px;background:rgba(255,79,0,.1);border-radius:8px;display:flex;align-items:center;justify-content:center}
.sum-card-title{font-family:var(--fd);font-size:.88rem;font-weight:700}
.sum-card-body{padding:16px 18px}

/* Mini item row */
.mini-row{display:flex;align-items:center;gap:9px;padding:8px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.mini-row:last-child{border-bottom:none}
.mini-em{font-size:1.1rem;width:30px;height:30px;background:var(--dk3);border-radius:7px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.mini-em img{width:100%;height:100%;object-fit:cover}
.mini-nm{flex:1;font-size:.81rem;font-weight:500}
.mini-qty{font-size:.72rem;color:var(--muted)}
.mini-pr{font-family:var(--fd);font-size:.82rem;font-weight:700;color:var(--or2);flex-shrink:0}

/* Bill mini */
.bill-mini-row{display:flex;justify-content:space-between;font-size:.8rem;padding:5px 0;color:var(--muted)}
.bill-mini-row strong{color:var(--text)}
.bill-mini-total{display:flex;justify-content:space-between;padding:8px 0 0;border-top:1px solid var(--border);margin-top:6px}
.bmt-label{font-family:var(--fd);font-size:.9rem;font-weight:700}
.bmt-val{font-family:var(--fd);font-size:1rem;font-weight:800;color:var(--or2)}

/* Info rows */
.info-row{display:flex;gap:9px;align-items:flex-start;padding:8px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.info-row:last-child{border-bottom:none}
.info-ic{font-size:.9rem;flex-shrink:0;margin-top:1px;width:20px}
.info-lbl{font-size:.72rem;color:var(--muted);margin-bottom:2px}
.info-val{font-size:.82rem;font-weight:500;line-height:1.5}

/* Action buttons */
.action-row{display:flex;flex-direction:column;gap:8px;margin-top:4px}
.act-btn-primary{display:block;background:var(--or);color:#fff;padding:12px;border-radius:10px;font-family:var(--fd);font-size:.88rem;font-weight:700;text-align:center;text-decoration:none;transition:background .2s;cursor:none}
.act-btn-primary:hover{background:var(--or2)}
.act-btn-sec{display:block;background:var(--dk2);border:1px solid var(--border);color:var(--text);padding:10px;border-radius:10px;font-size:.84rem;text-align:center;text-decoration:none;transition:background .2s,border-color .2s;cursor:none}
.act-btn-sec:hover{border-color:rgba(255,79,0,.25)}

/* RATING */
.rating-card{background:var(--card);border:1px solid rgba(255,79,0,.12);border-radius:16px;padding:18px;text-align:center;margin-top:16px}
.rating-title{font-family:var(--fd);font-size:.88rem;font-weight:700;margin-bottom:4px}
.rating-sub{font-size:.76rem;color:var(--muted);margin-bottom:14px}
.star-row{display:flex;gap:6px;justify-content:center}
.star-btn{font-size:1.5rem;background:none;border:none;cursor:none;transition:transform .15s;filter:grayscale(1) opacity(.4)}
.star-btn.lit{filter:none}
.star-btn:hover{transform:scale(1.25);filter:none}

/* TOAST */
#toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);z-index:500;pointer-events:none;display:flex;flex-direction:column-reverse;gap:8px}
.t-item{background:var(--dk2);border:1px solid rgba(255,79,0,.2);padding:10px 18px;border-radius:10px;font-size:.83rem;color:var(--text);box-shadow:0 6px 20px rgba(0,0,0,.4);transform:translateY(12px);opacity:0;transition:all .3s;pointer-events:auto;white-space:nowrap}
.t-item.show{transform:none;opacity:1}

@media(max-width:1100px){.layout{grid-template-columns:1fr}.left-sidebar,.right-sidebar{display:none}}
@media(max-width:700px){.h-label{display:none}.big-status-label{font-size:1.4rem}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- NAV -->
<nav>
  <a href="<?= BASE_URL ?>/index.php" class="nav-back">
    <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
      <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
    </svg>
    Home
  </a>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <div class="nav-right">
    <a href="<?= BASE_URL ?>/orders.php" class="nav-link">My orders</a>
    <a href="<?= BASE_URL ?>/logout.php" class="nav-link">Logout</a>
  </div>
</nav>

<div class="layout">

  <!-- ── LEFT: Past orders ── -->
  <aside class="left-sidebar">
    <div class="sidebar-title">Your orders</div>
    <?php while ($po = mysqli_fetch_assoc($all_orders)):
      $poc = $status_colors[$po['status']] ?? '#7A6A5E';
      $poe = $food_emojis[crc32($po['rname']) % count($food_emojis)];
    ?>
      <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $po['id'] ?>"
         class="past-order <?= $po['id']===$order_id?'active':'' ?>">
        <div class="po-icon"><?= $poe ?></div>
        <div class="po-info">
          <div class="po-name"><?= htmlspecialchars($po['rname']) ?></div>
          <div class="po-meta">
            #<?= $po['id'] ?> · ₹<?= number_format($po['total_amount'],0) ?><br>
            <?= date('d M, h:i A', strtotime($po['placed_at'])) ?>
          </div>
        </div>
        <span class="po-status"
              style="background:<?= str_replace('#','rgba(',substr($poc,1)) ?>, .12);
                     color:<?= $poc ?>;
                     border:1px solid <?= str_replace('#','rgba(',substr($poc,1)) ?>, .25)">
          <?= ucfirst(str_replace('_',' ',$po['status'])) ?>
        </span>
      </a>
    <?php endwhile; ?>
  </aside>

  <!-- ── CENTER: Live tracking ── -->
  <main class="center">

    <!-- Cancelled banner -->
    <?php if ($cancelled): ?>
      <div class="cancelled-bar">
        <span class="cancelled-icon">❌</span>
        <div class="cancelled-text">
          <strong>Order cancelled.</strong><br>
          If you paid online, a refund will be processed in 3–5 business days.
        </div>
      </div>
    <?php endif; ?>

    <!-- STATUS HERO -->
    <div class="status-hero">
      <div class="order-id-row">
        <span class="order-id-badge">Order #<?= $order_id ?></span>
        <?php if (!$cancelled && $order['status'] !== 'delivered'): ?>
          <span class="live-badge"><span class="live-dot"></span> Live tracking</span>
        <?php endif; ?>
        <span style="font-size:.78rem;color:var(--muted);margin-left:auto">
          <?= date('d M Y, h:i A', strtotime($order['placed_at'])) ?>
        </span>
      </div>

      <?php
        $big_icons = ['placed'=>'📋','confirmed'=>'✅','preparing'=>'👨‍🍳','out_for_delivery'=>'🛵','delivered'=>'🎉','cancelled'=>'❌'];
        $big_labels = ['placed'=>'Order placed','confirmed'=>'Confirmed','preparing'=>'Being prepared','out_for_delivery'=>'On the way!','delivered'=>'Delivered!','cancelled'=>'Cancelled'];
        $big_subs = [
          'placed'           => 'Your order is waiting for restaurant confirmation.',
          'confirmed'        => 'Restaurant has accepted your order.',
          'preparing'        => 'The chef is cooking your food right now.',
          'out_for_delivery' => 'Your delivery partner is heading to you. Get ready!',
          'delivered'        => 'Your order has been delivered. Enjoy your meal! 😋',
          'cancelled'        => 'This order was cancelled.',
        ];
      ?>
      <div class="big-status">
        <div class="big-icon" id="big-icon"><?= $big_icons[$order['status']] ?? '📋' ?></div>
        <div class="big-status-text">
          <div class="big-status-label" id="big-label"
               style="color:<?= $sc ?>"><?= $big_labels[$order['status']] ?? '' ?></div>
          <div class="big-status-sub" id="big-sub"><?= $big_subs[$order['status']] ?? '' ?></div>
        </div>
      </div>

      <!-- ETA chips -->
      <?php if (!$cancelled && $order['status'] !== 'delivered'): ?>
        <div class="eta-bar">
          <div class="eta-chip highlight">
            <span class="eta-chip-val" id="eta-mins"><?= $eta_mins ?> min</span>
            <span class="eta-chip-label">Estimated time</span>
          </div>
          <div class="eta-chip">
            <span class="eta-chip-val"><?= $eta_time ?></span>
            <span class="eta-chip-label">Arriving by</span>
          </div>
          <div class="eta-chip">
            <span class="eta-chip-val"><?= htmlspecialchars($order['rname']) ?></span>
            <span class="eta-chip-label">Restaurant</span>
          </div>
        </div>
      <?php elseif ($order['status'] === 'delivered'): ?>
        <div class="eta-bar">
          <div class="eta-chip" style="background:rgba(34,197,94,.08);border-color:rgba(34,197,94,.2)">
            <span class="eta-chip-val" style="color:var(--suc)">✅ Delivered</span>
            <span class="eta-chip-label"><?= $order['delivered_at'] ? date('h:i A', strtotime($order['delivered_at'])) : 'On time' ?></span>
          </div>
          <div class="eta-chip">
            <span class="eta-chip-val">₹<?= number_format($order['total_amount'],0) ?></span>
            <span class="eta-chip-label"><?= $order['payment_method']==='cod'?'Paid cash':'Paid online' ?></span>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- PROGRESS STEPPER -->
    <?php if (!$cancelled): ?>
    <div class="progress-card">
      <div class="progress-title">Order progress</div>
      <div class="h-stepper" id="h-stepper">
        <?php foreach ($steps_meta as $i => $step):
          if ($i < $current)       $cls = 'done';
          elseif ($i === $current) $cls = 'active';
          else                      $cls = 'inactive';

          // Timestamp for completed steps (approximate)
          $step_ts = '';
          if ($i === 0) $step_ts = date('h:i A', $placed_ts);
          elseif ($i < $current) $step_ts = date('h:i A', $placed_ts + $i * 8 * 60);
          elseif ($i === $current && $current > 0) $step_ts = 'Now';
        ?>
          <div class="h-step <?= $cls ?>" id="step-<?= $i ?>">
            <div class="h-circle <?= $cls ?>">
              <?= $i < $current ? '✓' : $step['icon'] ?>
            </div>
            <div class="h-label <?= $cls ?>"><?= $step['label'] ?></div>
            <?php if ($step_ts): ?>
              <div class="h-time"><?= $step_ts ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- MAP (placeholder — swap with Google Maps embed in production) -->
    <?php if ($order['status'] === 'out_for_delivery'): ?>
    <div class="map-card">
      <div class="map-area" id="map-area">
        <div class="map-grid"></div>
        <!-- Road lines -->
        <div class="map-road-h" style="top:35%;left:0;right:0"></div>
        <div class="map-road-h" style="top:65%;left:0;right:0"></div>
        <div class="map-road-v" style="left:30%;top:0;bottom:0"></div>
        <div class="map-road-v" style="left:70%;top:0;bottom:0"></div>
        <!-- Delivery partner ping -->
        <div class="map-ping" id="map-ping" style="left:40%;top:40%"></div>
        <!-- Destination marker -->
        <div class="map-label">
          <span class="map-label-icon" id="map-icon">🛵</span>
          <div class="map-label-text">Delivery partner is nearby</div>
        </div>
      </div>
      <div class="map-footer">
        <span class="map-footer-text">📍 Delivering to: <?= htmlspecialchars(explode(',', $order['delivery_address'])[0]) ?></span>
        <button class="map-footer-btn" onclick="showToast('Full map coming soon!')">Open map →</button>
      </div>
    </div>
    <?php endif; ?>

    <!-- DELIVERY PARTNER (only when out for delivery) -->
    <?php if ($order['status'] === 'out_for_delivery'): ?>
    <div class="partner-card">
      <div class="partner-avatar">🧑</div>
      <div class="partner-info">
        <div class="partner-name">Delivery Partner</div>
        <div class="partner-sub">⭐ 4.8 · KhaleeFood rider · On the way</div>
      </div>
      <div class="partner-actions">
        <button class="partner-btn" title="Call" onclick="showToast('Calling delivery partner...')">📞</button>
        <button class="partner-btn" title="Message" onclick="showToast('Chat coming soon!')">💬</button>
      </div>
    </div>
    <?php endif; ?>

    <!-- RATE (delivered) -->
    <?php if ($order['status'] === 'delivered'): ?>
    <div class="rating-card">
      <div class="rating-title">How was your experience?</div>
      <div class="rating-sub">Rate <?= htmlspecialchars($order['rname']) ?></div>
      <div class="star-row" id="star-row">
        <?php for ($s = 1; $s <= 5; $s++): ?>
          <button class="star-btn" data-star="<?= $s ?>"
                  onclick="submitRating(<?= $s ?>)"
                  onmouseover="hoverStars(<?= $s ?>)"
                  onmouseout="resetStars()">⭐</button>
        <?php endfor; ?>
      </div>
    </div>
    <?php endif; ?>

  </main><!-- end center -->

  <!-- ── RIGHT SIDEBAR ── -->
  <aside class="right-sidebar">

    <!-- Order items -->
    <div class="sum-card">
      <div class="sum-card-head">
        <div class="sum-card-icon">🍽️</div>
        <div class="sum-card-title">Your items</div>
      </div>
      <div class="sum-card-body">
        <?php foreach ($items as $item):
          $emoji = $food_emojis[crc32($item['name']) % count($food_emojis)];
        ?>
          <div class="mini-row">
            <div class="mini-em">
              <?php if (!empty($item['image'])): ?>
                <img src="/uploads/food/<?= htmlspecialchars($item['image']) ?>" alt=""
                     onerror="this.style.display='none'">
              <?php else: ?>
                <?= $emoji ?>
              <?php endif; ?>
            </div>
            <div>
              <div class="mini-nm"><?= htmlspecialchars($item['name']) ?></div>
              <div class="mini-qty">× <?= $item['quantity'] ?></div>
            </div>
            <div class="mini-pr">₹<?= number_format($item['price']*$item['quantity'],0) ?></div>
          </div>
        <?php endforeach; ?>

        <!-- Bill -->
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border)">
          <div class="bill-mini-row">
            <span>Subtotal</span>
            <strong>₹<?= number_format($order['total_amount']-$order['delivery_fee']-5,0) ?></strong>
          </div>
          <div class="bill-mini-row">
            <span>Delivery</span>
            <strong><?= $order['delivery_fee']==0?'FREE':'₹'.number_format($order['delivery_fee'],0) ?></strong>
          </div>
          <div class="bill-mini-row"><span>Platform fee</span><strong>₹5</strong></div>
          <div class="bill-mini-total">
            <span class="bmt-label">Total</span>
            <span class="bmt-val">₹<?= number_format($order['total_amount'],0) ?></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Delivery info -->
    <div class="sum-card">
      <div class="sum-card-head">
        <div class="sum-card-icon">📍</div>
        <div class="sum-card-title">Delivery info</div>
      </div>
      <div class="sum-card-body">
        <div class="info-row">
          <div class="info-ic">📍</div>
          <div>
            <div class="info-lbl">Address</div>
            <div class="info-val"><?= htmlspecialchars($order['delivery_address']) ?></div>
          </div>
        </div>
        <div class="info-row">
          <div class="info-ic">💳</div>
          <div>
            <div class="info-lbl">Payment</div>
            <div class="info-val"><?= $order['payment_method']==='cod'?'Cash on delivery':'Paid online' ?></div>
          </div>
        </div>
        <div class="info-row">
          <div class="info-ic">🕐</div>
          <div>
            <div class="info-lbl">Placed at</div>
            <div class="info-val"><?= date('d M Y, h:i A', strtotime($order['placed_at'])) ?></div>
          </div>
        </div>
        <?php if ($order['note']): ?>
        <div class="info-row">
          <div class="info-ic">📝</div>
          <div>
            <div class="info-lbl">Note</div>
            <div class="info-val"><?= htmlspecialchars($order['note']) ?></div>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Actions -->
    <div class="action-row">
      <a href="<?= BASE_URL ?>/restaurant.php?id=<?= $order['restaurant_id'] ?>" class="act-btn-primary">
        🔁 Reorder from <?= htmlspecialchars(explode(' ', $order['rname'])[0]) ?>
      </a>
      <a href="<?= BASE_URL ?>/index.php" class="act-btn-sec">Browse restaurants →</a>
      <?php if (in_array($order['status'], ['placed','confirmed'])): ?>
        <button class="act-btn-sec" style="border-color:rgba(239,68,68,.2);color:#F87171"
                onclick="showToast('Contact support to cancel: support@khaleefood.com')">
          Cancel order
        </button>
      <?php endif; ?>
    </div>

  </aside>

</div><!-- end layout -->

<div id="toast"></div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── STATUS META ────────────────────────────────────────────────────
const STATUS_META = {
  placed:           {step:0, icon:'📋', label:'Order placed',     sub:'Your order is waiting for restaurant confirmation.', color:'#60A5FA'},
  confirmed:        {step:1, icon:'✅', label:'Order confirmed',  sub:'Restaurant has accepted your order.', color:'#C084FC'},
  preparing:        {step:2, icon:'👨‍🍳', label:'Being prepared',   sub:'The chef is cooking your food right now.', color:'#FBBF24'},
  out_for_delivery: {step:3, icon:'🛵', label:'On the way!',      sub:'Your delivery partner is heading to you. Get ready!', color:'#FF7A3D'},
  delivered:        {step:4, icon:'🎉', label:'Delivered!',        sub:'Your order has been delivered. Enjoy your meal! 😋', color:'#4ADE80'},
  cancelled:        {step:-1,icon:'❌', label:'Cancelled',         sub:'This order was cancelled.', color:'#F87171'},
};

let currentStatus = '<?= $order['status'] ?>';

// ── LIVE POLL every 20 seconds ─────────────────────────────────────
<?php if (!in_array($order['status'], ['delivered','cancelled'])): ?>
function pollStatus() {
  fetch('?id=<?= $order_id ?>&poll=1')
    .then(r => r.json())
    .then(data => {
      if (data.status && data.status !== currentStatus) {
        currentStatus = data.status;
        updateUI(data.status);
      }
    })
    .catch(() => {});
}
setInterval(pollStatus, 20000);
<?php endif; ?>

// ── UPDATE UI on new status ────────────────────────────────────────
function updateUI(status) {
  const meta = STATUS_META[status];
  if (!meta) return;

  // Big status
  document.getElementById('big-icon').textContent  = meta.icon;
  document.getElementById('big-label').textContent = meta.label;
  document.getElementById('big-label').style.color = meta.color;
  document.getElementById('big-sub').textContent   = meta.sub;

  // Animate icon
  const icon = document.getElementById('big-icon');
  icon.style.transform='scale(1.3)';
  setTimeout(()=>icon.style.transform='',300);

  // Update stepper circles
  for (let i = 0; i <= 4; i++) {
    const el = document.getElementById('step-'+i);
    if (!el) continue;
    const circle = el.querySelector('.h-circle');
    const label  = el.querySelector('.h-label');
    if (i < meta.step)      { circle.className='h-circle done'; circle.textContent='✓'; label.className='h-label done'; }
    else if (i===meta.step) { circle.className='h-circle active'; label.className='h-label active'; }
    else                    { circle.className='h-circle inactive'; label.className='h-label inactive'; }
  }

  showToast('Order status updated: ' + meta.label + ' ' + meta.icon);

  // Reload if delivered or cancelled for full UI refresh
  if (status === 'delivered' || status === 'cancelled') {
    setTimeout(() => location.reload(), 2000);
  }
}

// ── ETA COUNTDOWN ─────────────────────────────────────────────────
<?php if (!$cancelled && $order['status'] !== 'delivered'): ?>
let etaMins = <?= max(0, $eta_mins) ?>;
const etaEl = document.getElementById('eta-mins');
setInterval(() => {
  if (etaMins > 0) {
    etaMins--;
    if (etaEl) etaEl.textContent = etaMins + ' min';
  }
}, 60000);
<?php endif; ?>

// ── MAP RIDER ANIMATION ────────────────────────────────────────────
<?php if ($order['status'] === 'out_for_delivery'): ?>
(function() {
  const ping = document.getElementById('map-ping');
  if (!ping) return;
  let x=40, y=40, dx=0.3, dy=0.2;
  setInterval(() => {
    x += dx + (Math.random()-.5)*.3;
    y += dy + (Math.random()-.5)*.3;
    if(x<15||x>75) dx=-dx;
    if(y<15||y>75) dy=-dy;
    x=Math.max(15,Math.min(75,x));
    y=Math.max(15,Math.min(75,y));
    ping.style.left=x+'%';
    ping.style.top=y+'%';
  }, 2000);
})();
<?php endif; ?>

// ── STAR RATING ───────────────────────────────────────────────────
let ratingSubmitted = false;
function hoverStars(n) {
  if (ratingSubmitted) return;
  document.querySelectorAll('.star-btn').forEach((b,i)=>b.classList.toggle('lit',i<n));
}
function resetStars() {
  if (ratingSubmitted) return;
  document.querySelectorAll('.star-btn').forEach(b=>b.classList.remove('lit'));
}
function submitRating(stars) {
  if (ratingSubmitted) return;
  ratingSubmitted = true;
  document.querySelectorAll('.star-btn').forEach((b,i)=>b.classList.toggle('lit',i<stars));
  fetch('/api/rate-order.php', {
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify({order_id:<?= $order_id ?>, rating:stars})
  }).catch(()=>{});
  showToast('Thanks for your ' + stars + '⭐ rating!');
  document.getElementById('star-row').innerHTML =
    '<div style="font-size:.85rem;color:var(--suc);padding:4px 0">✅ Rating submitted. Thank you!</div>';
}

// ── TOAST ─────────────────────────────────────────────────────────
function showToast(msg) {
  const t=document.getElementById('toast');
  const d=document.createElement('div');
  d.className='t-item'; d.textContent=msg;
  t.appendChild(d);
  setTimeout(()=>d.classList.add('show'),10);
  setTimeout(()=>{d.classList.remove('show');setTimeout(()=>d.remove(),350);},2800);
}
</script>
</body>
</html>
