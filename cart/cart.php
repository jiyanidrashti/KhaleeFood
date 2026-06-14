<?php
session_start();
require_once __DIR__ . '/../db.php';
requireLogin();

$user_id = (int)$_SESSION['user_id'];

// ── FETCH CART ─────────────────────────────────────────────────
$cart_res = mysqli_query($conn,
    "SELECT c.*, mi.name, mi.price, mi.image, mi.is_veg,
            r.id AS rid, r.name AS rname, r.min_order, r.delivery_time
     FROM cart c
     JOIN menu_items mi ON c.menu_item_id = mi.id
     JOIN restaurants r  ON c.restaurant_id = r.id
     WHERE c.user_id = $user_id");

$cart_items = [];
$subtotal   = 0;
$restaurant = null;
while ($row = mysqli_fetch_assoc($cart_res)) {
    $cart_items[] = $row;
    $subtotal    += $row['price'] * $row['quantity'];
    if (!$restaurant) $restaurant = [
        'id'            => $row['rid'],
        'name'          => $row['rname'],
        'min_order'     => $row['min_order'],
        'delivery_time' => $row['delivery_time'],
    ];
}

// ── HANDLE UPDATES ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $item_id = (int)($_POST['item_id'] ?? 0);

    if ($action === 'update_qty' && $item_id) {
        $new_qty = max(1, (int)($_POST['quantity'] ?? 1));
        mysqli_query($conn, "UPDATE cart SET quantity=$new_qty WHERE id=$item_id AND user_id=$user_id");
        redirect('/cart/cart.php');
    } elseif ($action === 'remove' && $item_id) {
        mysqli_query($conn, "DELETE FROM cart WHERE id=$item_id AND user_id=$user_id");
        redirect('/cart/cart.php');
    } elseif ($action === 'clear') {
        mysqli_query($conn, "DELETE FROM cart WHERE user_id=$user_id");
        redirect('/cart/cart.php');
    }
}

// ── CART COUNTS ───────────────────────────────────────────────
$cart_count = array_sum(array_column($cart_items, 'quantity'));
$delivery_fee = $subtotal > 0 ? 30 : 0;
$total = $subtotal + $delivery_fee;

// ── FOOD EMOJI HELPER ─────────────────────────────────────────
function cartEmoji(string $name): string {
    $emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
    $h = 0;
    foreach (str_split($name) as $c) $h = ($h * 31 + ord($c)) & 0xffffffff;
    return $emojis[abs($h) % count($emojis)];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Your Cart — KhaleeFood</title>
<meta name="description" content="Review your cart and proceed to checkout on KhaleeFood.">
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.2);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);overflow-x:hidden;cursor:none;min-height:100vh}

/* CURSOR */
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:200;display:flex;align-items:center;justify-content:space-between;padding:16px 5%;background:rgba(8,6,4,.92);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.nav-links{display:flex;gap:1.5rem;list-style:none;align-items:center}
.nav-links a{font-size:.86rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none}
.nav-links a:hover{color:var(--text)}
.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--text);padding:9px 20px;border-radius:50px;font-family:var(--fb);font-size:.85rem;cursor:none;text-decoration:none;transition:border-color .2s}
.btn-ghost:hover{border-color:rgba(255,79,0,.3)}

/* PAGE */
.page{max-width:1100px;margin:0 auto;padding:48px 5%}
.pg-header{margin-bottom:36px}
.pg-title{font-family:var(--fd);font-size:2rem;font-weight:800;letter-spacing:-1px;margin-bottom:6px}
.pg-title span{color:var(--or)}
.pg-sub{font-size:.9rem;color:var(--muted)}

/* LAYOUT */
.cart-layout{display:grid;grid-template-columns:1fr 340px;gap:24px;align-items:start}
@media(max-width:860px){.cart-layout{grid-template-columns:1fr}}

/* RESTAURANT BADGE */
.rest-badge{display:inline-flex;align-items:center;gap:10px;background:var(--card);border:1px solid var(--border);padding:10px 18px;border-radius:12px;margin-bottom:20px;font-size:.85rem;color:var(--muted)}
.rest-badge strong{color:var(--text);font-weight:600}
.rest-dot{width:7px;height:7px;border-radius:50%;background:var(--or);animation:pulse 1.5s infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.5)}}

/* CART ITEM CARD */
.cart-item{display:flex;gap:16px;background:var(--card);border:1px solid var(--border);border-radius:16px;padding:18px;margin-bottom:12px;transition:border-color .25s}
.cart-item:hover{border-color:rgba(255,79,0,.25)}
.ci-img{width:80px;height:80px;border-radius:12px;background:var(--dk3);display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;font-size:2.2rem}
.ci-img img{width:100%;height:100%;object-fit:cover}
.ci-body{flex:1;min-width:0}
.ci-name{font-family:var(--fd);font-size:.98rem;font-weight:700;margin-bottom:3px;letter-spacing:-.2px}
.ci-rest{font-size:.76rem;color:var(--muted);margin-bottom:10px}
.ci-price{font-family:var(--fd);font-size:1rem;font-weight:700;color:var(--or2)}

/* VEG BADGE */
.veg-pill{display:inline-flex;align-items:center;gap:4px;font-size:.68rem;font-weight:500;padding:2px 8px;border-radius:50px;margin-bottom:8px}
.veg-pill.veg{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.2);color:#4ADE80}
.veg-pill.nv{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.2);color:#F87171}

/* QTY CONTROLS */
.qty-row{display:flex;align-items:center;gap:10px;margin-top:8px;flex-wrap:wrap}
.qty-wrap{display:flex;align-items:center;gap:0;border:1px solid var(--border);border-radius:10px;overflow:hidden}
.qty-btn{background:var(--dk3);border:none;color:var(--text);width:34px;height:34px;font-size:1rem;font-weight:700;cursor:none;transition:background .2s}
.qty-btn:hover{background:rgba(255,79,0,.15);color:var(--or)}
.qty-val{width:42px;text-align:center;background:var(--dk2);color:var(--text);font-family:var(--fd);font-size:.9rem;font-weight:600;border:none;outline:none;padding:6px 0}
.remove-btn{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.15);color:#F87171;padding:6px 14px;border-radius:8px;font-size:.75rem;font-weight:500;cursor:none;transition:background .2s,border-color .2s}
.remove-btn:hover{background:rgba(239,68,68,.18);border-color:rgba(239,68,68,.35)}

/* SUMMARY CARD */
.summary-card{background:var(--card);border:1px solid var(--border);border-radius:20px;padding:24px;position:sticky;top:88px}
.summary-title{font-family:var(--fd);font-size:1.1rem;font-weight:700;margin-bottom:20px;letter-spacing:-.3px}
.summary-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;font-size:.88rem}
.summary-row .label{color:var(--muted)}
.summary-row .val{font-weight:500}
.summary-divider{border:none;border-top:1px solid var(--border);margin:16px 0}
.summary-total .label{font-family:var(--fd);font-weight:700;font-size:1rem;color:var(--text)}
.summary-total .val{font-family:var(--fd);font-weight:800;font-size:1.2rem;color:var(--or2)}
.checkout-btn{display:block;width:100%;background:var(--or);color:#fff;border:none;padding:15px;border-radius:12px;font-family:var(--fd);font-size:.95rem;font-weight:700;cursor:none;text-align:center;text-decoration:none;transition:background .2s,box-shadow .2s,transform .15s;margin-top:16px}
.checkout-btn:hover{background:var(--or2);box-shadow:0 8px 24px var(--or-glow);transform:translateY(-1px)}
.checkout-btn.disabled{background:var(--dk3);color:var(--muted);pointer-events:none}
.min-order-warn{font-size:.78rem;color:#F87171;text-align:center;margin-top:10px;line-height:1.5}
.min-order-bar{height:4px;background:var(--dk3);border-radius:2px;overflow:hidden;margin-top:14px;margin-bottom:6px}
.min-order-fill{height:100%;border-radius:2px;background:linear-gradient(90deg,var(--or),var(--or2));transition:width .4s}
.min-order-label{font-size:.74rem;color:var(--muted);text-align:center}

/* CLEAR CART */
.clear-btn{background:none;border:1px solid var(--border);color:var(--muted);padding:8px 18px;border-radius:10px;font-size:.78rem;cursor:none;transition:all .2s;margin-top:8px}
.clear-btn:hover{border-color:rgba(239,68,68,.35);color:#F87171}

/* EMPTY STATE */
.empty-state{text-align:center;padding:80px 24px}
.empty-icon{font-size:5rem;display:block;margin-bottom:20px;opacity:.5}
.empty-title{font-family:var(--fd);font-size:1.6rem;font-weight:700;margin-bottom:10px}
.empty-sub{font-size:.9rem;color:var(--muted);margin-bottom:28px;line-height:1.6}
.btn-primary{background:var(--or);color:#fff;padding:13px 32px;border-radius:50px;font-family:var(--fb);font-size:.9rem;font-weight:500;border:none;cursor:none;text-decoration:none;transition:background .2s,box-shadow .2s;display:inline-block}
.btn-primary:hover{background:var(--or2);box-shadow:0 8px 24px var(--or-glow)}

/* DELIVERY INFO */
.delivery-info{display:flex;gap:12px;margin-top:16px}
.di-chip{flex:1;background:var(--dk2);border:1px solid var(--border);border-radius:10px;padding:10px 12px;text-align:center;font-size:.75rem}
.di-chip .di-val{font-family:var(--fd);font-size:1rem;font-weight:700;color:var(--or2);display:block;margin-bottom:2px}
.di-chip .di-lbl{color:var(--muted)}
</style>
</head>
<body>
<div id="cur"></div>
<div id="cur-r"></div>

<!-- NAV -->
<nav>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <ul class="nav-links">
    <li><a href="<?= BASE_URL ?>/index.php"> Home</a></li>
    <li><a href="<?= BASE_URL ?>/offers.php"> Offers</a></li>
    <li><a href="<?= BASE_URL ?>/profile.php"> Profile</a></li>
    <li><a href="<?= BASE_URL ?>/logout.php" class="btn-ghost">Logout</a></li>
  </ul>
</nav>

<!-- PAGE -->
<div class="page">
  <div class="pg-header">
    <div class="pg-title">Your <span>Cart</span></div>
    <div class="pg-sub">Review your items and proceed to checkout.</div>
  </div>

  <?php if (empty($cart_items)): ?>
  <!-- EMPTY STATE -->
  <div class="empty-state">
    <span class="empty-icon">🛒</span>
    <div class="empty-title">Your cart is empty</div>
    <p class="empty-sub">Looks like you haven't added anything yet.<br>Find something delicious to get started!</p>
    <a href="<?= BASE_URL ?>/index.php" class="btn-primary">Explore restaurants →</a>
  </div>

  <?php else: ?>
  <!-- CART LAYOUT -->
  <div class="cart-layout">

    <!-- LEFT: Items -->
    <div>
      <div class="rest-badge">
        <span class="rest-dot"></span>
        Ordering from: <strong><?= htmlspecialchars($restaurant['name']) ?></strong>
        &nbsp;·&nbsp; ⏱ <?= $restaurant['delivery_time'] ?> min
      </div>

      <?php foreach ($cart_items as $item):
        $emoji = cartEmoji($item['name']);
        $line  = $item['price'] * $item['quantity'];
      ?>
      <div class="cart-item">
        <div class="ci-img">
          <?php if (!empty($item['image'])): ?>
            <img src="<?= BASE_URL ?>/uploads/food/<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
          <?php else: ?>
            <?= $emoji ?>
          <?php endif; ?>
        </div>
        <div class="ci-body">
          <div class="veg-pill <?= $item['is_veg'] ? 'veg' : 'nv' ?>">
            <?= $item['is_veg'] ? '● Veg' : '● Non-veg' ?>
          </div>
          <div class="ci-name"><?= htmlspecialchars($item['name']) ?></div>
          <div class="ci-rest"><?= htmlspecialchars($item['rname']) ?></div>
          <div class="qty-row">
            <!-- Qty form -->
            <form method="post" style="display:flex;align-items:center">
              <input type="hidden" name="action" value="update_qty">
              <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
              <div class="qty-wrap">
                <button type="button" class="qty-btn" onclick="changeQty(this,-1)">−</button>
                <input type="number" name="quantity" value="<?= $item['quantity'] ?>" min="1" class="qty-val" id="qty-<?= $item['id'] ?>" onchange="this.form.submit()">
                <button type="button" class="qty-btn" onclick="changeQty(this,1)">+</button>
              </div>
            </form>
            <!-- Remove form -->
            <form method="post">
              <input type="hidden" name="action" value="remove">
              <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
              <button type="submit" class="remove-btn">✕ Remove</button>
            </form>
            <span class="ci-price">₹<?= number_format($line) ?></span>
          </div>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Clear cart -->
      <form method="post" onsubmit="return confirm('Clear your entire cart?')">
        <input type="hidden" name="action" value="clear">
        <button type="submit" class="clear-btn">🗑 Clear cart</button>
      </form>
    </div>

    <!-- RIGHT: Summary -->
    <div class="summary-card">
      <div class="summary-title">Order Summary</div>

      <div class="summary-row">
        <span class="label">Subtotal (<?= count($cart_items) ?> items)</span>
        <span class="val">₹<?= number_format($subtotal) ?></span>
      </div>
      <div class="summary-row">
        <span class="label">Delivery fee</span>
        <span class="val">₹<?= $delivery_fee ?></span>
      </div>

      <hr class="summary-divider">

      <div class="summary-row summary-total">
        <span class="label">Total</span>
        <span class="val">₹<?= number_format($total) ?></span>
      </div>

      <?php
        $pct = min(100, ($subtotal / max(1, $restaurant['min_order'])) * 100);
        $remaining = max(0, $restaurant['min_order'] - $subtotal);
        $can_checkout = $subtotal >= $restaurant['min_order'];
      ?>

      <!-- Min order progress -->
      <?php if (!$can_checkout): ?>
        <div class="min-order-bar"><div class="min-order-fill" style="width:<?= $pct ?>%"></div></div>
        <div class="min-order-label">Add ₹<?= number_format($remaining) ?> more to reach min. order</div>
      <?php endif; ?>

      <?php if ($can_checkout): ?>
        <a href="<?= BASE_URL ?>/checkout.php" class="checkout-btn">Proceed to Checkout →</a>
      <?php else: ?>
        <span class="checkout-btn disabled">Minimum ₹<?= number_format($restaurant['min_order']) ?> required</span>
        <?php if ($remaining > 0): ?>
          <div class="min-order-warn">Add ₹<?= number_format($remaining) ?> more to unlock checkout</div>
        <?php endif; ?>
      <?php endif; ?>

      <div class="delivery-info">
        <div class="di-chip">
          <span class="di-val">⏱ <?= $restaurant['delivery_time'] ?></span>
          <span class="di-lbl">min delivery</span>
        </div>
        <div class="di-chip">
          <span class="di-val">₹<?= number_format($restaurant['min_order']) ?></span>
          <span class="di-lbl">min order</span>
        </div>
      </div>
    </div>

  </div>
  <?php endif; ?>
</div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── QTY CONTROLS ────────────────────────────────────────────────
function changeQty(btn, delta) {
  const wrap  = btn.closest('.qty-wrap');
  const input = wrap.querySelector('.qty-val');
  const form  = btn.closest('form');
  let qty = parseInt(input.value) + delta;
  if (qty < 1) qty = 1;
  input.value = qty;
  form.submit();
}
</script>
</body>
</html>
