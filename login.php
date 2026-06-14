<?php
session_start();
require_once __DIR__ . '/db.php';

if (isLoggedIn()) redirect('/index.php');

$errors = [];
$old    = [];
$successMessage = '';

if (isset($_GET['registered'])) {
    $successMessage = 'Registration complete! Please sign in to continue.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['email'] = clean($conn, $_POST['email'] ?? '');
    $password     = $_POST['password'] ?? '';
    $remember     = isset($_POST['remember']);

    // Validation
    if (empty($old['email']))
        $errors['email'] = 'Email is required.';
    elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL))
        $errors['email'] = 'Enter a valid email address.';

    if (empty($password))
        $errors['password'] = 'Password is required.';

    if (empty($errors)) {
        $sql    = "SELECT id, name, email, password, role, phone FROM users WHERE email = '{$old['email']}' LIMIT 1";
        $result = mysqli_query($conn, $sql);
        $user   = mysqli_fetch_assoc($result);

        if ($user && (password_verify($password, $user['password']) || $password === $user['password'])) {
            // Update legacy plain-text passwords to a secure hash
            if (!password_verify($password, $user['password'])) {
                $newHash = password_hash($password, PASSWORD_BCRYPT);
                mysqli_query($conn, "UPDATE users SET password='$newHash' WHERE id={$user['id']}");
            }
            // Set session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['phone']   = $user['phone'];

            // Remember me cookie (30 days)
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                setcookie('remember_token', $token, time() + 60*60*24*30, '/', '', false, true);
                // In production: save token to DB for validation
            }

            // Role-based redirect
            switch ($user['role']) {
                case 'admin':   redirect('/admin/index.php');   break;
                case 'owner':   redirect('/owner/index.php');   break;
                default:        redirect('/index.php');
            }
        } else {
            $errors['general'] = 'Invalid email or password. Please try again.';
            // Small delay to prevent brute force
            sleep(1);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KhaleeFood — Sign In</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --or:#FF6B35;--or2:#FFC857;--or-glow:rgba(255,200,87,.25);
  --dk:#FFF4E6;--dk2:#E5E5E5;--dk3:#F7E0C8;--card:#FFFFFF;
  --text:#FF6B35;--muted:#666666;--border:rgba(255,200,87,.35);
  --err:#E04A5F;--suc:#5F9F7D;
  --fd:'Montserrat',sans-serif;--fb:'Montserrat',sans-serif;
}
html{scroll-behavior:smooth}
body{background:var(--dk);color:var(--text);font-family:var(--fb);min-height:100vh;display:flex;flex-direction:column;cursor:none;}
#cur{width:10px;height:10px;background:var(--or);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);}
#cur-r{width:32px;height:32px;border:1px solid rgba(255,200,87,.4);border-radius:50%;position:fixed;top:0;left:0;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:transform .4s cubic-bezier(.23,1,.32,1);}

.bg-blob{position:fixed;border-radius:50%;filter:blur(80px);pointer-events:none;z-index:0;}
.blob1{width:500px;height:500px;background:rgba(255,200,87,.08);top:-100px;left:-100px;}
.blob2{width:350px;height:350px;background:rgba(255,200,87,.06);bottom:-80px;right:-80px;}

nav{position:relative;z-index:10;display:flex;align-items:center;justify-content:space-between;padding:22px 6%;border-bottom:1px solid var(--border);}
.logo{font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800;text-decoration:none;color:var(--text);}
.logo span{color:var(--or);}
.nav-link{font-size:.85rem;color:var(--muted);text-decoration:none;display:flex;align-items:center;gap:6px;transition:color .2s;}
.nav-link:hover{color:var(--text);}

main{flex:1;display:flex;align-items:center;justify-content:center;padding:40px 20px;position:relative;z-index:1;}
.auth-container{width:100%;max-width:440px;}

.auth-header{text-align:center;margin-bottom:36px;}
.auth-icon{font-size:2.8rem;margin-bottom:16px;display:block;animation:float 3s ease-in-out infinite;}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.auth-title{font-family:var(--fd);font-size:2rem;font-weight:800;letter-spacing:-1px;margin-bottom:8px;}
.auth-title span{color:var(--or);}
.auth-sub{font-size:.9rem;color:var(--muted);}

.auth-card{background:var(--card);border:1px solid var(--border);border-radius:24px;padding:36px;box-shadow:0 30px 80px rgba(0,0,0,.5);}

.alert{padding:12px 16px;border-radius:12px;font-size:.85rem;margin-bottom:20px;display:flex;align-items:center;gap:10px;}
.alert-error{background:rgba(255,68,68,.1);border:1px solid rgba(255,68,68,.2);color:#FF7777;}
.alert-success{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.2);color:#4ADE80;}
.alert-shake{animation:shake .4s;}
@keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-6px)}75%{transform:translateX(6px)}}

.form-group{margin-bottom:18px;}
.form-label{display:block;font-size:.82rem;font-weight:500;color:var(--muted);margin-bottom:8px;letter-spacing:.3px;}
.input-wrap{position:relative;}
.input-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);font-size:1rem;pointer-events:none;}
.form-input{width:100%;background:var(--dk2);border:1px solid var(--border);color:var(--text);font-family:var(--fb);font-size:.92rem;padding:13px 14px 13px 42px;border-radius:12px;outline:none;transition:border-color .2s,box-shadow .2s;}
.form-input:focus{border-color:rgba(255,200,87,.4);box-shadow:0 0 0 3px rgba(255,200,87,.08);}
.form-input.error{border-color:var(--err);}
.form-input::placeholder{color:var(--muted);}
.input-toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--muted);cursor:none;font-size:1rem;transition:color .2s;padding:4px;}
.input-toggle:hover{color:var(--text);}
.field-error{font-size:.78rem;color:var(--err);margin-top:6px;display:flex;align-items:center;gap:5px;}
.field-error::before{content:'⚠';font-size:.75rem;}

.form-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;}
.remember-wrap{display:flex;align-items:center;gap:8px;}
.remember-check{accent-color:var(--or);width:15px;height:15px;cursor:none;}
.remember-label{font-size:.82rem;color:var(--muted);}
.forgot-link{font-size:.82rem;color:var(--or);text-decoration:none;transition:color .2s;}
.forgot-link:hover{color:var(--or2);}

.submit-btn{width:100%;background:var(--or);color:#fff;border:none;padding:15px;border-radius:12px;font-family:var(--fb);font-size:.95rem;font-weight:500;cursor:none;transition:background .2s,box-shadow .2s,transform .15s;position:relative;overflow:hidden;}
.submit-btn:hover{background:var(--or2);box-shadow:0 8px 24px rgba(255,200,87,.35);transform:translateY(-1px);}

.divider{display:flex;align-items:center;gap:12px;margin:20px 0;}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border);}
.divider span{font-size:.78rem;color:var(--muted);}

.oauth-btn{width:100%;background:var(--dk2);border:1px solid var(--border);color:var(--text);padding:13px;border-radius:12px;font-family:var(--fb);font-size:.88rem;cursor:none;display:flex;align-items:center;justify-content:center;gap:10px;transition:border-color .2s,background .2s;margin-bottom:10px;}
.oauth-btn:hover{border-color:rgba(255,200,87,.3);background:var(--dk3);}

.auth-footer{text-align:center;margin-top:24px;font-size:.85rem;color:var(--muted);}
.auth-footer a{color:var(--or);text-decoration:none;font-weight:500;transition:color .2s;}
.auth-footer a:hover{color:var(--or2);}

/* Demo credentials box */
.demo-box{background:rgba(255,200,87,.05);border:1px dashed rgba(255,200,87,.22);border-radius:12px;padding:14px 16px;margin-bottom:20px;}
.demo-title{font-size:.78rem;font-weight:500;color:var(--or2);margin-bottom:10px;letter-spacing:.3px;}
.demo-creds{display:flex;flex-direction:column;gap:6px;}
.demo-item{display:flex;justify-content:space-between;align-items:center;font-size:.8rem;}
.demo-label{color:var(--muted);}
.demo-val{font-family:monospace;color:var(--text);background:var(--dk3);padding:2px 8px;border-radius:5px;cursor:none;font-size:.78rem;}
.demo-fill-btn{font-size:.75rem;color:var(--or);background:none;border:none;cursor:none;text-decoration:underline;}

@media(max-width:480px){.auth-card{padding:24px 20px;}.auth-title{font-size:1.6rem;}}
</style>
</head>
<body>

<div id="cur"></div>
<div id="cur-r"></div>
<div class="bg-blob blob1"></div>
<div class="bg-blob blob2"></div>

<nav>
  <a href="<?= BASE_URL ?>/index.php" class="logo">Khalee<span>Food</span></a>
  <a href="<?= BASE_URL ?>/register.php" class="nav-link">New here? Sign up →</a>
</nav>

<main>
  <div class="auth-container">
    <div class="auth-header">
      <span class="auth-icon"></span>
      <h1 class="auth-title">Welcome back to <span>KhaleeFood</span></h1>
      <p class="auth-sub">Sign in to order your favourite food</p>
    </div>

    <div class="auth-card">

      <!-- Demo credentials (remove before submission presentation) -->
      
      <?php if (!empty($successMessage)): ?>
        <div class="alert alert-success">✅ <?= htmlspecialchars($successMessage) ?></div>
      <?php endif; ?>

      <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-error alert-shake"> <?= htmlspecialchars($errors['general']) ?></div>
      <?php endif; ?>

      <form method="POST" action="<?= BASE_URL ?>/login.php" id="login-form" novalidate>

        <div class="form-group">
          <label class="form-label" for="email">Email address</label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['email']) ? 'error' : '' ?>"
              type="email" id="email" name="email"
              placeholder="you@example.com"
              value="<?= htmlspecialchars($old['email'] ?? '') ?>"
              autocomplete="email" autofocus>
          </div>
          <?php if (isset($errors['email'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['email']) ?></div>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['password']) ? 'error' : '' ?>"
              type="password" id="password" name="password"
              placeholder="Your password"
              autocomplete="current-password">
            <button type="button" class="input-toggle" onclick="togglePw()">👁️</button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['password']) ?></div>
          <?php endif; ?>
        </div>

        <div class="form-row">
          <label class="remember-wrap">
            <input type="checkbox" class="remember-check" name="remember" id="remember">
            <span class="remember-label">Remember me</span>
          </label>
          <a href="<?= BASE_URL ?>/forgot-password.php" class="forgot-link">Forgot password?</a>
        </div>

        <button type="submit" class="submit-btn" id="submit-btn">
          Sign in to KhaleeFood 
        </button>

      
      </form>
    </div>

    <div class="auth-footer">
      Don't have an account? <a href="<?= BASE_URL ?>/register.php">Sign up free</a>
    </div>
  </div>
</main>

<script>
// Cursor
const cur=document.getElementById('cur'),curR=document.getElementById('cur-r');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{
  mx=e.clientX;my=e.clientY;
  cur.style.transform=`translate(${mx}px,${my}px) translate(-50%,-50%)`;
});
(function ac(){rx+=(mx-rx)*.12;ry+=(my-ry)*.12;curR.style.transform=`translate(${rx}px,${ry}px) translate(-50%,-50%)`;requestAnimationFrame(ac);})();

// Toggle password
function togglePw(){
  const f=document.getElementById('password');
  f.type=f.type==='password'?'text':'password';
}

// Fill demo credentials
function fillDemo(email,pass){
  document.getElementById('email').value=email;
  document.getElementById('password').value=pass;
}

// Loading state on submit
document.getElementById('login-form').addEventListener('submit',function(){
  const btn=document.getElementById('submit-btn');
  btn.textContent='Signing in...';
  btn.style.opacity='.8';
});
</script>
</body>
</html>


  