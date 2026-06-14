<?php
session_start();
require_once __DIR__ . '/db.php';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = clean($conn, $_POST['email'] ?? '');
    if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'If an account exists with that email, password reset instructions have been sent.';
    } else {
        $message = 'Please enter a valid email address.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password — KhaleeFood</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Montserrat',sans-serif;background:#FFF4E6;color:#2D2D2D;min-height:100vh}
.container{max-width:520px;margin:0 auto;padding:28px 20px}
nav{display:flex;align-items:center;justify-content:space-between;padding-bottom:18px}
.logo{font-size:1.5rem;font-weight:800;color:#FF6B35;text-decoration:none}
.logo span{color:#FFB300}
.card{background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:20px;padding:34px;box-shadow:0 18px 40px rgba(0,0,0,.05)}
.title{font-size:1.9rem;font-weight:800;margin-bottom:10px}
.subtext{color:#666;margin-bottom:24px}
.form-group{margin-bottom:18px}
.label{display:block;font-size:.9rem;color:#555;margin-bottom:8px}
.input{width:100%;padding:14px 16px;border-radius:12px;border:1px solid rgba(0,0,0,.12);font-size:1rem}
.btn{background:#FF6B35;color:#fff;border:none;padding:14px 18px;border-radius:50px;font-weight:700;cursor:pointer;width:100%;margin-top:12px}
.message{margin-bottom:18px;padding:14px 16px;border-radius:14px;background:rgba(255,235,205,.8);color:#7A4F2B}
.link-row{margin-top:16px;text-align:center}
.link-row a{color:#FF6B35;text-decoration:none;font-weight:700}
</style>
</head>
<body>
<div class="container">
  <nav>
    <a class="logo" href="<?= BASE_URL ?>/index.php">Khalee<span>Food</span></a>
    <a href="<?= BASE_URL ?>/login.php" style="color:#666;text-decoration:none;font-weight:500">Back to login</a>
  </nav>
  <div class="card">
    <h1 class="title">Forgot your password?</h1>
    <p class="subtext">Enter the email associated with your account and we’ll send instructions to reset your password.</p>
    <?php if ($message): ?>
      <div class="message"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <form method="POST">
      <div class="form-group">
        <label class="label" for="email">Email address</label>
        <input class="input" type="email" id="email" name="email" placeholder="you@example.com" autocomplete="email" required>
      </div>
      <button class="btn" type="submit">Send reset link</button>
    </form>
    <div class="link-row">
      <a href="<?= BASE_URL ?>/login.php">Remembered it? Sign in</a>
    </div>
  </div>
</div>
</body>
</html>
