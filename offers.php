<?php
session_start();
require_once __DIR__ . '/db.php';

$user_id = $_SESSION['user_id'] ?? 0;

// ── TOP-RATED RESTAURANTS ────────────────────────────────────────
$featured_res = mysqli_query($conn,
    "SELECT r.*, c.name AS cuisine_name
     FROM restaurants r
     LEFT JOIN cuisines c ON r.cuisine_id = c.id
     WHERE r.status = 'approved'
     ORDER BY r.avg_rating DESC, r.total_ratings DESC
     LIMIT 12");

$offers = [];
while ($row = mysqli_fetch_assoc($featured_res)) $offers[] = $row;

// ── CART COUNT ───────────────────────────────────────────────────
$cart_count = 0;
if ($user_id) {
    $cq = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT SUM(quantity) as cnt FROM cart WHERE user_id = $user_id"));
    $cart_count = (int)($cq['cnt'] ?? 0);
}

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
function offerEmoji(string $name, array $emojis): string {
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
<title>Offers & Top Picks — KhaleeFood</title>
<meta name="description" content="Discover top-rated restaurants and exclusive offers on KhaleeFood.">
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
.nav-links{display:flex;gap:2rem;list-style:none}
.nav-links a{font-size:.86rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none}
.nav-links a:hover{color:var(--text)}
.nav-links a.active{color:var(--or)}
.nav-right{display:flex;gap:10px;align-items:center}
.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--text);padding:9px 20px;border-radius:50px;font-family:var(--fb);font-size:.85rem;cursor:none;text-decoration:none;transition:border-color .2s;position:relative}
.btn-ghost:hover{border-color:rgba(255,79,0,.3)}
.cart-badge{background:var(--or);color:#fff;font-size:.62rem;font-weight:700;width:17px;height:17px;border-radius:50%;display:flex;align-items:center;justify-content:center;position:absolute;top:-5px;right:-4px}
.btn-primary{background:var(--or);color:#fff;padding:9px 22px;border-radius:50px;font-family:var(--fb);font-size:.85rem;font-weight:500;border:none;cursor:none;text-decoration:none;transition:background .2s,box-shadow .2s}
.btn-primary:hover{background:var(--or2);box-shadow:0 0 20px var(--or-glow)}

/* PAGE HEADER */
.page-hero{padding:64px 5% 48px;border-bottom:1px solid var(--border);position:relative;overflow:hidden}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 60% 80% at 80% 50%,rgba(255,79,0,.06),transparent);pointer-events:none}
.hero-label{display:inline-flex;align-items:center;gap:8px;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);padding:5px 14px;border-radius:50px;font-size:.75rem;font-weight:500;color:var(--or2);margin-bottom:20px;letter-spacing:.4px}
.hero-label::before{content:'';width:6px;height:6px;border-radius:50%;background:var(--or);animation:pulse 1.5s infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.5)}}
.page-title{font-family:var(--fd);font-size:clamp(2rem,4vw,3.2rem);font-weight:800;letter-spacing:-1.5px;line-height:1.1;margin-bottom:12px}
.page-title span{color:var(--or)}
.page-sub{font-size:1rem;color:var(--muted);max-width:520px;line-height:1.7}

/* STATS ROW */
.stats-row{display:flex;gap:32px;margin-top:36px;flex-wrap:wrap}
.stat{display:flex;flex-direction:column;gap:4px}
.stat-val{font-family:var(--fd);font-size:1.8rem;font-weight:800;color:var(--or2)}
.stat-lbl{font-size:.78rem;color:var(--muted);letter-spacing:.3px}

/* SECTION */
.page{max-width:1200px;margin:0 auto;padding:52px 5%}
.sec-header{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:32px;flex-wrap:wrap;gap:12px}
.sec-title{font-family:var(--fd);font-size:1.6rem;font-weight:700;letter-spacing:-.8px}
.sec-title span{color:var(--or)}
.sec-sub{font-size:.84rem;color:var(--muted);margin-top:4px}
.see-all{font-size:.82rem;color:var(--or2);text-decoration:none;display:flex;align-items:center;gap:5px;transition:gap .2s;cursor:none;white-space:nowrap}
.see-all:hover{gap:9px}

/* OFFER GRID */
.offer-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px}

/* OFFER CARD */
.offer-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;text-decoration:none;color:inherit;cursor:none;transition:transform .35s cubic-bezier(.23,1,.32,1),border-color .3s,box-shadow .3s;position:relative}
.offer-card:hover{transform:translateY(-8px) scale(1.01);border-color:rgba(255,79,0,.28);box-shadow:0 24px 60px rgba(0,0,0,.45)}
.offer-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--or),var(--or2));opacity:0;transition:opacity .3s}
.offer-card:hover::before{opacity:1}

/* Card image */
.offer-img{height:185px;position:relative;overflow:hidden;background:var(--dk3);display:flex;align-items:center;justify-content:center;font-size:5rem}
.offer-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s cubic-bezier(.23,1,.32,1)}
.offer-card:hover .offer-img img{transform:scale(1.08)}
.offer-img .emoji-bg{transition:transform .4s cubic-bezier(.23,1,.32,1)}
.offer-card:hover .emoji-bg{transform:scale(1.06) rotate(5deg)}

/* Rating badge on image */
.img-badge{position:absolute;top:10px;right:10px;background:rgba(8,6,4,.85);backdrop-filter:blur(8px);border:1px solid rgba(255,79,0,.25);padding:4px 10px;border-radius:50px;font-size:.78rem;color:#FFB300;display:flex;align-items:center;gap:4px}
.status-dot{position:absolute;top:10px;left:10px;width:8px;height:8px;border-radius:50%;background:#22C55E;box-shadow:0 0 8px rgba(34,197,94,.6)}

/* Card body */
.offer-body{padding:18px}
.offer-name{font-family:var(--fd);font-size:1.05rem;font-weight:700;letter-spacing:-.3px;margin-bottom:5px}
.offer-cuisine{font-size:.78rem;color:var(--muted);margin-bottom:14px}
.offer-footer{display:flex;align-items:center;justify-content:space-between;padding-top:12px;border-top:1px solid var(--border)}
.offer-meta{display:flex;flex-direction:column;gap:3px}
.offer-meta-row{font-size:.75rem;color:var(--muted)}
.offer-meta-row strong{color:var(--text);font-weight:600}
.top-badge{display:inline-flex;align-items:center;gap:5px;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);padding:5px 12px;border-radius:50px;font-size:.75rem;font-weight:600;color:var(--or2)}

/* PROMO BANNER */
.promo-banner{background:linear-gradient(135deg,rgba(255,79,0,.12),rgba(255,122,61,.06));border:1px solid rgba(255,79,0,.2);border-radius:24px;padding:40px 48px;margin-bottom:52px;display:flex;align-items:center;justify-content:space-between;gap:32px;flex-wrap:wrap;position:relative;overflow:hidden}
.promo-banner::before{content:'';position:absolute;right:-60px;top:-60px;width:260px;height:260px;border-radius:50%;background:rgba(255,79,0,.06);pointer-events:none}
.promo-text{}
.promo-tag{font-size:.75rem;font-weight:600;color:var(--or);letter-spacing:.5px;text-transform:uppercase;margin-bottom:10px}
.promo-title{font-family:var(--fd);font-size:1.9rem;font-weight:800;letter-spacing:-1px;margin-bottom:8px}
.promo-title span{color:var(--or)}
.promo-desc{font-size:.9rem;color:var(--muted);line-height:1.6;max-width:380px}
.promo-cta{flex-shrink:0}
.promo-btn{display:inline-flex;align-items:center;gap:8px;background:var(--or);color:#fff;padding:14px 28px;border-radius:12px;font-family:var(--fd);font-size:.95rem;font-weight:700;text-decoration:none;cursor:none;transition:background .2s,transform .15s,box-shadow .2s}
.promo-btn:hover{background:var(--or2);transform:translateY(-2px);box-shadow:0 8px 24px var(--or-glow)}

/* EMPTY STATE */
.empty-state{text-align:center;padding:80px 24px}
.empty-icon{font-size:5rem;display:block;margin-bottom:20px;opacity:.5}
.empty-title{font-family:var(--fd);font-size:1.6rem;font-weight:700;margin-bottom:10px}
.empty-sub{font-size:.9rem;color:var(--muted);margin-bottom:28px;line-height:1.6}

/* REVEAL */
.reveal{opacity:0;transform:translateY(24px);transition:opacity .6s cubic-bezier(.23,1,.32,1),transform .6s cubic-bezier(.23,1,.32,1)}
.reveal.visible{opacity:1;transform:none}
.offer-card.reveal{transition-delay:calc(var(--i,0) * 0.07s)}

@media(max-width:700px){
  .page-hero{padding:44px 5% 36px}
  .promo-banner{padding:28px 24px}
  .offer-grid{grid-template-columns:1fr}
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
    <li><a href="<?= BASE_URL ?>/index.php">Restaurants</a></li>
    <li><a href="<?= BASE_URL ?>/offers.php" class="active">Offers</a></li>
  </ul>
  <div class="nav-right">
    <?php if ($user_id): ?>
      <a href="<?= BASE_URL ?>/cart/cart.php" class="btn-ghost">
        🛒 Cart
        <?php if ($cart_count > 0): ?>
          <span class="cart-badge"><?= $cart_count ?></span>
        <?php endif; ?>
      </a>
      <a href="<?= BASE_URL ?>/profile.php" class="btn-ghost">👤 Profile</a>
      <a href="<?= BASE_URL ?>/logout.php" class="btn-ghost">Logout</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/login.php" class="btn-ghost">Sign in</a>
      <a href="<?= BASE_URL ?>/register.php" class="btn-primary">Sign up</a>
    <?php endif; ?>
  </div>
</nav>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="hero-label">🎁 Handpicked for you</div>
  <h1 class="page-title">Top <span>Picks</span> &amp; Offers</h1>
  <p class="page-sub">Discover our highest-rated restaurants and exclusive deals — curated fresh, every day.</p>
  <div class="stats-row">
    <div class="stat">
      <span class="stat-val"><?= count($offers) ?>+</span>
      <span class="stat-lbl">Featured restaurants</span>
    </div>
    <div class="stat">
      <span class="stat-val">30</span>
      <span class="stat-lbl">Min delivery</span>
    </div>
    <div class="stat">
      <span class="stat-val">₹0</span>
      <span class="stat-lbl">Booking fee</span>
    </div>
  </div>
</div>

<!-- MAIN -->
<div class="page">

  <!-- PROMO BANNER -->
  <div class="promo-banner reveal">
    <div class="promo-text">
      <div class="promo-tag">🔥 Limited time</div>
      <div class="promo-title">Free delivery on your <span>first order</span></div>
      <p class="promo-desc">Order from any restaurant and get free delivery — no minimum order required for new customers.</p>
    </div>
    <div class="promo-cta">
      <a href="<?= BASE_URL ?>/index.php" class="promo-btn">Order now →</a>
    </div>
  </div>

  <!-- RESTAURANT GRID -->
  <div class="sec-header reveal">
    <div>
      <div class="sec-title">Top <span>Rated</span> Restaurants</div>
      <div class="sec-sub">Sorted by customer rating — the best of the best</div>
    </div>
    <a href="<?= BASE_URL ?>/index.php" class="see-all">Browse all →</a>
  </div>

  <?php if (empty($offers)): ?>
  <div class="empty-state">
    <span class="empty-icon">🍽️</span>
    <div class="empty-title">No offers right now</div>
    <p class="empty-sub">Check back soon — new restaurants and deals are added daily!</p>
    <a href="<?= BASE_URL ?>/index.php" style="display:inline-block;background:var(--or);color:#fff;padding:12px 28px;border-radius:50px;text-decoration:none;font-size:.9rem;font-weight:500;cursor:none">Explore restaurants →</a>
  </div>
  <?php else: ?>
  <div class="offer-grid">
    <?php foreach ($offers as $i => $offer):
      $emoji = offerEmoji($offer['name'], $food_emojis);
      $rating = number_format((float)$offer['avg_rating'], 1);
    ?>
    <a class="offer-card reveal" href="<?= BASE_URL ?>/restaurant.php?id=<?= $offer['id'] ?>" style="--i:<?= $i ?>">
      <div class="offer-img">
        <div class="status-dot"></div>
        <?php if (!empty($offer['image'])): ?>
          <img src="<?= BASE_URL ?>/uploads/restaurants/<?= htmlspecialchars($offer['image']) ?>" alt="<?= htmlspecialchars($offer['name']) ?>">
        <?php else: ?>
          <span class="emoji-bg"><?= $emoji ?></span>
        <?php endif; ?>
        <div class="img-badge">⭐ <?= $rating ?></div>
      </div>
      <div class="offer-body">
        <div class="offer-name"><?= htmlspecialchars($offer['name']) ?></div>
        <div class="offer-cuisine"><?= htmlspecialchars($offer['cuisine_name'] ?: 'Multi-cuisine') ?></div>
        <div class="offer-footer">
          <div class="offer-meta">
            <div class="offer-meta-row">⏱ <strong><?= $offer['delivery_time'] ?? 30 ?> min</strong> delivery</div>
            <div class="offer-meta-row">📦 Min ₹<strong><?= number_format($offer['min_order'] ?? 0) ?></strong></div>
          </div>
          <div class="top-badge">🏆 Top rated</div>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</div>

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
</script>
</body>
</html>
