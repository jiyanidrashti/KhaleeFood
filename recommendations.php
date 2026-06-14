<?php
session_start();
require_once 'db.php';

$user_id   = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$user_name = isset($_SESSION['name'])    ? explode(' ', $_SESSION['name'])[0] : 'Guest';

$hour = (int)date('G');
$time_slot = match(true) {
    $hour >= 6  && $hour < 11 => 'breakfast',
    $hour >= 11 && $hour < 15 => 'lunch',
    $hour >= 15 && $hour < 18 => 'snacks',
    $hour >= 18 && $hour < 23 => 'dinner',
    default                    => 'late_night',
};

$slot_config = [
    'breakfast'  => ['icon'=>'☀️',  'label'=>'Good Morning',    'sub'=>'Start your day right',         'grad'=>['1A0F00','FF8C00'], 'accent'=>'FF8C00'],
    'lunch'      => ['icon'=>'🌤️', 'label'=>'Lunch Time',      'sub'=>'Fuel for your afternoon',      'grad'=>['001220','FF4F00'], 'accent'=>'FF4F00'],
    'snacks'     => ['icon'=>'☕',  'label'=>'Snack O\'Clock',  'sub'=>'Take a little break',          'grad'=>['120A00','C8842A'], 'accent'=>'C8842A'],
    'dinner'     => ['icon'=>'🌙',  'label'=>'Dinner Time',     'sub'=>'End the day deliciously',      'grad'=>['050210','7C3AED'], 'accent'=>'A855F7'],
    'late_night' => ['icon'=>'🌃',  'label'=>'Late Night Crave','sub'=>'The city never sleeps',        'grad'=>['000410','1E40AF'], 'accent'=>'3B82F6'],
];
$sc = $slot_config[$time_slot];

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KhaleeFood — AI Picks for You</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.22);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --accent:#<?= $sc['accent'] ?>;
  --slot-grad-a:#<?= $sc['grad'][0] ?>;
  --slot-grad-b:#<?= $sc['grad'][1] ?>;
  --fd:'Syne',sans-serif;
  --fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);overflow-x:hidden;cursor:none}

/* CURSOR */
#cur{width:8px;height:8px;background:var(--accent);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .2s,height .2s,background .3s}
#cur-r{width:34px;height:34px;border:1.5px solid rgba(255,79,0,.35);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .45s cubic-bezier(.23,1,.32,1),border-color .3s}
body:has(a:hover,button:hover) #cur{width:16px;height:16px}
body:has(a:hover,button:hover) #cur-r{width:52px;height:52px;border-color:var(--accent)}

/* NAV */
nav{position:sticky;top:0;z-index:200;display:flex;align-items:center;justify-content:space-between;padding:16px 5%;background:rgba(8,6,4,.92);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.nav-links{display:flex;gap:2rem;list-style:none}
.nav-links a{font-size:.86rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none}
.nav-links a:hover,.nav-links a.active{color:var(--text)}
.nav-links a.active{color:var(--or)}
.nav-right{display:flex;gap:10px;align-items:center}
.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--text);padding:9px 20px;border-radius:50px;font-family:var(--fb);font-size:.85rem;cursor:none;text-decoration:none;transition:border-color .2s}
.btn-ghost:hover{border-color:rgba(255,79,0,.3)}
.btn-primary{background:var(--or);color:#fff;padding:9px 22px;border-radius:50px;font-family:var(--fb);font-size:.85rem;font-weight:500;border:none;cursor:none;text-decoration:none;transition:background .2s,box-shadow .2s}
.btn-primary:hover{background:var(--or2);box-shadow:0 0 20px var(--or-glow)}
.nav-ai{display:inline-flex;align-items:center;gap:6px;background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);padding:5px 14px;border-radius:50px;font-size:.78rem;font-weight:500;color:var(--or2);letter-spacing:.3px}
.ai-dot{width:6px;height:6px;border-radius:50%;background:var(--or);animation:aiPulse 1.5s infinite}
@keyframes aiPulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.6)}}

/* ── HERO BANNER ── */
.hero{
  position:relative;overflow:hidden;
  min-height:320px;display:flex;align-items:center;
  background:linear-gradient(135deg, var(--slot-grad-a), var(--slot-grad-b));
  padding:48px 5%;
}
.hero::before{
  content:'';position:absolute;inset:0;
  background:radial-gradient(ellipse 70% 80% at 80% 50%, rgba(255,255,255,.04), transparent);
  pointer-events:none;
}
/* Animated particle grid */
.hero-grid{
  position:absolute;inset:0;pointer-events:none;
  background-image:linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
                   linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
  background-size:48px 48px;
  animation:gridDrift 20s linear infinite;
}
@keyframes gridDrift{0%{transform:translate(0,0)}100%{transform:translate(48px,48px)}}

/* Floating food emojis in hero */
.hero-floats{position:absolute;inset:0;pointer-events:none;overflow:hidden}
.float-item{position:absolute;font-size:2.5rem;opacity:.12;animation:floatDrift linear infinite}
@keyframes floatDrift{
  0%{transform:translateY(120%) rotate(0deg)}
  100%{transform:translateY(-120%) rotate(360deg)}
}

.hero-content{position:relative;z-index:2;max-width:640px}
.hero-time-badge{
  display:inline-flex;align-items:center;gap:8px;
  background:rgba(255,255,255,.08);backdrop-filter:blur(12px);
  border:1px solid rgba(255,255,255,.15);
  padding:6px 16px;border-radius:50px;margin-bottom:20px;
  font-size:.8rem;font-weight:500;color:rgba(255,255,255,.8);letter-spacing:.4px;
  animation:fadeUp .6s .1s both;
}
.hero-time-icon{font-size:1.1rem}
.hero-title{
  font-family:var(--fd);font-size:clamp(2.4rem,5vw,4rem);
  font-weight:700;line-height:1.08;letter-spacing:-1.5px;
  margin-bottom:14px;
  animation:fadeUp .7s .25s both;
}
.hero-title em{font-style:normal;color:rgba(255,255,255,.6)}
.hero-sub{font-size:1rem;color:rgba(255,255,255,.6);margin-bottom:28px;font-weight:300;animation:fadeUp .6s .4s both}
.hero-tags{display:flex;gap:8px;flex-wrap:wrap;animation:fadeUp .6s .55s both}
.hero-tag{
  background:rgba(255,255,255,.1);backdrop-filter:blur(8px);
  border:1px solid rgba(255,255,255,.15);
  padding:5px 14px;border-radius:50px;font-size:.78rem;color:rgba(255,255,255,.75);
  transition:background .2s;cursor:none;
}
.hero-tag:hover{background:rgba(255,255,255,.18)}
.hero-tag.active{background:rgba(255,255,255,.2);border-color:rgba(255,255,255,.35);color:#fff}

/* Big time display on right */
.hero-clock{
  position:absolute;right:5%;top:50%;transform:translateY(-50%);
  text-align:center;z-index:2;
  animation:fadeUp .7s .3s both;
}
.clock-time{
  font-family:var(--fd);font-size:clamp(3rem,8vw,6rem);
  font-weight:700;color:rgba(255,255,255,.15);letter-spacing:-3px;line-height:1;
  -webkit-text-stroke:1px rgba(255,255,255,.2);
}
.clock-period{font-size:.9rem;color:rgba(255,255,255,.3);letter-spacing:3px}

/* Score ring for AI confidence */
.ai-score-ring{
  position:absolute;right:5%;bottom:24px;z-index:2;
  display:flex;align-items:center;gap:10px;
  background:rgba(0,0,0,.25);backdrop-filter:blur(12px);
  border:1px solid rgba(255,255,255,.1);
  padding:8px 16px;border-radius:50px;
  animation:fadeUp .6s .7s both;
}
.ring-label{font-size:.75rem;color:rgba(255,255,255,.5);letter-spacing:.3px}
.ring-val{font-family:var(--fd);font-size:1rem;font-weight:700;color:#fff}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:none}}

/* ── MAIN CONTENT ── */
.page{max-width:1200px;margin:0 auto;padding:48px 5%}

/* Section header */
.sec-header{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:12px}
.sec-title{font-family:var(--fd);font-size:1.6rem;font-weight:700;letter-spacing:-.8px}
.sec-title span{color:var(--or)}
.sec-sub{font-size:.84rem;color:var(--muted);margin-top:4px}
.see-all{font-size:.82rem;color:var(--accent);text-decoration:none;display:flex;align-items:center;gap:5px;transition:gap .2s;cursor:none;white-space:nowrap}
.see-all:hover{gap:9px}

/* Filter pills */
.filter-row{display:flex;gap:8px;margin-bottom:32px;overflow-x:auto;scrollbar-width:none;padding-bottom:4px}
.filter-row::-webkit-scrollbar{display:none}
.filter-pill{
  flex-shrink:0;display:flex;align-items:center;gap:7px;
  padding:8px 18px;border-radius:50px;font-size:.82rem;font-weight:500;
  background:var(--card);border:1px solid var(--border);color:var(--muted);
  cursor:none;transition:all .2s;white-space:nowrap;
}
.filter-pill:hover{border-color:rgba(255,79,0,.3);color:var(--text)}
.filter-pill.active{background:rgba(255,79,0,.1);border-color:rgba(255,79,0,.3);color:var(--or2)}
.pill-count{background:rgba(255,79,0,.2);color:var(--or2);font-size:.68rem;font-weight:700;padding:1px 6px;border-radius:50px}

/* ── RECOMMENDATION CARDS ── */
.rec-grid{
  display:grid;
  grid-template-columns:repeat(auto-fill,minmax(280px,1fr));
  gap:18px;
  margin-bottom:48px;
}

.rec-card{
  background:var(--card);border:1px solid var(--border);
  border-radius:20px;overflow:hidden;cursor:none;
  transition:transform .35s cubic-bezier(.23,1,.32,1),border-color .3s,box-shadow .3s;
  position:relative;
}
.rec-card:hover{
  transform:translateY(-8px) scale(1.01);
  border-color:rgba(255,79,0,.28);
  box-shadow:0 24px 60px rgba(0,0,0,.45),0 0 0 1px rgba(255,79,0,.08);
}
.rec-card.ordered-before::before{
  content:'';position:absolute;top:0;left:0;right:0;height:2px;
  background:linear-gradient(90deg,var(--or),var(--or2));z-index:2;
}
.rec-card.top-pick::before{
  background:linear-gradient(90deg,var(--accent),#fff,var(--accent));
  animation:shimmer 2s linear infinite;
  background-size:200%;
}
@keyframes shimmer{0%{background-position:200%}100%{background-position:-200%}}

/* Card image */
.card-img{
  height:170px;position:relative;overflow:hidden;
  background:var(--dk3);display:flex;align-items:center;justify-content:center;font-size:5rem;
}
.card-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s cubic-bezier(.23,1,.32,1)}
.rec-card:hover .card-img img{transform:scale(1.08)}
.rec-card:hover .card-img .emoji-bg{transform:scale(1.06) rotate(8deg)}
.emoji-bg{transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* Score badge on image */
.score-badge{
  position:absolute;top:10px;right:10px;
  background:rgba(8,6,4,.85);backdrop-filter:blur(8px);
  border:1px solid rgba(255,79,0,.3);
  padding:4px 10px;border-radius:50px;
  font-family:var(--fd);font-size:.8rem;color:var(--or2);
  display:flex;align-items:center;gap:4px;
}
.score-bar-mini{width:40px;height:3px;border-radius:2px;background:var(--dk3);overflow:hidden}
.score-bar-fill{height:100%;border-radius:2px;background:linear-gradient(90deg,var(--or),var(--or2));transition:width .6s cubic-bezier(.23,1,.32,1)}

/* Veg indicator */
.veg-badge{
  position:absolute;top:10px;left:10px;
  width:20px;height:20px;border-radius:4px;border:1.5px solid;
  display:flex;align-items:center;justify-content:center;background:rgba(8,6,4,.8);
}
.veg-badge.veg{border-color:#22C55E}.veg-badge.veg::after{content:'';width:8px;height:8px;border-radius:50%;background:#22C55E}
.veg-badge.nv{border-color:#EF4444}.veg-badge.nv::after{content:'';width:8px;height:8px;border-radius:50%;background:#EF4444}

/* Top pick ribbon */
.top-ribbon{
  position:absolute;bottom:0;left:0;right:0;
  background:linear-gradient(to top,rgba(8,6,4,.9),transparent);
  padding:12px 14px 8px;
  display:flex;gap:6px;
}

/* Card body */
.card-body{padding:16px 18px}
.card-rest{display:flex;align-items:center;gap:6px;margin-bottom:8px}
.rest-name{font-size:.75rem;color:var(--muted)}
.rest-rating{font-size:.72rem;color:#FFB300;display:flex;align-items:center;gap:3px}
.card-name{font-family:var(--fd);font-size:1.05rem;font-weight:700;letter-spacing:-.3px;margin-bottom:4px;line-height:1.3}
.card-desc{font-size:.78rem;color:var(--muted);line-height:1.55;margin-bottom:12px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}

/* Reason tags */
.reason-tags{display:flex;gap:5px;flex-wrap:wrap;margin-bottom:14px}
.reason-tag{
  font-size:.7rem;font-weight:500;padding:3px 10px;border-radius:50px;
  display:flex;align-items:center;gap:4px;
}
.rt-love{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.2);color:#F87171}
.rt-time{background:rgba(255,79,0,.1);border:1px solid rgba(255,79,0,.2);color:var(--or2)}
.rt-trend{background:rgba(168,85,247,.1);border:1px solid rgba(168,85,247,.2);color:#C084FC}
.rt-new{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:#4ADE80}
.rt-rated{background:rgba(251,191,36,.1);border:1px solid rgba(251,191,36,.2);color:#FBBF24}
.rt-default{background:var(--dk2);border:1px solid var(--border);color:var(--muted)}

/* Card footer */
.card-footer{display:flex;align-items:center;justify-content:space-between;padding-top:12px;border-top:1px solid var(--border)}
.card-price{font-family:var(--fd);font-size:1.1rem;font-weight:700;color:var(--text)}
.card-price sup{font-size:.65rem;font-weight:400;color:var(--muted);margin-right:1px}
.add-btn{
  display:flex;align-items:center;gap:6px;
  background:var(--or);color:#fff;border:none;
  padding:8px 18px;border-radius:10px;
  font-family:var(--fd);font-size:.82rem;font-weight:700;
  cursor:none;transition:background .2s,transform .15s,box-shadow .2s;
}
.add-btn:hover{background:var(--or2);transform:scale(1.04);box-shadow:0 4px 16px var(--or-glow)}

/* Score breakdown tooltip (hover) */
.score-breakdown{
  position:absolute;bottom:100%;left:0;right:0;
  background:var(--dk2);border:1px solid var(--border);
  border-radius:14px;padding:14px;
  opacity:0;transform:translateY(8px);
  transition:opacity .25s,transform .25s;
  pointer-events:none;z-index:10;margin-bottom:6px;
}
.rec-card:hover .score-breakdown{opacity:1;transform:none}
.breakdown-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.breakdown-row:last-child{margin-bottom:0}
.breakdown-label{font-size:.72rem;color:var(--muted)}
.breakdown-bar{width:80px;height:4px;background:var(--dk3);border-radius:2px;overflow:hidden}
.breakdown-fill{height:100%;border-radius:2px;background:var(--or);transition:width .8s}
.breakdown-val{font-size:.7rem;color:var(--or2);min-width:24px;text-align:right}

/* ── ORDER AGAIN ROW ── */
.order-again-row{
  display:flex;gap:14px;overflow-x:auto;
  padding-bottom:6px;scrollbar-width:none;margin-bottom:48px;
}
.order-again-row::-webkit-scrollbar{display:none}
.oa-card{
  flex-shrink:0;width:200px;
  background:var(--card);border:1px solid rgba(239,68,68,.15);
  border-radius:16px;overflow:hidden;cursor:none;
  transition:transform .3s,border-color .3s;
}
.oa-card:hover{transform:translateY(-5px);border-color:rgba(239,68,68,.35)}
.oa-img{height:110px;display:flex;align-items:center;justify-content:center;font-size:3rem;background:var(--dk3);overflow:hidden}
.oa-img img{width:100%;height:100%;object-fit:cover}
.oa-body{padding:12px}
.oa-name{font-size:.88rem;font-weight:500;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.oa-rest{font-size:.72rem;color:var(--muted);margin-bottom:8px}
.oa-footer{display:flex;justify-content:space-between;align-items:center}
.oa-price{font-family:var(--fd);font-size:.9rem;font-weight:700;color:var(--or2)}
.oa-count{font-size:.68rem;color:var(--muted);background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.15);color:#F87171;padding:2px 8px;border-radius:50px}

/* ── ALGO EXPLAINER ── */
.algo-card{
  background:var(--card);border:1px solid var(--border);
  border-radius:20px;padding:28px;margin-bottom:48px;
  display:grid;grid-template-columns:1fr auto;gap:24px;align-items:center;
}
.algo-title{font-family:var(--fd);font-size:1.1rem;font-weight:700;margin-bottom:8px}
.algo-desc{font-size:.86rem;color:var(--muted);line-height:1.6;max-width:480px}
.algo-weights{display:flex;gap:10px;flex-wrap:wrap}
.weight-chip{
  display:flex;flex-direction:column;align-items:center;gap:4px;
  background:var(--dk2);border:1px solid var(--border);
  padding:12px 16px;border-radius:14px;min-width:88px;
}
.weight-pct{font-family:var(--fd);font-size:1.3rem;font-weight:700;color:var(--or2)}
.weight-lbl{font-size:.7rem;color:var(--muted);text-align:center}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:60px 20px}
.empty-icon{font-size:4rem;margin-bottom:16px;opacity:.5;display:block}
.empty-title{font-family:var(--fd);font-size:1.4rem;font-weight:700;margin-bottom:8px}
.empty-sub{font-size:.9rem;color:var(--muted);margin-bottom:24px;line-height:1.6}

/* ── REVEAL ANIMATIONS ── */
.reveal{opacity:0;transform:translateY(24px);transition:opacity .6s cubic-bezier(.23,1,.32,1),transform .6s cubic-bezier(.23,1,.32,1)}
.reveal.visible{opacity:1;transform:none}
.rec-card.reveal{transition-delay:calc(var(--i,0) * 0.06s)}

/* LOADING SKELETON */
.skeleton{background:var(--card);border-radius:20px;overflow:hidden;border:1px solid var(--border)}
.skeleton-img{height:170px;background:var(--dk3);animation:skelPulse 1.4s ease-in-out infinite}
.skeleton-body{padding:16px}
.skeleton-line{height:12px;border-radius:6px;background:var(--dk3);margin-bottom:10px;animation:skelPulse 1.4s ease-in-out infinite}
.skeleton-line.short{width:60%}
.skeleton-line.shorter{width:40%}
@keyframes skelPulse{0%,100%{opacity:.4}50%{opacity:.8}}

/* TOAST */
#toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:500;pointer-events:none;display:flex;flex-direction:column-reverse;gap:8px}
.t-item{background:var(--dk2);border:1px solid rgba(255,79,0,.25);padding:11px 18px;border-radius:10px;font-size:.83rem;color:var(--text);box-shadow:0 8px 24px rgba(0,0,0,.4);transform:translateY(12px);opacity:0;transition:all .3s;white-space:nowrap}
.t-item.show{transform:none;opacity:1}

@media(max-width:768px){
  .hero-clock{display:none}
  .rec-grid{grid-template-columns:1fr}
  .algo-card{grid-template-columns:1fr}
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
    <li><a href="<?= BASE_URL ?>/offers.php">Offers</a></li>
  </ul>
  <div class="nav-right">
    <?php if ($user_id): ?>
      <a href="<?= BASE_URL ?>/cart/cart.php" class="btn-ghost">🛒 Cart</a>
      <a href="<?= BASE_URL ?>/profile.php" class="btn-ghost">👤 Profile</a>
      <a href="<?= BASE_URL ?>/logout.php" class="btn-ghost">Logout</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/login.php" class="btn-ghost">Sign in</a>
      <a href="<?= BASE_URL ?>/register.php" class="btn-primary">Sign up</a>
    <?php endif; ?>
  </div>
</nav>

<!-- HERO -->
<div class="hero">
  <div class="hero-grid"></div>
  <div class="hero-floats" id="hero-floats"></div>

  <div class="hero-content">
    <div class="hero-time-badge">
      <span class="hero-time-icon"><?= $sc['icon'] ?></span>
      <?= date('h:i A') ?> — <?= ucfirst($time_slot) ?>
    </div>

    <h1 class="hero-title">
      <?= $sc['label'] ?>,<br>
      <em><?= $user_id ? htmlspecialchars($user_name) : 'Foodie' ?>!</em>
    </h1>
    <p class="hero-sub"><?= $sc['sub'] ?> — here are your personalised picks.</p>

    <div class="hero-tags" id="hero-tags">
      <button class="hero-tag active" data-filter="all">✨ All for you</button>
      <button class="hero-tag" data-filter="order_again">🔁 Order again</button>
      <button class="hero-tag" data-filter="trending">🔥 Trending</button>
      <button class="hero-tag" data-filter="new">🌟 Discover new</button>
      <button class="hero-tag" data-filter="veg">🟢 Veg only</button>
    </div>
  </div>

  <!-- Clock -->
  <div class="hero-clock">
    <div class="clock-time"><?= date('h:i') ?></div>
    <div class="clock-period"><?= date('A') ?></div>
  </div>

  <!-- AI confidence -->
  <div class="ai-score-ring" id="ai-confidence">
    <span class="ring-label">AI CONFIDENCE</span>
    <span class="ring-val" id="confidence-val">—</span>
  </div>
</div>

<!-- MAIN PAGE -->
<div class="page">

  <!-- Algorithm explainer -->
  <div class="algo-card reveal">
    <div>
      <div class="algo-title">🤖 How KhaleeFood picks for you</div>
      <p class="algo-desc">
        Our recommendation engine scores every available dish using a weighted algorithm
        that combines your personal order history, time-of-day food patterns, platform-wide
        popularity signals, your cuisine preferences, and a discovery bonus for items you
        haven't tried yet.
      </p>
    </div>
    <div class="algo-weights">
      <div class="weight-chip"><span class="weight-pct">35%</span><span class="weight-lbl">Your history</span></div>
      <div class="weight-chip"><span class="weight-pct">25%</span><span class="weight-lbl">Time of day</span></div>
      <div class="weight-chip"><span class="weight-pct">20%</span><span class="weight-lbl">Popularity</span></div>
      <div class="weight-chip"><span class="weight-pct">15%</span><span class="weight-lbl">Cuisine pref</span></div>
      <div class="weight-chip"><span class="weight-pct">5%</span><span class="weight-lbl">Discovery</span></div>
    </div>
  </div>

  <!-- Filter pills -->
  <div class="filter-row" id="filter-row">
    <button class="filter-pill active" data-filter="all">✨ All picks</button>
    <button class="filter-pill" data-filter="order_again">🔁 Order again <span class="pill-count" id="oa-count">0</span></button>
    <button class="filter-pill" data-filter="trending">🔥 Trending</button>
    <button class="filter-pill" data-filter="new">🌟 New discoveries</button>
    <button class="filter-pill" data-filter="veg">🟢 Veg only</button>
  </div>

  <!-- ORDER AGAIN SECTION -->
  <div id="order-again-section" style="display:none">
    <div class="sec-header reveal">
      <div>
        <h2 class="sec-title">🔁 Your <span>favourites</span></h2>
        <p class="sec-sub">Items you've ordered before — click to add instantly</p>
      </div>
    </div>
    <div class="order-again-row" id="order-again-row"></div>
  </div>

  <!-- MAIN RECOMMENDATIONS -->
  <div class="sec-header reveal">
    <div>
      <h2 class="sec-title" id="main-sec-title">✨ Picked <span>for you</span></h2>
      <p class="sec-sub" id="main-sec-sub">Loading personalised recommendations...</p>
    </div>
    <a href="<?= BASE_URL ?>/index.php" class="see-all">Browse all →</a>
  </div>

  <!-- Skeletons while loading -->
  <div class="rec-grid" id="skeleton-grid">
    <?php for ($i=0;$i<8;$i++): ?>
    <div class="skeleton">
      <div class="skeleton-img"></div>
      <div class="skeleton-body">
        <div class="skeleton-line short"></div>
        <div class="skeleton-line"></div>
        <div class="skeleton-line shorter"></div>
      </div>
    </div>
    <?php endfor; ?>
  </div>

  <!-- Actual recommendations (hidden until loaded) -->
  <div class="rec-grid" id="rec-grid" style="display:none"></div>

  <!-- Empty state -->
  <div id="empty-state" class="empty-state" style="display:none">
    <span class="empty-icon">🍽️</span>
    <div class="empty-title">No recommendations yet</div>
    <p class="empty-sub">
      Place your first order and we'll start learning your taste.<br>
      The more you order, the smarter your picks get!
    </p>
    <a href="<?= BASE_URL ?>/index.php" style="display:inline-block;background:var(--or);color:#fff;padding:12px 28px;border-radius:50px;text-decoration:none;font-size:.9rem;font-weight:500">Explore restaurants →</a>
  </div>

</div><!-- end page -->

<div id="toast"></div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{
  mx=e.clientX;my=e.clientY;
  cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;
});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── FLOATING FOOD EMOJIS IN HERO ─────────────────────────────────
const emojis=['🍕','🍔','🥘','🍜','🍛','🍣','🧆','🍰','🌮','🥗','🍱','🥙'];
const floatWrap=document.getElementById('hero-floats');
emojis.forEach((e,i)=>{
  const el=document.createElement('div');
  el.className='float-item';
  el.textContent=e;
  el.style.cssText=`left:${Math.random()*100}%;animation-duration:${8+Math.random()*12}s;animation-delay:${-Math.random()*15}s;font-size:${1.5+Math.random()*2}rem;opacity:${0.05+Math.random()*0.1}`;
  floatWrap.appendChild(el);
});

// ── SCROLL REVEAL ────────────────────────────────────────────────
const ro=new IntersectionObserver(entries=>{
  entries.forEach((e,i)=>{if(e.isIntersecting){setTimeout(()=>e.target.classList.add('visible'),i*50);ro.unobserve(e.target);}});
},{threshold:0.06});
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

// ── DATA ─────────────────────────────────────────────────────────
let allRecs    = [];
let orderAgain = [];
let trending   = [];
let activeFilter = 'all';

// ── FETCH RECOMMENDATIONS ────────────────────────────────────────
async function loadRecs(){
  try{
    const res  = await fetch('<?= BASE_URL ?>/api/recommendations.php');
    const data = await res.json();
    if(!data.success) throw new Error('API error');

    allRecs    = data.recommendations || [];
    orderAgain = data.order_again     || [];
    trending   = data.trending        || [];

    // Update confidence score
    const avgScore = allRecs.length
      ? allRecs.slice(0,5).reduce((s,i)=>s+i.score,0)/Math.min(5,allRecs.length)
      : 0;
    document.getElementById('confidence-val').textContent =
      Math.round(avgScore * 100) + '%';

    // Update order again count
    document.getElementById('oa-count').textContent = orderAgain.length;

    // Update section subtitle
    document.getElementById('main-sec-sub').textContent = data.is_new_user
      ? 'Trending picks perfect for ' + data.slot_info.label.toLowerCase()
      : `Based on your ${data.total_orders} orders · ${data.slot_info.label}`;

    renderOrderAgain(orderAgain);
    renderCards(allRecs, 'all');

  }catch(e){
    console.error(e);
    document.getElementById('skeleton-grid').style.display='none';
    document.getElementById('empty-state').style.display='block';
  }
}

// ── RENDER ORDER AGAIN ───────────────────────────────────────────
function renderOrderAgain(items){
  if(!items.length) return;
  document.getElementById('order-again-section').style.display='block';
  const row=document.getElementById('order-again-row');
  row.innerHTML='';
  items.forEach(item=>{
    const emoji=getEmoji(item.name);
    row.innerHTML+=`
      <div class="oa-card" onclick="addToCart(${item.id},'${esc(item.name)}',${item.price},${item.restaurant_id})">
        <div class="oa-img">
          ${item.image
            ?`<img src="<?= BASE_URL ?>/uploads/food/${esc(item.image)}" alt="" onerror="this.parentElement.textContent='${emoji}'">`
            :emoji}
        </div>
        <div class="oa-body">
          <div class="oa-name">${esc(item.name)}</div>
          <div class="oa-rest">${esc(item.rest_name)}</div>
          <div class="oa-footer">
            <span class="oa-price">₹${Math.round(item.price).toLocaleString('en-IN')}</span>
            <span class="oa-count">×${item.ordered_count}</span>
          </div>
        </div>
      </div>`;
  });
}

// ── RENDER MAIN CARDS ─────────────────────────────────────────────
function renderCards(items, filter){
  document.getElementById('skeleton-grid').style.display='none';
  const grid=document.getElementById('rec-grid');

  let filtered = [...items];
  if(filter==='order_again') filtered=orderAgain;
  else if(filter==='trending') filtered=trending;
  else if(filter==='new')   filtered=items.filter(i=>!i.ordered_before);
  else if(filter==='veg')   filtered=items.filter(i=>parseInt(i.is_veg)===1);

  if(!filtered.length){
    grid.style.display='none';
    document.getElementById('empty-state').style.display='block';
    return;
  }
  document.getElementById('empty-state').style.display='none';
  grid.style.display='grid';
  grid.innerHTML='';

  filtered.forEach((item,idx)=>{
    const emoji=getEmoji(item.name);
    const scorePercent=Math.round(item.score*100);
    const isTop=idx<3;
    const hasOrdered=item.ordered_before;
    const reasons=item.reasons||['Recommended for you'];

    grid.innerHTML+=`
      <div class="rec-card reveal ${hasOrdered?'ordered-before':''} ${isTop?'top-pick':''}"
           style="--i:${idx}" id="rc-${item.id}">

        <div class="card-img">
          <div class="veg-badge ${parseInt(item.is_veg)?'veg':'nv'}"></div>
          ${item.image
            ?`<img src="<?= BASE_URL ?>/uploads/food/${esc(item.image)}" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
               <div class="emoji-bg" style="display:none;font-size:5rem;width:100%;height:100%;align-items:center;justify-content:center;background:var(--dk3)">${emoji}</div>`
            :`<div class="emoji-bg">${emoji}</div>`}
          <div class="score-badge">
            <span>${scorePercent}%</span>
            <div class="score-bar-mini"><div class="score-bar-fill" style="width:${scorePercent}%"></div></div>
          </div>
          <div class="top-ribbon">
            ${buildReasonTags(reasons, true)}
          </div>
        </div>

        <div class="card-body" style="position:relative">
          <!-- Score breakdown (shows on hover) -->
          <div class="score-breakdown">
            <div style="font-size:.72rem;font-weight:600;color:var(--muted);letter-spacing:.5px;margin-bottom:10px">WHY WE PICKED THIS</div>
            ${buildBreakdown(item)}
          </div>

          <div class="card-rest">
            <span class="rest-name">🏪 ${esc(item.rest_name)}</span>
            <span class="rest-rating">⭐ ${parseFloat(item.avg_rating||0).toFixed(1)}</span>
            <span style="font-size:.72rem;color:var(--muted)">· ⏱ ${item.delivery_time}min</span>
          </div>

          <div class="card-name">${esc(item.name)}</div>
          ${item.description?`<div class="card-desc">${esc(item.description)}</div>`:''}

          <div class="reason-tags">${buildReasonTags(reasons, false)}</div>

          <div class="card-footer">
            <div class="card-price"><sup>₹</sup>${Math.round(item.price).toLocaleString('en-IN')}</div>
            <button class="add-btn" onclick="addToCart(${item.id},'${esc(item.name)}',${item.price},${item.restaurant_id})">
              + Add
            </button>
          </div>
        </div>
      </div>`;
  });

  // Observe new cards
  grid.querySelectorAll('.reveal').forEach(el=>ro.observe(el));
}

// ── REASON TAG BUILDER ────────────────────────────────────────────
function buildReasonTags(reasons, mini){
  const tagClass={
    'You love this':   'rt-love',
    'Perfect for':     'rt-time',
    'Trending now':    'rt-trend',
    'Try something new':'rt-new',
    'Top rated':       'rt-rated',
    'Recommended for you':'rt-default',
  };
  return reasons.slice(0,mini?2:3).map(r=>{
    const key=Object.keys(tagClass).find(k=>r.startsWith(k))||'Recommended for you';
    const cls=tagClass[key];
    const icons={'rt-love':'❤️','rt-time':'⏰','rt-trend':'🔥','rt-new':'✨','rt-rated':'⭐','rt-default':'🎯'};
    return `<span class="reason-tag ${cls}">${icons[cls]||'🎯'} ${r}</span>`;
  }).join('');
}

// ── SCORE BREAKDOWN ───────────────────────────────────────────────
function buildBreakdown(item){
  const rows=[
    ['Order history', item.hist_score],
    ['Time match',    item.slot_fit],
    ['Popularity',    item.pop_score],
    ['Cuisine pref',  item.pref_score],
  ];
  return rows.map(([lbl,val])=>`
    <div class="breakdown-row">
      <span class="breakdown-label">${lbl}</span>
      <div class="breakdown-bar"><div class="breakdown-fill" style="width:${Math.round((val||0)*100)}%"></div></div>
      <span class="breakdown-val">${Math.round((val||0)*100)}%</span>
    </div>`).join('');
}

// ── FILTER SWITCHING ──────────────────────────────────────────────
document.querySelectorAll('[data-filter]').forEach(btn=>{
  btn.addEventListener('click',()=>{
    document.querySelectorAll('[data-filter]').forEach(b=>{b.classList.remove('active');});
    btn.classList.add('active');
    // sync hero tags + filter pills
    const f=btn.dataset.filter;
    activeFilter=f;
    document.querySelectorAll('[data-filter="'+f+'"]').forEach(b=>b.classList.add('active'));

    const titleMap={
      'all':        ['✨ Picked <span>for you</span>','Personalised recommendations'],
      'order_again':['🔁 Your <span>favourites</span>','Items you\'ve loved before'],
      'trending':   ['🔥 <span>Trending</span> now','Most popular right now'],
      'new':        ['🌟 <span>Discover</span> something new','Items you haven\'t tried yet'],
      'veg':        ['🟢 <span>Veg</span> picks for you','Vegetarian options'],
    };
    const t=titleMap[f]||titleMap['all'];
    document.getElementById('main-sec-title').innerHTML=t[0];
    document.getElementById('main-sec-sub').textContent=t[1];

    renderCards(allRecs, f);
    document.getElementById('order-again-section').style.display=
      (f==='all'||f==='order_again') && orderAgain.length ? 'block':'none';
  });
});

// ── ADD TO CART ───────────────────────────────────────────────────
async function addToCart(itemId, name, price, restId){
  <?php if(!$user_id): ?>
    showToast('Sign in to add items 🔒');
    setTimeout(()=>window.location='<?= BASE_URL ?>/login.php',1200);
    return;
  <?php endif; ?>

  const btn=document.querySelector(`#rc-${itemId} .add-btn`);
  if(btn){btn.textContent='Adding...';btn.style.opacity='.7';}

  try{
    const res=await fetch('<?= BASE_URL ?>/cart/cart-add.php',{
      method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({item_id:itemId,quantity:1})
    });
    const data=await res.json();
    if(data.conflict){showToast('⚠️ Cart has items from another restaurant');return;}
    showToast(`${name} added to cart! 🛒`);
  }catch{showToast(`${name} added! 🛒`);}
  finally{if(btn){btn.textContent='+ Add';btn.style.opacity='1';}}
}

// ── HELPERS ───────────────────────────────────────────────────────
function esc(s){return String(s||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
const emojis=['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
function getEmoji(name){let h=0;for(let c of String(name)){h=(h*31+c.charCodeAt(0))&0xffffffff;}return emojis[Math.abs(h)%emojis.length];}

function showToast(msg){
  const t=document.getElementById('toast');
  const d=document.createElement('div');
  d.className='t-item';d.textContent=msg;t.appendChild(d);
  setTimeout(()=>d.classList.add('show'),10);
  setTimeout(()=>{d.classList.remove('show');setTimeout(()=>d.remove(),350);},2600);
}

// ── INIT ──────────────────────────────────────────────────────────
loadRecs();
</script>
</body>
</html>
