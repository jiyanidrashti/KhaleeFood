<?php
session_start();
require_once '../db.php';
requireLogin('owner');

$owner_id = (int)$_SESSION['user_id'];

// ── GET OWNER'S RESTAURANT ────────────────────────────────────
$rest = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT r.*, c.name AS cuisine_name
     FROM restaurants r
     LEFT JOIN cuisines c ON r.cuisine_id = c.id
     WHERE r.owner_id = $owner_id LIMIT 1"));

$available_tabs = ['dashboard','menu','categories','add_item','orders','profile'];

// ── HANDLE FORM ACTIONS ───────────────────────────────────────
$msg = ''; $msg_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    file_put_contents('debug.txt', "POST DATA:\n" . print_r($_POST, true) . "\nFILES:\n" . print_r($_FILES, true) . "\n");
    $action = clean($conn, $_POST['action'] ?? '');

    // ── Toggle restaurant open/closed
    if ($action === 'toggle_open' && $rest) {
        $new = $rest['is_open'] ? 0 : 1;
        mysqli_query($conn, "UPDATE restaurants SET is_open=$new WHERE id={$rest['id']}");
        $rest['is_open'] = $new;
        $msg = $new ? 'Restaurant is now OPEN' : 'Restaurant is now CLOSED';
    }

    // ── Add / Edit menu item
    elseif (in_array($action, ['add_item','edit_item']) && $rest) {
        $item_id  = (int)($_POST['item_id'] ?? 0);
        $name     = clean($conn, $_POST['name']        ?? '');
        $desc     = clean($conn, $_POST['description'] ?? '');
        $price    = (float)($_POST['price']            ?? 0);
        $cat_id   = (int)($_POST['category_id']        ?? 0);
        $is_veg   = isset($_POST['is_veg']) ? 1 : 0;
        $avail    = isset($_POST['is_available']) ? 1 : 0;

        if (empty($name) || $price <= 0) {
            $msg = 'Name and a valid price are required.';
            $msg_type = 'error';
        } else {
            // Handle image upload
            $image_sql = '';
            if (!empty($_FILES['image']['name'])) {
                $ext      = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                $allowed  = ['jpg','jpeg','png','webp'];
                if (in_array($ext, $allowed) && $_FILES['image']['size'] < 2*1024*1024) {
                    $fname    = 'food_' . time() . '_' . rand(100,999) . '.' . $ext;
                    $dest     = '../uploads/food/' . $fname;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $dest))
                        $image_sql = ", image='$fname'";
                } else {
                    $msg = 'Image must be JPG/PNG/WebP under 2MB.';
                    $msg_type = 'error';
                }
            }

            if ($msg_type !== 'error') {
                if ($action === 'add_item') {
                    $insert = mysqli_query($conn,
                        "INSERT INTO menu_items
                         (restaurant_id, category_id, name, description, price, is_veg, is_available)
                         VALUES ({$rest['id']}, ".($cat_id ?: 'NULL').", '$name','$desc',$price,$is_veg,$avail)");
                    if ($insert) {
                        $msg = "\"$name\" added to menu!";
                    } else {
                        $msg = "Database Error: " . mysqli_error($conn);
                        $msg_type = 'error';
                    }
                } else {
                    // Verify item belongs to this restaurant
                    $own = mysqli_fetch_assoc(mysqli_query($conn,
                        "SELECT id FROM menu_items WHERE id=$item_id AND restaurant_id={$rest['id']}"));
                    if ($own) {
                        $update = mysqli_query($conn,
                            "UPDATE menu_items
                             SET name='$name', description='$desc', price=$price,
                                 category_id=".($cat_id ?: 'NULL').",
                                 is_veg=$is_veg, is_available=$avail $image_sql
                             WHERE id=$item_id");
                        if ($update) {
                            $msg = "\"$name\" updated!";
                        } else {
                            $msg = "Database Error: " . mysqli_error($conn);
                            $msg_type = 'error';
                        }
                    }
                }
            }
        }
    }

    // ── Delete menu item
    elseif ($action === 'delete_item' && $rest) {
        $item_id = (int)($_POST['item_id'] ?? 0);
        $item    = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT * FROM menu_items WHERE id=$item_id AND restaurant_id={$rest['id']}"));
        if ($item) {
            mysqli_query($conn, "DELETE FROM menu_items WHERE id=$item_id");
            if ($item['image']) @unlink('../uploads/food/'.$item['image']);
            $msg = "\"{$item['name']}\" deleted.";
            $msg_type = 'warning';
        }
    }

    // ── Add category
    elseif ($action === 'add_category' && $rest) {
        $cname = clean($conn, $_POST['cat_name'] ?? '');
        if ($cname) {
            mysqli_query($conn,
                "INSERT INTO menu_categories (restaurant_id, name) VALUES ({$rest['id']}, '$cname')");
            $msg = "Category \"$cname\" added!";
        }
    }

    // ── Delete category
    elseif ($action === 'delete_category' && $rest) {
        $cat_id = (int)($_POST['cat_id'] ?? 0);
        mysqli_query($conn,
            "DELETE FROM menu_categories WHERE id=$cat_id AND restaurant_id={$rest['id']}");
        $msg = 'Category deleted.';
        $msg_type = 'warning';
    }

    // ── Update order status
    elseif ($action === 'update_order_status') {
        $order_id  = (int)($_POST['order_id']  ?? 0);
        $new_status = clean($conn, $_POST['status'] ?? '');
        $allowed   = ['confirmed','preparing','out_for_delivery','delivered','cancelled'];
        if ($rest && in_array($new_status, $allowed)) {
            mysqli_query($conn,
                "UPDATE orders SET status='$new_status'
                 ".($new_status==='delivered'?", delivered_at=NOW()":'')."
                 WHERE id=$order_id AND restaurant_id={$rest['id']}");
            $msg = "Order #$order_id status updated to ".ucfirst(str_replace('_',' ',$new_status));
        }
    }

    // ── Create restaurant
    elseif ($action === 'create_restaurant' && !$rest) {
        $rest_name    = clean($conn, $_POST['rest_name'] ?? '');
        $phone        = clean($conn, $_POST['phone'] ?? '');
        $description  = clean($conn, $_POST['description'] ?? '');
        $address      = clean($conn, $_POST['address'] ?? '');
        $city         = clean($conn, $_POST['city'] ?? '');
        $cuisine_id   = (int)($_POST['cuisine_id'] ?? 0);
        $delivery_time = (int)($_POST['delivery_time'] ?? 30);
        $min_order    = (float)($_POST['min_order'] ?? 0);

        if (empty($rest_name) || empty($address)) {
            $msg = 'Restaurant name and address are required.';
            $msg_type = 'error';
        } else {
            $cuisine_sql = $cuisine_id > 0 ? $cuisine_id : 'NULL';
            $result = mysqli_query($conn,
                "INSERT INTO restaurants
                 (owner_id, name, phone, description, address, city, cuisine_id, delivery_time, min_order, status)
                 VALUES ($owner_id, '$rest_name', '$phone', '$description', '$address', '$city', $cuisine_sql, $delivery_time, $min_order, 'pending')");
            if ($result) {
                $msg = "Restaurant \"$rest_name\" created! Pending admin approval.";
                // Refresh $rest variable
                $rest = mysqli_fetch_assoc(mysqli_query($conn,
                    "SELECT r.*, c.name AS cuisine_name
                     FROM restaurants r
                     LEFT JOIN cuisines c ON r.cuisine_id = c.id
                     WHERE r.owner_id = $owner_id LIMIT 1"));
            } else {
                $msg = 'Error creating restaurant. Please try again.';
                $msg_type = 'error';
            }
        }
    }

    // ── Update restaurant
    elseif ($action === 'update_restaurant' && $rest) {
        $rest_name    = clean($conn, $_POST['rest_name'] ?? '');
        $phone        = clean($conn, $_POST['phone'] ?? '');
        $description  = clean($conn, $_POST['description'] ?? '');
        $address      = clean($conn, $_POST['address'] ?? '');
        $city         = clean($conn, $_POST['city'] ?? '');
        $cuisine_id   = (int)($_POST['cuisine_id'] ?? 0);
        $delivery_time = (int)($_POST['delivery_time'] ?? 30);
        $min_order    = (float)($_POST['min_order'] ?? 0);

        if (empty($rest_name) || empty($address)) {
            $msg = 'Restaurant name and address are required.';
            $msg_type = 'error';
        } else {
            $cuisine_sql = $cuisine_id > 0 ? $cuisine_id : 'NULL';

            $image_sql = '';
            if (!empty($_FILES['image']['name'])) {
                $ext      = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                $allowed  = ['jpg','jpeg','png','webp'];
                if (in_array($ext, $allowed) && $_FILES['image']['size'] < 2*1024*1024) {
                    $fname    = 'rest_' . time() . '_' . rand(100,999) . '.' . $ext;
                    $dest     = '../uploads/restaurants/' . $fname;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $dest)) {
                        if ($rest['image']) @unlink('../uploads/restaurants/'.$rest['image']);
                        $image_sql = ", image='$fname'";
                    }
                } else {
                    $msg = 'Image must be JPG/PNG/WebP under 2MB.';
                    $msg_type = 'error';
                }
            }

            if ($msg_type !== 'error') {
                mysqli_query($conn,
                    "UPDATE restaurants
                     SET name='$rest_name', phone='$phone', description='$description',
                         address='$address', city='$city', cuisine_id=$cuisine_sql,
                         delivery_time=$delivery_time, min_order=$min_order $image_sql
                     WHERE id={$rest['id']}");
                $msg = "Restaurant details updated!";
                // Refresh $rest variable
                $rest = mysqli_fetch_assoc(mysqli_query($conn,
                    "SELECT r.*, c.name AS cuisine_name
                     FROM restaurants r
                     LEFT JOIN cuisines c ON r.cuisine_id = c.id
                     WHERE r.owner_id = $owner_id LIMIT 1"));
            }
        }
    }

    // Redirect to prevent re-submit on refresh
    if ($msg) {
        $_SESSION['owner_msg']      = $msg;
        $_SESSION['owner_msg_type'] = $msg_type;
        // Determine which tab to redirect to
        $redirect_tab = in_array($action, ['create_restaurant','update_restaurant']) ? 'profile' : clean($conn,$_GET['tab'] ?? ($rest ? 'menu' : 'profile'));
        if (!in_array($redirect_tab, $available_tabs, true)) {
            $redirect_tab = $rest ? 'dashboard' : 'profile';
        }
        redirect('/owner/index.php?tab='.$redirect_tab);
    }
}

// Flash message from redirect
if (isset($_SESSION['owner_msg'])) {
    $msg      = $_SESSION['owner_msg'];
    $msg_type = $_SESSION['owner_msg_type'] ?? 'success';
    unset($_SESSION['owner_msg'], $_SESSION['owner_msg_type']);
}

// ── FETCH DATA ────────────────────────────────────────────────
$active_tab = clean($conn, $_GET['tab'] ?? (!$rest ? 'profile' : 'menu'));
if (!in_array($active_tab, $available_tabs, true)) {
    $active_tab = $rest ? 'dashboard' : 'profile';
}

// Cuisines (for profile form dropdown)
$cuisines_res = mysqli_query($conn, "SELECT * FROM cuisines ORDER BY name ASC");

// Categories
$cats_res = $rest ? mysqli_query($conn,
    "SELECT * FROM menu_categories WHERE restaurant_id={$rest['id']} ORDER BY display_order,name") : null;
$categories = [];
if ($cats_res) while ($c = mysqli_fetch_assoc($cats_res)) $categories[] = $c;

// Menu items
$items_res = $rest ? mysqli_query($conn,
    "SELECT mi.*, mc.name AS cat_name
     FROM menu_items mi
     LEFT JOIN menu_categories mc ON mi.category_id = mc.id
     WHERE mi.restaurant_id = {$rest['id']}
     ORDER BY mc.display_order, mc.name, mi.name") : null;
$menu_items = [];
if ($items_res) while ($it = mysqli_fetch_assoc($items_res)) $menu_items[] = $it;

// Orders
$order_filter = clean($conn, $_GET['order_status'] ?? 'all');
$order_where  = $rest ? "WHERE o.restaurant_id={$rest['id']}" : "WHERE 1=0";
if ($order_filter !== 'all') $order_where .= " AND o.status='$order_filter'";
$orders_res = mysqli_query($conn,
    "SELECT o.*, u.name AS customer_name, u.phone AS customer_phone,
            COUNT(oi.id) AS item_count, SUM(oi.quantity) AS total_qty
     FROM orders o
     JOIN users u ON o.user_id = u.id
     LEFT JOIN order_items oi ON oi.order_id = o.id
     $order_where
     GROUP BY o.id
     ORDER BY o.placed_at DESC
     LIMIT 50");

// Stats
$stats = ['total_orders'=>0,'today_orders'=>0,'revenue'=>0,'pending'=>0];
if ($rest) {
    $s = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total_orders,
                SUM(total_amount) AS revenue,
                SUM(CASE WHEN DATE(placed_at)=CURDATE() THEN 1 ELSE 0 END) AS today_orders,
                SUM(CASE WHEN status='placed' THEN 1 ELSE 0 END) AS pending
         FROM orders WHERE restaurant_id={$rest['id']}"));
    if ($s) $stats = $s;
}

// Cuisines for restaurant profile
$cuisines_res = mysqli_query($conn, "SELECT * FROM cuisines ORDER BY name");

$status_colors = [
    'placed'           => ['bg'=>'rgba(59,130,246,.12)','border'=>'rgba(59,130,246,.3)','text'=>'#60A5FA','label'=>'New Order'],
    'confirmed'        => ['bg'=>'rgba(168,85,247,.12)','border'=>'rgba(168,85,247,.3)','text'=>'#C084FC','label'=>'Confirmed'],
    'preparing'        => ['bg'=>'rgba(245,158,11,.12)','border'=>'rgba(245,158,11,.3)','text'=>'#FBBF24','label'=>'Preparing'],
    'out_for_delivery' => ['bg'=>'rgba(255,79,0,.12)', 'border'=>'rgba(255,79,0,.3)', 'text'=>'#FF7A3D','label'=>'On the way'],
    'delivered'        => ['bg'=>'rgba(34,197,94,.12)','border'=>'rgba(34,197,94,.3)','text'=>'#4ADE80','label'=>'Delivered'],
    'cancelled'        => ['bg'=>'rgba(239,68,68,.1)', 'border'=>'rgba(239,68,68,.25)','text'=>'#F87171','label'=>'Cancelled'],
];

$food_emojis = ['🍛','🍕','🍔','🥘','🍜','🥗','🍣','🧆','🍰','🌮','🥙','🍱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Owner Panel — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF4F00;--or2:#FF7A3D;--or-glow:rgba(255,79,0,.18);
  --dk:#080604;--dk2:#110D09;--dk3:#1A1410;--card:#141009;
  --text:#F5EDE4;--muted:#7A6A5E;--border:rgba(255,79,0,.1);
  --suc:#22C55E;--err:#EF4444;--warn:#F59E0B;
  --fd:'Syne',sans-serif;--fb:'DM Sans',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;cursor:none;display:flex;flex-direction:column}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,79,0,.35);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1)}

/* TOP BAR */
.topbar{display:flex;align-items:center;gap:16px;padding:14px 5%;background:rgba(8,6,4,.95);backdrop-filter:blur(20px);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:200}
.logo{font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800;text-decoration:none;color:var(--text)}
.logo span{color:var(--or)}
.topbar-badge{background:rgba(255,79,0,.12);border:1px solid rgba(255,79,0,.2);color:var(--or2);font-size:.72rem;font-weight:600;padding:3px 10px;border-radius:50px;letter-spacing:.3px}
.topbar-right{margin-left:auto;display:flex;gap:10px;align-items:center}
.topbar-user{font-size:.84rem;color:var(--muted)}
.btn-sm{padding:8px 18px;border-radius:50px;font-family:var(--fb);font-size:.82rem;font-weight:500;cursor:none;text-decoration:none;transition:background .2s,border-color .2s}
.btn-outline{background:transparent;border:1px solid var(--border);color:var(--text)}
.btn-outline:hover{border-color:rgba(255,79,0,.3)}
.btn-or{background:var(--or);color:#fff;border:none}
.btn-or:hover{background:var(--or2)}

/* LAYOUT */
.layout{display:grid;grid-template-columns:220px 1fr;flex:1;min-height:0}

/* SIDEBAR */
.sidebar{background:var(--dk2);border-right:1px solid var(--border);padding:28px 0;display:flex;flex-direction:column;gap:4px;position:sticky;top:57px;height:calc(100vh - 57px);overflow-y:auto}
.sidebar-section{font-size:.68rem;font-weight:600;color:var(--muted);letter-spacing:1px;text-transform:uppercase;padding:16px 20px 6px}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 20px;color:var(--muted);text-decoration:none;font-size:.86rem;transition:background .2s,color .2s;cursor:none;border:none;background:none;width:100%;text-align:left;border-left:2px solid transparent}
.nav-item:hover{background:var(--dk3);color:var(--text)}
.nav-item.active{background:rgba(255,79,0,.08);color:var(--or2);border-left-color:var(--or)}
.nav-item .nav-icon{font-size:1rem;width:20px;text-align:center;flex-shrink:0}
.nav-badge{margin-left:auto;background:var(--or);color:#fff;font-size:.65rem;font-weight:700;padding:2px 7px;border-radius:50px}
.sidebar-divider{height:1px;background:var(--border);margin:12px 16px}

/* MAIN CONTENT */
.main{padding:32px 5%;overflow-y:auto}

/* PAGE HEADER */
.page-header{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:16px}
.page-title{font-family:var(--fd);font-size:1.6rem;font-weight:800;letter-spacing:-.8px}
.page-title span{color:var(--or)}
.page-sub{font-size:.85rem;color:var(--muted);margin-top:4px}

/* ALERT */
.alert{padding:13px 18px;border-radius:12px;font-size:.86rem;margin-bottom:24px;display:flex;align-items:center;gap:10px;animation:slideIn .3s}
@keyframes slideIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
.alert-success{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);color:#4ADE80}
.alert-error{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:#F87171}
.alert-warning{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.25);color:#FBBF24}

/* STATS */
.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:32px}
.stat-card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;position:relative;overflow:hidden;transition:border-color .3s,transform .25s}
.stat-card:hover{border-color:rgba(255,79,0,.2);transform:translateY(-2px)}
.stat-num{font-family:var(--fd);font-size:1.8rem;font-weight:800;letter-spacing:-1px;margin-bottom:4px}
.stat-label{font-size:.78rem;color:var(--muted);letter-spacing:.2px}
.stat-icon{position:absolute;top:16px;right:16px;font-size:1.6rem;opacity:.4}
.stat-trend{font-size:.75rem;margin-top:8px}
.trend-up{color:var(--suc)}
.trend-warn{color:var(--warn)}

/* RESTAURANT STATUS CARD */
.rest-status-card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;display:flex;align-items:center;gap:20px;margin-bottom:28px}
.rest-avatar{width:56px;height:56px;border-radius:12px;background:var(--dk3);display:flex;align-items:center;justify-content:center;font-size:1.8rem;flex-shrink:0;overflow:hidden}
.rest-avatar img{width:100%;height:100%;object-fit:cover}
.rest-info{flex:1;min-width:0}
.rest-info-name{font-family:var(--fd);font-size:1.1rem;font-weight:700}
.rest-info-sub{font-size:.82rem;color:var(--muted);margin-top:3px}
.toggle-btn{display:flex;align-items:center;gap:10px;padding:10px 20px;border-radius:50px;font-family:var(--fb);font-size:.86rem;font-weight:500;cursor:none;border:none;transition:background .2s,box-shadow .2s}
.toggle-open{background:rgba(34,197,94,.15);color:#4ADE80;border:1px solid rgba(34,197,94,.3)}
.toggle-open:hover{background:rgba(34,197,94,.25)}
.toggle-closed{background:rgba(239,68,68,.12);color:#F87171;border:1px solid rgba(239,68,68,.25)}
.toggle-closed:hover{background:rgba(239,68,68,.2)}
.status-dot{width:8px;height:8px;border-radius:50%}
.dot-open{background:var(--suc);animation:pulse 1.5s infinite}
.dot-closed{background:var(--err)}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}

/* SECTION CARD */
.section-card{background:var(--card);border:1px solid var(--border);border-radius:20px;overflow:hidden;margin-bottom:28px}
.section-card-header{display:flex;align-items:center;justify-content:space-between;padding:20px 24px;border-bottom:1px solid var(--border)}
.section-card-title{font-family:var(--fd);font-size:1rem;font-weight:700}
.section-card-body{padding:24px}

/* TABLE */
.data-table{width:100%;border-collapse:collapse}
.data-table th{font-size:.72rem;font-weight:600;color:var(--muted);letter-spacing:.8px;text-transform:uppercase;padding:10px 14px;text-align:left;border-bottom:1px solid var(--border)}
.data-table td{padding:14px;border-bottom:1px solid rgba(255,79,0,.05);font-size:.86rem;vertical-align:middle}
.data-table tr:last-child td{border-bottom:none}
.data-table tr:hover td{background:rgba(255,79,0,.02)}
.item-thumb{width:44px;height:44px;border-radius:10px;background:var(--dk3);display:flex;align-items:center;justify-content:center;font-size:1.4rem;overflow:hidden;flex-shrink:0}
.item-thumb img{width:100%;height:100%;object-fit:cover}
.veg-sq{width:14px;height:14px;border-radius:3px;border:1.5px solid;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
.veg-sq::after{content:'';width:6px;height:6px;border-radius:50%}
.veg-sq.v{border-color:var(--suc)}.veg-sq.v::after{background:var(--suc)}
.veg-sq.nv{border-color:var(--err)}.veg-sq.nv::after{background:var(--err)}
.avail-badge{font-size:.72rem;padding:3px 10px;border-radius:50px;font-weight:500}
.avail-yes{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);color:#4ADE80}
.avail-no{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:#F87171}
.action-btns{display:flex;gap:6px}
.act-btn{padding:5px 12px;border-radius:7px;font-size:.75rem;font-weight:500;cursor:none;border:none;transition:background .2s}
.act-edit{background:rgba(59,130,246,.12);color:#60A5FA}
.act-edit:hover{background:rgba(59,130,246,.25)}
.act-del{background:rgba(239,68,68,.1);color:#F87171}
.act-del:hover{background:rgba(239,68,68,.2)}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.form-group{display:flex;flex-direction:column;gap:7px}
.form-group.full{grid-column:1/-1}
.form-label{font-size:.8rem;font-weight:500;color:var(--muted);letter-spacing:.3px}
.form-label .req{color:var(--or)}
.form-input,.form-select,.form-textarea{background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.9rem;padding:11px 14px;border-radius:10px;outline:none;transition:border-color .2s,box-shadow .2s;width:100%}
.form-input:focus,.form-select:focus,.form-textarea:focus{border-color:rgba(255,79,0,.35);box-shadow:0 0 0 3px rgba(255,79,0,.07)}
.form-input::placeholder,.form-textarea::placeholder{color:var(--muted)}
.form-select option{background:var(--dk2)}
.form-textarea{resize:vertical;min-height:80px}
.check-row{display:flex;align-items:center;gap:10px}
.check-row input{accent-color:var(--or);width:15px;height:15px;cursor:none}
.check-row label{font-size:.86rem;color:var(--muted)}
.img-upload{display:flex;align-items:center;gap:12px;padding:12px;background:var(--dk2);border:1px dashed rgba(255,79,0,.2);border-radius:10px;cursor:none;transition:border-color .2s}
.img-upload:hover{border-color:rgba(255,79,0,.4)}
.img-upload input{display:none}
.img-upload-label{font-size:.84rem;color:var(--muted);cursor:none}
.img-preview{width:48px;height:48px;border-radius:8px;object-fit:cover;display:none}
.form-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:8px;padding-top:16px;border-top:1px solid var(--border)}
.btn-submit{background:var(--or);color:#fff;padding:11px 24px;border-radius:10px;font-family:var(--fb);font-size:.88rem;font-weight:500;cursor:none;border:none;transition:background .2s,box-shadow .2s}
.btn-submit:hover{background:var(--or2);box-shadow:0 4px 16px var(--or-glow)}
.btn-cancel{background:var(--dk3);color:var(--muted);padding:11px 20px;border-radius:10px;font-family:var(--fb);font-size:.88rem;cursor:none;border:1px solid var(--border);transition:background .2s}
.btn-cancel:hover{background:var(--dk);color:var(--text)}

/* STATUS BADGE */
.status-badge{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:50px;font-size:.72rem;font-weight:600;letter-spacing:.3px}

/* ORDER CARD */
.order-card{background:var(--dk2);border:1px solid var(--border);border-radius:16px;margin-bottom:14px;overflow:hidden;transition:border-color .3s}
.order-card:hover{border-color:rgba(255,79,0,.15)}
.order-header{display:flex;align-items:center;gap:14px;padding:16px 20px;cursor:none}
.order-id{font-family:var(--fd);font-size:.9rem;font-weight:700}
.order-customer{font-size:.84rem;color:var(--muted)}
.order-time{font-size:.76rem;color:var(--muted);margin-left:auto}
.order-amount{font-family:var(--fd);font-size:1rem;font-weight:700;color:var(--or2)}
.order-body{padding:0 20px 16px;border-top:1px solid var(--border)}
.order-items-list{padding:12px 0;display:flex;flex-direction:column;gap:6px}
.oi-row{display:flex;justify-content:space-between;font-size:.83rem}
.oi-name{color:var(--text)}
.oi-qty{color:var(--muted)}
.oi-price{color:var(--or2);font-weight:500}
.order-footer{display:flex;align-items:center;justify-content:space-between;padding-top:12px;border-top:1px solid var(--border)}
.order-address{font-size:.78rem;color:var(--muted);max-width:300px}
.status-select{background:var(--dk3);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.82rem;padding:7px 12px;border-radius:8px;outline:none;cursor:none}
.status-select:focus{border-color:rgba(255,79,0,.3)}
.update-status-btn{background:var(--or);color:#fff;padding:7px 16px;border-radius:8px;font-size:.82rem;font-weight:500;cursor:none;border:none;transition:background .2s}
.update-status-btn:hover{background:var(--or2)}

/* ORDER FILTER TABS */
.order-filter-tabs{display:flex;gap:8px;margin-bottom:20px;overflow-x:auto;scrollbar-width:none;padding-bottom:4px}
.order-filter-tabs::-webkit-scrollbar{display:none}
.filter-tab{padding:7px 16px;border-radius:50px;font-size:.8rem;font-weight:500;text-decoration:none;border:1px solid var(--border);color:var(--muted);white-space:nowrap;transition:background .2s,border-color .2s,color .2s;cursor:none}
.filter-tab:hover{border-color:rgba(255,79,0,.25);color:var(--text)}
.filter-tab.active{background:rgba(255,79,0,.1);border-color:rgba(255,79,0,.25);color:var(--or2)}

/* MODAL */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:400;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;backdrop-filter:blur(6px);padding:20px}
.modal-bg.show{opacity:1;pointer-events:auto}
.modal{background:var(--dk2);border:1px solid var(--border);border-radius:20px;padding:28px;width:100%;max-width:560px;transform:scale(.95);transition:transform .3s;max-height:90vh;overflow-y:auto}
.modal-bg.show .modal{transform:scale(1)}
.modal-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px}
.modal-title{font-family:var(--fd);font-size:1.1rem;font-weight:700}
.modal-close{background:none;border:none;color:var(--muted);font-size:1.4rem;cursor:none;transition:color .2s;line-height:1}
.modal-close:hover{color:var(--text)}

/* COLLAPSIBLE order details */
.order-toggle{background:none;border:none;color:var(--muted);font-size:.8rem;cursor:none;display:flex;align-items:center;gap:4px;transition:color .2s}
.order-toggle:hover{color:var(--text)}
.order-details{display:none}
.order-details.open{display:block}

/* CATEGORIES SECTION */
.cat-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.cat-chip{display:flex;align-items:center;gap:8px;background:var(--dk2);border:1px solid var(--border);padding:6px 14px;border-radius:50px;font-size:.82rem;color:var(--text)}
.cat-chip-del{background:none;border:none;color:var(--muted);cursor:none;font-size:.9rem;transition:color .2s;padding:0 2px}
.cat-chip-del:hover{color:var(--err)}

/* EMPTY STATE */
.empty-state{text-align:center;padding:48px 20px;color:var(--muted)}
.empty-state .icon{font-size:3rem;margin-bottom:14px;opacity:.5}
.empty-state p{font-size:.9rem;line-height:1.6}

/* PENDING PULSE */
.pending-indicator{display:inline-flex;align-items:center;gap:6px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.3);color:#FBBF24;padding:4px 12px;border-radius:50px;font-size:.75rem;font-weight:500;animation:pendingGlow 2s infinite}
@keyframes pendingGlow{0%,100%{box-shadow:none}50%{box-shadow:0 0 12px rgba(245,158,11,.3)}}

@media(max-width:900px){.layout{grid-template-columns:1fr}.sidebar{display:none}.stats-grid{grid-template-columns:1fr 1fr}.form-grid{grid-template-columns:1fr}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>

<!-- TOP BAR -->
<div class="topbar">
  <a href="<?=BASE_URL?>/index.php" class="logo">Khalee<span>Food</span></a>
  <span class="topbar-badge">🏪 Owner Panel</span>
  <div class="topbar-right">
    <span class="topbar-user">👋 <?= htmlspecialchars(explode(' ',$_SESSION['name'])[0]) ?></span>
    <a href="<?=BASE_URL?>/index.php" class="btn-sm btn-outline">View site</a>
    <a href="<?=BASE_URL?>/logout.php" class="btn-sm btn-outline">Logout</a>
  </div>
</div>

<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-section">Overview</div>
    <button type="button" class="nav-item <?= $active_tab==='dashboard'?'active':'' ?>" onclick="switchTab('dashboard')">
      <span class="nav-icon">📊</span> Dashboard
    </button>

    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Menu</div>
    <button type="button" class="nav-item <?= $active_tab==='menu'?'active':'' ?>" onclick="switchTab('menu')">
      <span class="nav-icon">🍽️</span> Menu Items
      <span class="nav-badge"><?= count($menu_items) ?></span>
    </button>
    <button type="button" class="nav-item <?= $active_tab==='categories'?'active':'' ?>" onclick="switchTab('categories')">
      <span class="nav-icon">📂</span> Categories
      <span class="nav-badge"><?= count($categories) ?></span>
    </button>
    <button type="button" class="nav-item <?= $active_tab==='add_item'?'active':'' ?>" onclick="switchTab('add_item')">
      <span class="nav-icon">➕</span> Add Item
    </button>

    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Orders</div>
    <button type="button" class="nav-item <?= $active_tab==='orders'?'active':'' ?>" onclick="switchTab('orders')">
      <span class="nav-icon">📦</span> All Orders
      <?php if ($stats['pending'] > 0): ?>
        <span class="nav-badge"><?= $stats['pending'] ?></span>
      <?php endif; ?>
    </button>

    <div class="sidebar-divider"></div>
    <div class="sidebar-section">Restaurant</div>
    <button type="button" class="nav-item <?= $active_tab==='profile'?'active':'' ?>" onclick="switchTab('profile')">
      <span class="nav-icon">⚙️</span> Restaurant Profile
    </button>
    <?php if ($rest): ?>
    <button type="button" class="nav-item" onclick="window.location.href='<?=BASE_URL?>/restaurant.php?id=<?= $rest['id'] ?>'">
      <span class="nav-icon">🏪</span> View Store
    </button>
    <?php endif; ?>
  </aside>
 
  <!-- MAIN -->
  <main class="main" id="main-content">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $msg_type ?>">
        <?= $msg_type==='success'?'✅':($msg_type==='error'?'❌':'⚠️') ?>
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <?php if (!$rest && $active_tab !== 'profile'): ?>
      <!-- No restaurant yet -->
      <div class="empty-state">
        <div class="icon">🏪</div>
        <p>You haven't registered your restaurant yet.<br>
        <a href="#" onclick="switchTab('profile'); return false;" style="color:var(--or)">Set up your restaurant →</a></p>
      </div>

    <?php else: ?>

    <!-- ══════════════ DASHBOARD TAB ══════════════ -->
    <div id="tab-dashboard" class="tab-content" style="display:<?= $active_tab==='dashboard'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Dashboard <span>overview</span></div>
          <div class="page-sub">Welcome back, <?= htmlspecialchars($_SESSION['name']) ?></div>
        </div>
        <?php if ($stats['pending'] > 0): ?>
          <div class="pending-indicator">⚡ <?= $stats['pending'] ?> new order<?= $stats['pending']>1?'s':'' ?> waiting</div>
        <?php endif; ?>
      </div>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-num"><?= number_format($stats['total_orders']) ?></div>
          <div class="stat-label">Total orders</div>
          <div class="stat-icon">📦</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= number_format($stats['today_orders']) ?></div>
          <div class="stat-label">Orders today</div>
          <div class="stat-icon">📅</div>
          <div class="stat-trend trend-up">+<?= $stats['today_orders'] ?> today</div>
        </div>
        <div class="stat-card">
          <div class="stat-num">₹<?= number_format($stats['revenue'] ?? 0,0) ?></div>
          <div class="stat-label">Total revenue</div>
          <div class="stat-icon">💰</div>
        </div>
        <div class="stat-card">
          <div class="stat-num"><?= count($menu_items) ?></div>
          <div class="stat-label">Menu items</div>
          <div class="stat-icon">🍽️</div>
          <div class="stat-trend trend-warn"><?= count($categories) ?> categories</div>
        </div>
      </div>

      <!-- Restaurant status -->
      <?php if ($rest): ?>
      <div class="rest-status-card">
        <div class="rest-avatar">
          <?php if ($rest['image']): ?>
            <img src="<?=BASE_URL?>/uploads/restaurants/<?= htmlspecialchars($rest['image']) ?>" alt="">
          <?php else: ?>
            <?= $food_emojis[crc32($rest['name']) % count($food_emojis)] ?>
          <?php endif; ?>
        </div>
        <div class="rest-info">
          <div class="rest-info-name"><?= htmlspecialchars($rest['name']) ?></div>
          <div class="rest-info-sub">
            <?= htmlspecialchars($rest['cuisine_name'] ?? '') ?>
            <?= $rest['city'] ? ' · '.htmlspecialchars($rest['city']) : '' ?>
            · <?= $rest['status'] === 'approved' ? '✅ Approved' : '⏳ Pending approval' ?>
          </div>
        </div>
        <form method="POST" style="margin:0">
          <input type="hidden" name="action" value="toggle_open">
          <button type="submit" class="toggle-btn <?= $rest['is_open']?'toggle-open':'toggle-closed' ?>">
            <span class="status-dot <?= $rest['is_open']?'dot-open':'dot-closed' ?>"></span>
            <?= $rest['is_open'] ? 'Restaurant is Open — click to close' : 'Restaurant is Closed — click to open' ?>
          </button>
        </form>
      </div>
      <?php endif; ?>

      <!-- Recent orders preview -->
      <?php if ($rest):
        $recent = mysqli_query($conn,
            "SELECT o.*, u.name AS customer_name
             FROM orders o JOIN users u ON o.user_id=u.id
             WHERE o.restaurant_id={$rest['id']}
             ORDER BY o.placed_at DESC LIMIT 5");
      ?>
      <div class="section-card">
        <div class="section-card-header">
          <div class="section-card-title">Recent orders</div>
          <button onclick="switchTab('orders')" class="btn-sm btn-outline" style="font-size:.78rem">View all →</button>
        </div>
        <div class="section-card-body" style="padding:0">
          <table class="data-table">
            <thead><tr>
              <th>Order</th><th>Customer</th><th>Amount</th><th>Status</th><th>Time</th>
            </tr></thead>
            <tbody>
            <?php while ($ro = mysqli_fetch_assoc($recent)):
              $sc = $status_colors[$ro['status']] ?? $status_colors['placed'];
            ?>
              <tr>
                <td><strong>#<?= $ro['id'] ?></strong></td>
                <td><?= htmlspecialchars($ro['customer_name']) ?></td>
                <td style="color:var(--or2);font-weight:500">₹<?= number_format($ro['total_amount'],0) ?></td>
                <td>
                  <span class="status-badge" style="background:<?= $sc['bg'] ?>;border:1px solid <?= $sc['border'] ?>;color:<?= $sc['text'] ?>">
                    <?= $sc['label'] ?>
                  </span>
                </td>
                <td style="color:var(--muted)"><?= date('d M, h:i A',strtotime($ro['placed_at'])) ?></td>
              </tr>
            <?php endwhile; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php else: ?>
      <div class="section-card">
        <div class="section-card-body">
          <div class="empty-state">
            <div class="icon">🏪</div>
            <p>You don’t have a restaurant yet. Go to Restaurant Profile to create your restaurant.</p>
          </div>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- ══════════════ MENU TAB ══════════════ -->
    <div id="tab-menu" class="tab-content" style="display:<?= $active_tab==='menu'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Menu <span>items</span></div>
          <div class="page-sub"><?= count($menu_items) ?> items across <?= count($categories) ?> categories</div>
        </div>
        <button onclick="switchTab('add_item')" class="btn-sm btn-or">+ Add item</button>
      </div>

      <!-- Search / filter bar -->
      <div style="display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap">
        <input type="text" class="form-input" id="item-search"
               placeholder="🔍 Search menu items..." style="max-width:300px"
               oninput="filterItems(this.value)">
        <select class="form-select" id="cat-filter" style="max-width:200px" onchange="filterItems(document.getElementById('item-search').value)">
          <option value="">All categories</option>
          <?php foreach($categories as $c): ?>
            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="section-card">
        <div class="section-card-body" style="padding:0">
          <?php if (empty($menu_items)): ?>
            <div class="empty-state">
              <div class="icon">🍽️</div>
              <p>No menu items yet.<br><a href="#" onclick="switchTab('add_item')" style="color:var(--or)">Add your first item →</a></p>
            </div>
          <?php else: ?>
          <table class="data-table" id="items-table">
            <thead><tr>
              <th>Item</th><th>Category</th><th>Price</th><th>Type</th><th>Available</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php foreach ($menu_items as $it):
              $emoji = $food_emojis[crc32($it['name']) % count($food_emojis)];
            ?>
              <tr data-name="<?= strtolower(htmlspecialchars($it['name'])) ?>" data-cat="<?= $it['category_id'] ?>">
                <td>
                  <div style="display:flex;align-items:center;gap:12px">
                    <div class="item-thumb">
                      <?php if ($it['image']): ?>
                        <img src="<?=BASE_URL?>/uploads/food/<?= htmlspecialchars($it['image']) ?>" alt=""
                             onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                        <span style="display:none;font-size:1.4rem"><?= $emoji ?></span>
                      <?php else: ?>
                        <?= $emoji ?>
                      <?php endif; ?>
                    </div>
                    <div>
                      <div style="font-weight:500"><?= htmlspecialchars($it['name']) ?></div>
                      <?php if ($it['description']): ?>
                        <div style="font-size:.74rem;color:var(--muted);max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                          <?= htmlspecialchars($it['description']) ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                <td style="color:var(--muted)"><?= htmlspecialchars($it['cat_name'] ?? '—') ?></td>
                <td style="font-family:var(--fd);font-weight:700;color:var(--or2)">₹<?= number_format($it['price'],0) ?></td>
                <td><div class="veg-sq <?= $it['is_veg']?'v':'nv' ?>"></div></td>
                <td>
                  <span class="avail-badge <?= $it['is_available']?'avail-yes':'avail-no' ?>">
                    <?= $it['is_available']?'Available':'Hidden' ?>
                  </span>
                </td>
                <td>
                  <div class="action-btns">
                    <button class="act-btn act-edit" onclick="openEditModal(<?= htmlspecialchars(json_encode($it)) ?>)">Edit</button>
                    <form method="POST" style="margin:0" onsubmit="return confirm('Delete \'<?= htmlspecialchars(addslashes($it['name'])) ?>\'?')">
                      <input type="hidden" name="action" value="delete_item">
                      <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
                      <button type="submit" class="act-btn act-del">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- ══════════════ CATEGORIES TAB ══════════════ -->
    <div id="tab-categories" class="tab-content" style="display:<?= $active_tab==='categories'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Menu <span>categories</span></div>
          <div class="page-sub">Organise your menu into sections</div>
        </div>
      </div>

      <div class="section-card" style="margin-bottom:20px">
        <div class="section-card-header"><div class="section-card-title">Add category</div></div>
        <div class="section-card-body">
          <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap">
            <input type="hidden" name="action" value="add_category">
            <input type="text" name="cat_name" class="form-input" placeholder="e.g. Starters, Main Course, Desserts..." style="flex:1;min-width:200px" required>
            <button type="submit" class="btn-submit">Add category</button>
          </form>
        </div>
      </div>

      <div class="section-card">
        <div class="section-card-header"><div class="section-card-title">Your categories</div></div>
        <div class="section-card-body">
          <?php if (empty($categories)): ?>
            <div class="empty-state" style="padding:24px">
              <p>No categories yet. Add one above to organise your menu.</p>
            </div>
          <?php else: ?>
          <div class="cat-chips">
            <?php foreach ($categories as $c): ?>
              <div class="cat-chip">
                <?= htmlspecialchars($c['name']) ?>
                <form method="POST" style="margin:0" onsubmit="return confirm('Delete category?')">
                  <input type="hidden" name="action" value="delete_category">
                  <input type="hidden" name="cat_id" value="<?= $c['id'] ?>">
                  <button type="submit" class="cat-chip-del" title="Delete">×</button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- ══════════════ ADD ITEM TAB ══════════════ -->
    <div id="tab-add_item" class="tab-content" style="display:<?= $active_tab==='add_item'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Add menu <span>item</span></div>
          <div class="page-sub">Add a new dish to your menu</div>
        </div>
      </div>

      <div class="section-card">
        <div class="section-card-body">
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_item">
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label">Item name <span class="req">*</span></label>
                <input type="text" name="name" class="form-input" placeholder="e.g. Butter Chicken" required>
              </div>
              <div class="form-group">
                <label class="form-label">Price (₹) <span class="req">*</span></label>
                <input type="number" name="price" class="form-input" placeholder="e.g. 250" min="1" step="0.01" required>
              </div>
              <div class="form-group full">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-textarea" placeholder="Short description of the dish..."></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">Category</label>
                <select name="category_id" class="form-select">
                  <option value="">— No category —</option>
                  <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Food image</label>
                <label class="img-upload" for="img-upload-inp" id="img-upload-label">
                  <img id="img-preview" class="img-preview" src="" alt="">
                  <span class="img-upload-label" id="img-upload-text">📷 Click to upload (JPG/PNG, max 2MB)</span>
                  <input type="file" name="image" id="img-upload-inp" accept="image/*" onchange="previewImg(this)">
                </label>
              </div>
              <div class="form-group" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
                <label class="check-row">
                  <input type="checkbox" name="is_veg" checked>
                  <label>🟢 Vegetarian</label>
                </label>
                <label class="check-row">
                  <input type="checkbox" name="is_available" checked>
                  <label>✅ Available now</label>
                </label>
              </div>
            </div>
            <div class="form-actions">
              <button type="reset" class="btn-cancel">Reset</button>
              <button type="submit" class="btn-submit">Add to menu 🚀</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- ══════════════ ORDERS TAB ══════════════ -->
    <div id="tab-orders" class="tab-content" style="display:<?= $active_tab==='orders'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Manage <span>orders</span></div>
          <div class="page-sub">Update order statuses in real time</div>
        </div>
        <?php if ($stats['pending'] > 0): ?>
          <div class="pending-indicator">⚡ <?= $stats['pending'] ?> new</div>
        <?php endif; ?>
      </div>

      <!-- Filter tabs -->
      <div class="order-filter-tabs">
        <?php
          $tabs = ['all'=>'All','placed'=>'New','confirmed'=>'Confirmed','preparing'=>'Preparing','out_for_delivery'=>'Out for delivery','delivered'=>'Delivered','cancelled'=>'Cancelled'];
          foreach ($tabs as $k => $label):
        ?>
          <a href="#" class="filter-tab <?= $order_filter===$k?'active':'' ?>"
             onclick="event.preventDefault();filterOrders('<?= $k ?>')">
            <?= $label ?>
          </a>
        <?php endforeach; ?>
      </div>

      <?php
        $orders = [];
        while ($ord = mysqli_fetch_assoc($orders_res)) $orders[] = $ord;
      ?>

      <?php if (empty($orders)): ?>
        <div class="empty-state">
          <div class="icon">📦</div>
          <p>No orders found<?= $order_filter!=='all'?' with this status':'' ?>.</p>
        </div>
      <?php else: ?>
        <?php foreach ($orders as $ord):
          $sc = $status_colors[$ord['status']] ?? $status_colors['placed'];
          // Fetch order items
          $oi_res = mysqli_query($conn, "SELECT * FROM order_items WHERE order_id={$ord['id']}");
        ?>
          <div class="order-card" data-status="<?= $ord['status'] ?>">
            <div class="order-header" onclick="toggleOrder(<?= $ord['id'] ?>)">
              <div>
                <div class="order-id">#<?= $ord['id'] ?></div>
                <div class="order-customer">👤 <?= htmlspecialchars($ord['customer_name']) ?>
                  <?= $ord['customer_phone'] ? ' · 📱 '.$ord['customer_phone'] : '' ?>
                </div>
              </div>
              <span class="status-badge" style="background:<?= $sc['bg'] ?>;border:1px solid <?= $sc['border'] ?>;color:<?= $sc['text'] ?>">
                <?= $sc['label'] ?>
              </span>
              <div class="order-amount">₹<?= number_format($ord['total_amount'],0) ?></div>
              <div class="order-time"><?= date('d M, h:i A',strtotime($ord['placed_at'])) ?></div>
              <button class="order-toggle" id="toggle-icon-<?= $ord['id'] ?>">▾ Details</button>
            </div>

            <div class="order-details" id="order-details-<?= $ord['id'] ?>">
              <div class="order-body">
                <div class="order-items-list">
                  <?php while ($oi = mysqli_fetch_assoc($oi_res)): ?>
                    <div class="oi-row">
                      <span class="oi-name"><?= htmlspecialchars($oi['name']) ?></span>
                      <span class="oi-qty">× <?= $oi['quantity'] ?></span>
                      <span class="oi-price">₹<?= number_format($oi['price']*$oi['quantity'],0) ?></span>
                    </div>
                  <?php endwhile; ?>
                </div>
                <div class="order-footer">
                  <div class="order-address">📍 <?= htmlspecialchars($ord['delivery_address']) ?></div>
                  <?php if (!in_array($ord['status'], ['delivered','cancelled'])): ?>
                    <form method="POST" style="display:flex;gap:8px;align-items:center">
                      <input type="hidden" name="action" value="update_order_status">
                      <input type="hidden" name="order_id" value="<?= $ord['id'] ?>">
                      <select name="status" class="status-select">
                        <?php
                          $next_statuses = ['placed'=>['confirmed','cancelled'],'confirmed'=>['preparing','cancelled'],'preparing'=>['out_for_delivery','cancelled'],'out_for_delivery'=>['delivered','cancelled']];
                          $opts = $next_statuses[$ord['status']] ?? [];
                          foreach ($opts as $ns):
                            $sc2 = $status_colors[$ns] ?? [];
                        ?>
                          <option value="<?= $ns ?>"><?= ucfirst(str_replace('_',' ',$ns)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="update-status-btn">Update →</button>
                    </form>
                  <?php else: ?>
                    <span style="font-size:.8rem;color:var(--muted)"><?= $ord['status']==='delivered'?'✅ Delivered':'❌ Cancelled' ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- ══════════════ PROFILE/SETTINGS TAB ══════════════ -->
    <div id="tab-profile" class="tab-content" style="display:<?= $active_tab==='profile'?'block':'none' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Restaurant <span>settings</span></div>
          <div class="page-sub"><?= $rest ? 'Update your restaurant details' : 'Set up your restaurant' ?></div>
        </div>
      </div>

      <div class="section-card">
        <div class="section-card-body">
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="<?= $rest ? 'update_restaurant' : 'create_restaurant' ?>">
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label">Restaurant name <span class="req">*</span></label>
                <input type="text" name="rest_name" class="form-input"
                       value="<?= htmlspecialchars($rest['name'] ?? '') ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">Phone</label>
                <input type="text" name="phone" class="form-input"
                       value="<?= htmlspecialchars($rest['phone'] ?? '') ?>" placeholder="10-digit number">
              </div>
              <div class="form-group full">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-textarea"><?= htmlspecialchars($rest['description'] ?? '') ?></textarea>
              </div>
              <div class="form-group full">
                <label class="form-label">Address</label>
                <input type="text" name="address" class="form-input"
                       value="<?= htmlspecialchars($rest['address'] ?? '') ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">City</label>
                <input type="text" name="city" class="form-input"
                       value="<?= htmlspecialchars($rest['city'] ?? '') ?>" placeholder="e.g. Anand">
              </div>
              <div class="form-group">
                <label class="form-label">Cuisine type</label>
                <select name="cuisine_id" class="form-select">
                  <option value="">— Select —</option>
                  <?php while ($cu = mysqli_fetch_assoc($cuisines_res)): ?>
                    <option value="<?= $cu['id'] ?>" <?= ($rest['cuisine_id']??'')==$cu['id']?'selected':'' ?>>
                      <?= htmlspecialchars($cu['name']) ?>
                    </option>
                  <?php endwhile; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Delivery time (minutes)</label>
                <input type="number" name="delivery_time" class="form-input"
                       value="<?= $rest['delivery_time'] ?? 30 ?>" min="5" max="120">
              </div>
              <div class="form-group">
                <label class="form-label">Minimum order (₹)</label>
                <input type="number" name="min_order" class="form-input"
                       value="<?= $rest['min_order'] ?? 0 ?>" min="0">
              </div>
              <?php if ($rest): ?>
              <div class="form-group full">
                <label class="form-label">Restaurant Banner Photo (optional)</label>
                <label class="img-upload" for="rest-img-upload-inp" id="rest-img-upload-label">
                  <img id="rest-img-preview" class="img-preview" src="<?= $rest['image'] ? BASE_URL.'/uploads/restaurants/'.$rest['image'] : '' ?>" alt="" style="<?= $rest['image'] ? 'display:block;width:100px;height:100px;object-fit:cover;' : 'display:none;width:100px;height:100px;object-fit:cover;' ?>">
                  <span class="img-upload-label" id="rest-img-upload-text"><?= $rest['image'] ? '📷 Click to replace image' : '📷 Click to upload banner (JPG/PNG, max 2MB)' ?></span>
                  <input type="file" name="image" id="rest-img-upload-inp" accept="image/*" onchange="previewImg(this, 'rest-img-preview', 'rest-img-upload-text')" style="display:none;">
                </label>
              </div>
              <?php endif; ?>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn-submit">
                <?= $rest ? 'Save changes' : 'Create restaurant' ?>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <?php endif; // end if $rest ?>
  </main>
</div>

<!-- EDIT ITEM MODAL -->
<div class="modal-bg" id="edit-modal">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Edit menu item</div>
      <button class="modal-close" onclick="closeEditModal()">×</button>
    </div>
    <form method="POST" enctype="multipart/form-data" id="edit-form">
      <input type="hidden" name="action" value="edit_item">
      <input type="hidden" name="item_id" id="edit-item-id">
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Item name <span class="req">*</span></label>
          <input type="text" name="name" id="edit-name" class="form-input" required>
        </div>
        <div class="form-group">
          <label class="form-label">Price (₹) <span class="req">*</span></label>
          <input type="number" name="price" id="edit-price" class="form-input" min="1" step="0.01" required>
        </div>
        <div class="form-group full">
          <label class="form-label">Description</label>
          <textarea name="description" id="edit-desc" class="form-textarea"></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="category_id" id="edit-cat" class="form-select">
            <option value="">— No category —</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">New image (optional)</label>
          <label class="img-upload" for="edit-img-inp">
            <img id="edit-img-preview" class="img-preview" src="" alt="">
            <span id="edit-img-text" class="img-upload-label">📷 Click to replace image</span>
            <input type="file" name="image" id="edit-img-inp" accept="image/*"
                   onchange="previewImg(this,'edit-img-preview','edit-img-text')">
          </label>
        </div>
        <div class="form-group" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
          <label class="check-row">
            <input type="checkbox" name="is_veg" id="edit-veg">
            <label>🟢 Vegetarian</label>
          </label>
          <label class="check-row">
            <input type="checkbox" name="is_available" id="edit-avail">
            <label>✅ Available</label>
          </label>
        </div>
      </div>
      <div class="form-actions">
        <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
        <button type="submit" class="btn-submit">Save changes ✓</button>
      </div>
    </form>
  </div>
</div>

<script>
// ── CURSOR ──────────────────────────────────────────────────────
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// ── TAB SWITCHING ────────────────────────────────────────────────
function switchTab(tab){
  document.querySelectorAll('.tab-content').forEach(t=>t.style.display='none');
  document.querySelectorAll('.nav-item').forEach(n=>n.classList.remove('active'));
  const el=document.getElementById('tab-'+tab);
  if(el) el.style.display='block';
  const nav=document.querySelector(`.nav-item[onclick="switchTab('${tab}')"]`);
  if(nav) nav.classList.add('active');
  history.replaceState(null,'','?tab='+tab);
}

// ── ORDER TOGGLE ──────────────────────────────────────────────────
function toggleOrder(id){
  const d=document.getElementById('order-details-'+id);
  const ic=document.getElementById('toggle-icon-'+id);
  if(d){d.classList.toggle('open');ic.textContent=d.classList.contains('open')?'▴ Hide':'▾ Details';}
}

// ── ORDER STATUS FILTER ──────────────────────────────────────────
function filterOrders(status){
  document.querySelectorAll('.filter-tab').forEach(t=>{
    const match=t.getAttribute('onclick').includes("'"+status+"'");
    t.classList.toggle('active',match);
  });
  document.querySelectorAll('.order-card').forEach(card=>{
    card.style.display=(status==='all'||card.dataset.status===status)?'':'none';
  });
}

// ── MENU ITEM SEARCH ──────────────────────────────────────────────
function filterItems(q){
  const cat=document.getElementById('cat-filter')?.value||'';
  q=q.toLowerCase();
  document.querySelectorAll('#items-table tbody tr').forEach(row=>{
    const nameMatch=!q||row.dataset.name?.includes(q);
    const catMatch=!cat||row.dataset.cat===cat;
    row.style.display=(nameMatch&&catMatch)?'':'none';
  });
}

// ── EDIT MODAL ───────────────────────────────────────────────────
function openEditModal(item){
  document.getElementById('edit-item-id').value=item.id;
  document.getElementById('edit-name').value=item.name;
  document.getElementById('edit-price').value=item.price;
  document.getElementById('edit-desc').value=item.description||'';
  document.getElementById('edit-cat').value=item.category_id||'';
  document.getElementById('edit-veg').checked=!!parseInt(item.is_veg);
  document.getElementById('edit-avail').checked=!!parseInt(item.is_available);
  document.getElementById('edit-modal').classList.add('show');
}
function closeEditModal(){document.getElementById('edit-modal').classList.remove('show');}
document.getElementById('edit-modal').addEventListener('click',function(e){if(e.target===this)closeEditModal();});

// ── IMAGE PREVIEW ─────────────────────────────────────────────────
function previewImg(input,previewId='img-preview',textId='img-upload-text'){
  const file=input.files[0];
  if(!file) return;
  const reader=new FileReader();
  reader.onload=e=>{
    const prev=document.getElementById(previewId);
    const txt=document.getElementById(textId);
    prev.src=e.target.result;
    prev.style.display='block';
    if(txt) txt.textContent=file.name;
  };
  reader.readAsDataURL(file);
}

// Auto-open new orders
<?php if ($stats['pending'] > 0): ?>
document.querySelectorAll('.order-card[data-status="placed"]').forEach(card=>{
  const id=card.querySelector('[id^="order-details-"]')?.id?.split('-')[2];
  if(id) setTimeout(()=>toggleOrder(id),300);
});
<?php endif; ?>
</script>
</body>
</html>
