<?php
session_start();
require_once 'db.php';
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

// Empty cart? redirect
if (empty($cart_items)) { redirect('/cart/cart.php'); }

// Min order not met?
if ($restaurant['min_order'] > 0 && $subtotal < $restaurant['min_order']) {
    redirect('/cart/cart.php');
}

// ── PROMO CODES ────────────────────────────────────────────────
$promo_codes = [
    'KHALEE40' => ['type'=>'percent', 'value'=>40, 'min'=>0],
    'FREERIDE' => ['type'=>'delivery','value'=>30, 'min'=>299],
    'EATCLEAN' => ['type'=>'flat',    'value'=>50, 'min'=>150],
    'NEWUSER'  => ['type'=>'percent', 'value'=>20, 'min'=>0],
];

$DELIVERY  = 30;
$PLATFORM  = 5;
$promo_discount = 0;
$free_delivery  = false;
$applied_promo  = '';

// Restore promo from session
if (isset($_SESSION['promo_code'])) {
    $pc = $_SESSION['promo_code'];
    if (isset($promo_codes[$pc])) {
        $p = $promo_codes[$pc];
        if ($subtotal >= $p['min']) {
            $applied_promo = $pc;
            if ($p['type'] === 'percent')   $promo_discount = round($subtotal * $p['value'] / 100);
            elseif ($p['type'] === 'flat')  $promo_discount = min($p['value'], $subtotal);
            elseif ($p['type'] === 'delivery') $free_delivery = true;
        }
    }
}

$delivery_fee = $free_delivery ? 0 : $DELIVERY;
$total        = max(0, $subtotal - $promo_discount) + $delivery_fee + $PLATFORM;

// ── FETCH USER DETAILS ────────────────────────────────────────
$user = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT * FROM users WHERE id=$user_id LIMIT 1"));

$errors = [];

$isAjax = ($_POST['ajax'] ?? '') === '1';

// ── PLACE ORDER ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'place_order') {
    $address        = clean($conn, $_POST['address']        ?? '');
    $city           = clean($conn, $_POST['city']           ?? '');
    $pincode        = clean($conn, $_POST['pincode']        ?? '');
    $phone          = clean($conn, $_POST['phone']          ?? '');
    $payment_method = clean($conn, $_POST['payment_method'] ?? 'cod');
    $note           = clean($conn, $_POST['note']           ?? '');
    $promo_code     = strtoupper(clean($conn, $_POST['promo_code'] ?? ''));

    // Validation
    if (empty($address))  $errors['address'] = 'Delivery address is required.';
    if (empty($city))     $errors['city']     = 'City is required.';
    if (empty($pincode) || !preg_match('/^[0-9]{6}$/', $pincode))
        $errors['pincode'] = 'Enter a valid 6-digit pincode.';
    if (empty($phone) || !preg_match('/^[0-9]{10}$/', $phone))
        $errors['phone'] = 'Enter a valid 10-digit phone number.';
    if (!in_array($payment_method, ['cod','online']))
        $errors['payment'] = 'Select a payment method.';

    // Recalc promo
    $promo_discount = 0; $free_delivery = false;
    if ($promo_code && isset($promo_codes[$promo_code])) {
        $p = $promo_codes[$promo_code];
        if ($subtotal >= $p['min']) {
            $applied_promo = $promo_code;
            if ($p['type'] === 'percent')     $promo_discount = round($subtotal * $p['value'] / 100);
            elseif ($p['type'] === 'flat')    $promo_discount = min($p['value'], $subtotal);
            elseif ($p['type'] === 'delivery') $free_delivery = true;
        }
    }
    $delivery_fee = $free_delivery ? 0 : $DELIVERY;
    $total        = max(0, $subtotal - $promo_discount) + $delivery_fee + $PLATFORM;
    $full_address = "$address, $city — $pincode";

    if (empty($errors)) {
        // ── INSERT ORDER ──────────────────────────────────────
        mysqli_begin_transaction($conn);
        try {
            mysqli_query($conn,
                "INSERT INTO orders
                 (user_id, restaurant_id, delivery_address, total_amount,
                  delivery_fee, payment_method, payment_status, status, note, placed_at)
                 VALUES
                 ($user_id, {$restaurant['id']}, '$full_address', $total,
                  $delivery_fee, '$payment_method',
                  '".($payment_method==='online'?'paid':'pending')."',
                  'placed', '$note', NOW())");

            $order_id = mysqli_insert_id($conn);

            // ── INSERT ORDER ITEMS ─────────────────────────────
            foreach ($cart_items as $item) {
                $iname = clean($conn, $item['name']);
                $iprice= (float)$item['price'];
                $iqty  = (int)$item['quantity'];
                mysqli_query($conn,
                    "INSERT INTO order_items (order_id, menu_item_id, name, price, quantity)
                     VALUES ($order_id, {$item['menu_item_id']}, '$iname', $iprice, $iqty)");
            }

            // ── CLEAR CART ─────────────────────────────────────
            mysqli_query($conn, "DELETE FROM cart WHERE user_id=$user_id");

            // ── UPDATE USER PHONE ──────────────────────────────
            mysqli_query($conn, "UPDATE users SET phone='$phone' WHERE id=$user_id");

            mysqli_commit($conn);

            // Store promo for next session
            unset($_SESSION['promo_code']);

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'redirect' => BASE_URL . "/order-confirm.php?id=$order_id"
                ]);
                exit();
            }

            redirect("/order-confirm.php?id=$order_id");

        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors['general'] = 'Order failed. Please try again.';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'errors' => $errors]);
                exit();
            }
        }
    } elseif ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'errors' => $errors]);
        exit();
    }
}

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout — KhaleeFood</title>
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
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:200;display:flex;align-items:center;gap:14px;padding:14px 5%;background:rgba(8,6,4,.94);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text);margin-right:auto}
.logo span{color:var(--or)}
.nav-back{display:flex;align-items:center;gap:7px;color:var(--muted);text-decoration:none;font-size:.85rem;transition:color .2s;cursor:none}
.nav-back:hover{color:var(--text)}
.nav-link{color:var(--muted);text-decoration:none;font-size:.85rem;transition:color .2s;cursor:none}
.nav-link:hover{color:var(--text)}

/* STEPS */
.steps{display:flex;align-items:center;justify-content:center;gap:0;padding:24px 5%;border-bottom:1px solid var(--border)}
.step{display:flex;align-items:center;gap:8px;font-size:.82rem}
.step-num{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:var(--fd);font-size:.8rem;font-weight:700;flex-shrink:0}
.step.done .step-num{background:var(--suc);color:#fff}
.step.active .step-num{background:var(--or);color:#fff}
.step.inactive .step-num{background:var(--dk3);color:var(--muted);border:1px solid var(--border)}
.step.done .step-label,.step.active .step-label{color:var(--text)}
.step.inactive .step-label{color:var(--muted)}
.step-connector{width:48px;height:1px;background:var(--border);margin:0 6px;flex-shrink:0}
.step-connector.done{background:var(--suc)}

/* PAGE */
.page{max-width:1050px;margin:0 auto;padding:36px 5%;display:grid;grid-template-columns:1fr 340px;gap:28px;align-items:start}

/* SECTION CARD */
.sec-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;margin-bottom:20px}
.sec-card-header{display:flex;align-items:center;gap:12px;padding:18px 22px;border-bottom:1px solid var(--border)}
.sec-icon{font-size:1.2rem;width:36px;height:36px;border-radius:10px;background:rgba(255,79,0,.1);display:flex;align-items:center;justify-content:center}
.sec-title{font-family:var(--fd);font-size:.95rem;font-weight:700}
.sec-body{padding:22px}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.fg{display:flex;flex-direction:column;gap:7px}
.fg.full{grid-column:1/-1}
.flabel{font-size:.78rem;font-weight:500;color:var(--muted);letter-spacing:.3px}
.flabel .req{color:var(--or)}
.finput,.fselect,.ftextarea{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.9rem;padding:11px 14px;border-radius:10px;outline:none;transition:border-color .2s,box-shadow .2s;width:100%}
.finput:focus,.fselect:focus,.ftextarea:focus{border-color:rgba(255,79,0,.38);box-shadow:0 0 0 3px rgba(255,79,0,.07)}
.finput.err,.fselect.err{border-color:var(--err)}
.finput::placeholder,.ftextarea::placeholder{color:var(--muted)}
.ftextarea{resize:vertical;min-height:70px}
.field-err{font-size:.75rem;color:var(--err);display:flex;align-items:center;gap:4px;margin-top:2px}
.field-err::before{content:'⚠'}

/* PAYMENT OPTIONS */
.pay-options{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.pay-opt{position:relative;cursor:none}
.pay-opt input{position:absolute;opacity:0;width:0;height:0}
.pay-label{display:flex;align-items:center;gap:12px;padding:16px;background:var(--dk2);border:1.5px solid var(--border);border-radius:14px;cursor:none;transition:border-color .2s,background .2s}
.pay-opt input:checked + .pay-label{border-color:var(--or);background:rgba(255,79,0,.06)}
.pay-icon{font-size:1.6rem;flex-shrink:0}
.pay-info{flex:1}
.pay-name{font-size:.9rem;font-weight:500;margin-bottom:3px}
.pay-sub{font-size:.72rem;color:var(--muted)}
.pay-radio{width:16px;height:16px;border-radius:50%;border:2px solid var(--border);flex-shrink:0;transition:border-color .2s;display:flex;align-items:center;justify-content:center}
.pay-opt input:checked + .pay-label .pay-radio{border-color:var(--or)}
.pay-opt input:checked + .pay-label .pay-radio::after{content:'';width:8px;height:8px;border-radius:50%;background:var(--or)}

/* PROMO */
.promo-row{display:flex;gap:8px}
.promo-inp{flex:1;background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.88rem;padding:10px 14px;border-radius:10px;outline:none;text-transform:uppercase;transition:border-color .2s}
.promo-inp:focus{border-color:rgba(255,79,0,.35)}
.promo-inp::placeholder{text-transform:none;color:var(--muted)}
.promo-btn{background:var(--dk3);border:1px solid var(--border);color:var(--text);padding:10px 16px;border-radius:10px;font-family:var(--fb);font-size:.84rem;font-weight:500;cursor:none;transition:background .2s}
.promo-btn:hover{background:var(--dk)}
.promo-applied{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:#4ADE80;padding:10px 14px;border-radius:10px;font-size:.82rem;margin-top:10px;display:flex;align-items:center;justify-content:space-between}
.promo-rm{background:none;border:none;color:#4ADE80;cursor:none;font-size:1rem}
.promo-tags{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
.promo-tag{font-size:.72rem;background:rgba(255,79,0,.07);border:1px solid rgba(255,79,0,.14);color:var(--or2);padding:3px 10px;border-radius:50px;cursor:none;transition:background .2s}
.promo-tag:hover{background:rgba(255,79,0,.15)}

/* ORDER SUMMARY */
.summary-box{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;position:sticky;top:80px}
.sum-header{padding:18px 22px;border-bottom:1px solid var(--border)}
.sum-title{font-family:var(--fd);font-size:.95rem;font-weight:700}
.sum-body{padding:18px 22px}

/* Cart item mini */
.mini-item{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid rgba(255,79,0,.06)}
.mini-item:last-child{border-bottom:none}
.mini-emoji{font-size:1.3rem;width:34px;height:34px;background:var(--dk3);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.mini-emoji img{width:100%;height:100%;object-fit:cover}
.mini-name{flex:1;font-size:.83rem;font-weight:500;line-height:1.3}
.mini-qty{font-size:.75rem;color:var(--muted);margin-top:2px}
.mini-price{font-family:var(--fd);font-size:.85rem;font-weight:700;color:var(--or2);flex-shrink:0}

/* Bill */
.bill-row{display:flex;justify-content:space-between;font-size:.84rem;padding:7px 0;color:var(--muted)}
.bill-row strong{color:var(--text)}
.bill-divider{height:1px;background:var(--border);margin:10px 0}
.bill-total{display:flex;justify-content:space-between;padding:10px 0 0}
.bill-total-label{font-family:var(--fd);font-size:1rem;font-weight:700}
.bill-total-val{font-family:var(--fd);font-size:1.2rem;font-weight:800;color:var(--or2)}
.savings-tag{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:#4ADE80;font-size:.76rem;padding:6px 12px;border-radius:50px;text-align:center;margin-top:12px}

/* PLACE ORDER BUTTON */
.place-btn{display:block;width:100%;background:var(--or);color:#fff;padding:16px;border-radius:14px;font-family:var(--fd);font-size:1.05rem;font-weight:700;letter-spacing:-.3px;text-align:center;border:none;cursor:none;margin-top:16px;transition:background .2s,box-shadow .2s,transform .15s;position:relative;overflow:hidden}
.place-btn:hover{background:var(--or2);box-shadow:0 8px 28px var(--or-glow);transform:translateY(-1px)}
.place-btn:disabled{background:var(--dk3);color:var(--muted);transform:none;box-shadow:none;cursor:not-allowed}
.place-btn-sub{font-size:.72rem;font-weight:400;opacity:.85;display:block;margin-top:3px}
.trust-row{display:flex;justify-content:center;gap:14px;margin-top:14px}
.trust-item{font-size:.72rem;color:var(--muted);display:flex;align-items:center;gap:4px}

/* ALERT */
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:#F87171;padding:13px 18px;border-radius:12px;font-size:.86rem;margin-bottom:20px;display:flex;align-items:center;gap:10px}

/* REVEAL */
.reveal{opacity:0;transform:translateY(18px);transition:opacity .55s,transform .55s}
.reveal.visible{opacity:1;transform:none}

@media(max-width:820px){.page{grid-template-columns:1fr}.summary-box{position:static}.pay-options{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<nav>
  <a href="<?= BASE_URL ?>/cart/cart.php" class="nav-back">
    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
      <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
    </svg>
    Back to cart
  </a>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <a href="<?= BASE_URL ?>/orders.php" class="nav-link">My Orders</a>
</nav>

<!-- STEPS -->
<div class="steps">
  <div class="step done">
    <div class="step-num">✓</div>
    <span class="step-label">Cart</span>
  </div>
  <div class="step-connector done"></div>
  <div class="step active">
    <div class="step-num">2</div>
    <span class="step-label">Checkout</span>
  </div>
  <div class="step-connector"></div>
  <div class="step inactive">
    <div class="step-num">3</div>
    <span class="step-label">Confirmation</span>
  </div>
</div>

<div class="page">

  <!-- ── LEFT: Checkout form ── -->
  <div>
    <div id="ajax-error" class="alert-err" style="display:none"></div>
    <?php if (!empty($errors['general'])): ?>
      <div class="alert-err">❌ <?= htmlspecialchars($errors['general']) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL ?>/checkout.php" id="checkout-form" novalidate>
      <input type="hidden" name="action" value="place_order">
      <input type="hidden" name="ajax" value="1">
      <input type="hidden" name="promo_code" id="promo-code-input" value="<?= htmlspecialchars($applied_promo) ?>">

      <!-- ── DELIVERY ADDRESS ── -->
      <div class="sec-card reveal">
        <div class="sec-card-header">
          <div class="sec-icon">📍</div>
          <div class="sec-title">Delivery address</div>
        </div>
        <div class="sec-body">
          <div class="form-grid">
            <div class="fg full">
              <label class="flabel">Full address <span class="req">*</span></label>
              <input type="text" name="address" class="finput <?= isset($errors['address'])?'err':'' ?>"
                     placeholder="House / flat no., street, area..."
                     value="<?= htmlspecialchars($_POST['address'] ?? $user['address'] ?? '') ?>"
                     autocomplete="street-address">
              <?php if (isset($errors['address'])): ?>
                <span class="field-err"><?= htmlspecialchars($errors['address']) ?></span>
              <?php endif; ?>
            </div>
            <div class="fg">
              <label class="flabel">City <span class="req">*</span></label>
              <input type="text" name="city" class="finput <?= isset($errors['city'])?'err':'' ?>"
                     placeholder="e.g. Anand"
                     value="<?= htmlspecialchars($_POST['city'] ?? 'Anand') ?>"
                     autocomplete="address-level2">
              <?php if (isset($errors['city'])): ?>
                <span class="field-err"><?= htmlspecialchars($errors['city']) ?></span>
              <?php endif; ?>
            </div>
            <div class="fg">
              <label class="flabel">Pincode <span class="req">*</span></label>
              <input type="text" name="pincode" class="finput <?= isset($errors['pincode'])?'err':'' ?>"
                     placeholder="6-digit pincode"
                     value="<?= htmlspecialchars($_POST['pincode'] ?? '') ?>"
                     maxlength="6" autocomplete="postal-code">
              <?php if (isset($errors['pincode'])): ?>
                <span class="field-err"><?= htmlspecialchars($errors['pincode']) ?></span>
              <?php endif; ?>
            </div>
            <div class="fg">
              <label class="flabel">Phone number <span class="req">*</span></label>
              <input type="tel" name="phone" class="finput <?= isset($errors['phone'])?'err':'' ?>"
                     placeholder="10-digit mobile number"
                     value="<?= htmlspecialchars($_POST['phone'] ?? $user['phone'] ?? '') ?>"
                     maxlength="10" autocomplete="tel">
              <?php if (isset($errors['phone'])): ?>
                <span class="field-err"><?= htmlspecialchars($errors['phone']) ?></span>
              <?php endif; ?>
            </div>
            <div class="fg full">
              <label class="flabel">Delivery instructions <span style="color:var(--muted)">(optional)</span></label>
              <textarea name="note" class="ftextarea"
                        placeholder="e.g. Ring bell, leave at door, no spice..."><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
            </div>
          </div>
        </div>
      </div>

      <!-- ── PAYMENT METHOD ── -->
      <div class="sec-card reveal">
        <div class="sec-card-header">
          <div class="sec-icon">💳</div>
          <div class="sec-title">Payment method</div>
        </div>
        <div class="sec-body">
          <div class="pay-options">
            <label class="pay-opt">
              <input type="radio" name="payment_method" value="cod"
                     <?= ($_POST['payment_method'] ?? 'cod') === 'cod' ? 'checked' : '' ?>
                     onchange="updatePayDisplay(this.value)">
              <div class="pay-label">
                <span class="pay-icon">💵</span>
                <div class="pay-info">
                  <div class="pay-name">Cash on delivery</div>
                  <div class="pay-sub">Pay when your food arrives</div>
                </div>
                <div class="pay-radio"></div>
              </div>
            </label>
            <label class="pay-opt">
              <input type="radio" name="payment_method" value="online"
                     <?= ($_POST['payment_method'] ?? '') === 'online' ? 'checked' : '' ?>
                     onchange="updatePayDisplay(this.value)">
              <div class="pay-label">
                <span class="pay-icon">📱</span>
                <div class="pay-info">
                  <div class="pay-name">Online payment</div>
                  <div class="pay-sub">UPI / card / net banking</div>
                </div>
                <div class="pay-radio"></div>
              </div>
            </label>
          </div>
          <!-- UPI mock (shown for online) -->
          <div id="upi-section" style="margin-top:16px;display:<?= ($_POST['payment_method'] ?? '') === 'online' ? 'block' : 'none' ?>">
            <div style="background:var(--dk2);border:1px solid var(--border);border-radius:12px;padding:16px">
              <div style="font-size:.82rem;color:var(--muted);margin-bottom:12px">Enter UPI ID or scan QR code</div>
              <input type="text" name="upi_id" class="finput" placeholder="yourname@upi" style="margin-bottom:10px">
              <div style="display:flex;align-items:center;gap:10px;margin-top:6px">
                <div style="flex:1;height:1px;background:var(--border)"></div>
                <span style="font-size:.75rem;color:var(--muted)">or pay with</span>
                <div style="flex:1;height:1px;background:var(--border)"></div>
              </div>
              <div style="display:flex;gap:10px;margin-top:12px;justify-content:center">
                <?php foreach(['GPay','PhonePe','Paytm'] as $app): ?>
                  <button type="button" style="background:var(--dk3);border:1px solid var(--border);color:var(--text);padding:8px 16px;border-radius:8px;font-size:.78rem;cursor:none;transition:border-color .2s"
                          onmouseover="this.style.borderColor='rgba(255,79,0,.3)'"
                          onmouseout="this.style.borderColor='var(--border)'">
                    <?= $app ?>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── PROMO CODE ── -->
      <div class="sec-card reveal">
        <div class="sec-card-header">
          <div class="sec-icon">🎟️</div>
          <div class="sec-title">Promo code</div>
        </div>
        <div class="sec-body">
          <div class="promo-row">
            <input type="text" id="promo-display" class="promo-inp"
                   placeholder="Enter promo code"
                   value="<?= htmlspecialchars($applied_promo) ?>"
                   maxlength="12">
            <button type="button" class="promo-btn" onclick="applyPromo()">Apply</button>
          </div>
          <div class="promo-tags">
            <?php foreach (array_keys($promo_codes) as $c): ?>
              <button type="button" class="promo-tag" onclick="fillPromo('<?= $c ?>')"><?= $c ?></button>
            <?php endforeach; ?>
          </div>
          <?php if ($applied_promo): ?>
          <div class="promo-applied" id="promo-applied-box">
            <span>✅ Code <strong><?= $applied_promo ?></strong> applied!</span>
            <button type="button" class="promo-rm" onclick="removePromo()">×</button>
          </div>
          <?php else: ?>
          <div class="promo-applied" id="promo-applied-box" style="display:none">
            <span id="promo-applied-text">✅ Code applied!</span>
            <button type="button" class="promo-rm" onclick="removePromo()">×</button>
          </div>
          <?php endif; ?>
        </div>
      </div>

    </form><!-- end form (submit button is outside in summary) -->
  </div>

  <!-- ── RIGHT: Order summary ── -->
  <div>
    <div class="summary-box reveal">
      <div class="sum-header">
        <div class="sum-title">Order summary</div>
      </div>
      <div class="sum-body">

        <!-- Restaurant -->
        <div style="display:flex;align-items:center;gap:10px;padding-bottom:14px;border-bottom:1px solid var(--border);margin-bottom:14px">
          <div style="font-size:1.4rem"><?= $food_emojis[crc32($restaurant['name']) % count($food_emojis)] ?></div>
          <div>
            <div style="font-family:var(--fd);font-size:.9rem;font-weight:700"><?= htmlspecialchars($restaurant['name']) ?></div>
            <div style="font-size:.74rem;color:var(--muted)">⏱ <?= $restaurant['delivery_time'] ?> min delivery</div>
          </div>
        </div>

        <!-- Items -->
        <?php foreach ($cart_items as $item):
          $emoji = $food_emojis[crc32($item['name']) % count($food_emojis)];
        ?>
          <div class="mini-item">
            <div class="mini-emoji">
              <?php if ($item['image']): ?>
                <img src="<?= BASE_URL ?>/uploads/food/<?= htmlspecialchars($item['image']) ?>" alt=""
                     onerror="this.style.display='none'">
              <?php else: ?>
                <?= $emoji ?>
              <?php endif; ?>
            </div>
            <div class="mini-name">
              <?= htmlspecialchars($item['name']) ?>
              <div class="mini-qty">× <?= $item['quantity'] ?></div>
            </div>
            <div class="mini-price">₹<?= number_format($item['price'] * $item['quantity'], 0) ?></div>
          </div>
        <?php endforeach; ?>

        <!-- Bill -->
        <div style="margin-top:14px">
          <div class="bill-row"><span>Item total</span><strong>₹<?= number_format($subtotal,0) ?></strong></div>
          <?php if ($promo_discount > 0): ?>
            <div class="bill-row" id="discount-row" style="color:var(--suc)">
              <span>Promo discount</span><strong style="color:var(--suc)">−₹<?= number_format($promo_discount,0) ?></strong>
            </div>
          <?php else: ?>
            <div class="bill-row" id="discount-row" style="display:none">
              <span>Promo discount</span><strong id="discount-val" style="color:var(--suc)">−₹0</strong>
            </div>
          <?php endif; ?>
          <div class="bill-row">
            <span>Delivery fee</span>
            <strong id="delivery-val"><?= $free_delivery ? '₹0 FREE' : '₹'.$DELIVERY ?></strong>
          </div>
          <div class="bill-row"><span>Platform fee</span><strong>₹<?= $PLATFORM ?></strong></div>
          <div class="bill-divider"></div>
          <div class="bill-total">
            <span class="bill-total-label">Total</span>
            <span class="bill-total-val" id="grand-total">₹<?= number_format($total,0) ?></span>
          </div>
          <?php
            $savings = $promo_discount + ($free_delivery ? $DELIVERY : 0);
            if ($savings > 0):
          ?>
            <div class="savings-tag" id="savings-tag">🎉 You save ₹<?= number_format($savings,0) ?> on this order!</div>
          <?php else: ?>
            <div class="savings-tag" id="savings-tag" style="display:none"></div>
          <?php endif; ?>
        </div>

        <!-- Place order button (submits the form above) -->
        <button type="submit" form="checkout-form" class="place-btn" id="place-btn"
                onclick="handlePlaceOrder(event)">
          Place order
          <span class="place-btn-sub" id="pay-method-label">Pay ₹<?= number_format($total,0) ?> on delivery</span>
        </button>

        <div class="trust-row">
          <span class="trust-item">🔒 100% secure</span>
          <span class="trust-item">✅ Easy refunds</span>
        </div>
      </div>
    </div>
  </div>

</div><!-- end .page -->

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── SCROLL REVEAL ────────────────────────────────────────────────
const ro=new IntersectionObserver(entries=>{
  entries.forEach((e,i)=>{if(e.isIntersecting){setTimeout(()=>e.target.classList.add('visible'),i*60);ro.unobserve(e.target);}});
},{threshold:0.06});
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

// ── STATE ────────────────────────────────────────────────────────
let subtotal = <?= $subtotal ?>;
let promoDiscount = <?= $promo_discount ?>;
let freeDelivery  = <?= $free_delivery ? 'true' : 'false' ?>;
const DELIVERY = <?= $DELIVERY ?>;
const PLATFORM = <?= $PLATFORM ?>;

const promoCodes = <?= json_encode($promo_codes) ?>;

// ── PROMO ────────────────────────────────────────────────────────
function fillPromo(code){ document.getElementById('promo-display').value=code; applyPromo(); }

function applyPromo(){
  const code=document.getElementById('promo-display').value.trim().toUpperCase();
  if(!code){ alert('Enter a promo code first.'); return; }
  if(!promoCodes[code]){ alert('Invalid promo code.'); return; }
  const p=promoCodes[code];
  if(p.min>0&&subtotal<p.min){ alert('Minimum order ₹'+p.min+' required for this code.'); return; }

  promoDiscount=0; freeDelivery=false;
  if(p.type==='percent')    promoDiscount=Math.round(subtotal*p.value/100);
  else if(p.type==='flat')  promoDiscount=Math.min(p.value,subtotal);
  else if(p.type==='delivery') freeDelivery=true;

  document.getElementById('promo-code-input').value=code;
  document.getElementById('promo-applied-text').textContent='✅ Code '+code+' applied!';
  document.getElementById('promo-applied-box').style.display='flex';
  recalc();
}

function removePromo(){
  promoDiscount=0; freeDelivery=false;
  document.getElementById('promo-code-input').value='';
  document.getElementById('promo-display').value='';
  document.getElementById('promo-applied-box').style.display='none';
  recalc();
}

// ── RECALC ───────────────────────────────────────────────────────
function recalc(){
  const delivery=freeDelivery?0:DELIVERY;
  const total=Math.max(0,subtotal-promoDiscount)+delivery+PLATFORM;
  const savings=promoDiscount+(freeDelivery?DELIVERY:0);
  const fmt=n=>'₹'+Math.round(n).toLocaleString('en-IN');

  document.getElementById('grand-total').textContent=fmt(total);
  document.getElementById('delivery-val').textContent=freeDelivery?'₹0 FREE':fmt(DELIVERY);
  document.getElementById('delivery-val').style.color=freeDelivery?'var(--suc)':'';

  const discRow=document.getElementById('discount-row');
  const discVal=document.getElementById('discount-val');
  discRow.style.display=promoDiscount>0?'flex':'none';
  if(discVal) discVal.textContent='−'+fmt(promoDiscount);

  const pill=document.getElementById('savings-tag');
  pill.style.display=savings>0?'block':'none';
  pill.textContent='🎉 You save '+fmt(savings)+' on this order!';

  // Update pay button sub-label
  updatePayDisplay(document.querySelector('input[name="payment_method"]:checked')?.value||'cod');
  document.getElementById('place-btn').querySelector('.place-btn-sub').textContent=
    (document.querySelector('input[name="payment_method"]:checked')?.value==='online'?'Pay ':'Pay on delivery ') + fmt(total);
}

// ── PAYMENT DISPLAY ──────────────────────────────────────────────
function updatePayDisplay(val){
  document.getElementById('upi-section').style.display=val==='online'?'block':'none';
  const delivery=freeDelivery?0:DELIVERY;
  const total=Math.max(0,subtotal-promoDiscount)+delivery+PLATFORM;
  const sub=document.querySelector('.place-btn-sub');
  if(sub) sub.textContent=(val==='online'?'Pay ':'Pay ₹'+Math.round(total).toLocaleString('en-IN')+' on delivery');
}

// ── PLACE ORDER ──────────────────────────────────────────────────
async function handlePlaceOrder(e){
  e.preventDefault();
  const btn=document.getElementById('place-btn');
  const form=document.getElementById('checkout-form');
  const errorBox=document.getElementById('ajax-error');

  btn.disabled=true;
  btn.innerHTML='Placing order...';
  errorBox.style.display='none';
  errorBox.textContent='';

  const addr=document.querySelector('[name="address"]').value.trim();
  const city=document.querySelector('[name="city"]').value.trim();
  const pin=document.querySelector('[name="pincode"]').value.trim();
  const ph=document.querySelector('[name="phone"]').value.trim();

  if(!addr||!city||!/^[0-9]{6}$/.test(pin)||!/^[0-9]{10}$/.test(ph)){
    btn.disabled=false;
    btn.innerHTML='Place order<span class="place-btn-sub">Please fill all required fields</span>';
    setTimeout(()=>{ btn.innerHTML='Place order<span class="place-btn-sub">Try again</span>'; },2000);
    return;
  }

  const payload=new FormData(form);

  try {
    const endpoint = form.getAttribute('action') || '<?= BASE_URL ?>/checkout.php';
    const response = await fetch(endpoint, {
      method: 'POST',
      body: payload
    });

    let result;
    try {
      result = await response.json();
    } catch (parseError) {
      const text = await response.text();
      throw new Error('Invalid server response (' + response.status + '): ' + text);
    }

    if (!response.ok || !result.success) {
      const message = result.errors?.general || result.message || 'Unable to place your order. Please try again.';
      errorBox.textContent = '❌ ' + message;
      errorBox.style.display = 'flex';
      btn.disabled = false;
      btn.innerHTML = 'Place order<span class="place-btn-sub">Try again</span>';
      return;
    }

    window.location.href = result.redirect;
  } catch (error) {
    console.error('Error placing order:', error);
    errorBox.textContent = '❌ ' + (error.message || 'Network error. Please refresh and try again.');
    errorBox.style.display = 'flex';
    btn.disabled = false;
    btn.innerHTML = 'Place order<span class="place-btn-sub">Try again</span>';
  }
}

// Initial recalc
recalc();
</script>
</body>
</html>
