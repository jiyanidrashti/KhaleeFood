<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = (int)$_SESSION['user_id'];

// ── HANDLE PROFILE UPDATE ─────────────────────────────────────
$msg = ''; $msg_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = clean($conn, $_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $name    = clean($conn, $_POST['name']    ?? '');
        $phone   = clean($conn, $_POST['phone']   ?? '');
        $address = clean($conn, $_POST['address'] ?? '');

        if (empty($name)) {
            $msg = 'Name cannot be empty.'; $msg_type = 'error';
        } elseif ($phone && !preg_match('/^[0-9]{10}$/', $phone)) {
            $msg = 'Enter a valid 10-digit phone number.'; $msg_type = 'error';
        } else {
            mysqli_query($conn,
                "UPDATE users SET name='$name', phone='$phone', address='$address'
                 WHERE id=$user_id");
            $_SESSION['name'] = $name;
            $msg = 'Profile updated successfully!';
        }
    }

    elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $user_row = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT password FROM users WHERE id=$user_id"));

        if (!password_verify($current, $user_row['password'])) {
            $msg = 'Current password is incorrect.'; $msg_type = 'error';
        } elseif (strlen($new) < 6) {
            $msg = 'New password must be at least 6 characters.'; $msg_type = 'error';
        } elseif ($new !== $confirm) {
            $msg = 'Passwords do not match.'; $msg_type = 'error';
        } else {
            $hashed = password_hash($new, PASSWORD_BCRYPT);
            mysqli_query($conn, "UPDATE users SET password='$hashed' WHERE id=$user_id");
            $msg = 'Password changed successfully!';
        }
    }

    $_SESSION['profile_msg']      = $msg;
    $_SESSION['profile_msg_type'] = $msg_type;
    header('Location: ' . BASE_URL . '/profile.php?tab='.clean($conn,$_GET['tab']??'profile'));
    exit();
}

if (isset($_SESSION['profile_msg'])) {
    $msg      = $_SESSION['profile_msg'];
    $msg_type = $_SESSION['profile_msg_type'] ?? 'success';
    unset($_SESSION['profile_msg'], $_SESSION['profile_msg_type']);
}

$active_tab = clean($conn, $_GET['tab'] ?? 'profile');

// ── FETCH USER ────────────────────────────────────────────────
$user = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT * FROM users WHERE id=$user_id LIMIT 1"));

// ── ORDER HISTORY ─────────────────────────────────────────────
$order_filter = clean($conn, $_GET['of'] ?? 'all');
$o_where      = $order_filter !== 'all' ? "AND o.status='$order_filter'" : '';

$orders_res = mysqli_query($conn,
    "SELECT o.*, r.name AS rname, r.id AS rid,
            COUNT(oi.id) AS item_count,
            GROUP_CONCAT(oi.name ORDER BY oi.id SEPARATOR ', ') AS item_names
     FROM orders o
     JOIN restaurants r  ON o.restaurant_id = r.id
     LEFT JOIN order_items oi ON oi.order_id = o.id
     WHERE o.user_id = $user_id $o_where
     GROUP BY o.id
     ORDER BY o.placed_at DESC");

$orders = [];
while ($o = mysqli_fetch_assoc($orders_res)) $orders[] = $o;

// ── STATS ─────────────────────────────────────────────────────
$stats = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total_orders,
            SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END) AS total_spent,
            SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
            MAX(placed_at) AS last_order
     FROM orders WHERE user_id=$user_id"));

// ── FAVOURITE RESTAURANT ──────────────────────────────────────
$fav_rest = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT r.name, r.id, COUNT(*) AS cnt
     FROM orders o JOIN restaurants r ON o.restaurant_id=r.id
     WHERE o.user_id=$user_id AND o.status='delivered'
     GROUP BY o.restaurant_id ORDER BY cnt DESC LIMIT 1"));

// ── ACTIVE ORDER (for tracking) ───────────────────────────────
$active_order = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT o.*, r.name AS rname, r.delivery_time
     FROM orders o JOIN restaurants r ON o.restaurant_id=r.id
     WHERE o.user_id=$user_id
       AND o.status NOT IN ('delivered','cancelled')
     ORDER BY o.placed_at DESC LIMIT 1"));

$active_order_items = [];
if ($active_order) {
    $air = mysqli_query($conn,
        "SELECT * FROM order_items WHERE order_id={$active_order['id']}");
    while ($ai = mysqli_fetch_assoc($air)) $active_order_items[] = $ai;
}

$status_steps = ['placed'=>0,'confirmed'=>1,'preparing'=>2,'out_for_delivery'=>3,'delivered'=>4];
$active_step  = $active_order ? ($status_steps[$active_order['status']] ?? 0) : 0;

$status_meta = [
    'placed'           => ['label'=>'Order placed',     'color'=>'#60A5FA','icon'=>'📋'],
    'confirmed'        => ['label'=>'Confirmed',         'color'=>'#C084FC','icon'=>'✅'],
    'preparing'        => ['label'=>'Preparing',         'color'=>'#FBBF24','icon'=>'👨‍🍳'],
    'out_for_delivery' => ['label'=>'Out for delivery',  'color'=>'#FF7A3D','icon'=>'🛵'],
    'delivered'        => ['label'=>'Delivered',         'color'=>'#4ADE80','icon'=>'🎉'],
    'cancelled'        => ['label'=>'Cancelled',         'color'=>'#F87171','icon'=>'❌'],
];

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];

$member_days = (int)floor((time() - strtotime($user['created_at'])) / 86400);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.2);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --suc:#22C55E;--err:#EF4444;--warn:#F59E0B;
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none;overflow-x:hidden}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* NAV */
nav{position:sticky;top:0;z-index:200;display:flex;align-items:center;gap:14px;padding:14px 5%;background:rgba(8,6,4,.94);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text);margin-right:auto}
.logo span{color:var(--or)}
.nav-link{font-size:.84rem;color:var(--muted);text-decoration:none;transition:color .2s;cursor:none;padding:8px 16px;border-radius:50px;border:1px solid transparent}
.nav-link:hover{color:var(--text);border-color:var(--border)}
.nav-link.primary{background:var(--or);color:#fff;border-color:var(--or)}
.nav-link.primary:hover{background:var(--or2)}

/* LAYOUT */
.layout{max-width:1100px;margin:0 auto;padding:36px 5%;display:grid;grid-template-columns:280px 1fr;gap:24px;align-items:start}

/* ── PROFILE CARD (left) ── */
.profile-card{background:var(--card);border:1px solid var(--border);border-radius:24px;overflow:hidden;position:sticky;top:76px}
.profile-banner{height:90px;background:linear-gradient(135deg,#FF4F00,#FF7A3D,#FF9966);position:relative}
.profile-banner::after{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.08'%3E%3Ccircle cx='30' cy='30' r='20'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E")}
.profile-avatar{width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--dk2),var(--dk3));border:3px solid var(--card);display:flex;align-items:center;justify-content:center;font-family:var(--fd);font-size:1.6rem;font-weight:800;color:var(--or2);position:absolute;bottom:-36px;left:24px;z-index:1}
.profile-info{padding:48px 24px 20px}
.profile-name{font-family:var(--fd);font-size:1.15rem;font-weight:800;letter-spacing:-.5px;margin-bottom:4px}
.profile-email{font-size:.8rem;color:var(--muted);margin-bottom:6px}
.profile-member{display:inline-flex;align-items:center;gap:5px;background:rgba(255,79,0,.08);border:1px solid rgba(255,79,0,.15);color:var(--or2);font-size:.72rem;padding:3px 10px;border-radius:50px;margin-bottom:16px}

/* STAT MINI GRID */
.stat-mini-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:20px}
.stat-mini{background:var(--dk2);border:1px solid var(--border);border-radius:12px;padding:12px;text-align:center}
.stat-mini-num{font-family:var(--fd);font-size:1.2rem;font-weight:800;color:var(--text)}
.stat-mini-num.orange{color:var(--or2)}
.stat-mini-lbl{font-size:.68rem;color:var(--muted);margin-top:3px}

/* SIDEBAR NAV */
.sidebar-nav{display:flex;flex-direction:column;gap:2px;border-top:1px solid var(--border);padding:12px 0}
.snav-item{display:flex;align-items:center;gap:10px;padding:10px 20px;color:var(--muted);font-size:.86rem;cursor:none;border:none;background:none;width:100%;text-align:left;transition:background .2s,color .2s;border-left:2px solid transparent}
.snav-item:hover{background:rgba(255,79,0,.04);color:var(--text)}
.snav-item.active{background:rgba(255,79,0,.08);color:var(--or2);border-left-color:var(--or)}
.snav-icon{font-size:.95rem;width:20px;text-align:center}
.snav-badge{margin-left:auto;background:var(--or);color:#fff;font-size:.62rem;font-weight:700;padding:2px 7px;border-radius:50px}

/* ── MAIN CONTENT ── */
.main-content{display:flex;flex-direction:column;gap:20px}

/* ACTIVE ORDER TRACKER */
.active-track{background:linear-gradient(135deg,rgba(255,79,0,.08),rgba(255,122,61,.04));border:1px solid rgba(255,79,0,.2);border-radius:20px;padding:24px;animation:trackGlow 3s ease-in-out infinite}
@keyframes trackGlow{0%,100%{box-shadow:0 0 0 0 transparent}50%{box-shadow:0 0 24px rgba(255,79,0,.08)}}
.track-header{display:flex;align-items:center;gap:12px;margin-bottom:20px}
.live-dot{width:8px;height:8px;border-radius:50%;background:var(--or);animation:livePulse 1.2s infinite}
@keyframes livePulse{0%,100%{opacity:1;box-shadow:0 0 0 0 var(--or-glow)}50%{opacity:.6;box-shadow:0 0 0 5px transparent}}
.track-title{font-family:var(--fd);font-size:1rem;font-weight:700}
.track-id{font-size:.78rem;color:var(--muted);margin-left:auto}
.track-rest{font-size:.88rem;color:var(--or2);font-weight:500;margin-bottom:16px}

/* Horizontal tracker */
.h-track{display:flex;align-items:flex-start;gap:0;margin-bottom:20px}
.h-step{flex:1;display:flex;flex-direction:column;align-items:center;gap:8px;position:relative;z-index:1}
.h-step:not(:last-child)::after{content:'';position:absolute;top:18px;left:50%;width:100%;height:2px;background:var(--border);z-index:0}
.h-step.done:not(:last-child)::after{background:var(--suc)}
.h-step.active:not(:last-child)::after{background:linear-gradient(to right,var(--or),var(--border))}
.h-circle{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.9rem;z-index:1;position:relative;flex-shrink:0}
.h-circle.done{background:var(--suc);border:2px solid var(--suc)}
.h-circle.active{background:rgba(255,79,0,.15);border:2px solid var(--or);animation:stepPulse 1.5s infinite}
@keyframes stepPulse{0%,100%{box-shadow:0 0 0 0 var(--or-glow)}50%{box-shadow:0 0 0 7px transparent}}
.h-circle.inactive{background:var(--dk3);border:2px solid var(--border);color:var(--muted)}
.h-lbl{font-size:.68rem;color:var(--muted);text-align:center;line-height:1.3}
.h-lbl.done{color:var(--suc)} .h-lbl.active{color:var(--or2);font-weight:600}

/* Track items preview */
.track-items{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.track-item-chip{background:var(--dk2);border:1px solid var(--border);padding:5px 12px;border-radius:50px;font-size:.76rem;color:var(--text)}
.track-actions{display:flex;gap:10px}
.t-btn-or{background:var(--or);color:#fff;padding:10px 20px;border-radius:10px;font-family:var(--fd);font-size:.86rem;font-weight:700;text-decoration:none;transition:background .2s;cursor:none}
.t-btn-or:hover{background:var(--or2)}
.t-btn-ghost{background:var(--dk2);border:1px solid var(--border);color:var(--text);padding:10px 18px;border-radius:10px;font-size:.84rem;text-decoration:none;transition:border-color .2s;cursor:none}
.t-btn-ghost:hover{border-color:rgba(255,79,0,.3)}

/* ETA CHIPS */
.eta-row{display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap}
.eta-chip{background:var(--dk2);border:1px solid var(--border);border-radius:10px;padding:10px 14px;flex:1;min-width:80px}
.eta-chip-val{font-family:var(--fd);font-size:.95rem;font-weight:700;color:var(--or2)}
.eta-chip-lbl{font-size:.68rem;color:var(--muted);margin-top:2px}

/* SECTION CARD */
.sec-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden}
.sec-head{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border);flex-wrap:wrap;gap:10px}
.sec-title{font-family:var(--fd);font-size:.95rem;font-weight:700}

/* FILTER TABS */
.f-tabs{display:flex;gap:6px;flex-wrap:wrap}
.f-tab{padding:5px 13px;border-radius:50px;font-size:.74rem;font-weight:500;cursor:none;border:1px solid var(--border);color:var(--muted);background:none;transition:all .2s}
.f-tab:hover{border-color:rgba(255,79,0,.25);color:var(--text)}
.f-tab.active{background:rgba(255,79,0,.1);border-color:rgba(255,79,0,.25);color:var(--or2)}

/* ORDER HISTORY CARDS */
.order-card{border-bottom:1px solid rgba(255,79,0,.06);transition:background .2s;cursor:none}
.order-card:last-child{border-bottom:none}
.order-card:hover{background:rgba(255,79,0,.02)}
.order-card-header{display:flex;align-items:center;gap:14px;padding:18px 22px;cursor:none}
.order-rest-emoji{font-size:1.5rem;width:44px;height:44px;border-radius:12px;background:var(--dk3);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.order-info{flex:1;min-width:0}
.order-rest-name{font-weight:600;font-size:.9rem;margin-bottom:3px}
.order-meta{font-size:.76rem;color:var(--muted);line-height:1.5}
.order-items-preview{font-size:.76rem;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:280px}
.order-right{display:flex;flex-direction:column;align-items:flex-end;gap:6px;flex-shrink:0}
.order-amount{font-family:var(--fd);font-size:1rem;font-weight:800;color:var(--or2)}
.status-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:50px;font-size:.7rem;font-weight:600}
.status-dot{width:5px;height:5px;border-radius:50%}
.order-actions{display:flex;gap:7px;flex-wrap:wrap;padding:0 22px 16px}
.oa-btn{padding:7px 14px;border-radius:8px;font-size:.76rem;font-weight:500;cursor:none;border:none;transition:background .2s;text-decoration:none}
.oa-view{background:rgba(255,79,0,.1);color:var(--or2)}
.oa-view:hover{background:rgba(255,79,0,.2)}
.oa-track{background:rgba(59,130,246,.1);color:#60A5FA}
.oa-track:hover{background:rgba(59,130,246,.2)}
.oa-reorder{background:rgba(34,197,94,.1);color:#4ADE80}
.oa-reorder:hover{background:rgba(34,197,94,.2)}

/* EMPTY STATE */
.empty-state{text-align:center;padding:48px 20px}
.empty-icon{font-size:3.5rem;margin-bottom:14px;opacity:.5}
.empty-title{font-family:var(--fd);font-size:1.1rem;font-weight:700;margin-bottom:6px}
.empty-sub{font-size:.86rem;color:var(--muted);margin-bottom:20px;line-height:1.6}
.empty-cta{display:inline-block;background:var(--or);color:#fff;padding:11px 24px;border-radius:50px;text-decoration:none;font-size:.88rem;font-weight:500;transition:background .2s}
.empty-cta:hover{background:var(--or2)}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.fg{display:flex;flex-direction:column;gap:7px}
.fg.full{grid-column:1/-1}
.flabel{font-size:.78rem;font-weight:500;color:var(--muted);letter-spacing:.3px}
.flabel .req{color:var(--or)}
.finput,.ftextarea{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.9rem;padding:11px 14px;border-radius:10px;outline:none;transition:border-color .2s,box-shadow .2s;width:100%}
.finput:focus,.ftextarea:focus{border-color:rgba(255,79,0,.38);box-shadow:0 0 0 3px rgba(255,79,0,.07)}
.finput::placeholder,.ftextarea::placeholder{color:var(--muted)}
.ftextarea{resize:vertical;min-height:75px}
.form-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:4px;padding-top:16px;border-top:1px solid var(--border)}
.f-submit{background:var(--or);color:#fff;padding:11px 24px;border-radius:10px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;border:none;transition:background .2s,box-shadow .2s}
.f-submit:hover{background:var(--or2);box-shadow:0 4px 16px var(--or-glow)}

/* ALERT */
.alert{padding:12px 18px;border-radius:12px;font-size:.85rem;margin-bottom:20px;display:flex;align-items:center;gap:10px;animation:slideIn .3s}
@keyframes slideIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
.a-success{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);color:#4ADE80}
.a-error  {background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:#F87171}

/* ORDER DETAIL MODAL */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.78);z-index:400;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;backdrop-filter:blur(6px);padding:16px}
.modal-bg.show{opacity:1;pointer-events:auto}
.modal{background:var(--dk2);border:1px solid var(--border);border-radius:22px;width:100%;max-width:520px;max-height:88vh;overflow-y:auto;transform:scale(.95);transition:transform .3s;scrollbar-width:thin;scrollbar-color:var(--border) transparent}
.modal-bg.show .modal{transform:scale(1)}
.modal-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px;border-bottom:1px solid var(--border);position:sticky;top:0;background:var(--dk2);z-index:1}
.modal-title{font-family:var(--fd);font-size:1rem;font-weight:700}
.modal-close{background:none;border:none;color:var(--muted);font-size:1.4rem;cursor:none;transition:color .2s;line-height:1;padding:0 4px}
.modal-close:hover{color:var(--text)}
.modal-body{padding:22px 24px}
.modal-rest{display:flex;align-items:center;gap:12px;margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--border)}
.modal-rest-emoji{font-size:2rem;width:52px;height:52px;border-radius:14px;background:var(--dk3);display:flex;align-items:center;justify-content:center}
.modal-rest-name{font-family:var(--fd);font-size:.95rem;font-weight:700}
.modal-rest-sub{font-size:.76rem;color:var(--muted);margin-top:3px}

/* Timeline in modal */
.timeline{display:flex;flex-direction:column;gap:0;margin-bottom:20px}
.tl-step{display:flex;gap:14px;position:relative}
.tl-step:not(:last-child)::after{content:'';position:absolute;left:14px;top:32px;width:2px;height:calc(100% - 8px);background:var(--border)}
.tl-step.done:not(:last-child)::after{background:var(--suc)}
.tl-circle{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:.75rem;z-index:1}
.tl-circle.done{background:var(--suc);border:2px solid var(--suc)}
.tl-circle.active{background:rgba(255,79,0,.15);border:2px solid var(--or);animation:stepPulse 1.5s infinite}
.tl-circle.inactive{background:var(--dk3);border:2px solid var(--border);color:var(--muted)}
.tl-info{padding:2px 0 20px}
.tl-name{font-size:.86rem;font-weight:500}
.tl-name.done{color:var(--suc)} .tl-name.active{color:var(--or2)} .tl-name.inactive{color:var(--muted)}
.tl-sub{font-size:.73rem;color:var(--muted);margin-top:2px}

/* Modal item rows */
.modal-item{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid rgba(255,79,0,.05)}
.modal-item:last-child{border-bottom:none}
.modal-item-em{font-size:1.1rem;width:32px;height:32px;border-radius:8px;background:var(--dk3);display:flex;align-items:center;justify-content:center}
.modal-item-name{flex:1;font-size:.84rem;font-weight:500}
.modal-item-qty{font-size:.74rem;color:var(--muted)}
.modal-item-price{font-family:var(--fd);font-size:.86rem;font-weight:700;color:var(--or2)}

/* Bill rows in modal */
.bill-row{display:flex;justify-content:space-between;font-size:.82rem;padding:5px 0;color:var(--muted)}
.bill-row strong{color:var(--text)}
.bill-total-row{display:flex;justify-content:space-between;padding:10px 0 0;border-top:1px solid var(--border);margin-top:6px}
.bill-total-label{font-family:var(--fd);font-size:.92rem;font-weight:700}
.bill-total-val{font-family:var(--fd);font-size:1rem;font-weight:800;color:var(--or2)}

/* REVEAL */
.reveal{opacity:0;transform:translateY(16px);transition:opacity .5s,transform .5s}
.reveal.visible{opacity:1;transform:none}

/* TOAST */
#toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);z-index:500;pointer-events:none;display:flex;flex-direction:column-reverse;gap:8px}
.t-item{background:var(--dk2);border:1px solid rgba(255,79,0,.2);padding:10px 18px;border-radius:10px;font-size:.83rem;color:var(--text);box-shadow:0 6px 20px rgba(0,0,0,.4);transform:translateY(12px);opacity:0;transition:all .3s;white-space:nowrap}
.t-item.show{transform:none;opacity:1}

@media(max-width:860px){.layout{grid-template-columns:1fr}.profile-card{position:static}.form-grid{grid-template-columns:1fr}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- NAV -->
<nav>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <a href="<?= BASE_URL ?>/index.php" class="nav-link">🏠 Home</a>
  <a href="<?= BASE_URL ?>/cart/cart.php" class="nav-link">🛒 Cart</a>
  <a href="<?= BASE_URL ?>/logout.php" class="nav-link">Logout</a>
</nav>

<div class="layout">

  <!-- ── LEFT: Profile card ── -->
  <aside>
    <div class="profile-card reveal">
      <div class="profile-banner" style="position:relative">
        <div class="profile-avatar">
          <?= strtoupper(substr($user['name'],0,1).(strpos($user['name'],' ')!==false?substr($user['name'],strpos($user['name'],' ')+1,1):'')) ?>
        </div>
      </div>
      <div class="profile-info">
        <div class="profile-name"><?= htmlspecialchars($user['name']) ?></div>
        <div class="profile-email"><?= htmlspecialchars($user['email']) ?></div>
        <div class="profile-member">🍽️ Member for <?= $member_days ?> days</div>

        <div class="stat-mini-grid">
          <div class="stat-mini">
            <div class="stat-mini-num"><?= (int)$stats['total_orders'] ?></div>
            <div class="stat-mini-lbl">Total orders</div>
          </div>
          <div class="stat-mini">
            <div class="stat-mini-num orange">₹<?= number_format($stats['total_spent']??0,0) ?></div>
            <div class="stat-mini-lbl">Total spent</div>
          </div>
          <div class="stat-mini">
            <div class="stat-mini-num"><?= (int)$stats['completed'] ?></div>
            <div class="stat-mini-lbl">Delivered</div>
          </div>
          <div class="stat-mini">
            <div class="stat-mini-num"><?= (int)$stats['cancelled'] ?></div>
            <div class="stat-mini-lbl">Cancelled</div>
          </div>
        </div>

        <?php if ($fav_rest): ?>
          <div style="background:rgba(255,79,0,.06);border:1px solid rgba(255,79,0,.12);border-radius:12px;padding:12px;margin-bottom:4px">
            <div style="font-size:.7rem;color:var(--muted);margin-bottom:4px">❤️ Favourite restaurant</div>
            <div style="font-size:.86rem;font-weight:600"><?= htmlspecialchars($fav_rest['name']) ?></div>
            <div style="font-size:.72rem;color:var(--muted)"><?= $fav_rest['cnt'] ?> orders</div>
          </div>
        <?php endif; ?>
      </div>

      <nav class="sidebar-nav">
        <button class="snav-item <?= $active_tab==='orders'?'active':'' ?>" onclick="switchTab('orders')">
          <span class="snav-icon">📦</span> Order history
          <span class="snav-badge"><?= count($orders) ?></span>
        </button>
        <button class="snav-item <?= $active_tab==='tracking'?'active':'' ?>" onclick="switchTab('tracking')">
          <span class="snav-icon">🛵</span> Track order
          <?php if ($active_order): ?><span class="snav-badge">1</span><?php endif; ?>
        </button>
        <button class="snav-item <?= $active_tab==='profile'?'active':'' ?>" onclick="switchTab('profile')">
          <span class="snav-icon">👤</span> Edit profile
        </button>
        <button class="snav-item <?= $active_tab==='security'?'active':'' ?>" onclick="switchTab('security')">
          <span class="snav-icon">🔒</span> Password
        </button>
      </nav>
    </div>
  </aside>

  <!-- ── RIGHT: Main content ── -->
  <div class="main-content">

    <?php if ($msg): ?>
      <div class="alert a-<?= $msg_type ?>">
        <?= $msg_type==='success'?'✅':'❌' ?> <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <!-- ══════════ ORDER HISTORY ══════════ -->
    <div id="tab-orders" class="tab reveal" style="display:<?=$active_tab==='orders'?'block':'none'?>">
      <div class="sec-card">
        <div class="sec-head">
          <div class="sec-title">Order history</div>
          <div class="f-tabs">
            <?php foreach(['all'=>'All','delivered'=>'Delivered','preparing'=>'Active','cancelled'=>'Cancelled'] as $k=>$lbl): ?>
              <button class="f-tab <?=$order_filter===$k?'active':''?>"
                      onclick="filterOrders('<?=$k?>')"><?=$lbl?></button>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (empty($orders)): ?>
          <div class="empty-state">
            <div class="empty-icon">📦</div>
            <div class="empty-title">No orders yet</div>
            <p class="empty-sub">You haven't placed any orders<?= $order_filter!=='all'?' with this status':'' ?>.<br>Explore restaurants and order your first meal!</p>
            <a href="<?= BASE_URL ?>/index.php" class="empty-cta">Browse restaurants →</a>
          </div>
        <?php else: ?>
          <?php foreach ($orders as $ord):
            $osc = [
              'placed'           => ['bg'=>'rgba(59,130,246,.12)','bd'=>'rgba(59,130,246,.3)','tx'=>'#60A5FA','lb'=>'Placed'],
              'confirmed'        => ['bg'=>'rgba(168,85,247,.12)','bd'=>'rgba(168,85,247,.3)','tx'=>'#C084FC','lb'=>'Confirmed'],
              'preparing'        => ['bg'=>'rgba(245,158,11,.12)','bd'=>'rgba(245,158,11,.3)','tx'=>'#FBBF24','lb'=>'Preparing'],
              'out_for_delivery' => ['bg'=>'rgba(255,79,0,.12)', 'bd'=>'rgba(255,79,0,.3)', 'tx'=>'#FF7A3D','lb'=>'On the way'],
              'delivered'        => ['bg'=>'rgba(34,197,94,.12)','bd'=>'rgba(34,197,94,.3)', 'tx'=>'#4ADE80','lb'=>'Delivered'],
              'cancelled'        => ['bg'=>'rgba(239,68,68,.1)', 'bd'=>'rgba(239,68,68,.25)','tx'=>'#F87171','lb'=>'Cancelled'],
            ][$ord['status']] ?? ['bg'=>'rgba(120,120,120,.1)','bd'=>'rgba(120,120,120,.2)','tx'=>'#888','lb'=>'Unknown'];
            $emoji = $food_emojis[crc32($ord['rname']) % count($food_emojis)];
          ?>
            <div class="order-card" data-status="<?= $ord['status'] ?>">
              <div class="order-card-header">
                <div class="order-rest-emoji"><?= $emoji ?></div>
                <div class="order-info">
                  <div class="order-rest-name"><?= htmlspecialchars($ord['rname']) ?></div>
                  <div class="order-meta">
                    #<?= $ord['id'] ?> · <?= date('d M Y, h:i A', strtotime($ord['placed_at'])) ?><br>
                    <?= $ord['item_count'] ?> item<?= $ord['item_count']>1?'s':'' ?>
                    · <?= $ord['payment_method']==='cod'?'Cash on delivery':'Paid online' ?>
                  </div>
                  <div class="order-items-preview"><?= htmlspecialchars($ord['item_names'] ?? '') ?></div>
                </div>
                <div class="order-right">
                  <div class="order-amount">₹<?= number_format($ord['total_amount'],0) ?></div>
                  <span class="status-badge"
                        style="background:<?=$osc['bg']?>;border:1px solid <?=$osc['bd']?>;color:<?=$osc['tx']?>">
                    <span class="status-dot" style="background:<?=$osc['tx']?>"></span>
                    <?= $osc['lb'] ?>
                  </span>
                </div>
              </div>
              <div class="order-actions">
                <button class="oa-btn oa-view"
                        onclick="viewOrder(<?= $ord['id'] ?>)">
                  🔍 View details
                </button>
                <?php if (!in_array($ord['status'],['delivered','cancelled'])): ?>
                  <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $ord['id'] ?>" class="oa-btn oa-track">
                    🛵 Track order
                  </a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/restaurant.php?id=<?= $ord['rid'] ?>" class="oa-btn oa-reorder">
                  🔁 Reorder
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- ══════════ LIVE TRACKING ══════════ -->
    <div id="tab-tracking" class="tab reveal" style="display:<?=$active_tab==='tracking'?'block':'none'?>">

      <?php if (!$active_order): ?>
        <div class="sec-card">
          <div class="empty-state">
            <div class="empty-icon">🛵</div>
            <div class="empty-title">No active orders</div>
            <p class="empty-sub">You don't have any orders in progress right now.<br>Place an order and track it live here!</p>
            <a href="<?= BASE_URL ?>/index.php" class="empty-cta">Order food now →</a>
          </div>
        </div>
      <?php else:
        $sm   = $status_meta[$active_order['status']] ?? $status_meta['placed'];
        $placed_ts = strtotime($active_order['placed_at']);
        $eta_mins  = max(0, (int)$active_order['delivery_time'] + 5 - (int)floor((time()-$placed_ts)/60));
        $eta_time  = date('h:i A', time() + $eta_mins * 60);
      ?>
        <div class="active-track reveal">
          <div class="track-header">
            <span class="live-dot"></span>
            <span class="track-title">Live order tracking</span>
            <span class="track-id">Order #<?= $active_order['id'] ?></span>
          </div>

          <div style="font-size:1.5rem;margin-bottom:6px"><?= $sm['icon'] ?></div>
          <div style="font-family:var(--fd);font-size:1.3rem;font-weight:800;color:<?=$sm['color']?>;margin-bottom:6px" id="live-status-label">
            <?= $sm['label'] ?>
          </div>
          <div class="track-rest">From <?= htmlspecialchars($active_order['rname']) ?></div>

          <!-- ETA chips -->
          <div class="eta-row">
            <div class="eta-chip">
              <div class="eta-chip-val" id="eta-countdown"><?= $eta_mins ?> min</div>
              <div class="eta-chip-lbl">Estimated time</div>
            </div>
            <div class="eta-chip">
              <div class="eta-chip-val"><?= $eta_time ?></div>
              <div class="eta-chip-lbl">Arriving by</div>
            </div>
            <div class="eta-chip">
              <div class="eta-chip-val"><?= date('d M', $placed_ts) ?></div>
              <div class="eta-chip-lbl">Order date</div>
            </div>
          </div>

          <!-- Horizontal stepper -->
          <div class="h-track" id="live-stepper">
            <?php
              $track_steps = [
                ['icon'=>'📋','label'=>'Placed'],
                ['icon'=>'✅','label'=>'Confirmed'],
                ['icon'=>'👨‍🍳','label'=>'Preparing'],
                ['icon'=>'🛵','label'=>'On way'],
                ['icon'=>'🎉','label'=>'Delivered'],
              ];
              foreach ($track_steps as $si => $step):
                if ($si < $active_step)       $cls='done';
                elseif($si===$active_step)    $cls='active';
                else                           $cls='inactive';
            ?>
              <div class="h-step <?=$cls?>" id="live-step-<?=$si?>">
                <div class="h-circle <?=$cls?>"><?=$si<$active_step?'✓':$step['icon']?></div>
                <div class="h-lbl <?=$cls?>"><?=$step['label']?></div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Items in this order -->
          <div class="track-items">
            <?php foreach ($active_order_items as $ai): ?>
              <span class="track-item-chip"><?= htmlspecialchars($ai['name']) ?> ×<?= $ai['quantity'] ?></span>
            <?php endforeach; ?>
          </div>

          <div class="track-actions">
            <a href="<?= BASE_URL ?>/order-tracking.php?id=<?= $active_order['id'] ?>" class="t-btn-or">
              🗺 Full tracking page
            </a>
            <button class="t-btn-ghost" onclick="viewOrder(<?= $active_order['id'] ?>)">
              View details
            </button>
          </div>
        </div>

        <!-- Past orders teaser -->
        <?php if (!empty($orders)): ?>
          <div class="sec-card reveal">
            <div class="sec-head">
              <div class="sec-title">Recent orders</div>
              <button onclick="switchTab('orders')" style="font-size:.78rem;color:var(--or);background:none;border:none;cursor:none">View all →</button>
            </div>
            <?php foreach (array_slice($orders,0,3) as $ord):
              $sc2 = [
                'delivered'=>['tx'=>'#4ADE80','lb'=>'Delivered'],
                'cancelled'=>['tx'=>'#F87171','lb'=>'Cancelled'],
              ][$ord['status']] ?? ['tx'=>'#FF7A3D','lb'=>'Active'];
              $em2 = $food_emojis[crc32($ord['rname']) % count($food_emojis)];
            ?>
              <div class="order-card">
                <div class="order-card-header">
                  <div class="order-rest-emoji" style="font-size:1.2rem;width:38px;height:38px"><?=$em2?></div>
                  <div class="order-info">
                    <div class="order-rest-name"><?=htmlspecialchars($ord['rname'])?></div>
                    <div class="order-meta">#<?=$ord['id']?> · <?=date('d M',strtotime($ord['placed_at']))?></div>
                  </div>
                  <div>
                    <div class="order-amount" style="font-size:.9rem">₹<?=number_format($ord['total_amount'],0)?></div>
                    <div style="font-size:.7rem;color:<?=$sc2['tx']?>;text-align:right;margin-top:3px"><?=$sc2['lb']?></div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      <?php endif; // end active order ?>
    </div>

    <!-- ══════════ EDIT PROFILE ══════════ -->
    <div id="tab-profile" class="tab reveal" style="display:<?=$active_tab==='profile'?'block':'none'?>">
      <div class="sec-card">
        <div class="sec-head"><div class="sec-title">Edit profile</div></div>
        <div style="padding:24px">
          <form method="POST">
            <input type="hidden" name="action" value="update_profile">
            <div class="form-grid">
              <div class="fg">
                <label class="flabel">Full name <span class="req">*</span></label>
                <input type="text" name="name" class="finput"
                       value="<?= htmlspecialchars($user['name']) ?>" required>
              </div>
              <div class="fg">
                <label class="flabel">Email address</label>
                <input type="email" class="finput"
                       value="<?= htmlspecialchars($user['email']) ?>" disabled
                       style="opacity:.5;cursor:not-allowed">
              </div>
              <div class="fg">
                <label class="flabel">Phone number</label>
                <input type="tel" name="phone" class="finput"
                       placeholder="10-digit number"
                       value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                       maxlength="10">
              </div>
              <div class="fg">
                <label class="flabel">Member since</label>
                <input type="text" class="finput"
                       value="<?= date('d M Y', strtotime($user['created_at'])) ?>"
                       disabled style="opacity:.5;cursor:not-allowed">
              </div>
              <div class="fg full">
                <label class="flabel">Default delivery address</label>
                <textarea name="address" class="ftextarea"
                          placeholder="Your home / work address..."><?= htmlspecialchars($user['address'] ?? '') ?></textarea>
              </div>
            </div>
            <div class="form-actions">
              <button type="submit" class="f-submit">Save changes ✓</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- ══════════ SECURITY ══════════ -->
    <div id="tab-security" class="tab reveal" style="display:<?=$active_tab==='security'?'block':'none'?>">
      <div class="sec-card">
        <div class="sec-head"><div class="sec-title">Change password</div></div>
        <div style="padding:24px">
          <form method="POST" id="pw-form">
            <input type="hidden" name="action" value="change_password">
            <div style="display:flex;flex-direction:column;gap:14px;max-width:420px">
              <div class="fg">
                <label class="flabel">Current password <span class="req">*</span></label>
                <div style="position:relative">
                  <input type="password" name="current_password" id="cur-pw" class="finput" required style="padding-right:44px">
                  <button type="button" onclick="togglePw('cur-pw')" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--muted);cursor:none;font-size:1rem">👁️</button>
                </div>
              </div>
              <div class="fg">
                <label class="flabel">New password <span class="req">*</span></label>
                <div style="position:relative">
                  <input type="password" name="new_password" id="new-pw" class="finput" required style="padding-right:44px"
                         oninput="checkPwStrength(this.value)">
                  <button type="button" onclick="togglePw('new-pw')" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--muted);cursor:none;font-size:1rem">👁️</button>
                </div>
                <!-- Strength bar -->
                <div id="pw-strength-wrap" style="display:none;margin-top:6px">
                  <div style="display:flex;gap:4px;margin-bottom:4px">
                    <?php for($i=1;$i<=4;$i++): ?>
                      <div id="pwb-<?=$i?>" style="flex:1;height:3px;border-radius:2px;background:var(--dk3);transition:background .3s"></div>
                    <?php endfor; ?>
                  </div>
                  <span id="pw-strength-label" style="font-size:.73rem;color:var(--muted)"></span>
                </div>
              </div>
              <div class="fg">
                <label class="flabel">Confirm new password <span class="req">*</span></label>
                <input type="password" name="confirm_password" id="conf-pw" class="finput" required
                       oninput="checkConfirm(this.value)">
                <span id="conf-match" style="font-size:.74rem;margin-top:4px;display:none"></span>
              </div>
            </div>
            <div class="form-actions">
              <button type="submit" class="f-submit">Change password 🔒</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Account info -->
      <div class="sec-card" style="margin-top:16px">
        <div class="sec-head"><div class="sec-title">Account info</div></div>
        <div style="padding:20px 24px;display:flex;flex-direction:column;gap:12px">
          <?php
            $info_rows = [
              ['👤','Account type', ucfirst($user['role'])],
              ['📧','Email',         $user['email']],
              ['📅','Member since',  date('d M Y', strtotime($user['created_at']))],
              ['📦','Total orders',  (int)$stats['total_orders'].' orders placed'],
              ['💰','Total spent',   '₹'.number_format($stats['total_spent']??0,0).' on food'],
            ];
            foreach ($info_rows as $row):
          ?>
            <div style="display:flex;align-items:center;gap:12px;font-size:.85rem">
              <span style="width:24px;text-align:center"><?=$row[0]?></span>
              <span style="color:var(--muted);min-width:100px"><?=$row[1]?></span>
              <span style="font-weight:500"><?=$row[2]?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

  </div><!-- end main-content -->
</div><!-- end layout -->

<!-- ORDER DETAIL MODAL -->
<div class="modal-bg" id="order-modal">
  <div class="modal">
    <div class="modal-head">
      <div class="modal-title" id="modal-order-title">Order details</div>
      <button class="modal-close" onclick="closeModal()">×</button>
    </div>
    <div class="modal-body" id="modal-body">
      <div style="text-align:center;padding:32px;color:var(--muted)">Loading...</div>
    </div>
  </div>
</div>

<div id="toast"></div>

<script>
// ── CURSOR ───────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── SCROLL REVEAL ────────────────────────────────────────────────
const ro=new IntersectionObserver(entries=>{
  entries.forEach((e,i)=>{if(e.isIntersecting){setTimeout(()=>e.target.classList.add('visible'),i*60);ro.unobserve(e.target);}});
},{threshold:0.06});
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

// ── TAB SWITCHING ────────────────────────────────────────────────
function switchTab(tab){
  document.querySelectorAll('.tab').forEach(t=>t.style.display='none');
  document.querySelectorAll('.snav-item').forEach(n=>n.classList.remove('active'));
  const el=document.getElementById('tab-'+tab);
  if(el){el.style.display='block';el.classList.add('visible');}
  const btn=document.querySelector(`.snav-item[onclick="switchTab('${tab}')"]`);
  if(btn) btn.classList.add('active');
  history.replaceState(null,'','?tab='+tab);
}

// ── ORDER FILTER ─────────────────────────────────────────────────
function filterOrders(status){
  document.querySelectorAll('.f-tab').forEach(t=>{
    t.classList.toggle('active',t.getAttribute('onclick').includes("'"+status+"'"));
  });
  document.querySelectorAll('.order-card').forEach(card=>{
    const match = status==='all'||card.dataset.status===status||
                  (status==='preparing'&&['placed','confirmed','preparing','out_for_delivery'].includes(card.dataset.status));
    card.style.display=match?'':'none';
  });
}

// ── ORDER DETAIL MODAL ────────────────────────────────────────────
const orderCache = {};

async function viewOrder(orderId) {
  document.getElementById('order-modal').classList.add('show');
  document.getElementById('modal-order-title').textContent = 'Order #'+orderId;

  if (orderCache[orderId]) {
    renderModal(orderCache[orderId]);
    return;
  }

  document.getElementById('modal-body').innerHTML =
    '<div style="text-align:center;padding:32px;color:var(--muted)">⏳ Loading...</div>';

  try {
    const res = await fetch('<?= BASE_URL ?>/api/order-detail.php?id='+orderId);
    const data = await res.json();
    orderCache[orderId] = data;
    renderModal(data);
  } catch(e) {
    document.getElementById('modal-body').innerHTML =
      '<div style="text-align:center;padding:32px;color:#F87171">Failed to load order details.</div>';
  }
}

function renderModal(data) {
  const statusColors = {
    placed:'#60A5FA',confirmed:'#C084FC',preparing:'#FBBF24',
    out_for_delivery:'#FF7A3D',delivered:'#4ADE80',cancelled:'#F87171'
  };
  const statusLabels = {
    placed:'Order placed',confirmed:'Confirmed',preparing:'Preparing',
    out_for_delivery:'Out for delivery',delivered:'Delivered',cancelled:'Cancelled'
  };
  const stepIcons = ['📋','✅','👨‍🍳','🛵','🎉'];
  const stepLabels = ['Order placed','Confirmed','Preparing','Out for delivery','Delivered'];
  const stepKeys = ['placed','confirmed','preparing','out_for_delivery','delivered'];
  const stepDescs = [
    'Restaurant notified','Restaurant accepted your order',
    'Kitchen is preparing your meal','Rider is heading to you',
    'Delivered successfully!'
  ];

  const statusSteps = {placed:0,confirmed:1,preparing:2,out_for_delivery:3,delivered:4,cancelled:-1};
  const currentStep = statusSteps[data.status] ?? 0;

  const emojis=['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
  const restEmoji = emojis[Math.abs(data.rname?.split('').reduce((a,c)=>a+c.charCodeAt(0),0)) % emojis.length];

  // Build timeline
  let timeline = '';
  if (data.status !== 'cancelled') {
    for (let i=0;i<5;i++) {
      const cls = i < currentStep ? 'done' : i === currentStep ? 'active' : 'inactive';
      const icon = i < currentStep ? '✓' : stepIcons[i];
      timeline += `<div class="tl-step ${cls}">
        <div class="tl-circle ${cls}">${icon}</div>
        <div class="tl-info">
          <div class="tl-name ${cls}">${stepLabels[i]}</div>
          <div class="tl-sub">${stepDescs[i]}</div>
        </div>
      </div>`;
    }
  } else {
    timeline = `<div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:12px;padding:14px 16px;color:#F87171;font-size:.86rem">❌ This order was cancelled.</div>`;
  }

  // Build items
  let items = '';
  (data.items||[]).forEach(it=>{
    const em = emojis[Math.abs((it.name||'').split('').reduce((a,c)=>a+c.charCodeAt(0),0)) % emojis.length];
    items += `<div class="modal-item">
      <div class="modal-item-em">${em}</div>
      <div>
        <div class="modal-item-name">${it.name}</div>
        <div class="modal-item-qty">× ${it.quantity}</div>
      </div>
      <div class="modal-item-price">₹${Math.round(it.price*it.quantity).toLocaleString('en-IN')}</div>
    </div>`;
  });

  const subtotal = (data.total_amount||0) - (data.delivery_fee||0) - 5;
  const sc = statusColors[data.status]||'#60A5FA';
  const sl = statusLabels[data.status]||data.status;

  document.getElementById('modal-body').innerHTML = `
    <div class="modal-rest">
      <div class="modal-rest-emoji">${restEmoji}</div>
      <div>
        <div class="modal-rest-name">${data.rname||'Restaurant'}</div>
        <div class="modal-rest-sub">
          #${data.id} · ${new Date(data.placed_at).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'})}
        </div>
        <span style="display:inline-flex;align-items:center;gap:4px;background:${sc}22;border:1px solid ${sc}44;color:${sc};font-size:.7rem;font-weight:600;padding:3px 10px;border-radius:50px;margin-top:6px">
          <span style="width:5px;height:5px;border-radius:50%;background:${sc}"></span>${sl}
        </span>
      </div>
    </div>

    <div style="margin-bottom:20px">
      <div style="font-size:.76rem;color:var(--muted);font-weight:600;letter-spacing:.5px;margin-bottom:12px">ORDER PROGRESS</div>
      <div class="timeline">${timeline}</div>
    </div>

    <div style="margin-bottom:20px">
      <div style="font-size:.76rem;color:var(--muted);font-weight:600;letter-spacing:.5px;margin-bottom:10px">ITEMS ORDERED</div>
      ${items}
    </div>

    <div style="background:var(--dk3);border-radius:12px;padding:14px 16px;margin-bottom:16px">
      <div class="bill-row"><span>Item total</span><strong>₹${Math.round(subtotal).toLocaleString('en-IN')}</strong></div>
      <div class="bill-row"><span>Delivery fee</span><strong>${data.delivery_fee==0?'FREE':'₹'+Math.round(data.delivery_fee)}</strong></div>
      <div class="bill-row"><span>Platform fee</span><strong>₹5</strong></div>
      <div class="bill-total-row">
        <span class="bill-total-label">Total</span>
        <span class="bill-total-val">₹${Math.round(data.total_amount).toLocaleString('en-IN')}</span>
      </div>
    </div>

    <div style="background:var(--dk3);border-radius:12px;padding:14px 16px;margin-bottom:16px;font-size:.83rem">
      <div style="display:flex;gap:8px;align-items:flex-start;margin-bottom:8px">
        <span>📍</span>
        <div><div style="color:var(--muted);font-size:.72rem;margin-bottom:2px">Delivered to</div>${data.delivery_address||'—'}</div>
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <span>💳</span>
        <div><div style="color:var(--muted);font-size:.72rem;margin-bottom:2px">Payment</div>${data.payment_method==='cod'?'Cash on delivery':'Paid online'}</div>
      </div>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap">
      ${data.status!=='delivered'&&data.status!=='cancelled'?
        `<a href="<?= BASE_URL ?>/order-tracking.php?id=${data.id}" class="t-btn-or" style="flex:1;text-align:center">🛵 Track live</a>` : ''}
      <a href="<?= BASE_URL ?>/restaurant.php?id=${data.restaurant_id}" class="t-btn-ghost" style="flex:1;text-align:center">🔁 Reorder</a>
    </div>`;
}

function closeModal(){
  document.getElementById('order-modal').classList.remove('show');
}
document.getElementById('order-modal').addEventListener('click',function(e){
  if(e.target===this) closeModal();
});

// ── LIVE POLL STATUS ─────────────────────────────────────────────
<?php if ($active_order): ?>
let liveStatus = '<?= $active_order['status'] ?>';
let etaMins    = <?= max(0,$eta_mins) ?>;
const etaEl    = document.getElementById('eta-countdown');

function pollLiveStatus(){
  fetch('<?= BASE_URL ?>/order-tracking.php?id=<?= $active_order['id'] ?>&poll=1')
    .then(r=>r.json())
    .then(data=>{
      if(data.status && data.status!==liveStatus){
        liveStatus=data.status;
        updateLiveStepper(data.status);
      }
    }).catch(()=>{});
}

const statusMeta = {
  placed:          {label:'Order placed',    color:'#60A5FA'},
  confirmed:       {label:'Order confirmed', color:'#C084FC'},
  preparing:       {label:'Preparing your food', color:'#FBBF24'},
  out_for_delivery:{label:'Out for delivery!',color:'#FF7A3D'},
  delivered:       {label:'Delivered!',      color:'#4ADE80'},
};
const statusStepIdx = {placed:0,confirmed:1,preparing:2,out_for_delivery:3,delivered:4};

function updateLiveStepper(status){
  const meta=statusMeta[status];
  if(!meta) return;
  const lbl=document.getElementById('live-status-label');
  if(lbl){lbl.textContent=meta.label;lbl.style.color=meta.color;}
  const step=statusStepIdx[status]??0;
  for(let i=0;i<=4;i++){
    const el=document.getElementById('live-step-'+i);
    if(!el) continue;
    const circle=el.querySelector('.h-circle');
    const lbl2=el.querySelector('.h-lbl');
    const icons=['📋','✅','👨‍🍳','🛵','🎉'];
    if(i<step){circle.className='h-circle done';circle.textContent='✓';lbl2.className='h-lbl done';}
    else if(i===step){circle.className='h-circle active';circle.textContent=icons[i];lbl2.className='h-lbl active';}
    else{circle.className='h-circle inactive';circle.textContent=icons[i];lbl2.className='h-lbl inactive';}
  }
  showToast('Status updated: '+meta.label+' '+{placed:'📋',confirmed:'✅',preparing:'👨‍🍳',out_for_delivery:'🛵',delivered:'🎉'}[status]);
  if(status==='delivered'||status==='cancelled') setTimeout(()=>location.reload(),2500);
}

setInterval(pollLiveStatus, 20000);
setInterval(()=>{if(etaMins>0){etaMins--;if(etaEl)etaEl.textContent=etaMins+' min';}},60000);
<?php endif; ?>

// ── PASSWORD STRENGTH ─────────────────────────────────────────────
function checkPwStrength(v){
  const wrap=document.getElementById('pw-strength-wrap');
  const lbl =document.getElementById('pw-strength-label');
  wrap.style.display=v?'block':'none';
  let score=0;
  if(v.length>=6) score++;
  if(v.length>=10) score++;
  if(/[A-Z]/.test(v)&&/[0-9]/.test(v)) score++;
  if(/[^A-Za-z0-9]/.test(v)) score++;
  const colors=['','#EF4444','#F59E0B','#3B82F6','#22C55E'];
  const labels=['','Weak','Fair','Good','Strong'];
  for(let i=1;i<=4;i++){
    const b=document.getElementById('pwb-'+i);
    b.style.background=i<=score?(colors[score]||'var(--dk3)'):'var(--dk3)';
  }
  lbl.textContent=labels[score]||'';
  lbl.style.color=colors[score]||'var(--muted)';
}

function checkConfirm(v){
  const newPw=document.getElementById('new-pw').value;
  const span=document.getElementById('conf-match');
  span.style.display=v?'block':'none';
  span.textContent=v===newPw?'✅ Passwords match':'❌ Passwords do not match';
  span.style.color=v===newPw?'var(--suc)':'var(--err)';
}

function togglePw(id){
  const f=document.getElementById(id);
  f.type=f.type==='password'?'text':'password';
}

// ── TOAST ─────────────────────────────────────────────────────────
function showToast(msg){
  const t=document.getElementById('toast');
  const d=document.createElement('div');
  d.className='t-item';d.textContent=msg;
  t.appendChild(d);
  setTimeout(()=>d.classList.add('show'),10);
  setTimeout(()=>{d.classList.remove('show');setTimeout(()=>d.remove(),350);},2600);
}
</script>
</body>
</html>
