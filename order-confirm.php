<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id  = (int)$_SESSION['user_id'];
$order_id = (int)($_GET['id'] ?? 0);

if (!$order_id) redirect('/');

// Fetch order (must belong to this user)
$order = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT o.*, r.name AS rname, r.delivery_time, r.phone AS rphone,
            r.address AS raddress
     FROM orders o
     JOIN restaurants r ON o.restaurant_id = r.id
     WHERE o.id = $order_id AND o.user_id = $user_id
     LIMIT 1"));

if (!$order) redirect('/');

// Fetch order items
$items_res = mysqli_query($conn,
    "SELECT oi.*, mi.image, mi.is_veg
     FROM order_items oi
     LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
     WHERE oi.order_id = $order_id");
$items = [];
while ($it = mysqli_fetch_assoc($items_res)) $items[] = $it;

// Estimated delivery time
$est_minutes = (int)($order['delivery_time'] ?? 30) + 5;
$est_time    = date('h:i A', strtotime("+{$est_minutes} minutes"));

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];

$status_steps = [
    'placed'           => 0,
    'confirmed'        => 1,
    'preparing'        => 2,
    'out_for_delivery' => 3,
    'delivered'        => 4,
];
$current_step = $status_steps[$order['status']] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Confirmed — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.2);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --suc:#22C55E;
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none;overflow-x:hidden}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{display:flex;align-items:center;justify-content:space-between;padding:14px 5%;background:rgba(8,6,4,.94);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.nav-link{font-size:.84rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none}
.nav-link:hover{color:var(--text)}

/* CONFETTI CANVAS */
#confetti-canvas{position:fixed;inset:0;pointer-events:none;z-index:100}

/* HERO */
.confirm-hero{text-align:center;padding:52px 5% 40px;position:relative;z-index:1}
.success-ring{width:100px;height:100px;border-radius:50%;background:rgba(34,197,94,.12);border:2px solid rgba(34,197,94,.3);display:flex;align-items:center;justify-content:center;margin:0 auto 24px;animation:ringPop .5s cubic-bezier(.23,1.6,.32,1) forwards;transform:scale(0)}
@keyframes ringPop{to{transform:scale(1)}}
.success-check{font-size:2.8rem;animation:checkBounce .6s .2s cubic-bezier(.23,1.6,.32,1) both;transform:scale(0);display:block}
@keyframes checkBounce{to{transform:scale(1)}}
.confirm-title{font-family:var(--fd);font-size:clamp(2rem,5vw,3rem);font-weight:800;letter-spacing:-1.5px;margin-bottom:10px;animation:fadeUp .5s .3s both}
.confirm-title span{color:var(--or)}
.confirm-sub{font-size:1rem;color:var(--muted);line-height:1.6;animation:fadeUp .5s .4s both}
.order-num{display:inline-flex;align-items:center;gap:8px;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);padding:8px 20px;border-radius:50px;font-family:var(--fd);font-size:.9rem;font-weight:700;color:var(--or2);margin-top:16px;animation:fadeUp .5s .5s both}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}

/* ETA CARD */
.eta-card{max-width:460px;margin:28px auto;background:linear-gradient(135deg,rgba(255,79,0,.1),rgba(255,122,61,.06));border:1px solid rgba(255,79,0,.2);border-radius:20px;padding:24px;text-align:center;animation:fadeUp .5s .55s both}
.eta-time{font-family:var(--fd);font-size:2.4rem;font-weight:800;letter-spacing:-1px;color:var(--or2);margin-bottom:6px}
.eta-label{font-size:.84rem;color:var(--muted)}
.eta-meta{display:flex;justify-content:center;gap:24px;margin-top:16px}
.eta-item{font-size:.8rem;color:var(--muted);display:flex;flex-direction:column;align-items:center;gap:4px}
.eta-item strong{font-size:1rem;font-weight:600;color:var(--text)}

/* LAYOUT */
.page{max-width:1000px;margin:0 auto;padding:0 5% 60px;display:grid;grid-template-columns:1fr 340px;gap:24px;align-items:start}

/* TRACKING STEPS */
.tracking-card{background:var(--card);border:1px solid var(--border);border-radius:20px;padding:24px;margin-bottom:20px}
.tracking-title{font-family:var(--fd);font-size:1rem;font-weight:700;margin-bottom:24px;display:flex;align-items:center;gap:10px}
.live-dot{width:8px;height:8px;border-radius:50%;background:var(--or);animation:livePulse 1.2s infinite}
@keyframes livePulse{0%,100%{opacity:1;box-shadow:0 0 0 0 var(--or-glow)}50%{opacity:.7;box-shadow:0 0 0 6px transparent}}
.steps-list{display:flex;flex-direction:column;gap:0}
.track-step{display:flex;gap:16px;position:relative}
.track-step:not(:last-child)::after{content:'';position:absolute;left:15px;top:36px;width:2px;height:calc(100% - 8px);background:var(--border)}
.track-step.done:not(:last-child)::after{background:var(--suc)}
.track-step.active:not(:last-child)::after{background:linear-gradient(to bottom,var(--or),var(--border))}
.step-circle{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;z-index:1;font-size:.85rem;transition:all .3s}
.step-circle.done{background:var(--suc);border:2px solid var(--suc)}
.step-circle.active{background:rgba(255,79,0,.15);border:2px solid var(--or);animation:stepGlow 1.5s infinite}
@keyframes stepGlow{0%,100%{box-shadow:0 0 0 0 var(--or-glow)}50%{box-shadow:0 0 0 6px transparent}}
.step-circle.inactive{background:var(--dk3);border:2px solid var(--border)}
.step-info{padding:4px 0 24px}
.step-name{font-size:.9rem;font-weight:500;margin-bottom:3px}
.step-name.active{color:var(--or2)}
.step-name.done{color:var(--suc)}
.step-name.inactive{color:var(--muted)}
.step-desc{font-size:.76rem;color:var(--muted);line-height:1.5}

/* ORDER DETAILS */
.order-details-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;margin-bottom:20px}
.card-head{padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px}
.card-head-icon{font-size:1rem;width:32px;height:32px;background:rgba(255,79,0,.1);border-radius:8px;display:flex;align-items:center;justify-content:center}
.card-head-title{font-family:var(--fd);font-size:.9rem;font-weight:700}
.card-body{padding:18px 20px}

/* Order items */
.oi-row{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.oi-row:last-child{border-bottom:none}
.oi-emoji{font-size:1.2rem;width:32px;height:32px;border-radius:8px;background:var(--dk3);display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.oi-emoji img{width:100%;height:100%;object-fit:cover}
.oi-name{flex:1;font-size:.84rem;font-weight:500}
.oi-qty{font-size:.76rem;color:var(--muted);margin-top:2px}
.oi-price{font-family:var(--fd);font-size:.88rem;font-weight:700;color:var(--or2);flex-shrink:0}

/* Bill summary */
.bill-row{display:flex;justify-content:space-between;font-size:.83rem;padding:6px 0;color:var(--muted)}
.bill-row strong{color:var(--text)}
.bill-divider{height:1px;background:var(--border);margin:8px 0}
.bill-total{display:flex;justify-content:space-between;padding:8px 0 0}
.bill-total-label{font-family:var(--fd);font-size:.95rem;font-weight:700}
.bill-total-val{font-family:var(--fd);font-size:1.1rem;font-weight:800;color:var(--or2)}

/* Info rows */
.info-row{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.info-row:last-child{border-bottom:none}
.info-icon{font-size:1rem;flex-shrink:0;margin-top:1px;width:22px}
.info-content{flex:1}
.info-label{font-size:.74rem;color:var(--muted);margin-bottom:2px;letter-spacing:.2px}
.info-val{font-size:.86rem;font-weight:500;line-height:1.5}

/* CTA buttons */
.cta-wrap{display:flex;flex-direction:column;gap:10px;margin-top:4px}
.cta-primary{display:block;background:var(--or);color:#fff;padding:14px;border-radius:12px;font-family:var(--fd);font-size:.95rem;font-weight:700;text-align:center;text-decoration:none;transition:background .2s,box-shadow .2s;cursor:none}
.cta-primary:hover{background:var(--or2);box-shadow:0 6px 20px var(--or-glow)}
.cta-secondary{display:block;background:var(--dk2);border:1px solid var(--border);color:var(--text);padding:12px;border-radius:12px;font-size:.88rem;font-weight:500;text-align:center;text-decoration:none;transition:background .2s,border-color .2s;cursor:none}
.cta-secondary:hover{background:var(--dk3);border-color:rgba(255,79,0,.25)}

/* Payment badge */
.pay-badge{display:inline-flex;align-items:center;gap:6px;background:var(--dk2);border:1px solid var(--border);padding:6px 14px;border-radius:50px;font-size:.78rem;color:var(--muted);margin-top:10px}

@media(max-width:820px){.page{grid-template-columns:1fr}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>
<canvas id="confetti-canvas"></canvas>

<nav>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $order_id ?>" class="nav-link">Track order →</a>
</nav>

<!-- SUCCESS HERO -->
<div class="confirm-hero">
  <div class="success-ring">
    <span class="success-check">✅</span>
  </div>
  <h1 class="confirm-title">Order <span>placed!</span></h1>
  <p class="confirm-sub">
    Your order has been sent to <?= htmlspecialchars($order['rname']) ?>.<br>
    Get ready — something delicious is on its way!
  </p>
  <div class="order-num">📦 Order #<?= $order_id ?></div>
</div>

<!-- ETA CARD -->
<div class="eta-card">
  <div class="eta-time"><?= $est_time ?></div>
  <div class="eta-label">Estimated delivery time</div>
  <div class="eta-meta">
    <div class="eta-item">
      <strong><?= $est_minutes ?> min</strong>
      <span>Total time</span>
    </div>
    <div class="eta-item">
      <strong><?= htmlspecialchars($order['rname']) ?></strong>
      <span>Restaurant</span>
    </div>
    <div class="eta-item">
      <strong><?= strtoupper($order['payment_method']) === 'COD' ? 'Pay on delivery' : 'Paid online' ?></strong>
      <span>Payment</span>
    </div>
  </div>
</div>

<!-- PAGE LAYOUT -->
<div class="page">

  <!-- ── LEFT ── -->
  <div>
    <!-- LIVE TRACKING -->
    <div class="tracking-card">
      <div class="tracking-title">
        <span class="live-dot"></span>
        Live order tracking
      </div>
      <div class="steps-list">
        <?php
          $track_steps = [
            ['icon'=>'📋','name'=>'Order placed',       'desc'=>'We received your order and notified the restaurant.'],
            ['icon'=>'✅','name'=>'Order confirmed',    'desc'=>'The restaurant has accepted your order.'],
            ['icon'=>'👨‍🍳','name'=>'Preparing your food','desc'=>'The kitchen is preparing your meal fresh.'],
            ['icon'=>'🛵','name'=>'Out for delivery',   'desc'=>'Your delivery partner is on the way to you.'],
            ['icon'=>'🎉','name'=>'Delivered',           'desc'=>'Enjoy your meal! Rate your experience below.'],
          ];
          foreach ($track_steps as $i => $step):
            if ($i < $current_step)       $cls = 'done';
            elseif ($i === $current_step) $cls = 'active';
            else                           $cls = 'inactive';
        ?>
          <div class="track-step <?= $cls ?>">
            <div class="step-circle <?= $cls ?>">
              <?php if ($i < $current_step): ?>✓
              <?php elseif ($i === $current_step): ?><?= $step['icon'] ?>
              <?php else: ?><?= $step['icon'] ?>
              <?php endif; ?>
            </div>
            <div class="step-info">
              <div class="step-name <?= $cls ?>"><?= $step['name'] ?></div>
              <div class="step-desc"><?= $step['desc'] ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ORDER ITEMS -->
    <div class="order-details-card">
      <div class="card-head">
        <div class="card-head-icon">🍽️</div>
        <div class="card-head-title">Your items</div>
      </div>
      <div class="card-body">
        <?php foreach ($items as $item):
          $emoji = $food_emojis[crc32($item['name']) % count($food_emojis)];
        ?>
          <div class="oi-row">
            <div class="oi-emoji">
              <?php if ($item['image']): ?>
                <img src="<?= BASE_URL ?>/uploads/food/<?= htmlspecialchars($item['image']) ?>" alt=""
                     onerror="this.style.display='none'">
              <?php else: ?>
                <?= $emoji ?>
              <?php endif; ?>
            </div>
            <div>
              <div class="oi-name"><?= htmlspecialchars($item['name']) ?></div>
              <div class="oi-qty">× <?= $item['quantity'] ?></div>
            </div>
            <div class="oi-price">₹<?= number_format($item['price'] * $item['quantity'], 0) ?></div>
          </div>
        <?php endforeach; ?>

        <!-- Bill -->
        <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border)">
          <div class="bill-row"><span>Item total</span>
            <strong>₹<?= number_format($order['total_amount'] - $order['delivery_fee'] - 5, 0) ?></strong>
          </div>
          <div class="bill-row"><span>Delivery fee</span>
            <strong><?= $order['delivery_fee'] == 0 ? '₹0 FREE' : '₹'.number_format($order['delivery_fee'],0) ?></strong>
          </div>
          <div class="bill-row"><span>Platform fee</span><strong>₹5</strong></div>
          <div class="bill-divider"></div>
          <div class="bill-total">
            <span class="bill-total-label">Total paid</span>
            <span class="bill-total-val">₹<?= number_format($order['total_amount'], 0) ?></span>
          </div>
        </div>

        <div class="pay-badge">
          <?= $order['payment_method'] === 'cod' ? '💵 Cash on delivery' : '📱 Paid online' ?>
        </div>
      </div>
    </div>
  </div>

  <!-- ── RIGHT ── -->
  <div>
    <!-- DELIVERY INFO -->
    <div class="order-details-card" style="margin-bottom:20px">
      <div class="card-head">
        <div class="card-head-icon">📍</div>
        <div class="card-head-title">Delivery details</div>
      </div>
      <div class="card-body">
        <div class="info-row">
          <div class="info-icon">📍</div>
          <div class="info-content">
            <div class="info-label">Delivering to</div>
            <div class="info-val"><?= htmlspecialchars($order['delivery_address']) ?></div>
          </div>
        </div>
        <div class="info-row">
          <div class="info-icon">🏪</div>
          <div class="info-content">
            <div class="info-label">Restaurant</div>
            <div class="info-val"><?= htmlspecialchars($order['rname']) ?></div>
          </div>
        </div>
        <div class="info-row">
          <div class="info-icon">⏱</div>
          <div class="info-content">
            <div class="info-label">Estimated time</div>
            <div class="info-val"><?= $est_minutes ?> minutes (by <?= $est_time ?>)</div>
          </div>
        </div>
        <?php if ($order['note']): ?>
        <div class="info-row">
          <div class="info-icon">📝</div>
          <div class="info-content">
            <div class="info-label">Your note</div>
            <div class="info-val"><?= htmlspecialchars($order['note']) ?></div>
          </div>
        </div>
        <?php endif; ?>
        <div class="info-row">
          <div class="info-icon">🕐</div>
          <div class="info-content">
            <div class="info-label">Order placed at</div>
            <div class="info-val"><?= date('d M Y, h:i A', strtotime($order['placed_at'])) ?></div>
          </div>
        </div>
      </div>
    </div>

    <!-- CTAs -->
    <div class="cta-wrap">
      <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $order_id ?>" class="cta-primary">
        🛵 Track live order
      </a>
      <a href="<?= BASE_URL ?>/index.php" class="cta-secondary">Browse more restaurants →</a>
      <a href="<?= BASE_URL ?>/orders.php" class="cta-secondary">View all my orders</a>
    </div>

    <!-- Rate experience -->
    <?php if ($order['status'] === 'delivered'): ?>
    <div style="margin-top:20px;background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;text-align:center">
      <div style="font-size:1.4rem;margin-bottom:8px">⭐</div>
      <div style="font-family:var(--fd);font-size:.9rem;font-weight:700;margin-bottom:4px">How was your order?</div>
      <div style="font-size:.8rem;color:var(--muted);margin-bottom:14px">Rate your experience with <?= htmlspecialchars($order['rname']) ?></div>
      <div style="display:flex;gap:8px;justify-content:center" id="star-row">
        <?php for($s=1;$s<=5;$s++): ?>
          <button onclick="rateOrder(<?= $s ?>)" style="font-size:1.6rem;background:none;border:none;cursor:none;transition:transform .15s" onmouseover="this.style.transform='scale(1.25)'" onmouseout="this.style.transform=''">⭐</button>
        <?php endfor; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

</div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── CONFETTI ──────────────────────────────────────────────────────
(function(){
  const canvas=document.getElementById('confetti-canvas');
  const ctx=canvas.getContext('2d');
  canvas.width=window.innerWidth;
  canvas.height=window.innerHeight;

  const colors=['#FF4F00','#FF7A3D','#FFB347','#22C55E','#F5EDE4','#FF6633'];
  const pieces=Array.from({length:120},()=>({
    x:Math.random()*canvas.width,
    y:-20-Math.random()*200,
    r:Math.random()*7+3,
    d:Math.random()*3+1,
    color:colors[Math.floor(Math.random()*colors.length)],
    tilt:Math.random()*360,
    tiltSpeed:Math.random()*3+1,
    opacity:1,
  }));

  let frame=0,running=true;
  function draw(){
    if(!running) return;
    ctx.clearRect(0,0,canvas.width,canvas.height);
    pieces.forEach(p=>{
      ctx.save();
      ctx.globalAlpha=p.opacity;
      ctx.fillStyle=p.color;
      ctx.translate(p.x,p.y);
      ctx.rotate(p.tilt*Math.PI/180);
      ctx.fillRect(-p.r/2,-p.r/2,p.r,p.r/2);
      ctx.restore();
      p.y+=p.d+Math.sin(frame/20)*0.5;
      p.tilt+=p.tiltSpeed;
      p.x+=Math.sin(frame/40)*0.5;
      if(p.y>canvas.height+20) p.y=-20;
    });
    frame++;
    if(frame>200){pieces.forEach(p=>{p.opacity-=0.008;});if(pieces[0].opacity<=0){running=false;ctx.clearRect(0,0,canvas.width,canvas.height);return;}}
    requestAnimationFrame(draw);
  }
  draw();
})();

// ── RATE ORDER ────────────────────────────────────────────────────
function rateOrder(stars){
  document.getElementById('star-row').innerHTML=
    '<div style="color:var(--or2);font-size:.9rem;margin-top:4px">Thanks for your '+stars+'⭐ rating!</div>';
  fetch('/api/rate-order.php',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({order_id:<?= $order_id ?>,rating:stars})}).catch(()=>{});
}

// ── AUTO REFRESH STATUS every 30s ────────────────────────────────
<?php if (!in_array($order['status'], ['delivered','cancelled'])): ?>
setTimeout(()=>location.reload(), 30000);
<?php endif; ?>
</script>
</body>
</html>
