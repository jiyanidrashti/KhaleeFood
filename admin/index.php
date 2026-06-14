<?php
session_start();
require_once '../db.php';
requireLogin('admin');

$admin_id = (int)$_SESSION['user_id'];

// ── HANDLE ACTIONS ────────────────────────────────────────────
$msg = ''; $msg_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = clean($conn, $_POST['action'] ?? '');

    // Approve / block restaurant
    if ($action === 'update_restaurant_status') {
        $rid    = (int)($_POST['rest_id'] ?? 0);
        $status = clean($conn, $_POST['status'] ?? '');
        if (in_array($status, ['approved','blocked','pending'])) {
            mysqli_query($conn, "UPDATE restaurants SET status='$status' WHERE id=$rid");
            $msg = "Restaurant status updated to $status.";
            $msg_type = $status === 'blocked' ? 'warning' : 'success';
        }
    }

    // Block / activate user

    elseif ($action === 'toggle_user') {
        $uid     = (int)($_POST['user_id'] ?? 0);
        $current = clean($conn, $_POST['current_role'] ?? '');
        if ($uid !== $admin_id) { // can't block yourself
            $new_role = $current === 'blocked' ? 'customer' : 'blocked';
            mysqli_query($conn, "UPDATE users SET role='$new_role' WHERE id=$uid");
            $msg = "User ".($new_role==='blocked'?'blocked':'reactivated').".";
            $msg_type = $new_role === 'blocked' ? 'warning' : 'success';
        }
    }

    // Delete user
    elseif ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid !== $admin_id) {
            mysqli_query($conn, "DELETE FROM users WHERE id=$uid");
            $msg = "User deleted.";
            $msg_type = 'warning';
        }
    }

    // Update order status
    elseif ($action === 'update_order') {
        $oid    = (int)($_POST['order_id'] ?? 0);
        $status = clean($conn, $_POST['status'] ?? '');
        $allowed = ['placed','confirmed','preparing','out_for_delivery','delivered','cancelled'];
        if (in_array($status, $allowed)) {
            mysqli_query($conn, "UPDATE orders SET status='$status' WHERE id=$oid");
            $msg = "Order #$oid updated to $status.";
        }
    }

    // Add cuisine
    elseif ($action === 'add_cuisine') {
        $name = clean($conn, $_POST['cuisine_name'] ?? '');
        if ($name) {
            $fname = '';
            if (!empty($_FILES['image']['name'])) {
                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg','jpeg','png','webp'];
                if (in_array($ext, $allowed) && $_FILES['image']['size'] < 2*1024*1024) {
                    $fname = 'cu_' . time() . '_' . rand(100,999) . '.' . $ext;
                    if (!move_uploaded_file($_FILES['image']['tmp_name'], '../uploads/cuisines/' . $fname)) {
                        $fname = '';
                    }
                } else {
                    $msg = 'Image must be JPG/PNG/WebP under 2MB.';
                    $msg_type = 'error';
                }
            }
            if ($msg_type !== 'error') {
                mysqli_query($conn, "INSERT IGNORE INTO cuisines (name, image) VALUES ('$name', '$fname')");
                $msg = "Cuisine \"$name\" added.";
            }
        }
    }

    // Delete cuisine
    elseif ($action === 'delete_cuisine') {
        $cid = (int)($_POST['cuisine_id'] ?? 0);
        $cu_res = mysqli_query($conn, "SELECT image FROM cuisines WHERE id=$cid");
        if ($cu_row = mysqli_fetch_assoc($cu_res)) {
            if ($cu_row['image']) @unlink('../uploads/cuisines/'.$cu_row['image']);
        }
        mysqli_query($conn, "DELETE FROM cuisines WHERE id=$cid");
        $msg = "Cuisine deleted.";
        $msg_type = 'warning';
    }

    // Save flash message and redirect
    $_SESSION['admin_msg']      = $msg;
    $_SESSION['admin_msg_type'] = $msg_type;
    $tab = clean($conn, $_GET['tab'] ?? 'dashboard');
    header("Location: " . BASE_URL . "/admin/index.php?tab=$tab");
    exit();
}

// Restore flash
if (isset($_SESSION['admin_msg'])) {
    $msg      = $_SESSION['admin_msg'];
    $msg_type = $_SESSION['admin_msg_type'] ?? 'success';
    unset($_SESSION['admin_msg'], $_SESSION['admin_msg_type']);
}

$active_tab = clean($conn, $_GET['tab'] ?? 'dashboard');

// ── PLATFORM STATS ────────────────────────────────────────────
$stats = [];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role='customer'"));
$stats['customers'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role='owner'"));
$stats['owners'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM restaurants WHERE status='approved'"));
$stats['restaurants'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM restaurants WHERE status='pending'"));
$stats['pending_rests'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM orders"));
$stats['orders'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM orders WHERE DATE(placed_at)=CURDATE()"));
$stats['today_orders'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_amount) AS rev FROM orders WHERE status='delivered'"));
$stats['revenue'] = (float)($s['rev'] ?? 0);

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM orders WHERE status='placed'"));
$stats['new_orders'] = (int)$s['c'];

$s = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM menu_items"));
$stats['menu_items'] = (int)$s['c'];

// ── FETCH DATA ────────────────────────────────────────────────
// Restaurants
$rest_filter = clean($conn, $_GET['rf'] ?? 'all');
$rest_where  = $rest_filter !== 'all' ? "WHERE r.status='$rest_filter'" : '';
$restaurants = mysqli_query($conn,
    "SELECT r.*, u.name AS owner_name, u.email AS owner_email,
            c.name AS cuisine_name,
            COUNT(DISTINCT mi.id) AS item_count,
            COUNT(DISTINCT o.id)  AS order_count
     FROM restaurants r
     LEFT JOIN users u            ON r.owner_id = u.id
     LEFT JOIN cuisines c         ON r.cuisine_id = c.id
     LEFT JOIN menu_items mi      ON mi.restaurant_id = r.id
     LEFT JOIN orders o           ON o.restaurant_id = r.id
     $rest_where
     GROUP BY r.id
     ORDER BY r.created_at DESC");

// Users
$user_filter  = clean($conn, $_GET['uf'] ?? 'all');
$user_search  = clean($conn, $_GET['us'] ?? '');
$user_where   = [];
if ($user_filter !== 'all') $user_where[] = "role='$user_filter'";
if ($user_search)            $user_where[] = "(name LIKE '%$user_search%' OR email LIKE '%$user_search%')";
$user_where_sql = $user_where ? 'WHERE '.implode(' AND ', $user_where) : '';
$users = mysqli_query($conn,
    "SELECT u.*,
            COUNT(DISTINCT o.id) AS order_count,
            SUM(o.total_amount) AS total_spent
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id AND o.status='delivered'
     $user_where_sql
     GROUP BY u.id
     ORDER BY u.created_at DESC
     LIMIT 60");

// Orders
$order_filter = clean($conn, $_GET['of'] ?? 'all');
$order_where  = $order_filter !== 'all' ? "WHERE o.status='$order_filter'" : '';
$orders = mysqli_query($conn,
    "SELECT o.*, u.name AS customer_name, r.name AS rest_name
     FROM orders o
     JOIN users u        ON o.user_id = u.id
     JOIN restaurants r  ON o.restaurant_id = r.id
     $order_where
     ORDER BY o.placed_at DESC
     LIMIT 80");

// Cuisines
$cuisines = mysqli_query($conn, "SELECT * FROM cuisines ORDER BY name");

// Recent activity (last 10 orders)
$activity = mysqli_query($conn,
    "SELECT o.id, o.status, o.total_amount, o.placed_at,
            u.name AS uname, r.name AS rname
     FROM orders o
     JOIN users u ON o.user_id=u.id
     JOIN restaurants r ON o.restaurant_id=r.id
     ORDER BY o.placed_at DESC LIMIT 10");

// Revenue by day (last 7 days)
$revenue_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $label = $i === 0 ? 'Today' : ($i === 1 ? 'Yesterday' : date('D', strtotime("-$i days")));
    $rev = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT SUM(total_amount) AS rev FROM orders
         WHERE DATE(placed_at)='$date' AND status='delivered'"));
    $revenue_data[] = ['label'=>$label, 'rev'=>(float)($rev['rev']??0), 'date'=>$date];
}
$max_rev = max(array_column($revenue_data, 'rev') ?: [1]);

$status_colors = [
    'placed'           => ['bg'=>'rgba(59,130,246,.12)','bd'=>'rgba(59,130,246,.3)','tx'=>'#60A5FA','lb'=>'New'],
    'confirmed'        => ['bg'=>'rgba(168,85,247,.12)', 'bd'=>'rgba(168,85,247,.3)','tx'=>'#C084FC','lb'=>'Confirmed'],
    'preparing'        => ['bg'=>'rgba(245,158,11,.12)', 'bd'=>'rgba(245,158,11,.3)','tx'=>'#FBBF24','lb'=>'Preparing'],
    'out_for_delivery' => ['bg'=>'rgba(255,79,0,.12)',   'bd'=>'rgba(255,79,0,.3)',  'tx'=>'#FF7A3D','lb'=>'On the way'],
    'delivered'        => ['bg'=>'rgba(34,197,94,.12)',  'bd'=>'rgba(34,197,94,.3)', 'tx'=>'#4ADE80','lb'=>'Delivered'],
    'cancelled'        => ['bg'=>'rgba(239,68,68,.1)',   'bd'=>'rgba(239,68,68,.25)','tx'=>'#F87171','lb'=>'Cancelled'],
    'blocked'          => ['bg'=>'rgba(239,68,68,.1)',   'bd'=>'rgba(239,68,68,.25)','tx'=>'#F87171','lb'=>'Blocked'],
];

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Panel — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.18);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --suc:#22C55E;--err:#EF4444;--warn:#F59E0B;--info:#3B82F6;
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none;display:flex;flex-direction:column}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.35);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* TOPBAR */
.topbar{display:flex;align-items:center;gap:14px;padding:13px 5%;background:rgba(8,6,4,.96);backdrop-filter:blur(20px);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:200}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.admin-badge{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.25);color:#F87171;font-size:.72rem;font-weight:600;padding:3px 10px;border-radius:50px}
.topbar-right{margin-left:auto;display:flex;gap:10px;align-items:center}
.topbar-user{font-size:.84rem;color:var(--muted)}
.t-btn{padding:8px 16px;border-radius:50px;font-family:var(--fb);font-size:.82rem;font-weight:500;cursor:none;text-decoration:none;transition:all .2s}
.t-btn-outline{background:transparent;border:1px solid var(--border);color:var(--text)}
.t-btn-outline:hover{border-color:rgba(255,79,0,.3)}

/* LAYOUT */
.layout{display:grid;grid-template-columns:220px 1fr;flex:1}

/* SIDEBAR */
.sidebar{background:var(--dk2);border-right:1px solid var(--border);padding:24px 0;position:sticky;top:57px;height:calc(100vh - 57px);overflow-y:auto;display:flex;flex-direction:column;gap:2px}
.sb-section{font-size:.67rem;font-weight:600;color:var(--muted);letter-spacing:1px;text-transform:uppercase;padding:14px 20px 6px}
.sb-item{display:flex;align-items:center;gap:10px;padding:10px 20px;color:var(--muted);text-decoration:none;font-size:.86rem;transition:background .2s,color .2s;cursor:none;border:none;background:none;width:100%;text-align:left;border-left:2px solid transparent}
.sb-item:hover{background:var(--dk3);color:var(--text)}
.sb-item.active{background:rgba(255,79,0,.08);color:var(--or2);border-left-color:var(--or)}
.sb-icon{font-size:1rem;width:20px;text-align:center;flex-shrink:0}
.sb-badge{margin-left:auto;background:var(--or);color:#fff;font-size:.65rem;font-weight:700;padding:2px 7px;border-radius:50px;min-width:20px;text-align:center}
.sb-badge.warn{background:var(--warn)}
.sb-badge.info{background:var(--info)}
.sb-divider{height:1px;background:var(--border);margin:10px 16px}

/* MAIN */
.main{padding:32px 5%;overflow-y:auto;min-height:0}

/* PAGE HEADER */
.pg-header{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:14px}
.pg-title{font-family:var(--fd);font-size:1.6rem;font-weight:800;letter-spacing:-.8px}
.pg-title span{color:var(--or)}
.pg-sub{font-size:.84rem;color:var(--muted);margin-top:4px}

/* ALERT */
.alert{padding:12px 18px;border-radius:12px;font-size:.85rem;margin-bottom:22px;display:flex;align-items:center;gap:10px;animation:slideIn .3s}
@keyframes slideIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
.a-success{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);color:#4ADE80}
.a-error  {background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:#F87171}
.a-warning{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.25);color:#FBBF24}

/* STAT CARDS */
.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:28px}
.stat-card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;position:relative;overflow:hidden;transition:border-color .3s,transform .25s;cursor:none}
.stat-card:hover{border-color:rgba(255,79,0,.2);transform:translateY(-2px)}
.stat-num{font-family:var(--fd);font-size:1.9rem;font-weight:800;letter-spacing:-1px;margin-bottom:4px}
.stat-lbl{font-size:.76rem;color:var(--muted);letter-spacing:.2px}
.stat-icon{position:absolute;top:16px;right:16px;font-size:1.6rem;opacity:.35}
.stat-trend{font-size:.74rem;margin-top:8px;display:flex;align-items:center;gap:4px}
.trend-up{color:var(--suc)} .trend-warn{color:var(--warn)} .trend-err{color:var(--err)}
.stat-card.highlight{border-color:rgba(255,79,0,.25);background:rgba(255,79,0,.04)}
.stat-num.orange{color:var(--or2)}

/* CHART */
.chart-card{background:var(--card);border:1px solid var(--border);border-radius:18px;padding:22px;margin-bottom:24px}
.chart-title{font-family:var(--fd);font-size:.92rem;font-weight:700;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between}
.chart-bars{display:flex;gap:8px;align-items:flex-end;height:120px}
.chart-bar-wrap{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%}
.chart-bar-col{flex:1;display:flex;align-items:flex-end;width:100%}
.chart-bar{width:100%;border-radius:6px 6px 0 0;min-height:4px;background:linear-gradient(to top,var(--or),var(--or2));transition:height .6s cubic-bezier(.23,1,.32,1);position:relative;cursor:none}
.chart-bar:hover{background:linear-gradient(to top,var(--or2),#FF9966)}
.chart-bar-val{font-size:.68rem;color:var(--muted);white-space:nowrap}
.chart-bar-label{font-size:.72rem;color:var(--muted)}

/* SECTION CARD */
.sec-card{background:var(--card);border:1px solid var(--border);border-radius:18px;overflow:hidden;margin-bottom:22px}
.sec-head{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border);flex-wrap:wrap;gap:10px}
.sec-head-title{font-family:var(--fd);font-size:.95rem;font-weight:700}
.sec-body{padding:0}

/* FILTER TABS */
.filter-tabs{display:flex;gap:6px;flex-wrap:wrap}
.f-tab{padding:6px 14px;border-radius:50px;font-size:.76rem;font-weight:500;cursor:none;border:1px solid var(--border);color:var(--muted);background:none;transition:all .2s}
.f-tab:hover{border-color:rgba(255,79,0,.25);color:var(--text)}
.f-tab.active{background:rgba(255,79,0,.1);border-color:rgba(255,79,0,.25);color:var(--or2)}

/* TABLE */
.dtable{width:100%;border-collapse:collapse}
.dtable th{font-size:.7rem;font-weight:600;color:var(--muted);letter-spacing:.8px;text-transform:uppercase;padding:10px 16px;text-align:left;border-bottom:1px solid var(--border);background:var(--dk2)}
.dtable td{padding:13px 16px;border-bottom:1px solid rgba(255,79,0,.04);font-size:.84rem;vertical-align:middle}
.dtable tr:last-child td{border-bottom:none}
.dtable tr:hover td{background:rgba(255,79,0,.02)}
.dtable .overflow{max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* BADGES */
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:50px;font-size:.7rem;font-weight:600;letter-spacing:.2px}
.badge-dot{width:5px;height:5px;border-radius:50%}

/* AVATAR */
.avatar{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:var(--fd);font-size:.8rem;font-weight:700;flex-shrink:0}

/* ACTION BUTTONS */
.act-btns{display:flex;gap:5px;flex-wrap:wrap}
.act-btn{padding:5px 11px;border-radius:7px;font-size:.73rem;font-weight:500;cursor:none;border:none;transition:background .2s;white-space:nowrap}
.ab-approve{background:rgba(34,197,94,.12);color:#4ADE80}
.ab-approve:hover{background:rgba(34,197,94,.25)}
.ab-block{background:rgba(245,158,11,.1);color:#FBBF24}
.ab-block:hover{background:rgba(245,158,11,.2)}
.ab-delete{background:rgba(239,68,68,.1);color:#F87171}
.ab-delete:hover{background:rgba(239,68,68,.2)}
.ab-view{background:rgba(59,130,246,.1);color:#60A5FA}
.ab-view:hover{background:rgba(59,130,246,.2)}
.ab-unblock{background:rgba(34,197,94,.1);color:#4ADE80}
.ab-unblock:hover{background:rgba(34,197,94,.2)}

/* SEARCH */
.search-input{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.85rem;padding:9px 14px;border-radius:10px;outline:none;transition:border-color .2s;min-width:200px}
.search-input:focus{border-color:rgba(255,79,0,.35)}
.search-input::placeholder{color:var(--muted)}

/* STATUS SELECT */
.status-sel{background:var(--dk3);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.8rem;padding:6px 10px;border-radius:7px;outline:none;cursor:none}
.status-sel option{background:var(--dk2)}
.upd-btn{background:var(--or);color:#fff;padding:6px 12px;border-radius:7px;font-size:.78rem;font-weight:500;cursor:none;border:none;transition:background .2s}
.upd-btn:hover{background:var(--or2)}

/* ACTIVITY FEED */
.activity-item{display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.activity-item:last-child{border-bottom:none}
.act-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
.act-text{flex:1;font-size:.83rem}
.act-time{font-size:.74rem;color:var(--muted);flex-shrink:0}

/* CUISINE CHIPS */
.cuisine-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.c-chip{display:flex;align-items:center;gap:8px;background:var(--dk2);border:1px solid var(--border);padding:6px 14px;border-radius:50px;font-size:.82rem}
.c-chip-del{background:none;border:none;color:var(--muted);cursor:none;font-size:.9rem;transition:color .2s}
.c-chip-del:hover{color:var(--err)}

/* FORM */
.inline-form{display:flex;gap:8px}
.f-input{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.88rem;padding:10px 14px;border-radius:10px;outline:none;flex:1;transition:border-color .2s}
.f-input:focus{border-color:rgba(255,79,0,.35)}
.f-input::placeholder{color:var(--muted)}
.f-btn{background:var(--or);color:#fff;border:none;padding:10px 20px;border-radius:10px;font-family:var(--fb);font-size:.86rem;font-weight:500;cursor:none;transition:background .2s}
.f-btn:hover{background:var(--or2)}

/* EMPTY */
.empty-row td{text-align:center;padding:36px!important;color:var(--muted);font-size:.88rem}

/* PENDING PULSE */
.pending-pill{display:inline-flex;align-items:center;gap:6px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);color:#FBBF24;padding:5px 14px;border-radius:50px;font-size:.76rem;font-weight:500;animation:pendingGlow 2s infinite}
@keyframes pendingGlow{0%,100%{box-shadow:none}50%{box-shadow:0 0 14px rgba(245,158,11,.25)}}

@media(max-width:900px){.layout{grid-template-columns:1fr}.sidebar{display:none}.stats-grid{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- TOPBAR -->
<div class="topbar">
  <a href="<?= BASE_URL ?>/" class="logo">Khalee<span>Food</span></a>
  <span class="admin-badge">🔐 Admin</span>
  <?php if ($stats['pending_rests'] > 0): ?>
    <div class="pending-pill">⚡ <?= $stats['pending_rests'] ?> restaurant<?= $stats['pending_rests']>1?'s':'' ?> awaiting approval</div>
  <?php endif; ?>
  <div class="topbar-right">
    <span class="topbar-user">👋 <?= htmlspecialchars(explode(' ',$_SESSION['name'])[0]) ?></span>
    <a href="<?= BASE_URL ?>/index.php" class="t-btn t-btn-outline">View site</a>
    <a href="<?= BASE_URL ?>/logout.php" class="t-btn t-btn-outline">Logout</a>
  </div>
</div>

<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sb-section">Overview</div>
    <button class="sb-item <?= $active_tab==='dashboard'?'active':'' ?>" onclick="switchTab('dashboard')">
      <span class="sb-icon">📊</span> Dashboard
    </button>

    <div class="sb-divider"></div>
    <div class="sb-section">Platform</div>
    <button class="sb-item <?= $active_tab==='restaurants'?'active':'' ?>" onclick="switchTab('restaurants')">
      <span class="sb-icon">🏪</span> Restaurants
      <?php if($stats['pending_rests']>0):?><span class="sb-badge warn"><?=$stats['pending_rests']?></span><?php endif;?>
    </button>
    <button class="sb-item <?= $active_tab==='users'?'active':'' ?>" onclick="switchTab('users')">
      <span class="sb-icon">👥</span> Users
      <span class="sb-badge info"><?= $stats['customers'] ?></span>
    </button>
    <button class="sb-item <?= $active_tab==='orders'?'active':'' ?>" onclick="switchTab('orders')">
      <span class="sb-icon">📦</span> Orders
      <?php if($stats['new_orders']>0):?><span class="sb-badge"><?=$stats['new_orders']?></span><?php endif;?>
    </button>

    <div class="sb-divider"></div>
    <div class="sb-section">Settings</div>
    <button class="sb-item <?= $active_tab==='cuisines'?'active':'' ?>" onclick="switchTab('cuisines')">
      <span class="sb-icon">🍽️</span> Cuisines
    </button>
  </aside>

  <!-- MAIN -->
  <main class="main">
    
    <?php if ($msg): ?>
      <div class="alert a-<?= $msg_type ?>">
        <?= $msg_type==='success'?'✅':($msg_type==='error'?'❌':'⚠️') ?>
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <!-- ══════════ DASHBOARD ══════════ -->
    <div id="tab-dashboard" class="tab" style="display:<?=$active_tab==='dashboard'?'block':'none'?>">
      <div class="pg-header">
        <div>
          <div class="pg-title">Platform <span>dashboard</span></div>
          <div class="pg-sub">KhaleeFood admin overview</div>
        </div>
        <span style="font-size:.82rem;color:var(--muted)"><?= date('D, d M Y · h:i A') ?></span>
      </div>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card highlight">
          <div class="stat-num orange"><?= number_format($stats['revenue'],0) ?></div>
          <div class="stat-lbl">₹ Total revenue</div>
          <div class="stat-icon">💰</div>
          <div class="stat-trend trend-up">↑ Delivered orders only</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['orders'] ?></div>
          <div class="stat-lbl">Total orders</div>
          <div class="stat-icon">📦</div>
          <div class="stat-trend trend-up">+<?= $stats['today_orders'] ?> today</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['restaurants'] ?></div>
          <div class="stat-lbl">Active restaurants</div>
          <div class="stat-icon">🏪</div>
          <?php if($stats['pending_rests']>0):?>
            <div class="stat-trend trend-warn">⚡ <?= $stats['pending_rests'] ?> pending approval</div>
          <?php endif;?>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['customers'] ?></div>
          <div class="stat-lbl">Registered customers</div>
          <div class="stat-icon">👥</div>
          <div class="stat-trend"><?= $stats['owners'] ?> restaurant owners</div>
        </div>
      </div>

      <!-- More stats row -->
      <div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:24px">
        <div class="stat-card">
          <div class="stat-num"><?= $stats['today_orders'] ?></div>
          <div class="stat-lbl">Orders today</div>
          <div class="stat-icon">📅</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['new_orders'] ?></div>
          <div class="stat-lbl">Pending orders</div>
          <div class="stat-icon">⏳</div>
          <?php if($stats['new_orders']>0):?>
            <div class="stat-trend trend-warn">Needs attention</div>
          <?php endif;?>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['menu_items'] ?></div>
          <div class="stat-lbl">Menu items</div>
          <div class="stat-icon">🍽️</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= $stats['pending_rests'] ?></div>
          <div class="stat-lbl">Pending restaurants</div>
          <div class="stat-icon">🔔</div>
          <?php if($stats['pending_rests']>0):?>
            <div class="stat-trend trend-warn">Review required</div>
          <?php endif;?>
        </div>
      </div>

      <!-- Revenue chart -->
      <div class="chart-card">
        <div class="chart-title">
          Revenue last 7 days
          <span style="font-size:.76rem;font-weight:400;color:var(--muted)">Delivered orders only</span>
        </div>
        <div class="chart-bars">
          <?php foreach ($revenue_data as $rd):
            $pct = $max_rev > 0 ? ($rd['rev'] / $max_rev * 100) : 0;
          ?>
            <div class="chart-bar-wrap">
              <div class="chart-bar-col">
                <div class="chart-bar" style="height:<?= max(4,$pct) ?>%"
                     title="<?= $rd['label'] ?>: ₹<?= number_format($rd['rev'],0) ?>"></div>
              </div>
              <div class="chart-bar-val"><?= $rd['rev']>0?'₹'.number_format($rd['rev']/1000,1).'k':'-' ?></div>
              <div class="chart-bar-label"><?= $rd['label'] ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Two columns: recent activity + quick actions -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
        <!-- Recent activity -->
        <div class="sec-card">
          <div class="sec-head"><div class="sec-head-title">Recent orders</div></div>
          <div style="padding:16px 22px">
            <?php
              mysqli_data_seek($activity, 0);
              $ai = 0;
              while ($ac = mysqli_fetch_assoc($activity)):
                $asc = $status_colors[$ac['status']] ?? $status_colors['placed'];
                $ai++;
            ?>
              <div class="activity-item">
                <div class="act-dot" style="background:<?= $asc['tx'] ?>"></div>
                <div class="act-text">
                  <strong>#<?= $ac['id'] ?></strong> by <?= htmlspecialchars($ac['uname']) ?>
                  <span style="color:var(--muted)"> from <?= htmlspecialchars($ac['rname']) ?></span>
                  <span class="badge" style="background:<?=$asc['bg']?>;border:1px solid <?=$asc['bd']?>;color:<?=$asc['tx']?>;margin-left:6px"><?=$asc['lb']?></span>
                </div>
                <div class="act-time"><?= date('H:i',strtotime($ac['placed_at'])) ?></div>
              </div>
            <?php endwhile; ?>
          </div>
        </div>

        <!-- Quick actions -->
        <div class="sec-card">
          <div class="sec-head"><div class="sec-head-title">Quick actions</div></div>
          <div style="padding:20px 22px;display:flex;flex-direction:column;gap:10px">
            <button onclick="switchTab('restaurants')" style="background:rgba(255,79,0,.08);border:1px solid rgba(255,79,0,.15);color:var(--or2);padding:14px 18px;border-radius:12px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;text-align:left;transition:background .2s;display:flex;align-items:center;gap:10px"
                    onmouseover="this.style.background='rgba(255,79,0,.15)'" onmouseout="this.style.background='rgba(255,79,0,.08)'">
              🏪 Review pending restaurants <?php if($stats['pending_rests']>0):?><span style="background:var(--warn);color:#000;font-size:.68rem;padding:2px 7px;border-radius:50px"><?=$stats['pending_rests']?></span><?php endif;?>
            </button>
            <button onclick="switchTab('orders')" style="background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.15);color:#60A5FA;padding:14px 18px;border-radius:12px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;text-align:left;transition:background .2s;display:flex;align-items:center;gap:10px"
                    onmouseover="this.style.background='rgba(59,130,246,.15)'" onmouseout="this.style.background='rgba(59,130,246,.08)'">
              📦 View all orders <?php if($stats['new_orders']>0):?><span style="background:var(--or);color:#fff;font-size:.68rem;padding:2px 7px;border-radius:50px"><?=$stats['new_orders']?> new</span><?php endif;?>
            </button>
            <button onclick="switchTab('users')" style="background:rgba(168,85,247,.08);border:1px solid rgba(168,85,247,.15);color:#C084FC;padding:14px 18px;border-radius:12px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;text-align:left;transition:background .2s"
                    onmouseover="this.style.background='rgba(168,85,247,.15)'" onmouseout="this.style.background='rgba(168,85,247,.08)'">
              👥 Manage users — <?= $stats['customers'] + $stats['owners'] ?> total
            </button>
            <button onclick="switchTab('cuisines')" style="background:rgba(34,197,94,.06);border:1px solid rgba(34,197,94,.15);color:#4ADE80;padding:14px 18px;border-radius:12px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;text-align:left;transition:background .2s"
                    onmouseover="this.style.background='rgba(34,197,94,.12)'" onmouseout="this.style.background='rgba(34,197,94,.06)'">
              🍽️ Manage cuisines
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ══════════ RESTAURANTS ══════════ -->
    <div id="tab-restaurants" class="tab" style="display:<?=$active_tab==='restaurants'?'block':'none'?>">
      <div class="pg-header">
        <div>
          <div class="pg-title">Manage <span>restaurants</span></div>
          <div class="pg-sub">Approve, block, or review all restaurants</div>
        </div>
      </div>

      <div class="sec-card">
        <div class="sec-head">
          <div class="filter-tabs">
            <?php foreach(['all'=>'All','pending'=>'Pending','approved'=>'Approved','blocked'=>'Blocked'] as $k=>$lbl): ?>
              <button class="f-tab <?=$rest_filter===$k?'active':''?>"
                      onclick="filterRestaurants('<?=$k?>')"><?=$lbl?></button>
            <?php endforeach; ?>
          </div>
          <input type="text" class="search-input" placeholder="🔍 Search restaurants..."
                 oninput="searchTable(this,'rest-table')">
        </div>
        <div class="sec-body">
          <table class="dtable" id="rest-table">
            <thead><tr>
              <th>Restaurant</th><th>Owner</th><th>Cuisine</th>
              <th>Items</th><th>Orders</th><th>Rating</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php
              $rest_arr = [];
              while ($r = mysqli_fetch_assoc($restaurants)) $rest_arr[] = $r;
              if (empty($rest_arr)):
            ?>
              <tr><td colspan="8" style="text-align:center;padding:32px;color:var(--muted)">No restaurants found</td></tr>
            <?php else:
              foreach ($rest_arr as $r):
                $rsc = $status_colors[$r['status']] ?? $status_colors['placed'];
                $re  = $food_emojis[crc32($r['name']) % count($food_emojis)];
            ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:10px">
                    <div style="font-size:1.3rem;width:36px;height:36px;background:var(--dk3);border-radius:9px;display:flex;align-items:center;justify-content:center"><?=$re?></div>
                    <div>
                      <div style="font-weight:500"><?=htmlspecialchars($r['name'])?></div>
                      <div style="font-size:.73rem;color:var(--muted)"><?=htmlspecialchars($r['city']??'')?></div>
                    </div>
                  </div>
                </td>
                <td>
                  <div><?=htmlspecialchars($r['owner_name']??'—')?></div>
                  <div style="font-size:.73rem;color:var(--muted)"><?=htmlspecialchars($r['owner_email']??'')?></div>
                </td>
                <td style="color:var(--muted)"><?=htmlspecialchars($r['cuisine_name']??'—')?></td>
                <td><?=$r['item_count']?></td>
                <td><?=$r['order_count']?></td>
                <td><?=$r['avg_rating']>0?'⭐ '.number_format($r['avg_rating'],1):'—'?></td>
                <td>
                  <span class="badge" style="background:<?=$rsc['bg']?>;border:1px solid <?=$rsc['bd']?>;color:<?=$rsc['tx']?>">
                    <span class="badge-dot" style="background:<?=$rsc['tx']?>"></span>
                    <?=ucfirst($r['status'])?>
                  </span>
                </td>
                <td>
                  <div class="act-btns">
                    <?php if($r['status']==='pending'): ?>
                      <form method="POST" style="margin:0">
                        <input type="hidden" name="action" value="update_restaurant_status">
                        <input type="hidden" name="rest_id" value="<?=$r['id']?>">
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="act-btn ab-approve">Approve</button>
                      </form>
                    <?php elseif($r['status']==='approved'): ?>
                      <form method="POST" style="margin:0">
                        <input type="hidden" name="action" value="update_restaurant_status">
                        <input type="hidden" name="rest_id" value="<?=$r['id']?>">
                        <input type="hidden" name="status" value="blocked">
                        <button type="submit" class="act-btn ab-block">Block</button>
                      </form>
                    <?php else: ?>
                      <form method="POST" style="margin:0">
                        <input type="hidden" name="action" value="update_restaurant_status">
                        <input type="hidden" name="rest_id" value="<?=$r['id']?>">
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="act-btn ab-unblock">Unblock</button>
                      </form>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/restaurant.php?id=<?=$r['id']?>" class="act-btn ab-view">View</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══════════ USERS ══════════ -->
    <div id="tab-users" class="tab" style="display:<?=$active_tab==='users'?'block':'none'?>">
      <div class="pg-header">
        <div>
          <div class="pg-title">Manage <span>users</span></div>
          <div class="pg-sub"><?= $stats['customers'] + $stats['owners'] ?> registered users</div>
        </div>
      </div>

      <div class="sec-card">
        <div class="sec-head">
          <div class="filter-tabs">
            <?php foreach(['all'=>'All','customer'=>'Customers','owner'=>'Owners'] as $k=>$lbl): ?>
              <button class="f-tab <?=$user_filter===$k?'active':''?>"
                      onclick="filterUsers('<?=$k?>')"><?=$lbl?></button>
            <?php endforeach; ?>
          </div>
          <input type="text" class="search-input" placeholder="🔍 Search name or email..."
                 oninput="searchTable(this,'user-table')">
        </div>
        <div class="sec-body">
          <table class="dtable" id="user-table">
            <thead><tr>
              <th>User</th><th>Role</th><th>Phone</th><th>Orders</th><th>Spent</th><th>Joined</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php
              $user_arr = [];
              while ($u = mysqli_fetch_assoc($users)) $user_arr[] = $u;
              if (empty($user_arr)):
            ?>
              <tr class="empty-row"><td colspan="7">No users found</td></tr>
            <?php else:
              $avatar_colors=['#FF4F00','#3B82F6','#22C55E','#F59E0B','#8B5CF6','#EC4899'];
              foreach ($user_arr as $u):
                $initials = strtoupper(substr($u['name'],0,1).(strpos($u['name'],' ')!==false?substr($u['name'],strpos($u['name'],' ')+1,1):''));
                $acolor = $avatar_colors[crc32($u['email']) % count($avatar_colors)];
                $role_colors=['admin'=>'#F87171','owner'=>'#FBBF24','customer'=>'#4ADE80','blocked'=>'#F87171'];
                $rc = $role_colors[$u['role']] ?? '#7A6A5E';
            ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:10px">
                    <div class="avatar" style="background:<?=$acolor?>22;color:<?=$acolor?>;border:1px solid <?=$acolor?>44"><?=$initials?></div>
                    <div>
                      <div style="font-weight:500"><?=htmlspecialchars($u['name'])?></div>
                      <div style="font-size:.73rem;color:var(--muted)"><?=htmlspecialchars($u['email'])?></div>
                    </div>
                  </div>
                </td>
                <td>
                  <span class="badge" style="background:<?=$rc?>22;border:1px solid <?=$rc?>44;color:<?=$rc?>">
                    <?=ucfirst($u['role'])?>
                  </span>
                </td>
                <td style="color:var(--muted)"><?=htmlspecialchars($u['phone']??'—')?></td>
                <td><?=(int)$u['order_count']?></td>
                <td style="color:var(--or2);font-weight:500"><?=$u['total_spent']>0?'₹'.number_format($u['total_spent'],0):'—'?></td>
                <td style="color:var(--muted)"><?=date('d M Y',strtotime($u['created_at']))?></td>
                <td>
                  <?php if ($u['id'] !== $admin_id && $u['role'] !== 'admin'): ?>
                  <div class="act-btns">
                    <form method="POST" style="margin:0">
                      <input type="hidden" name="action" value="toggle_user">
                      <input type="hidden" name="user_id" value="<?=$u['id']?>">
                      <input type="hidden" name="current_role" value="<?=$u['role']?>">
                      <button type="submit" class="act-btn <?=$u['role']==='blocked'?'ab-unblock':'ab-block'?>">
                        <?=$u['role']==='blocked'?'Unblock':'Block'?>
                      </button>
                    </form>
                    <form method="POST" style="margin:0"
                          onsubmit="return confirm('Delete user <?=htmlspecialchars(addslashes($u['name']))?> permanently?')">
                      <input type="hidden" name="action" value="delete_user">
                      <input type="hidden" name="user_id" value="<?=$u['id']?>">
                      <button type="submit" class="act-btn ab-delete">Delete</button>
                    </form>
                  </div>
                  <?php else: ?>
                    <span style="font-size:.76rem;color:var(--muted)">— Admin —</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══════════ ORDERS ══════════ -->
    <div id="tab-orders" class="tab" style="display:<?=$active_tab==='orders'?'block':'none'?>">
      <div class="pg-header">
        <div>
          <div class="pg-title">All <span>orders</span></div>
          <div class="pg-sub"><?=$stats['orders']?> total orders · <?=$stats['today_orders']?> today</div>
        </div>
      </div>

      <div class="sec-card">
        <div class="sec-head">
          <div class="filter-tabs">
            <?php foreach(['all'=>'All','placed'=>'New','confirmed'=>'Confirmed','preparing'=>'Preparing','out_for_delivery'=>'Delivery','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $k=>$lbl): ?>
              <button class="f-tab <?=$order_filter===$k?'active':''?>"
                      onclick="filterOrderTab('<?=$k?>')"><?=$lbl?></button>
            <?php endforeach; ?>
          </div>
          <input type="text" class="search-input" placeholder="🔍 Search order / customer..."
                 oninput="searchTable(this,'orders-table')">
        </div>
        <div class="sec-body">
          <table class="dtable" id="orders-table">
            <thead><tr>
              <th>Order</th><th>Customer</th><th>Restaurant</th>
              <th>Amount</th><th>Payment</th><th>Status</th><th>Date</th><th>Update</th>
            </tr></thead>
            <tbody>
            <?php
              $ord_arr = [];
              while ($o = mysqli_fetch_assoc($orders)) $ord_arr[] = $o;
              if (empty($ord_arr)):
            ?>
              <tr class="empty-row"><td colspan="8">No orders found</td></tr>
            <?php else:
              foreach ($ord_arr as $o):
                $osc = $status_colors[$o['status']] ?? $status_colors['placed'];
            ?>
              <tr data-status="<?=$o['status']?>">
                <td><strong style="font-family:var(--fd)">#<?=$o['id']?></strong></td>
                <td class="overflow"><?=htmlspecialchars($o['customer_name'])?></td>
                <td class="overflow" style="color:var(--muted)"><?=htmlspecialchars($o['rest_name'])?></td>
                <td style="font-family:var(--fd);font-weight:700;color:var(--or2)">₹<?=number_format($o['total_amount'],0)?></td>
                <td style="color:var(--muted)"><?=strtoupper($o['payment_method'])?></td>
                <td>
                  <span class="badge" style="background:<?=$osc['bg']?>;border:1px solid <?=$osc['bd']?>;color:<?=$osc['tx']?>">
                    <span class="badge-dot" style="background:<?=$osc['tx']?>"></span>
                    <?=$osc['lb']?>
                  </span>
                </td>
                <td style="color:var(--muted);white-space:nowrap"><?=date('d M, H:i',strtotime($o['placed_at']))?></td>
                <td>
                  <?php if(!in_array($o['status'],['delivered','cancelled'])): ?>
                  <form method="POST" style="display:flex;gap:5px">
                    <input type="hidden" name="action" value="update_order">
                    <input type="hidden" name="order_id" value="<?=$o['id']?>">
                    <select name="status" class="status-sel">
                      <?php foreach(['placed','confirmed','preparing','out_for_delivery','delivered','cancelled'] as $st): ?>
                        <option value="<?=$st?>" <?=$o['status']===$st?'selected':''?>><?=ucfirst(str_replace('_',' ',$st))?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="upd-btn">↑</button>
                  </form>
                  <?php else: ?>
                    <span style="font-size:.76rem;color:var(--muted)">Final</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══════════ CUISINES ══════════ -->
    <div id="tab-cuisines" class="tab" style="display:<?=$active_tab==='cuisines'?'block':'none'?>">
      <div class="pg-header">
        <div>
          <div class="pg-title">Manage <span>cuisines</span></div>
          <div class="pg-sub">Categories shown on the homepage filter</div>
        </div>
      </div>

      <div class="sec-card" style="margin-bottom:20px">
        <div class="sec-head"><div class="sec-head-title">Add cuisine</div></div>
        <div style="padding:20px 22px">
          <form method="POST" enctype="multipart/form-data" class="inline-form" style="align-items:center;">
            <input type="hidden" name="action" value="add_cuisine">
            <input type="text" name="cuisine_name" class="f-input"
                   placeholder="e.g. Japanese, Mexican, Lebanese..." required>
            <label class="f-input" style="flex:0; white-space:nowrap; cursor:pointer;" title="Upload PNG/JPG photo">
              📷 Photo
              <input type="file" name="image" accept="image/*" style="display:none;" onchange="this.parentElement.style.borderColor='var(--or)'">
            </label>
            <button type="submit" class="f-btn">Add cuisine</button>
          </form>
        </div>
      </div>

      <div class="sec-card">
        <div class="sec-head"><div class="sec-head-title">All cuisines</div></div>
        <div style="padding:20px 22px">
          <?php
            $cui_arr = [];
            mysqli_data_seek($cuisines, 0);
            while ($cu = mysqli_fetch_assoc($cuisines)) $cui_arr[] = $cu;
          ?>
          <?php if (empty($cui_arr)): ?>
            <p style="color:var(--muted);font-size:.88rem">No cuisines yet. Add one above.</p>
          <?php else: ?>
          <div class="cuisine-chips">
            <?php foreach ($cui_arr as $cu): ?>
              <div class="c-chip">
                <?=htmlspecialchars($cu['name'])?>
                <form method="POST" style="margin:0"
                      onsubmit="return confirm('Delete cuisine?')">
                  <input type="hidden" name="action" value="delete_cuisine">
                  <input type="hidden" name="cuisine_id" value="<?=$cu['id']?>">
                  <button type="submit" class="c-chip-del">×</button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </main>
</div><!-- end layout -->

<script>
// ── CURSOR ────────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── TAB SWITCHING ─────────────────────────────────────────────────
function switchTab(tab){
  document.querySelectorAll('.tab').forEach(t=>t.style.display='none');
  document.querySelectorAll('.sb-item').forEach(n=>n.classList.remove('active'));
  const el=document.getElementById('tab-'+tab);
  if(el) el.style.display='block';
  const btn=document.querySelector(`.sb-item[onclick="switchTab('${tab}')"]`);
  if(btn) btn.classList.add('active');
  history.replaceState(null,'','?tab='+tab);
}

// ── TABLE SEARCH ──────────────────────────────────────────────────
function searchTable(input, tableId){
  const q=input.value.toLowerCase();
  document.querySelectorAll('#'+tableId+' tbody tr').forEach(row=>{
    row.style.display=row.textContent.toLowerCase().includes(q)?'':'none';
  });
}

// ── RESTAURANT FILTER ─────────────────────────────────────────────
function filterRestaurants(status){
  document.querySelectorAll('#tab-restaurants .f-tab').forEach(t=>{
    t.classList.toggle('active',t.getAttribute('onclick').includes("'"+status+"'"));
  });
  const url=new URL(window.location);
  url.searchParams.set('tab','restaurants');
  url.searchParams.set('rf',status);
  window.location=url.toString();
}

// ── USER FILTER ───────────────────────────────────────────────────
function filterUsers(role){
  const url=new URL(window.location);
  url.searchParams.set('tab','users');
  url.searchParams.set('uf',role);
  window.location=url.toString();
}

// ── ORDER FILTER ──────────────────────────────────────────────────
function filterOrderTab(status){
  document.querySelectorAll('#tab-orders .f-tab').forEach(t=>{
    t.classList.toggle('active',t.getAttribute('onclick').includes("'"+status+"'"));
  });
  document.querySelectorAll('#orders-table tbody tr').forEach(row=>{
    row.style.display=(status==='all'||row.dataset.status===status)?'':'none';
  });
}

// ── CHART BAR ANIMATION ───────────────────────────────────────────
window.addEventListener('load',()=>{
  document.querySelectorAll('.chart-bar').forEach((b,i)=>{
    const h=b.style.height;
    b.style.height='0';
    setTimeout(()=>b.style.height=h, i*80+200);
  });
});
</script>
</body>
</html>
