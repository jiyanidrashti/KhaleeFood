<?php
session_start();
require_once __DIR__ . '/db.php';

// ── GET RESTAURANT ────────────────────────────────────────────
$rest_id = (int)($_GET['id'] ?? 0);
if (!$rest_id) { redirect('/index.php'); }

$rest = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT r.*, c.name AS cuisine_name
     FROM restaurants r
     LEFT JOIN cuisines c ON r.cuisine_id = c.id
     WHERE r.id = $rest_id AND r.status = 'approved'
     LIMIT 1"));

if (!$rest) { redirect('/index.php'); }

// ── MENU CATEGORIES + ITEMS ───────────────────────────────────
$cats_res = mysqli_query($conn,
    "SELECT * FROM menu_categories
     WHERE restaurant_id = $rest_id
     ORDER BY display_order ASC, name ASC");

$categories = [];
while ($cat = mysqli_fetch_assoc($cats_res)) {
    $items_res = mysqli_query($conn,
        "SELECT * FROM menu_items
         WHERE restaurant_id = $rest_id
           AND category_id = {$cat['id']}
           AND is_available = 1
         ORDER BY name ASC");
    $items = [];
    while ($item = mysqli_fetch_assoc($items_res)) $items[] = $item;
    if ($items) $categories[] = ['cat' => $cat, 'items' => $items];
}

// Uncategorised items
$uncat_res = mysqli_query($conn,
    "SELECT * FROM menu_items
     WHERE restaurant_id = $rest_id
       AND (category_id IS NULL OR category_id NOT IN
           (SELECT id FROM menu_categories WHERE restaurant_id = $rest_id))
       AND is_available = 1
     ORDER BY name ASC");
$uncat_items = [];
while ($it = mysqli_fetch_assoc($uncat_res)) $uncat_items[] = $it;
if ($uncat_items) {
    array_unshift($categories, ['cat'=>['id'=>0,'name'=>'All Items'],'items'=>$uncat_items]);
}

// ── REVIEWS ───────────────────────────────────────────────────
$reviews_res = mysqli_query($conn,
    "SELECT rv.*, u.name AS user_name
     FROM reviews rv
     JOIN users u ON rv.user_id = u.id
     WHERE rv.restaurant_id = $rest_id
     ORDER BY rv.created_at DESC
     LIMIT 5");

// ── CART (session-based for display) ─────────────────────────
$cart_items  = [];
$cart_total  = 0;
$cart_count  = 0;
$cart_rest_id = null;

if (isset($_SESSION['user_id'])) {
    $cres = mysqli_query($conn,
        "SELECT c.*, mi.name, mi.price, mi.image, mi.is_veg
         FROM cart c
         JOIN menu_items mi ON c.menu_item_id = mi.id
         WHERE c.user_id = {$_SESSION['user_id']}");
    while ($ci = mysqli_fetch_assoc($cres)) {
        $cart_items[]  = $ci;
        $cart_total   += $ci['price'] * $ci['quantity'];
        $cart_count   += $ci['quantity'];
        $cart_rest_id  = $ci['restaurant_id'];
    }
}

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
$rating = (float)$rest['avg_rating'];
$stars  = str_repeat('★', floor($rating)) . str_repeat('☆', 5 - floor($rating));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($rest['name']) ?> — KhaleeFood</title>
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
body{background:var(--dk);color:var(--text);font-family:var(--fb);overflow-x:hidden;cursor:none}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:300;display:flex;align-items:center;gap:16px;padding:14px 5%;background:rgba(8,6,4,.94);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.nav-back{display:flex;align-items:center;gap:8px;color:var(--muted);text-decoration:none;font-size:.86rem;transition:color .2s;cursor:none}
.nav-back:hover{color:var(--text)}
.nav-link{color:var(--muted);text-decoration:none;font-size:.85rem;transition:color .2s;cursor:none}
.nav-link:hover{color:var(--text)}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text);margin-right:auto}
.logo span{color:var(--or)}
.nav-cart-btn{display:flex;align-items:center;gap:8px;background:var(--or);color:#fff;padding:9px 20px;border-radius:50px;font-size:.85rem;font-weight:500;text-decoration:none;border:none;cursor:none;transition:background .2s,box-shadow .2s;position:relative}
.nav-cart-btn:hover{background:var(--or2);box-shadow:0 0 18px var(--or-glow)}
.nav-badge{background:#fff;color:var(--or);font-size:.65rem;font-weight:700;width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center}

/* HERO BANNER */
.rest-hero{position:relative;height:300px;overflow:hidden;background:var(--dk2)}
.rest-hero-bg{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:10rem;background:linear-gradient(135deg,var(--dk2),var(--dk3))}
.rest-hero-img{width:100%;height:100%;object-fit:cover}
.rest-hero-overlay{position:absolute;inset:0;background:linear-gradient(to top,rgba(8,6,4,.95) 0%,rgba(8,6,4,.5) 50%,transparent 100%)}
.rest-hero-content{position:absolute;bottom:0;left:0;right:0;padding:28px 5%}
.rest-open-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:50px;font-size:.72rem;font-weight:500;margin-bottom:12px}
.open{background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.3);color:#4ADE80}
.closed{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.25);color:#F87171}
.open::before,.closed::before{content:'';width:6px;height:6px;border-radius:50%}
.open::before{background:#4ADE80;animation:pulse 1.5s infinite}
.closed::before{background:#F87171}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
.rest-name-hero{font-family:var(--fd);font-size:clamp(1.8rem,4vw,3rem);font-weight:800;letter-spacing:-1.5px;margin-bottom:10px}
.rest-meta-hero{display:flex;gap:16px;flex-wrap:wrap;align-items:center}
.meta-chip{display:flex;align-items:center;gap:5px;font-size:.82rem;color:var(--muted)}
.meta-chip strong{color:var(--text)}
.rating-stars{color:#FFB300;letter-spacing:1px}

/* LAYOUT */
.page-layout{display:grid;grid-template-columns:220px 1fr 300px;gap:0;min-height:60vh;align-items:start;max-width:1400px;margin:0 auto;padding:0 5%}

/* LEFT: Category nav */
.cat-nav{position:sticky;top:65px;padding:28px 0;display:flex;flex-direction:column;gap:4px}
.cat-nav-title{font-size:.72rem;font-weight:600;color:var(--muted);letter-spacing:1px;text-transform:uppercase;margin-bottom:12px;padding-left:12px}
.cat-link{display:flex;align-items:center;justify-content:space-between;padding:9px 12px;border-radius:10px;font-size:.86rem;color:var(--muted);text-decoration:none;transition:background .2s,color .2s;cursor:none;border:1px solid transparent}
.cat-link:hover{background:var(--dk2);color:var(--text);border-color:var(--border)}
.cat-link.active{background:rgba(255,79,0,.1);color:var(--or2);border-color:rgba(255,79,0,.2)}
.cat-count{font-size:.72rem;background:var(--dk3);padding:2px 7px;border-radius:50px;color:var(--muted)}
.cat-link.active .cat-count{background:rgba(255,79,0,.2);color:var(--or2)}

/* VEG FILTER */
.veg-filter{display:flex;align-items:center;gap:8px;padding:10px 12px;background:var(--dk2);border:1px solid var(--border);border-radius:10px;margin-bottom:16px;cursor:none}
.veg-filter input{accent-color:var(--suc);width:15px;height:15px;cursor:none}
.veg-filter label{font-size:.82rem;color:var(--muted);cursor:none}

/* SEARCH BAR (inline) */
.menu-search{display:flex;align-items:center;gap:10px;background:var(--dk2);border:1px solid var(--border);border-radius:10px;padding:10px 14px;margin-bottom:16px;transition:border-color .2s}
.menu-search:focus-within{border-color:rgba(255,79,0,.3)}
.menu-search svg{color:var(--muted);flex-shrink:0}
.menu-search input{background:none;border:none;outline:none;color:var(--text);font-family:var(--fb);font-size:.88rem;width:100%}
.menu-search input::placeholder{color:var(--muted)}

/* CENTER: Menu */
.menu-content{padding:28px 24px;border-left:1px solid var(--border);border-right:1px solid var(--border)}
.menu-section{margin-bottom:48px;scroll-margin-top:80px}
.menu-section-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid var(--border)}
.menu-section-title{font-family:var(--fd);font-size:1.2rem;font-weight:700;letter-spacing:-.4px}
.menu-section-count{font-size:.78rem;color:var(--muted);background:var(--dk2);padding:3px 10px;border-radius:50px;border:1px solid var(--border)}

/* ITEM CARD */
.item-card{display:flex;gap:0;background:var(--card);border:1px solid var(--border);border-radius:16px;overflow:hidden;margin-bottom:14px;transition:border-color .3s,transform .25s,box-shadow .3s;position:relative}
.item-card:hover{border-color:rgba(255,79,0,.2);transform:translateY(-2px);box-shadow:0 12px 32px rgba(0,0,0,.35)}
.item-card.hidden-item{display:none}
.item-left{flex:1;padding:18px 20px;display:flex;flex-direction:column;gap:6px}
.item-veg-row{display:flex;align-items:center;gap:7px}
.veg-square{width:14px;height:14px;border-radius:3px;border:1.5px solid;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.veg-square.veg{border-color:var(--suc)}
.veg-square.veg::after{content:'';width:6px;height:6px;border-radius:50%;background:var(--suc)}
.veg-square.nonveg{border-color:var(--err)}
.veg-square.nonveg::after{content:'';width:6px;height:6px;border-radius:50%;background:var(--err)}
.item-type-label{font-size:.72rem;color:var(--muted)}
.item-name{font-family:var(--fd);font-size:1rem;font-weight:700;letter-spacing:-.3px;line-height:1.3}
.item-desc{font-size:.8rem;color:var(--muted);line-height:1.6;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.item-bottom{display:flex;align-items:center;justify-content:space-between;margin-top:auto;padding-top:12px}
.item-price{font-family:var(--fd);font-size:1.05rem;font-weight:700;color:var(--text)}
.item-price sup{font-size:.65rem;font-weight:500;color:var(--muted);margin-right:1px}

/* ADD BUTTON */
.add-btn-wrap{position:relative}
.add-btn{background:transparent;border:1.5px solid rgba(255,79,0,.4);color:var(--or2);padding:8px 22px;border-radius:8px;font-family:var(--fd);font-size:.88rem;font-weight:700;cursor:none;transition:background .2s,border-color .2s,transform .15s;white-space:nowrap;letter-spacing:.3px}
.add-btn:hover{background:rgba(255,79,0,.1);border-color:var(--or)}
.qty-control{display:none;align-items:center;gap:0;background:var(--or);border-radius:8px;overflow:hidden}
.qty-control.show{display:flex}
.qty-btn{background:none;border:none;color:#fff;width:32px;height:36px;font-size:1.1rem;cursor:none;transition:background .15s;display:flex;align-items:center;justify-content:center}
.qty-btn:hover{background:rgba(255,255,255,.15)}
.qty-num{color:#fff;font-family:var(--fd);font-size:.9rem;font-weight:700;min-width:24px;text-align:center;line-height:36px}

/* ITEM IMAGE */
.item-right{width:130px;flex-shrink:0;position:relative;overflow:hidden;background:var(--dk3)}
.item-img-el{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.item-card:hover .item-img-el{transform:scale(1.06)}
.item-emoji{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:3.5rem}
.bestseller-tag{position:absolute;top:8px;left:0;background:linear-gradient(90deg,#FF4F00,#FF7A3D);color:#fff;font-size:.65rem;font-weight:600;padding:3px 10px;letter-spacing:.4px}

/* RIGHT: Sticky Cart Sidebar */
.cart-sidebar{position:sticky;top:65px;padding:28px 0 28px 24px;max-height:calc(100vh - 80px);display:flex;flex-direction:column}
.cart-box{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;display:flex;flex-direction:column;max-height:100%}
.cart-header{padding:18px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.cart-title{font-family:var(--fd);font-size:1rem;font-weight:700}
.cart-rest-name{font-size:.75rem;color:var(--muted);margin-top:2px}
.cart-body{flex:1;overflow-y:auto;padding:14px 20px;scrollbar-width:thin;scrollbar-color:var(--border) transparent}
.cart-body::-webkit-scrollbar{width:3px}
.cart-body::-webkit-scrollbar-thumb{background:var(--border);border-radius:2px}

/* Cart empty state */
.cart-empty{padding:32px 20px;text-align:center}
.cart-empty-icon{font-size:3rem;margin-bottom:12px;opacity:.5}
.cart-empty-text{font-size:.85rem;color:var(--muted);line-height:1.6}

/* Cart items */
.cart-item{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-bottom:1px solid var(--border)}
.cart-item:last-child{border-bottom:none}
.cart-item-veg{flex-shrink:0;margin-top:3px}
.cart-item-info{flex:1;min-width:0}
.cart-item-name{font-size:.86rem;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cart-item-price{font-size:.78rem;color:var(--muted);margin-top:2px}
.cart-item-qty{display:flex;align-items:center;gap:0;background:var(--dk2);border:1px solid var(--border);border-radius:7px;overflow:hidden;flex-shrink:0}
.cq-btn{background:none;border:none;color:var(--text);width:28px;height:28px;font-size:1rem;cursor:none;transition:background .15s;display:flex;align-items:center;justify-content:center}
.cq-btn:hover{background:var(--dk3)}
.cq-num{font-size:.84rem;font-weight:600;min-width:20px;text-align:center}

/* Cart footer */
.cart-footer{padding:16px 20px;border-top:1px solid var(--border);background:var(--dk2)}
.cart-row{display:flex;justify-content:space-between;font-size:.84rem;color:var(--muted);margin-bottom:8px}
.cart-row.total{font-size:1rem;font-weight:500;color:var(--text);margin-top:12px;padding-top:12px;border-top:1px solid var(--border);margin-bottom:0}
.checkout-btn{display:block;background:var(--or);color:#fff;text-align:center;padding:13px;border-radius:12px;font-family:var(--fb);font-size:.92rem;font-weight:500;text-decoration:none;margin-top:14px;transition:background .2s,box-shadow .2s;cursor:none;border:none;width:100%}
.checkout-btn:hover{background:var(--or2);box-shadow:0 8px 24px var(--or-glow)}
.checkout-btn:disabled{background:var(--dk3);color:var(--muted);cursor:not-allowed;box-shadow:none}

/* CONFLICT MODAL */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:400;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;backdrop-filter:blur(4px)}
.modal-bg.show{opacity:1;pointer-events:auto}
.modal{background:var(--dk2);border:1px solid var(--border);border-radius:20px;padding:32px;max-width:380px;width:90%;transform:scale(.95);transition:transform .3s}
.modal-bg.show .modal{transform:scale(1)}
.modal-icon{font-size:2.5rem;margin-bottom:16px;text-align:center}
.modal-title{font-family:var(--fd);font-size:1.2rem;font-weight:700;text-align:center;margin-bottom:8px}
.modal-desc{font-size:.86rem;color:var(--muted);text-align:center;line-height:1.6;margin-bottom:24px}
.modal-btns{display:flex;gap:10px}
.modal-btn{flex:1;padding:12px;border-radius:12px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;border:none;transition:background .2s}
.modal-btn.cancel{background:var(--dk3);color:var(--text)}
.modal-btn.cancel:hover{background:var(--dk)}
.modal-btn.confirm{background:var(--or);color:#fff}
.modal-btn.confirm:hover{background:var(--or2)}

/* REVIEWS */
.reviews-section{padding:40px 5%;border-top:1px solid var(--border);max-width:1400px;margin:0 auto}
.review-card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;margin-bottom:14px}
.review-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px}
.reviewer-name{font-size:.9rem;font-weight:500}
.review-date{font-size:.75rem;color:var(--muted)}
.review-stars{color:#FFB300;font-size:.9rem;margin-bottom:8px}
.review-text{font-size:.84rem;color:var(--muted);line-height:1.7}
.no-reviews{text-align:center;padding:32px;color:var(--muted);font-size:.9rem}

/* TOAST */
#toast{position:fixed;bottom:24px;right:24px;z-index:500;display:flex;flex-direction:column-reverse;gap:8px;pointer-events:none}
.toast-item{background:var(--dk2);border:1px solid rgba(255,79,0,.25);padding:11px 16px;border-radius:12px;font-size:.83rem;color:var(--text);display:flex;align-items:center;gap:9px;box-shadow:0 8px 24px rgba(0,0,0,.4);transform:translateX(110%);transition:transform .35s cubic-bezier(.23,1,.32,1);pointer-events:auto}
.toast-item.show{transform:none}

/* REVEAL */
.reveal{opacity:0;transform:translateY(20px);transition:opacity .55s cubic-bezier(.23,1,.32,1),transform .55s cubic-bezier(.23,1,.32,1)}
.reveal.visible{opacity:1;transform:none}

@media(max-width:1100px){.page-layout{grid-template-columns:1fr;}.cat-nav,.cart-sidebar{display:none}}
@media(max-width:768px){.rest-hero{height:220px}.rest-name-hero{font-size:1.6rem}.menu-content{padding:20px 0;border:none}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- NAV -->
<nav>
  <a href="<?= BASE_URL ?>/index.php" class="nav-back">
    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
      <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
    </svg>
    Back
  </a>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <?php if (isset($_SESSION['user_id'])): ?>
    <a href="<?= BASE_URL ?>/orders.php" class="nav-link">My Orders</a>
    <a href="<?= BASE_URL ?>/cart/cart.php" class="nav-cart-btn">
      🛒 Cart
      <span class="nav-badge" id="nav-cart-badge"><?= $cart_count ?></span>
    </a>
  <?php else: ?>
    <a href="<?= BASE_URL ?>/login.php" class="nav-cart-btn">Sign in to order</a>
  <?php endif; ?>
</nav>

<!-- HERO BANNER -->
<div class="rest-hero">
  <?php if (!empty($rest['image'])): ?>
    <img class="rest-hero-img"
         src="<?= BASE_URL ?>/uploads/restaurants/<?= htmlspecialchars($rest['image']) ?>"
         alt="<?= htmlspecialchars($rest['name']) ?>"
         onerror="this.style.display='none';document.querySelector('.rest-hero-bg').style.display='flex'">
    <div class="rest-hero-bg" style="display:none">🍽️</div>
  <?php else: ?>
    <div class="rest-hero-bg">
      <?= $food_emojis[crc32($rest['name']) % count($food_emojis)] ?>
    </div>
  <?php endif; ?>
  <div class="rest-hero-overlay"></div>
  <div class="rest-hero-content">
    <div class="rest-open-badge <?= $rest['is_open'] ? 'open' : 'closed' ?>">
      <?= $rest['is_open'] ? 'Open now' : 'Currently closed' ?>
    </div>
    <h1 class="rest-name-hero"><?= htmlspecialchars($rest['name']) ?></h1>
    <div class="rest-meta-hero">
      <?php if ($rating > 0): ?>
      <div class="meta-chip">
        <span class="rating-stars"><?= str_repeat('★', (int)$rating) ?></span>
        <strong><?= number_format($rating,1) ?></strong>
        <span>(<?= $rest['total_ratings'] ?> ratings)</span>
      </div>
      <?php endif; ?>
      <div class="meta-chip">⏱ <strong><?= (int)$rest['delivery_time'] ?> min</strong> delivery</div>
      <?php if ($rest['cuisine_name']): ?>
      <div class="meta-chip">🍽 <?= htmlspecialchars($rest['cuisine_name']) ?></div>
      <?php endif; ?>
      <?php if ($rest['min_order'] > 0): ?>
      <div class="meta-chip">🛒 Min ₹<?= number_format($rest['min_order'],0) ?></div>
      <?php endif; ?>
      <?php if ($rest['city']): ?>
      <div class="meta-chip">📍 <?= htmlspecialchars($rest['city']) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- PAGE LAYOUT: Left nav | Menu | Cart -->
<div class="page-layout">

  <!-- ── LEFT: Category Navigation ── -->
  <aside class="cat-nav reveal">
    <div class="cat-nav-title">Menu</div>
    <!-- Veg filter -->
    <div class="veg-filter">
      <input type="checkbox" id="veg-only" onchange="filterVeg(this.checked)">
      <label for="veg-only">🟢 Veg only</label>
    </div>
    <!-- Search within menu -->
    <div class="menu-search">
      <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="m21 21-4.35-4.35"/>
      </svg>
      <input type="text" placeholder="Search menu..." oninput="searchMenu(this.value)">
    </div>
    <?php foreach ($categories as $ci => $group): ?>
      <a href="#cat-<?= $group['cat']['id'] ?>" class="cat-link <?= $ci===0?'active':'' ?>"
         onclick="setActiveCat(this)"
         data-cat="cat-<?= $group['cat']['id'] ?>">
        <?= htmlspecialchars($group['cat']['name']) ?>
        <span class="cat-count"><?= count($group['items']) ?></span>
      </a>
    <?php endforeach; ?>
  </aside>

  <!-- ── CENTER: Menu Items ── -->
  <main class="menu-content">
    <?php if (empty($categories)): ?>
      <div style="text-align:center;padding:60px 20px">
        <div style="font-size:3rem;margin-bottom:16px">🍽️</div>
        <div style="font-family:var(--fd);font-size:1.2rem;font-weight:700;margin-bottom:8px">Menu coming soon</div>
        <div style="color:var(--muted);font-size:.9rem">This restaurant hasn't added their menu yet.</div>
      </div>
    <?php endif; ?>

    <?php foreach ($categories as $ci => $group):
      $cat = $group['cat'];
    ?>
      <div class="menu-section reveal" id="cat-<?= $cat['id'] ?>">
        <div class="menu-section-header">
          <h2 class="menu-section-title"><?= htmlspecialchars($cat['name']) ?></h2>
          <span class="menu-section-count"><?= count($group['items']) ?> items</span>
        </div>

        <?php foreach ($group['items'] as $ii => $item):
          $is_veg      = (bool)$item['is_veg'];
          $is_best     = ($ii === 0 && $ci === 0); // first item = bestseller
          $emoji       = $food_emojis[crc32($item['name']) % count($food_emojis)];
        ?>
          <div class="item-card <?= $is_veg ? 'veg-item' : 'nonveg-item' ?>"
               id="item-<?= $item['id'] ?>"
               data-name="<?= htmlspecialchars(strtolower($item['name'])) ?>">
            <div class="item-left">
              <div class="item-veg-row">
                <div class="veg-square <?= $is_veg ? 'veg' : 'nonveg' ?>"></div>
                <span class="item-type-label"><?= $is_veg ? 'Veg' : 'Non-veg' ?></span>
              </div>
              <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
              <?php if (!empty($item['description'])): ?>
                <div class="item-desc"><?= htmlspecialchars($item['description']) ?></div>
              <?php endif; ?>
              <div class="item-bottom">
                <div class="item-price">
                  <sup>₹</sup><?= number_format($item['price'], 0) ?>
                </div>
                <div class="add-btn-wrap" id="wrap-<?= $item['id'] ?>">
                  <?php
                    // Check if item already in cart
                    $in_cart = 0;
                    foreach ($cart_items as $ci_item) {
                        if ((int)$ci_item['menu_item_id'] === (int)$item['id']) {
                            $in_cart = (int)$ci_item['quantity'];
                            break;
                        }
                    }
                  ?>
                  <?php if ($in_cart > 0): ?>
                    <!-- Already in cart: show qty control -->
                    <div class="qty-control show" id="qty-<?= $item['id'] ?>">
                      <button class="qty-btn" onclick="changeQty(<?= $item['id'] ?>, -1)">−</button>
                      <span class="qty-num" id="qnum-<?= $item['id'] ?>"><?= $in_cart ?></span>
                      <button class="qty-btn" onclick="changeQty(<?= $item['id'] ?>, 1)">+</button>
                    </div>
                  <?php else: ?>
                    <button class="add-btn" id="abtn-<?= $item['id'] ?>"
                            onclick="addToCart(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>', <?= $item['price'] ?>, <?= $rest_id ?>)">
                      ADD +
                    </button>
                    <div class="qty-control" id="qty-<?= $item['id'] ?>">
                      <button class="qty-btn" onclick="changeQty(<?= $item['id'] ?>, -1)">−</button>
                      <span class="qty-num" id="qnum-<?= $item['id'] ?>">1</span>
                      <button class="qty-btn" onclick="changeQty(<?= $item['id'] ?>, 1)">+</button>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <!-- Item image -->
            <div class="item-right">
              <?php if ($is_best): ?>
                <div class="bestseller-tag">BESTSELLER</div>
              <?php endif; ?>
              <?php if (!empty($item['image'])): ?>
                <img class="item-img-el"
                     src="<?= BASE_URL ?>/uploads/food/<?= htmlspecialchars($item['image']) ?>"
                     alt="<?= htmlspecialchars($item['name']) ?>"
                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                <div class="item-emoji" style="display:none"><?= $emoji ?></div>
              <?php else: ?>
                <div class="item-emoji"><?= $emoji ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </main>

  <!-- ── RIGHT: Cart Sidebar ── -->
  <aside class="cart-sidebar">
    <div class="cart-box">
      <div class="cart-header">
        <div>
          <div class="cart-title">Your order</div>
          <div class="cart-rest-name" id="cart-rest-label">
            <?= $cart_count > 0 ? htmlspecialchars($rest['name']) : 'No items yet' ?>
          </div>
        </div>
        <?php if ($cart_count > 0): ?>
          <a href="<?= BASE_URL ?>/cart/cart.php" style="font-size:.75rem;color:var(--or);text-decoration:none">View cart →</a>
        <?php endif; ?>
      </div>

      <div class="cart-body" id="cart-body">
        <?php if ($cart_count === 0): ?>
          <div class="cart-empty" id="cart-empty">
            <div class="cart-empty-icon">🛒</div>
            <div class="cart-empty-text">Your cart is empty.<br>Add items from the menu to get started!</div>
          </div>
        <?php else: ?>
          <?php foreach ($cart_items as $ci_item): ?>
            <div class="cart-item" id="ci-<?= $ci_item['menu_item_id'] ?>">
              <div class="cart-item-veg">
                <div class="veg-square <?= $ci_item['is_veg'] ? 'veg' : 'nonveg' ?>" style="width:11px;height:11px;border-radius:2px"></div>
              </div>
              <div class="cart-item-info">
                <div class="cart-item-name"><?= htmlspecialchars($ci_item['name']) ?></div>
                <div class="cart-item-price">₹<?= number_format($ci_item['price'],0) ?> × <span id="ciqty-<?= $ci_item['menu_item_id'] ?>"><?= $ci_item['quantity'] ?></span></div>
              </div>
              <div class="cart-item-qty">
                <button class="cq-btn" onclick="changeQty(<?= $ci_item['menu_item_id'] ?>, -1)">−</button>
                <span class="cq-num" id="cqnum-<?= $ci_item['menu_item_id'] ?>"><?= $ci_item['quantity'] ?></span>
                <button class="cq-btn" onclick="changeQty(<?= $ci_item['menu_item_id'] ?>, 1)">+</button>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="cart-footer" id="cart-footer" style="<?= $cart_count===0?'display:none':'' ?>">
        <div class="cart-row"><span>Subtotal</span><span id="subtotal">₹<?= number_format($cart_total,0) ?></span></div>
        <div class="cart-row"><span>Delivery fee</span><span>₹30</span></div>
        <div class="cart-row total">
          <span>Total</span>
          <span id="total-amt">₹<?= number_format($cart_total + 30, 0) ?></span>
        </div>
        <?php if (isset($_SESSION['user_id'])): ?>
          <a href="<?= BASE_URL ?>/checkout.php" class="checkout-btn" id="checkout-btn">Proceed to checkout →</a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/login.php" class="checkout-btn">Sign in to checkout →</a>
        <?php endif; ?>
      </div>
    </div>
  </aside>
</div>

<!-- REVIEWS -->
<?php $reviews = []; if ($reviews_res) { while($rv = mysqli_fetch_assoc($reviews_res)) $reviews[] = $rv; } ?>
<?php if (!empty($reviews)): ?>
<div class="reviews-section">
  <h2 class="reveal" style="font-family:var(--fd);font-size:1.4rem;font-weight:700;margin-bottom:20px;letter-spacing:-.5px">
    What customers <span style="color:var(--or)">say</span>
  </h2>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px">
    <?php foreach ($reviews as $rv): ?>
      <div class="review-card reveal">
        <div class="review-header">
          <div class="reviewer-name"><?= htmlspecialchars($rv['user_name']) ?></div>
          <div class="review-date"><?= date('d M Y', strtotime($rv['created_at'])) ?></div>
        </div>
        <div class="review-stars"><?= str_repeat('★', $rv['rating']) . str_repeat('☆', 5 - $rv['rating']) ?></div>
        <?php if ($rv['comment']): ?>
          <div class="review-text"><?= htmlspecialchars($rv['comment']) ?></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- CONFLICT MODAL -->
<div class="modal-bg" id="conflict-modal">
  <div class="modal">
    <div class="modal-icon">🛒</div>
    <div class="modal-title">Start a new order?</div>
    <div class="modal-desc" id="modal-desc">
      Your cart has items from another restaurant. Clear it to order from this restaurant?
    </div>
    <div class="modal-btns">
      <button class="modal-btn cancel" onclick="closeModal()">Keep cart</button>
      <button class="modal-btn confirm" onclick="clearCartAndAdd()">Clear & add</button>
    </div>
  </div>
</div>

<div id="toast"></div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── SCROLL REVEAL ───────────────────────────────────────────────
const ro=new IntersectionObserver(entries=>{
  entries.forEach((e,i)=>{if(e.isIntersecting){setTimeout(()=>e.target.classList.add('visible'),i*60);ro.unobserve(e.target);}});
},{threshold:0.06});
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

// ── ACTIVE CATEGORY (intersection observer) ──────────────────────
const catLinks=document.querySelectorAll('.cat-link');
const sections=document.querySelectorAll('.menu-section');
const sectionObs=new IntersectionObserver(entries=>{
  entries.forEach(e=>{
    if(e.isIntersecting){
      const id=e.target.id;
      catLinks.forEach(l=>{
        l.classList.toggle('active', l.dataset.cat===id);
      });
    }
  });
},{rootMargin:'-30% 0px -60% 0px'});
sections.forEach(s=>sectionObs.observe(s));

function setActiveCat(el){
  catLinks.forEach(l=>l.classList.remove('active'));
  el.classList.add('active');
}

// ── VEG FILTER ───────────────────────────────────────────────────
function filterVeg(vegOnly){
  document.querySelectorAll('.item-card').forEach(card=>{
    if(vegOnly && card.classList.contains('nonveg-item'))
      card.classList.add('hidden-item');
    else
      card.classList.remove('hidden-item');
  });
}

// ── MENU SEARCH ──────────────────────────────────────────────────
function searchMenu(q){
  q=q.toLowerCase().trim();
  document.querySelectorAll('.item-card').forEach(card=>{
    const name=card.dataset.name||'';
    card.classList.toggle('hidden-item', q!==''&&!name.includes(q));
  });
}

// ── CART STATE ───────────────────────────────────────────────────
let cartTotal=<?= $cart_total ?>;
let cartCount=<?= $cart_count ?>;
let pendingItemId=null, pendingName=null, pendingPrice=null, pendingRestId=null;
const DELIVERY=30;

// ── ADD TO CART ───────────────────────────────────────────────────
function addToCart(itemId, name, price, restId){
  <?php if(!isset($_SESSION['user_id'])): ?>
    showToast('Please sign in to order 🔒');
    setTimeout(()=>window.location='<?= BASE_URL ?>/login.php',1200);
    return;
  <?php endif; ?>

  fetch('<?= BASE_URL ?>/cart/cart-add.php',{
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify({item_id:itemId, quantity:1})
  })
  .then(response => response.json())
  .then(data=>{
    if(data.conflict){
      pendingItemId=itemId; pendingName=name; pendingPrice=price; pendingRestId=restId;
      document.getElementById('modal-desc').textContent=data.message;
      document.getElementById('conflict-modal').classList.add('show');
      return;
    }
    if(data.success){
      onItemAdded(itemId,name,price);
    } else {
      showToast(data.message || 'Failed to add item');
    }
  })
  .catch(error=>{
    console.error('Error adding to cart:', error);
    showToast('Failed to add item');
  });
}

function onItemAdded(itemId,name,price){
  // Show qty control, hide ADD btn
  const abtn=document.getElementById('abtn-'+itemId);
  const qtyCtrl=document.getElementById('qty-'+itemId);
  if(abtn) abtn.style.display='none';
  if(qtyCtrl) qtyCtrl.classList.add('show');

  // Update sidebar cart
  addCartSidebarItem(itemId,name,price);
  updateTotals(price,1);
  updateBadge(++cartCount);
  showToast(name+' added to cart! ✅');
}

// ── CHANGE QTY ───────────────────────────────────────────────────
function changeQty(itemId,delta){
  const qnum=document.getElementById('qnum-'+itemId);
  if(!qnum) return;
  let qty=parseInt(qnum.textContent)+delta;

  if(qty<=0){
    // Remove from cart
    fetch('<?= BASE_URL ?>/cart/cart-remove.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({item_id:itemId})})
    .catch(()=>{});

    // Hide qty, show ADD
    const abtn=document.getElementById('abtn-'+itemId);
    const qtyCtrl=document.getElementById('qty-'+itemId);
    if(abtn) abtn.style.display='';
    if(qtyCtrl) qtyCtrl.classList.remove('show');

    // Remove from sidebar
    const citem=document.getElementById('ci-'+itemId);
    if(citem) citem.remove();

    const price=getItemPrice(itemId);
    updateTotals(price,-1*(parseInt(qnum.textContent)));
    updateBadge(cartCount=Math.max(0,cartCount-parseInt(qnum.textContent)));
    qnum.textContent=1;
    checkCartEmpty();
    return;
  }

  fetch('<?= BASE_URL ?>/cart/cart-update.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({item_id:itemId,quantity:qty})}).catch(()=>{});

  const oldQty=parseInt(qnum.textContent);
  qnum.textContent=qty;

  // Sync sidebar cqnum
  const cqnum=document.getElementById('cqnum-'+itemId);
  const ciqty=document.getElementById('ciqty-'+itemId);
  if(cqnum) cqnum.textContent=qty;
  if(ciqty) ciqty.textContent=qty;

  const price=getItemPrice(itemId);
  updateTotals(price,delta);
  updateBadge(cartCount+=delta);
}

function getItemPrice(itemId){
  const card=document.getElementById('item-'+itemId);
  if(!card) return 0;
  const priceEl=card.querySelector('.item-price');
  if(!priceEl) return 0;
  return parseFloat(priceEl.textContent.replace('₹','').replace(/,/g,''))||0;
}

// ── UPDATE TOTALS ─────────────────────────────────────────────────
function updateTotals(price,qtyDelta){
  cartTotal+=price*qtyDelta;
  cartTotal=Math.max(0,cartTotal);
  const sub=document.getElementById('subtotal');
  const tot=document.getElementById('total-amt');
  if(sub) sub.textContent='₹'+Math.round(cartTotal).toLocaleString('en-IN');
  if(tot) tot.textContent='₹'+Math.round(cartTotal+DELIVERY).toLocaleString('en-IN');
  document.getElementById('cart-footer').style.display=cartTotal>0?'':'none';
}

function updateBadge(count){
  const b=document.getElementById('nav-cart-badge');
  if(b){b.textContent=count;b.style.transform='scale(1.4)';setTimeout(()=>b.style.transform='',200);}
}

// ── SIDEBAR CART HELPERS ─────────────────────────────────────────
function addCartSidebarItem(itemId,name,price){
  const empty=document.getElementById('cart-empty');
  if(empty) empty.style.display='none';

  if(document.getElementById('ci-'+itemId)) {
    // already shown — changeQty handles the rest
    return;
  }

  const body=document.getElementById('cart-body');
  const div=document.createElement('div');
  div.className='cart-item'; div.id='ci-'+itemId;
  div.innerHTML=`
    <div class="cart-item-info" style="flex:1;min-width:0">
      <div class="cart-item-name">${name}</div>
      <div class="cart-item-price">₹${Math.round(price)} × <span id="ciqty-${itemId}">1</span></div>
    </div>
    <div class="cart-item-qty">
      <button class="cq-btn" onclick="changeQty(${itemId},-1)">−</button>
      <span class="cq-num" id="cqnum-${itemId}">1</span>
      <button class="cq-btn" onclick="changeQty(${itemId},1)">+</button>
    </div>`;
  body.appendChild(div);
  document.getElementById('cart-footer').style.display='';
  document.getElementById('cart-rest-label').textContent='<?= htmlspecialchars(addslashes($rest['name'])) ?>';
}

function checkCartEmpty(){
  const items=document.querySelectorAll('.cart-item');
  if(items.length===0){
    const empty=document.getElementById('cart-empty');
    if(empty) empty.style.display='';
    document.getElementById('cart-footer').style.display='none';
    document.getElementById('cart-rest-label').textContent='No items yet';
  }
}

// ── CONFLICT MODAL ────────────────────────────────────────────────
function closeModal(){document.getElementById('conflict-modal').classList.remove('show');}
function clearCartAndAdd(){
  fetch('<?= BASE_URL ?>/cart/cart-clear.php',{method:'POST'})
  .then(()=>{ cartTotal=0; cartCount=0; document.getElementById('cart-body').innerHTML=''; checkCartEmpty(); addToCart(pendingItemId,pendingName,pendingPrice,pendingRestId); })
  .catch(()=>{ cartTotal=0; cartCount=0; addToCart(pendingItemId,pendingName,pendingPrice,pendingRestId); });
  closeModal();
}

// ── TOAST ─────────────────────────────────────────────────────────
function showToast(msg){
  const t=document.getElementById('toast');
  const d=document.createElement('div');
  d.className='toast-item';
  d.textContent=msg;
  t.appendChild(d);
  setTimeout(()=>d.classList.add('show'),10);
  setTimeout(()=>{d.classList.remove('show');setTimeout(()=>d.remove(),400);},2600);
}
</script>
</body>
</html>
