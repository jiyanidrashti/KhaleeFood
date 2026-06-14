<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "khaleefood";

// Create connection
$conn = mysqli_connect($servername, $username, $password, $dbname);

if (!$conn) {
    die(json_encode(['error' => 'Database connection failed: ' . mysqli_connect_error()]));
}

mysqli_set_charset($conn, 'utf8mb4');

// --- Safe Directory Creation for Shared Hosting ---
$upload_dirs = [__DIR__ . '/uploads/restaurants', __DIR__ . '/uploads/food', __DIR__ . '/uploads/cuisines'];
foreach ($upload_dirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true); // The '@' prevents strict permission errors on InfinityFree
    }
}

// --- Base URL Detection ---
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$appDir  = str_replace('\\', '/', realpath(__DIR__));
$base_path = '';
if ($docRoot && $appDir && strncmp($appDir, $docRoot, strlen($docRoot)) === 0) {
    $base_path = substr($appDir, strlen($docRoot));
}
$base_path = rtrim($base_path, '/');
if ($base_path !== '' && $base_path[0] !== '/') {
    $base_path = '/' . $base_path;
}
if ($base_path === '/') {
    $base_path = '';
}

if ($base_path === '' && !empty($_SERVER['SCRIPT_NAME'])) {
    $appName = basename(__DIR__);
    $scriptUrl = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
    $pos = strpos($scriptUrl, '/' . $appName);
    if ($pos !== false) {
        $base_path = substr($scriptUrl, 0, $pos + strlen('/' . $appName));
    }
    if ($base_path === '/') {
        $base_path = '';
    }
}
define('BASE_URL', $base_path);

// --- Helper Functions ---

// Helper: sanitize input
function clean($conn, $data) {
    return mysqli_real_escape_string($conn, trim(htmlspecialchars($data)));
}

// Helper: redirect
function redirect($url) {
    if (strpos($url, '://') !== false || strpos($url, '//') === 0) {
        header("Location: " . $url);
    } else {
        if ($url === '') {
            $url = '/';
        } elseif ($url[0] !== '/') {
            $url = '/' . $url;
        }
        header("Location: " . BASE_URL . $url);
    }
    exit();
}

// Helper: check if logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Helper: require login
function requireLogin($role = null) {
    if (!isset($_SESSION['user_id'])) {
        redirect('/login.php');
    }
    if ($role) {
        if (is_array($role)) {
            if (!in_array($_SESSION['role'], $role, true)) {
                redirect('/index.php');
            }
        } elseif ($_SESSION['role'] !== $role) {
            redirect('/index.php');
        }
    }
}
?>