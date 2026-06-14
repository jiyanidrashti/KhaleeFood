<?php
session_start();
require_once 'db.php';

// ── FILTERS FROM URL ──────────────────────────────────────────────
$search     = clean($conn, $_GET['search']    ?? '');
$cuisine_id = (int)($_GET['cuisine']          ?? 0);
$sort       = clean($conn, $_GET['sort']      ?? 'rating');
$veg_only   = isset($_GET['veg']);
$page       = max(1, (int)($_GET['page']      ?? 1));
$per_page   = 9;
$offset     = ($page - 1) * $per_page;

// ── FETCH CUISINES ────────────────────────────────────────────────
$cuisines = mysqli_query($conn, "SELECT * FROM cuisines ORDER BY name ASC");

// ── BUILD RESTAURANT QUERY ────────────────────────────────────────
$where = ["r.status = 'approved'"];

if ($search !== '')
    $where[] = "(r.name LIKE '%$search%'
                 OR r.description LIKE '%$search%'
                 OR c.name LIKE '%$search%'
                 OR EXISTS (
                     SELECT 1 FROM menu_items mi
                     WHERE mi.restaurant_id = r.id
                       AND mi.name LIKE '%$search%'
                       AND mi.is_available = 1
                 ))";

if ($cuisine_id > 0)
    $where[] = "r.cuisine_id = $cuisine_id";

if ($veg_only)
    $where[] = "NOT EXISTS (SELECT 1 FROM menu_items mi WHERE mi.restaurant_id = r.id AND mi.is_veg = 0 AND mi.is_available = 1)";

$where_sql = 'WHERE ' . implode(' AND ', $where);

$order_sql = match($sort) {
    'delivery' => 'r.delivery_time ASC',
    'rating'   => 'r.avg_rating DESC',
    'newest'   => 'r.created_at DESC',
    default    => 'r.avg_rating DESC',
};

// Count total for pagination
$count_sql = "SELECT COUNT(*) as total
              FROM restaurants r
              LEFT JOIN cuisines c ON r.cuisine_id = c.id
              $where_sql";
$count_res   = mysqli_fetch_assoc(mysqli_query($conn, $count_sql));
$total_count = $count_res['total'] ?? 0;
$total_pages = ceil($total_count / $per_page);

// Fetch restaurants
$sql = "SELECT r.*, c.name AS cuisine_name
        FROM restaurants r
        LEFT JOIN cuisines c ON r.cuisine_id = c.id
        $where_sql
        ORDER BY $order_sql
        LIMIT $per_page OFFSET $offset";
$restaurants = mysqli_query($conn, $sql);

// ── FETCH POPULAR ITEMS ───────────────────────────────────────────
$popular = mysqli_query($conn,
    "SELECT mi.*, r.name AS rest_name
     FROM menu_items mi
     JOIN restaurants r ON mi.restaurant_id = r.id
     WHERE mi.is_available = 1 AND r.status = 'approved'
     ORDER BY RAND()
     LIMIT 8");

// ── FETCH HERO IMAGES ─────────────────────────────────────────────
$hero_res = mysqli_query($conn, "SELECT image FROM restaurants WHERE image IS NOT NULL AND image != '' AND status = 'approved' ORDER BY RAND() LIMIT 5");
$hero_images = [];
while ($row = mysqli_fetch_assoc($hero_res)) {
    $hero_images[] = $row['image'];
}

// ── HELPER: render stars ──────────────────────────────────────────
function renderStars(float $rating): string {
    $full  = floor($rating);
    $half  = ($rating - $full) >= 0.5 ? 1 : 0;
    $empty = 5 - $full - $half;
    return str_repeat('★', $full) . str_repeat('½', $half) . str_repeat('☆', $empty);
}

// ── CART COUNT ────────────────────────────────────────────────────
$cart_count = 0;
if (isset($_SESSION['user_id'])) {
    $cq = mysqli_query($conn,
        "SELECT SUM(quantity) as cnt FROM cart WHERE user_id = {$_SESSION['user_id']}");
    $cart_count = (int)(mysqli_fetch_assoc($cq)['cnt'] ?? 0);
}

// food emojis for restaurants without images
$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KhaleeFood — Order Food You Love</title>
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
body{background:var(--dk);color:var(--text);font-family:var(--fb);overflow-x:hidden;cursor:none}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:200;display:flex;align-items:center;justify-content:space-between;padding:16px 5%;background:rgba(8,6,4,.92);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.nav-links{display:flex;gap:2rem;list-style:none}
.nav-links a{font-size:.86rem;color:var(--muted);text-decoration:none;transition:color .2s}
.nav-links a:hover{color:var(--text)}
.nav-right{display:flex;gap:10px;align-items:center}
.nav-cart{position:relative;background:var(--dk3);border:1px solid var(--border);padding:9px 18px;border-radius:50px;font-size:.85rem;color:var(--text);text-decoration:none;display:flex;align-items:center;gap:8px;transition:border-color .2s}
.nav-cart:hover{border-color:rgba(255,79,0,.3)}
.cart-badge{background:var(--or);color:#fff;font-size:.65rem;font-weight:700;width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center;position:absolute;top:-6px;right:-4px}
.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--text);padding:9px 20px;border-radius:50px;font-family:var(--fb);font-size:.85rem;cursor:none;text-decoration:none;transition:border-color .2s}
.btn-ghost:hover{border-color:rgba(255,79,0,.3)}
.btn-primary{background:var(--or);color:#fff;padding:9px 22px;border-radius:50px;font-family:var(--fb);font-size:.85rem;font-weight:500;border:none;cursor:none;text-decoration:none;transition:background .2s,box-shadow .2s}
.btn-primary:hover{background:var(--or2);box-shadow:0 0 20px var(--or-glow)}
.user-name{font-size:.85rem;color:var(--muted)}

/* HERO */
#hero{position:relative;min-height:68vh;display:flex;align-items:center;overflow:hidden;padding:0 5%;background:var(--dk)}
.hero-bg-slider{position:absolute;inset:0;z-index:0;background:var(--dk)}
.hero-slide{position:absolute;inset:0;background-size:cover;background-position:center;opacity:0;transition:opacity 1.5s ease-in-out, transform 8s ease-out;transform:scale(1.05)}
.hero-slide.active{opacity:0.35;transform:scale(1)}
.hero-grad{position:absolute;inset:0;z-index:1;background:linear-gradient(to right,rgba(8,6,4,1) 30%,rgba(8,6,4,.2) 80%,transparent 100%)}
.hero-content{position:relative;z-index:2;max-width:580px}
.hero-tag{display:inline-flex;align-items:center;gap:8px;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);padding:5px 14px;border-radius:50px;font-size:.75rem;font-weight:500;color:var(--or2);margin-bottom:24px;letter-spacing:.4px}
.hero-tag::before{content:'';width:6px;height:6px;border-radius:50%;background:var(--or);animation:pulse 1.5s infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.5)}}
.hero-title{font-family:var(--fd);font-size:clamp(2.6rem,5.5vw,4.8rem);font-weight:800;line-height:1.06;letter-spacing:-2px;margin-bottom:20px}
.hero-title em{font-style:normal;color:var(--or)}
.hero-title .stroke{-webkit-text-stroke:1.5px var(--or);color:transparent}
.hero-sub{font-size:1rem;color:var(--muted);line-height:1.7;margin-bottom:10px;font-weight:300}

/* SEARCH */
.search-section{position:relative;z-index:10;padding:0 5%;margin-top:-24px}
.search-card{background:var(--dk2);border:1px solid var(--border);border-radius:18px;padding:10px;box-shadow:0 20px 60px rgba(0,0,0,.5);transition:border-color .3s}
.search-card:focus-within{border-color:rgba(255,79,0,.3)}
.search-inner{display:flex;gap:8px;align-items:center}
.search-loc{display:flex;align-items:center;gap:8px;padding:10px 14px;background:var(--dk3);border-radius:10px;font-size:.84rem;color:var(--text);white-space:nowrap;border:1px solid transparent;transition:border-color .2s;cursor:none;min-width:150px}
.search-loc:hover{border-color:var(--border)}
.search-loc svg,.search-input-wrap svg{color:var(--or);flex-shrink:0}
.sdiv{width:1px;height:32px;background:var(--border);flex-shrink:0}
.search-input-wrap{flex:1;display:flex;align-items:center;gap:10px;padding:0 12px}
.search-input-wrap svg{color:var(--muted)}
#search-input{background:none;border:none;outline:none;color:var(--text);font-family:var(--fb);font-size:.95rem;width:100%}
#search-input::placeholder{color:var(--muted)}
.search-btn{background:var(--or);color:#fff;border:none;padding:12px 26px;border-radius:10px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;white-space:nowrap;transition:background .2s,box-shadow .2s}
.search-btn:hover{background:var(--or2);box-shadow:0 0 18px var(--or-glow)}
.search-tags{display:flex;gap:8px;margin-top:10px;align-items:center;flex-wrap:wrap;padding:0 4px}
.search-tags-label{font-size:.75rem;color:var(--muted)}
.search-tag{background:var(--dk3);border:1px solid var(--border);padding:4px 14px;border-radius:50px;font-size:.75rem;color:var(--muted);cursor:none;transition:border-color .2s,color .2s;text-decoration:none}
.search-tag:hover{border-color:rgba(255,79,0,.3);color:var(--text)}

/* SECTIONS */
section{padding:60px 5%}
.sec-header{display:flex;justify-content:space-between;align-items:flex-end;margin-bottom:32px}
.sec-title{font-family:var(--fd);font-size:clamp(1.5rem,2.8vw,2rem);font-weight:700;letter-spacing:-.8px}
.sec-title span{color:var(--or)}
.see-all{font-size:.84rem;color:var(--or);text-decoration:none;display:flex;align-items:center;gap:5px;white-space:nowrap;transition:gap .2s}
.see-all:hover{gap:9px}

/* CUISINE PILLS */
.cuisine-scroll{display:flex;gap:10px;overflow-x:auto;padding-bottom:6px;scrollbar-width:none}
.cuisine-scroll::-webkit-scrollbar{display:none}
.c-pill{flex-shrink:0;display:flex;flex-direction:column;align-items:center;gap:10px;cursor:none;text-decoration:none;transition:transform .25s;min-width:70px}
.c-pill:hover{transform:translateY(-3px)}
.c-img-wrap{width:70px;height:70px;border-radius:50%;background:var(--card);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;overflow:hidden;transition:border-color .25s,box-shadow .25s}
.c-pill:hover .c-img-wrap{border-color:rgba(255,79,0,.4);box-shadow:0 10px 20px rgba(0,0,0,.3)}
.c-pill.active .c-img-wrap{border-color:var(--or);background:rgba(255,79,0,.08);box-shadow:0 0 15px rgba(255,79,0,.15)}
.c-img-wrap img{width:100%;height:100%;object-fit:cover}
.c-emoji{font-size:1.8rem;line-height:1}
.c-name{font-size:.75rem;font-weight:500;color:var(--muted);letter-spacing:.2px;white-space:nowrap;transition:color .2s}
.c-pill:hover .c-name{color:var(--text)}
.c-pill.active .c-name{color:var(--or)}

/* FILTER BAR */
.filter-bar{display:flex;gap:10px;align-items:center;margin-bottom:28px;flex-wrap:wrap}
.filter-select{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.84rem;padding:9px 14px;border-radius:50px;outline:none;cursor:none;transition:border-color .2s;appearance:none;padding-right:32px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='%237A6A5E' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14L2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
.filter-select:focus{border-color:rgba(255,79,0,.3)}
.filter-select option{background:var(--dk2)}
.veg-toggle{display:flex;align-items:center;gap:8px;background:var(--dk2);border:1px solid var(--border);padding:9px 16px;border-radius:50px;cursor:none;transition:border-color .2s}
.veg-toggle input{accent-color:#22C55E;width:15px;height:15px;cursor:none}
.veg-toggle label{font-size:.84rem;color:var(--muted);cursor:none}
.results-count{font-size:.84rem;color:var(--muted);margin-left:auto}
.results-count strong{color:var(--text)}

/* RESTAURANT CARDS */
.rest-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(285px,1fr));gap:20px}
.rest-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;cursor:none;transition:transform .3s,border-color .3s,box-shadow .3s;text-decoration:none;color:var(--text);display:block}
.rest-card:hover{transform:translateY(-6px);border-color:rgba(255,79,0,.25);box-shadow:0 20px 50px rgba(0,0,0,.4),0 0 30px rgba(255,79,0,.05)}
.rest-img{height:175px;position:relative;overflow:hidden;background:var(--dk3)}
.rest-emoji-bg{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:5rem;transition:transform .4s}
.rest-card:hover .rest-emoji-bg{transform:scale(1.1)}
.rest-img img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.rest-card:hover .rest-img img{transform:scale(1.06)}
.rest-badges{position:absolute;top:10px;left:10px;display:flex;gap:6px;flex-wrap:wrap}
.badge{background:rgba(10,8,5,.85);backdrop-filter:blur(8px);border:1px solid var(--border);padding:3px 10px;border-radius:50px;font-size:.7rem;font-weight:500;color:var(--text)}
.badge.offer{background:rgba(255,79,0,.15);border-color:rgba(255,79,0,.3);color:var(--or2)}
.badge.closed{background:rgba(0,0,0,.7);color:var(--muted)}
.badge.new{background:rgba(34,197,94,.15);border-color:rgba(34,197,94,.3);color:#4ADE80}
.rest-fav{position:absolute;top:10px;right:10px;width:30px;height:30px;border-radius:50%;background:rgba(10,8,5,.8);backdrop-filter:blur(6px);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:.85rem;cursor:none;transition:background .2s}
.rest-fav:hover{background:rgba(255,79,0,.15)}
.rest-body{padding:16px}
.rest-name{font-family:var(--fd);font-size:1rem;font-weight:700;margin-bottom:6px;letter-spacing:-.3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rest-meta{display:flex;gap:12px;align-items:center;margin-bottom:10px;flex-wrap:wrap}
.rest-rating{display:flex;align-items:center;gap:4px;font-size:.8rem;color:#FFB300;font-weight:500}
.rest-rating .count{color:var(--muted);font-weight:400}
.dot{width:3px;height:3px;border-radius:50%;background:var(--muted);flex-shrink:0}
.rest-time,.rest-cuisine{font-size:.8rem;color:var(--muted)}
.rest-cuisine{color:var(--or2)}
.rest-footer{display:flex;justify-content:space-between;align-items:center;padding-top:12px;border-top:1px solid var(--border);margin-top:10px}
.rest-min{font-size:.78rem;color:var(--muted)}
.rest-min strong{color:var(--text)}
.rest-order-btn{background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);color:var(--or2);padding:6px 14px;border-radius:50px;font-size:.78rem;font-weight:500;cursor:none;transition:background .2s,border-color .2s;white-space:nowrap}
.rest-card:hover .rest-order-btn{background:rgba(255,79,0,.2);border-color:rgba(255,79,0,.4)}

/* EMPTY STATE */
.empty-state{grid-column:1/-1;text-align:center;padding:60px 20px}
.empty-icon{font-size:4rem;margin-bottom:16px}
.empty-title{font-family:var(--fd);font-size:1.4rem;font-weight:700;margin-bottom:8px}
.empty-sub{color:var(--muted);font-size:.9rem;margin-bottom:24px}
.empty-btn{display:inline-block;background:var(--or);color:#fff;padding:11px 24px;border-radius:50px;text-decoration:none;font-size:.88rem;font-weight:500;transition:background .2s}
.empty-btn:hover{background:var(--or2)}

/* PAGINATION */
.pagination{display:flex;gap:8px;justify-content:center;margin-top:40px;align-items:center;flex-wrap:wrap}
.pg-btn{padding:9px 16px;border-radius:10px;font-size:.85rem;text-decoration:none;transition:background .2s,border-color .2s;border:1px solid var(--border);color:var(--muted);background:var(--dk2)}
.pg-btn:hover,.pg-btn.active{background:var(--or);border-color:var(--or);color:#fff}
.pg-btn.disabled{opacity:.4;pointer-events:none}

/* POPULAR ITEMS */
.items-scroll{display:flex;gap:14px;overflow-x:auto;padding-bottom:8px;scrollbar-width:none}
.items-scroll::-webkit-scrollbar{display:none}
.item-card{flex-shrink:0;width:185px;background:var(--card);border:1px solid var(--border);border-radius:16px;overflow:hidden;cursor:none;transition:transform .3s,border-color .3s}
.item-card:hover{transform:translateY(-4px);border-color:rgba(255,79,0,.25)}
.item-img{height:120px;display:flex;align-items:center;justify-content:center;font-size:3.5rem;background:var(--dk3);transition:transform .4s;overflow:hidden}
.item-card:hover .item-img{transform:scale(1.06)}
.item-img img{width:100%;height:100%;object-fit:cover}
.veg-dot{width:10px;height:10px;border-radius:50%;border:1.5px solid;flex-shrink:0}
.veg-dot.veg{border-color:#22C55E;background:#22C55E}
.veg-dot.nonveg{border-color:#EF4444;background:#EF4444}
.item-body{padding:12px}
.item-veg-row{display:flex;align-items:center;gap:6px;margin-bottom:4px}
.item-name{font-size:.86rem;font-weight:500;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.item-rest{font-size:.73rem;color:var(--muted);margin-bottom:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.item-footer{display:flex;justify-content:space-between;align-items:center}
.item-price{font-family:var(--fd);font-size:.9rem;font-weight:700;color:var(--or2)}
.item-add{width:26px;height:26px;border-radius:50%;background:var(--or);border:none;color:#fff;font-size:1rem;display:flex;align-items:center;justify-content:center;cursor:none;transition:transform .2s,background .2s}
.item-add:hover{transform:scale(1.15);background:var(--or2)}

/* REVEAL ANIMATION */
.reveal{opacity:0;transform:translateY(24px);transition:opacity .6s cubic-bezier(.23,1,.32,1),transform .6s cubic-bezier(.23,1,.32,1)}
.reveal.visible{opacity:1;transform:none}

/* TOAST */
#toast{position:fixed;bottom:80px;right:24px;z-index:500;display:flex;flex-direction:column;gap:8px;pointer-events:none}
.toast-item{background:var(--dk2);border:1px solid rgba(255,79,0,.3);padding:12px 18px;border-radius:12px;font-size:.84rem;color:var(--text);display:flex;align-items:center;gap:10px;box-shadow:0 8px 24px rgba(0,0,0,.4);transform:translateX(120%);transition:transform .35s cubic-bezier(.23,1,.32,1);pointer-events:auto}
.toast-item.show{transform:none}

/* FLOAT CART */
.float-cart{position:fixed;bottom:28px;right:28px;z-index:150;background:var(--or);color:#fff;border:none;width:54px;height:54px;border-radius:50%;font-size:1.2rem;display:flex;align-items:center;justify-content:center;cursor:none;box-shadow:0 8px 24px rgba(255,79,0,.4);transition:transform .2s,box-shadow .2s;text-decoration:none;animation:bob 3s ease-in-out infinite}
@keyframes bob{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
.float-cart:hover{box-shadow:0 12px 32px rgba(255,79,0,.5)}
.float-badge{position:absolute;top:-4px;right:-4px;width:20px;height:20px;border-radius:50%;background:#fff;color:var(--or);font-size:.65rem;font-weight:700;display:flex;align-items:center;justify-content:center}

@media(max-width:768px){
  .nav-links{display:none}
  .search-loc{display:none}
  .sdiv{display:none}
  .hero-title{font-size:2.4rem}
  .rest-grid{grid-template-columns:1fr}
}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- NAV -->
<nav>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <ul class="nav-links">
    <li><a href="#restaurants">Restaurants</a></li>
    <li><a href="#popular">Popular</a></li>
    <li><a href="offers.php">Offers</a></li>
  </ul>
  <div class="nav-right">
    <?php if (isset($_SESSION['user_id'])): ?>
      <span class="user-name">Hi, <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?> 👋</span>
      <a href="<?= BASE_URL ?>/cart/cart.php" class="nav-cart">🛒 Cart <span class="cart-badge" id="nav-cart-count"><?= $cart_count ?></span>
      </a>
      <a href="<?= BASE_URL ?>/profile.php" class="btn-ghost">Profile</a>
      <?php if ($_SESSION['role'] === 'admin'): ?>
        <a href="<?= BASE_URL ?>/admin/index.php" class="btn-ghost">Admin</a>
      <?php elseif ($_SESSION['role'] === 'owner'): ?>
        <a href="<?= BASE_URL ?>/owner/index.php" class="btn-ghost">Dashboard</a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/logout.php" class="btn-ghost">Logout</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/login.php" class="btn-ghost">Sign in</a>
      <a href="<?= BASE_URL ?>/register.php" class="btn-primary">Sign up free</a>
    <?php endif; ?>
  </div>
</nav>

<!-- HERO -->
<section id="hero">
  <div class="hero-bg-slider" id="hero-slider">
    <?php if (empty($hero_images)): ?>
      <div class="hero-slide active" style="background-image: url('https://images.unsplash.com/photo-1504674900247-0877df9cc836?q=80&w=2070&auto=format&fit=crop')"></div>
    <?php else: ?>
      <?php foreach ($hero_images as $i => $img): ?>
        <div class="hero-slide <?= $i===0?'active':'' ?>" style="background-image: url('<?= BASE_URL ?>/uploads/restaurants/<?= htmlspecialchars($img) ?>')"></div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <div class="hero-grad"></div>
  <div class="hero-content">
    <div class="hero-tag">🔥 Delivering in 30 min or less</div>
    <h1 class="hero-title">
      Crave it.<br>
      <em>Order it.</em><br>
      <span class="stroke">Devour it.</span>
    </h1>
    <p class="hero-sub">
      <?= number_format($total_count) ?>+ restaurants in your city.<br>
      Fresh, hot food at your door.
    </p>
  </div>
</section>

<!-- SEARCH -->
<div class="search-section reveal">
  <form method="GET" action="<?= BASE_URL ?>/index.php" id="search-form">
    <div class="search-card">
      <div class="search-inner">
        <div class="search-loc">
          <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/>
            <circle cx="12" cy="9" r="2.5"/>
          </svg>
          Anand, Gujarat
          <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
          </svg>
        </div>
        <div class="sdiv"></div>
        <div class="search-input-wrap">
          <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <circle cx="11" cy="11" r="8"/>
            <path stroke-linecap="round" d="m21 21-4.35-4.35"/>
          </svg>
          <input id="search-input" name="search" type="text"
            placeholder="Search restaurants, cuisines, dishes..."
            value="<?= htmlspecialchars($search) ?>"
            autocomplete="off">
        </div>
        <?php if ($cuisine_id): ?>
          <input type="hidden" name="cuisine" value="<?= $cuisine_id ?>">
        <?php endif; ?>
        <?php if ($sort !== 'rating'): ?>
          <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
        <?php endif; ?>
        <?php if ($veg_only): ?>
          <input type="hidden" name="veg" value="1">
        <?php endif; ?>
        <button type="submit" class="search-btn">Search</button>
      </div>
      <div class="search-tags">
        <span class="search-tags-label">Popular:</span>
        <?php
        $quick = ['Biryani','Pizza','Burger','Thali','Chinese','Desserts'];
        foreach ($quick as $q):
        ?>
          <a href="<?= BASE_URL ?>/index.php?search=<?= urlencode($q) ?>" class="search-tag"><?= $q ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </form>
</div>

<!-- CUISINES -->
<section>
  <div class="sec-header reveal">
    <h2 class="sec-title">What are you <span>craving?</span></h2>
  </div>
  <div class="cuisine-scroll reveal">
    <a href="<?= BASE_URL ?>/index.php" class="c-pill <?= $cuisine_id === 0 ? 'active' : '' ?>">
      <div class="c-img-wrap"><span class="c-emoji">🍽️</span></div>
      <span class="c-name">All</span>
    </a>
    <?php
    // reset cursor
    mysqli_data_seek($cuisines, 0);
    $cuisine_emojis = ['🍛','🍕','🍜','🍔','🥘','🥗','🍣','🧆','🍰','☕','🌮','🫕'];
    $ei = 0;
    while ($cu = mysqli_fetch_assoc($cuisines)):
      $active = $cuisine_id === (int)$cu['id'] ? 'active' : '';
      $has_img = !empty($cu['image']);
      $em = $cuisine_emojis[$ei % count($cuisine_emojis)];
      $ei++;
    ?>
      <a href="<?= BASE_URL ?>/index.php?cuisine=<?= $cu['id'] ?>" class="c-pill <?= $active ?>">
        <div class="c-img-wrap">
          <?php if ($has_img): ?>
            <img src="<?= BASE_URL ?>/uploads/cuisines/<?= htmlspecialchars($cu['image']) ?>" alt="<?= htmlspecialchars($cu['name']) ?>">
          <?php else: ?>
            <span class="c-emoji"><?= htmlspecialchars($em) ?></span>
          <?php endif; ?>
        </div>
        <span class="c-name"><?= htmlspecialchars($cu['name']) ?></span>
      </a>
    <?php endwhile; ?>
  </div>
</section>

<!-- RESTAURANTS -->
<section id="restaurants" style="padding-top:0">
  <div class="reveal">
    <!-- Filter bar -->
    <form method="GET" id="filter-form">
      <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>"><?php endif; ?>
      <?php if ($cuisine_id): ?><input type="hidden" name="cuisine" value="<?= $cuisine_id ?>"><?php endif; ?>

      <div class="filter-bar">
        <div class="sec-title">Top restaurants <span>near you</span></div>
        <select name="sort" class="filter-select" onchange="document.getElementById('filter-form').submit()">
          <option value="rating"    <?= $sort==='rating'   ?'selected':''?>>⭐ Top rated</option>
          <option value="delivery"  <?= $sort==='delivery' ?'selected':''?>>⚡ Fastest delivery</option>
          <option value="newest"    <?= $sort==='newest'   ?'selected':''?>>🆕 Newest</option>
        </select>
        <label class="veg-toggle">
          <input type="checkbox" name="veg" <?= $veg_only?'checked':'' ?> onchange="document.getElementById('filter-form').submit()">
          <label style="font-size:.84rem;color:var(--muted)">🟢 Veg only</label>
        </label>
        <span class="results-count"><strong><?= $total_count ?></strong> restaurants found</span>
      </div>
    </form>

    <!-- Active filters display -->
    <?php if ($search || $cuisine_id): ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;align-items:center">
      <span style="font-size:.8rem;color:var(--muted)">Filters:</span>
      <?php if ($search): ?>
        <span style="background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);color:var(--or2);padding:4px 12px;border-radius:50px;font-size:.78rem;display:flex;align-items:center;gap:8px">
          Search: "<?= htmlspecialchars($search) ?>"
          <a href="<?= BASE_URL ?>/index.php" style="color:var(--or);text-decoration:none;font-weight:700">×</a>
        </span>
      <?php endif; ?>
      <?php if ($cuisine_id): ?>
        <a href="<?= BASE_URL ?>/index.php?search=<?= urlencode($search) ?>" style="background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);color:var(--or2);padding:4px 12px;border-radius:50px;font-size:.78rem;text-decoration:none;display:flex;align-items:center;gap:8px">
          Cuisine filter ×
        </a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/index.php" style="font-size:.78rem;color:var(--muted);text-decoration:none">Clear all</a>
    </div>
    <?php endif; ?>
  </div>

  <!-- Restaurant grid -->
  <div class="rest-grid">
    <?php if (mysqli_num_rows($restaurants) === 0): ?>
      <div class="empty-state">
        <div class="empty-icon">🍽️</div>
        <div class="empty-title">No restaurants found</div>
        <div class="empty-sub">
          <?php if ($search): ?>
            We couldn't find any restaurants matching "<?= htmlspecialchars($search) ?>". Try a different search.
          <?php else: ?>
            No restaurants available in this category yet. Check back soon!
          <?php endif; ?>
        </div>
        <a href="<?= BASE_URL ?>/index.php" class="empty-btn">View all restaurants</a>
      </div>
    <?php else: ?>
      <?php $ri = 0; while ($r = mysqli_fetch_assoc($restaurants)): $ri++; ?>
        <?php
          $emoji      = $food_emojis[($ri - 1) % count($food_emojis)];
          $is_open    = (bool)$r['is_open'];
          $is_new     = (strtotime($r['created_at']) > strtotime('-14 days'));
          $rating     = (float)$r['avg_rating'];
          $has_offer  = ($ri % 3 === 0); // demo: every 3rd card shows offer
        ?>
        <a href="<?= BASE_URL ?>/restaurant.php?id=<?= $r['id'] ?>" class="rest-card reveal" style="animation-delay:<?= $ri * 0.05 ?>s">
          <div class="rest-img">
            <?php if (!empty($r['image'])): ?>
              <img src="<?= BASE_URL ?>/uploads/restaurants/<?= htmlspecialchars($r['image']) ?>"
                   alt="<?= htmlspecialchars($r['name']) ?>"
                   onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
              <div class="rest-emoji-bg" style="display:none"><?= $emoji ?></div>
            <?php else: ?>
              <div class="rest-emoji-bg"><?= $emoji ?></div>
            <?php endif; ?>

            <div class="rest-badges">
              <?php if (!$is_open): ?>
                <span class="badge closed">Closed</span>
              <?php elseif ($is_new): ?>
                <span class="badge new">New</span>
              <?php elseif ($has_offer): ?>
                <span class="badge offer">40% OFF</span>
              <?php endif; ?>
            </div>
            <div class="rest-fav" onclick="toggleFav(event, <?= $r['id'] ?>)">🤍</div>
          </div>

          <div class="rest-body">
            <div class="rest-name"><?= htmlspecialchars($r['name']) ?></div>
            <div class="rest-meta">
              <?php if ($rating > 0): ?>
                <span class="rest-rating">
                  ⭐ <?= number_format($rating, 1) ?>
                  <span class="count">(<?= $r['total_ratings'] ?>)</span>
                </span>
                <span class="dot"></span>
              <?php endif; ?>
              <span class="rest-time">⏱ <?= (int)$r['delivery_time'] ?> min</span>
              <?php if ($r['cuisine_name']): ?>
                <span class="dot"></span>
                <span class="rest-cuisine"><?= htmlspecialchars($r['cuisine_name']) ?></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($r['description'])): ?>
              <div style="font-size:.78rem;color:var(--muted);margin-bottom:10px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">
                <?= htmlspecialchars($r['description']) ?>
              </div>
            <?php endif; ?>
            <div class="rest-footer">
              <div class="rest-min">
                Min order <strong>₹<?= number_format($r['min_order'] ?? 0) ?></strong>
              </div>
              <div class="rest-order-btn">Order now →</div>
            </div>
          </div>
        </a>
      <?php endwhile; ?>
    <?php endif; ?>
  </div>

  <!-- PAGINATION -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination reveal">
    <?php
      $params = array_filter(['search'=>$search,'cuisine'=>$cuisine_id?:null,'sort'=>$sort!=='rating'?$sort:null]);
      $q = $params ? '&'.http_build_query($params) : '';
    ?>
    <a href="?page=<?= $page-1 . $q ?>" class="pg-btn <?= $page<=1?'disabled':'' ?>">← Prev</a>
    <?php for ($p = max(1,$page-2); $p <= min($total_pages,$page+2); $p++): ?>
      <a href="?page=<?= $p . $q ?>" class="pg-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <a href="?page=<?= $page+1 . $q ?>" class="pg-btn <?= $page>=$total_pages?'disabled':'' ?>">Next →</a>
  </div>
  <?php endif; ?>
</section>

<!-- POPULAR ITEMS -->
<section id="popular" style="background:var(--dk2);border-top:1px solid var(--border)">
  <div class="sec-header reveal">
    <h2 class="sec-title">Most <span>loved</span> dishes</h2>
    <a href="<?= BASE_URL ?>/index.php#restaurants" class="see-all">See all →</a>
  </div>
  <div class="items-scroll reveal">
    <?php while ($item = mysqli_fetch_assoc($popular)):
      $is_veg = (bool)$item['is_veg'];
    ?>
    <div class="item-card" onclick="addToCart(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>', <?= $item['price'] ?>)">
      <div class="item-img">
        <?php if (!empty($item['image'])): ?>
          <img src="<?= BASE_URL ?>/uploads/food/<?= htmlspecialchars($item['image']) ?>"
               alt="<?= htmlspecialchars($item['name']) ?>"
               onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
          <span style="display:none;font-size:3.5rem"><?= $food_emojis[array_rand($food_emojis)] ?></span>
        <?php else: ?>
          <?= $food_emojis[crc32($item['name']) % count($food_emojis)] ?>
        <?php endif; ?>
      </div>
      <div class="item-body">
        <div class="item-veg-row">
          <div class="veg-dot <?= $is_veg ? 'veg' : 'nonveg' ?>"></div>
          <span style="font-size:.68rem;color:var(--muted)"><?= $is_veg ? 'Veg' : 'Non-veg' ?></span>
        </div>
        <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
        <div class="item-rest"><?= htmlspecialchars($item['rest_name']) ?></div>
        <div class="item-footer">
          <span class="item-price">₹<?= number_format($item['price'], 0) ?></span>
          <button class="item-add" onclick="event.stopPropagation();addToCart(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>', <?= $item['price'] ?>)">+</button>
        </div>
      </div>
    </div>
    <?php endwhile; ?>
  </div>
</section>

<!-- TOAST CONTAINER -->
<div id="toast"></div>

<?php if (isset($_SESSION['user_id'])): ?>
<!-- FLOATING CART -->
<a href="<?= BASE_URL ?>/cart/cart.php" class="float-cart">
  🛒
  <span class="float-badge" id="float-cart-count"><?= $cart_count ?></span>
</a>
<?php endif; ?>

<!-- SCRIPTS -->
<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── SCROLL REVEAL ───────────────────────────────────────────────
const ro=new IntersectionObserver(entries=>{
  entries.forEach((e,i)=>{if(e.isIntersecting){setTimeout(()=>e.target.classList.add('visible'),i*50);ro.unobserve(e.target);}});
},{threshold:0.08});
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

// ── SEARCH AUTOCOMPLETE (simple) ────────────────────────────────
const si=document.getElementById('search-input');
si.addEventListener('input',function(){
  if(this.value.length<2) return;
  // In production: fetch('/api/search-suggest.php?q='+this.value)
});

// ── CUISINE PILL CLICK ──────────────────────────────────────────
document.querySelectorAll('.c-pill').forEach(p=>{
  p.addEventListener('click',function(e){
    document.querySelectorAll('.c-pill').forEach(x=>x.classList.remove('active'));
    this.classList.add('active');
  });
});

// ── FAVOURITE TOGGLE ───────────────────────────────────────────
function toggleFav(e, restId){
  e.preventDefault(); e.stopPropagation();
  const btn=e.currentTarget;
  const faved=btn.textContent==='❤️';
  btn.textContent=faved?'🤍':'❤️';
  showToast(faved?'Removed from favourites':'Added to favourites ❤️');
  // In production: fetch('/api/toggle-fav.php?id='+restId,{method:'POST'})
}

// ── ADD TO CART ─────────────────────────────────────────────────
let cartCount=<?= $cart_count ?>;
function addToCart(itemId, name, price){
  <?php if (!isset($_SESSION['user_id'])): ?>
    showToast('Please sign in to add items 🔒');
    setTimeout(()=>window.location='/login.php',1200);
    return;
  <?php endif; ?>

  fetch('<?= BASE_URL ?>/cart/cart-add.php',{
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify({item_id:itemId})
  })
  .then(r=>r.json())
  .then(data=>{
    if(data.success){
      cartCount = data.cart_count || (cartCount + 1);
      document.getElementById('nav-cart-count').textContent=cartCount;
      document.getElementById('float-cart-count').textContent=cartCount;
      showToast(data.message || `${name} added to cart! ₹${price}`);
    } else {
      showToast(data.message || 'Failed to add item to cart');
    }
  })
  .catch(()=>{
    // Demo mode fallback
    cartCount++;
    document.getElementById('nav-cart-count').textContent=cartCount;
    document.getElementById('float-cart-count').textContent=cartCount;
    showToast(`${name} added to cart! ₹${price}`);
  });
}

// ── TOAST ───────────────────────────────────────────────────────
function showToast(msg){
  const t=document.getElementById('toast');
  const d=document.createElement('div');
  d.className='toast-item';
  d.innerHTML=`<span style="font-size:1rem">✅</span>${msg}`;
  t.appendChild(d);
  setTimeout(()=>d.classList.add('show'),10);
  setTimeout(()=>{d.classList.remove('show');setTimeout(()=>d.remove(),400);},2800);
}

// ── HERO SLIDER ─────────────────────────────────────────────────
(function(){
  const slides=document.querySelectorAll('#hero-slider .hero-slide');
  if(slides.length<=1) return;
  let cur=0;
  setInterval(()=>{
    slides[cur].classList.remove('active');
    cur=(cur+1)%slides.length;
    slides[cur].classList.add('active');
  }, 5000);
})();
</script>
</body>
</html>
