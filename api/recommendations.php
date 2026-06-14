<?php
// api/recommendations.php
// KhaleeFood AI Recommendation Engine
// Scores menu items using: order history, time-of-day, cuisine preference, popularity

session_start();
require_once '../db.php';
header('Content-Type: application/json');

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

// ── TIME SLOT DETECTION ───────────────────────────────────────
$hour = (int)date('G'); // 0-23

$time_slot = match(true) {
    $hour >= 6  && $hour < 11 => 'breakfast',
    $hour >= 11 && $hour < 15 => 'lunch',
    $hour >= 15 && $hour < 18 => 'snacks',
    $hour >= 18 && $hour < 23 => 'dinner',
    default                    => 'late_night',
};

// Time-slot → cuisine affinities (cuisine names that map well to each slot)
$slot_cuisines = [
    'breakfast'  => ['South Indian', 'Cafe', 'Healthy'],
    'lunch'      => ['Indian', 'Biryani', 'Chinese', 'South Indian'],
    'snacks'     => ['Fast Food', 'Cafe', 'Chinese', 'Italian'],
    'dinner'     => ['Indian', 'Biryani', 'Mughlai', 'Italian', 'Chinese'],
    'late_night' => ['Fast Food', 'Pizza', 'Burgers', 'Chinese'],
];

// Time-slot labels & icons
$slot_labels = [
    'breakfast'  => ['label' => 'Good Morning', 'icon' => '☀️',  'sub' => 'Start your day right'],
    'lunch'      => ['label' => 'Lunch Time',   'icon' => '🌤️', 'sub' => 'Fuel for your afternoon'],
    'snacks'     => ['label' => 'Snack Time',   'icon' => '☕',  'sub' => 'Take a little break'],
    'dinner'     => ['label' => 'Dinner Time',  'icon' => '🌙',  'sub' => 'End the day deliciously'],
    'late_night' => ['label' => 'Late Night',   'icon' => '🌃',  'sub' => 'The city never sleeps'],
];

// ── FETCH USER'S ORDER HISTORY ────────────────────────────────
$history = [];
$cuisine_freq = [];  // cuisine_name => order count
$item_freq    = [];  // menu_item_id => order count
$rest_freq    = [];  // restaurant_id => order count
$avg_spend    = 0;
$total_orders = 0;

if ($user_id > 0) {
    // Items ordered most
    $res = mysqli_query($conn,
        "SELECT oi.menu_item_id, oi.name AS item_name, SUM(oi.quantity) AS qty,
                o.restaurant_id, r.name AS rname, c.name AS cuisine_name
         FROM order_items oi
         JOIN orders o      ON oi.order_id = o.id
         JOIN restaurants r ON o.restaurant_id = r.id
         LEFT JOIN cuisines c ON r.cuisine_id = c.id
         WHERE o.user_id = $user_id AND o.status = 'delivered'
         GROUP BY oi.menu_item_id
         ORDER BY qty DESC
         LIMIT 50");

    while ($row = mysqli_fetch_assoc($res)) {
        $item_freq[(int)$row['menu_item_id']] = (int)$row['qty'];
        $rid = (int)$row['restaurant_id'];
        $rest_freq[$rid] = ($rest_freq[$rid] ?? 0) + (int)$row['qty'];
        $cn = $row['cuisine_name'] ?? 'Other';
        $cuisine_freq[$cn] = ($cuisine_freq[$cn] ?? 0) + (int)$row['qty'];
    }

    // Avg spend
    $s = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS cnt, AVG(total_amount) AS avg_amt
         FROM orders WHERE user_id=$user_id AND status='delivered'"));
    $total_orders = (int)($s['cnt'] ?? 0);
    $avg_spend    = (float)($s['avg_amt'] ?? 0);
}

// Sort cuisine preferences
arsort($cuisine_freq);
$top_cuisines = array_keys(array_slice($cuisine_freq, 0, 3));

// ── SCORING ALGORITHM ─────────────────────────────────────────
// Score = W1*history + W2*time_slot + W3*popularity + W4*cuisine_pref + W5*novelty

function scoringWeights(): array {
    return [
        'history'       => 0.35,
        'time_slot'     => 0.25,
        'popularity'    => 0.20,
        'cuisine_pref'  => 0.15,
        'novelty'       => 0.05,
    ];
}

// Fetch candidate items (available, from approved restaurants)
$candidates = mysqli_query($conn,
    "SELECT mi.id, mi.name, mi.description, mi.price, mi.image, mi.is_veg,
            mi.restaurant_id,
            r.name AS rest_name, r.avg_rating, r.delivery_time,
            r.id AS rid, c.name AS cuisine_name,
            COUNT(DISTINCT oi.order_id) AS order_count
     FROM menu_items mi
     JOIN restaurants r ON mi.restaurant_id = r.id
     LEFT JOIN cuisines c ON r.cuisine_id = c.id
     LEFT JOIN order_items oi ON oi.menu_item_id = mi.id
     WHERE mi.is_available = 1 AND r.status = 'approved'
     GROUP BY mi.id
     ORDER BY RAND()
     LIMIT 200");

$scored = [];
$W = scoringWeights();
$max_freq = max(array_merge([1], array_values($item_freq)));
$max_pop  = 1;

$raw = [];
while ($item = mysqli_fetch_assoc($candidates)) {
    $raw[] = $item;
    if ((int)$item['order_count'] > $max_pop) $max_pop = (int)$item['order_count'];
}

foreach ($raw as $item) {
    $id  = (int)$item['id'];
    $cn  = $item['cuisine_name'] ?? 'Other';
    $score = 0;

    // 1. History score — have they ordered this before?
    $hist_score = isset($item_freq[$id])
        ? min(1.0, $item_freq[$id] / max(1, $max_freq))
        : 0;
    $score += $W['history'] * $hist_score;

    // 2. Time slot score — does this cuisine fit the time?
    $slot_fit = in_array($cn, $slot_cuisines[$time_slot] ?? []) ? 1.0 : 0.2;
    $score += $W['time_slot'] * $slot_fit;

    // 3. Popularity score — how many total orders does this item have?
    $pop_score = min(1.0, (int)$item['order_count'] / max(1, $max_pop));
    $score += $W['popularity'] * $pop_score;

    // 4. Cuisine preference score — do they like this cuisine?
    $pref_score = 0;
    if (in_array($cn, array_keys($cuisine_freq))) {
        $max_cf = max(array_values($cuisine_freq) ?: [1]);
        $pref_score = min(1.0, ($cuisine_freq[$cn] ?? 0) / $max_cf);
    }
    $score += $W['cuisine_pref'] * $pref_score;

    // 5. Novelty bonus — reward items NOT ordered before (discovery)
    $novelty = isset($item_freq[$id]) ? 0.0 : 1.0;
    $score += $W['novelty'] * $novelty;

    // Rating boost (0–20% bonus)
    $rating_boost = ((float)$item['avg_rating'] / 5.0) * 0.20;
    $score += $rating_boost;

    // Price budget nudge (prefer items close to avg per-item spend)
    if ($avg_spend > 0) {
        $avg_per_item = $avg_spend / max(1, 3);
        $price_diff   = abs((float)$item['price'] - $avg_per_item);
        $price_score  = max(0, 1.0 - ($price_diff / max(1, $avg_per_item)));
        $score += 0.05 * $price_score;
    }

    // Determine reason tags
    $reasons = [];
    if ($hist_score > 0.5) $reasons[] = 'You love this';
    if ($slot_fit === 1.0)  $reasons[] = 'Perfect for '.ucfirst($GLOBALS['time_slot']);
    if ($pop_score > 0.7)   $reasons[] = 'Trending now';
    if ($novelty === 1.0 && $pref_score > 0.5) $reasons[] = 'Try something new';
    if ((float)$item['avg_rating'] >= 4.5)      $reasons[] = 'Top rated';
    if (empty($reasons))    $reasons[] = 'Recommended for you';

    $scored[] = array_merge($item, [
        'score'       => round($score, 4),
        'reasons'     => $reasons,
        'hist_score'  => round($hist_score, 2),
        'slot_fit'    => $slot_fit,
        'pop_score'   => round($pop_score, 2),
        'pref_score'  => round($pref_score, 2),
        'ordered_before' => isset($item_freq[$id]),
        'ordered_count'  => $item_freq[$id] ?? 0,
    ]);
}

// Sort by score descending
usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

// Return top recommendations, deduped by restaurant (max 3 per restaurant)
$final = [];
$rest_shown = [];
foreach ($scored as $item) {
    $rid = (int)$item['restaurant_id'];
    $rest_shown[$rid] = ($rest_shown[$rid] ?? 0) + 1;
    if ($rest_shown[$rid] <= 3) $final[] = $item;
    if (count($final) >= 20) break;
}

// Build response
echo json_encode([
    'success'       => true,
    'time_slot'     => $time_slot,
    'slot_info'     => $slot_labels[$time_slot],
    'hour'          => $hour,
    'top_cuisines'  => $top_cuisines,
    'total_orders'  => $total_orders,
    'is_new_user'   => $total_orders === 0,
    'recommendations' => array_slice($final, 0, 12),
    // Also return "order again" (top 4 previously ordered items)
    'order_again'   => array_slice(
        array_filter($scored, fn($i) => $i['ordered_before']), 0, 4
    ),
    // And trending (top 4 by popularity with no history filter)
    'trending'      => array_slice(
        array_filter($final, fn($i) => $i['pop_score'] > 0.3), 0, 4
    ),
]);
