<?php
session_start();
require_once __DIR__ . '/db.php';

// Already logged in? redirect
if (isLoggedIn()) redirect('/index.php');

$errors = [];
$success = '';
$old = []; // repopulate form on error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name']  = clean($conn, $_POST['name']  ?? '');
    $old['email'] = clean($conn, $_POST['email'] ?? '');
    $old['phone'] = clean($conn, $_POST['phone'] ?? '');
    $old['role']  = clean($conn, $_POST['role']  ?? 'customer');
    $password     = $_POST['password']  ?? '';
    $confirm      = $_POST['confirm']   ?? '';

    // Validation
    if (empty($old['name']))
        $errors['name'] = 'Full name is required.';
    elseif (strlen($old['name']) < 2)
        $errors['name'] = 'Name must be at least 2 characters.';

    if (empty($old['email']))
        $errors['email'] = 'Email is required.';
    elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL))
        $errors['email'] = 'Enter a valid email address.';

    if (!empty($old['phone']) && !preg_match('/^[0-9]{10}$/', $old['phone']))
        $errors['phone'] = 'Enter a valid 10-digit phone number.';

    if (empty($password))
        $errors['password'] = 'Password is required.';
    elseif (strlen($password) < 6)
        $errors['password'] = 'Password must be at least 6 characters.';

    if ($password !== $confirm)
        $errors['confirm'] = 'Passwords do not match.';

    if (!in_array($old['role'], ['customer', 'owner']))
        $errors['role'] = 'Invalid role selected.';

    // Check duplicate email
    if (empty($errors)) {
        $check = mysqli_query($conn, "SELECT id FROM users WHERE email = '{$old['email']}'");
        if (mysqli_num_rows($check) > 0)
            $errors['email'] = 'This email is already registered.';
    }

    // Insert user
    if (empty($errors)) {
        $hashed   = password_hash($password, PASSWORD_BCRYPT);
        $status   = ($old['role'] === 'owner') ? 'pending_approval' : 'active'; // owners need admin approval
        $sql      = "INSERT INTO users (name, email, password, phone, role, created_at)
                     VALUES ('{$old['name']}', '{$old['email']}', '$hashed', '{$old['phone']}', '{$old['role']}', NOW())";

        if (mysqli_query($conn, $sql)) {
            // Redirect all new users to login after signup
            redirect('/login.php?registered=1');
        } else {
            $errors['general'] = 'Registration failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KhaleeFood — Create Account</title>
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

/* Background blobs */
.bg-blob{position:fixed;border-radius:50%;filter:blur(80px);pointer-events:none;z-index:0;}
.blob1{width:500px;height:500px;background:rgba(255,200,87,.08);top:-100px;right:-100px;}
.blob2{width:400px;height:400px;background:rgba(255,200,87,.06);bottom:-100px;left:-100px;}

nav{position:relative;z-index:10;display:flex;align-items:center;justify-content:space-between;padding:22px 6%;border-bottom:1px solid var(--border);}
.logo{font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800;text-decoration:none;color:var(--text);}
.logo span{color:var(--or);}
.nav-link{font-size:.85rem;color:var(--muted);text-decoration:none;display:flex;align-items:center;gap:6px;transition:color .2s;}
.nav-link:hover{color:var(--text);}

main{flex:1;display:flex;align-items:center;justify-content:center;padding:40px 20px;position:relative;z-index:1;}

.auth-container{width:100%;max-width:500px;}
.auth-header{text-align:center;margin-bottom:36px;}
.auth-icon{font-size:2.8rem;margin-bottom:16px;display:block;animation:float 3s ease-in-out infinite;}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.auth-title{font-family:var(--fd);font-size:2rem;font-weight:800;letter-spacing:-1px;margin-bottom:8px;}
.auth-title span{color:var(--or);}
.auth-sub{font-size:.9rem;color:var(--muted);}

.auth-card{background:var(--card);border:1px solid var(--border);border-radius:24px;padding:36px;box-shadow:0 30px 80px rgba(0,0,0,.5);}

/* Role tabs */
.role-tabs{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:28px;background:var(--dk2);border-radius:12px;padding:4px;}
.role-tab{padding:10px;border-radius:9px;border:none;background:transparent;color:var(--muted);font-family:var(--fb);font-size:.85rem;font-weight:500;cursor:none;transition:background .2s,color .2s;display:flex;align-items:center;justify-content:center;gap:8px;}
.role-tab.active{background:var(--or);color:#fff;}
.role-tab:not(.active):hover{background:var(--dk3);color:var(--text);}

.form-group{margin-bottom:18px;}
.form-label{display:block;font-size:.82rem;font-weight:500;color:var(--muted);margin-bottom:8px;letter-spacing:.3px;}
.form-label .req{color:var(--or);}
.input-wrap{position:relative;}
.input-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);font-size:1rem;pointer-events:none;}
.form-input{
  width:100%;background:var(--dk2);border:1px solid var(--border);
  color:var(--text);font-family:var(--fb);font-size:.92rem;
  padding:13px 14px 13px 42px;border-radius:12px;outline:none;
  transition:border-color .2s,box-shadow .2s;
}
.form-input:focus{border-color:rgba(255,200,87,.4);box-shadow:0 0 0 3px rgba(255,200,87,.08);}
.form-input.error{border-color:var(--err);}
.form-input.success-field{border-color:rgba(95,159,125,.4);}
.form-input::placeholder{color:var(--muted);}
.input-toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--muted);cursor:none;font-size:1rem;transition:color .2s;padding:4px;}
.input-toggle:hover{color:var(--text);}

.field-error{font-size:.78rem;color:var(--err);margin-top:6px;display:flex;align-items:center;gap:5px;}
.field-error::before{content:'⚠';font-size:.75rem;}

/* Password strength */
.pw-strength{margin-top:8px;}
.pw-bars{display:flex;gap:4px;margin-bottom:4px;}
.pw-bar{flex:1;height:3px;border-radius:2px;background:var(--dk3);transition:background .3s;}
.pw-bar.weak{background:var(--err);}
.pw-bar.fair{background:#F59E0B;}
.pw-bar.good{background:#3B82F6;}
.pw-bar.strong{background:var(--suc);}
.pw-label{font-size:.75rem;color:var(--muted);}

/* General alert */
.alert{padding:12px 16px;border-radius:12px;font-size:.85rem;margin-bottom:20px;display:flex;align-items:flex-start;gap:10px;}
.alert-error{background:rgba(255,68,68,.1);border:1px solid rgba(255,68,68,.2);color:#FF7777;}
.alert-success{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.2);color:#4ADE80;}

.submit-btn{
  width:100%;background:var(--or);color:#fff;border:none;
  padding:15px;border-radius:12px;font-family:var(--fb);font-size:.95rem;font-weight:500;
  cursor:none;transition:background .2s,box-shadow .2s,transform .15s;margin-top:8px;
  position:relative;overflow:hidden;
}
.submit-btn:hover{background:var(--or2);box-shadow:0 8px 24px rgba(255,200,87,.35);transform:translateY(-1px);}
.submit-btn:active{transform:translateY(0);}
.submit-btn::after{content:'';position:absolute;inset:0;background:rgba(255,255,255,0);transition:background .2s;}
.submit-btn.loading::after{background:rgba(0,0,0,.2);}

.divider{display:flex;align-items:center;gap:12px;margin:20px 0;}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border);}
.divider span{font-size:.78rem;color:var(--muted);}

.oauth-btn{width:100%;background:var(--dk2);border:1px solid var(--border);color:var(--text);padding:13px;border-radius:12px;font-family:var(--fb);font-size:.88rem;cursor:none;display:flex;align-items:center;justify-content:center;gap:10px;transition:border-color .2s,background .2s;}
.oauth-btn:hover{border-color:rgba(255,200,87,.3);background:var(--dk3);}

.auth-footer{text-align:center;margin-top:24px;font-size:.85rem;color:var(--muted);}
.auth-footer a{color:var(--or);text-decoration:none;font-weight:500;transition:color .2s;}
.auth-footer a:hover{color:var(--or2);}

/* Owner info box */
.owner-info{background:rgba(255,200,87,.07);border:1px solid rgba(255,200,87,.2);border-radius:12px;padding:14px 16px;margin-bottom:20px;font-size:.82rem;color:var(--or2);line-height:1.6;display:none;}
.owner-info.show{display:block;}
.owner-info strong{color:var(--or);}

/* Terms */
.terms-row{display:flex;align-items:flex-start;gap:10px;margin-top:16px;}
.terms-check{width:16px;height:16px;accent-color:var(--or);cursor:none;margin-top:2px;flex-shrink:0;}
.terms-text{font-size:.8rem;color:var(--muted);line-height:1.5;}
.terms-text a{color:var(--or);text-decoration:none;}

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
  <a href="<?= BASE_URL ?>/login.php" class="nav-link">← Back to login</a>
</nav>

<main>
  <div class="auth-container">
    <div class="auth-header">
      <span class="auth-icon">🍽️</span>
      <h1 class="auth-title">Join <span>KhaleeFood</span></h1>
      <p class="auth-sub">Create your account and start ordering in minutes</p>
    </div>

    <div class="auth-card">

      <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-error"> <?= htmlspecialchars($errors['general']) ?></div>
      <?php endif; ?>

      <?php if (empty($success)): ?>

      <!-- Role selector (hidden input updated by JS tabs) -->
      <div class="role-tabs">
        <button type="button" class="role-tab <?= ($old['role'] ?? 'customer') === 'customer' ? 'active' : '' ?>" onclick="setRole('customer')">
           customer
        </button>
        <button type="button" class="role-tab <?= ($old['role'] ?? '') === 'owner' ? 'active' : '' ?>" onclick="setRole('owner')">
           restaurant owner
        </button>
      </div>

      <div class="owner-info <?= ($old['role'] ?? '') === 'owner' ? 'show' : '' ?>" id="owner-info">
        <strong>Restaurant owners:</strong> After registering, your account will be reviewed by our admin team. You'll be able to add your restaurant and menu once approved.
      </div>

      <form method="POST" action="<?= BASE_URL ?>/register.php" id="reg-form" novalidate>
        <input type="hidden" name="role" id="role-input" value="<?= htmlspecialchars($old['role'] ?? 'customer') ?>">

        <div class="form-group">
          <label class="form-label" for="name">Full name <span class="req">*</span></label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['name']) ? 'error' : '' ?>"
              type="text" id="name" name="name"
              placeholder="e.g. Rahul Patel"
              value="<?= htmlspecialchars($old['name'] ?? '') ?>"
              autocomplete="name">
          </div>
          <?php if (isset($errors['name'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['name']) ?></div>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email address <span class="req">*</span></label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['email']) ? 'error' : '' ?>"
              type="email" id="email" name="email"
              placeholder="you@example.com"
              value="<?= htmlspecialchars($old['email'] ?? '') ?>"
              autocomplete="email">
          </div>
          <?php if (isset($errors['email'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['email']) ?></div>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label" for="phone">Phone number <span style="color:var(--muted)">(optional)</span></label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['phone']) ? 'error' : '' ?>"
              type="tel" id="phone" name="phone"
              placeholder="10-digit mobile number"
              value="<?= htmlspecialchars($old['phone'] ?? '') ?>"
              autocomplete="tel" maxlength="10">
          </div>
          <?php if (isset($errors['phone'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['phone']) ?></div>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password <span class="req">*</span></label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['password']) ? 'error' : '' ?>"
              type="password" id="password" name="password"
              placeholder="At least 6 characters"
              autocomplete="new-password">
            <button type="button" class="input-toggle" onclick="togglePw('password','eye1')" id="eye1">👁️</button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['password']) ?></div>
          <?php endif; ?>
          <div class="pw-strength" id="pw-strength" style="display:none">
            <div class="pw-bars">
              <div class="pw-bar" id="b1"></div>
              <div class="pw-bar" id="b2"></div>
              <div class="pw-bar" id="b3"></div>
              <div class="pw-bar" id="b4"></div>
            </div>
            <span class="pw-label" id="pw-label"></span>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm">Confirm password <span class="req">*</span></label>
          <div class="input-wrap">
            <span class="input-icon"></span>
            <input class="form-input <?= isset($errors['confirm']) ? 'error' : '' ?>"
              type="password" id="confirm" name="confirm"
              placeholder="Repeat your password"
              autocomplete="new-password">
            <button type="button" class="input-toggle" onclick="togglePw('confirm','eye2')" id="eye2">👁️</button>
          </div>
          <?php if (isset($errors['confirm'])): ?>
            <div class="field-error"><?= htmlspecialchars($errors['confirm']) ?></div>
          <?php endif; ?>
        </div>

        <div class="terms-row">
          <input type="checkbox" class="terms-check" id="terms" required>
          <label class="terms-text" for="terms">
            I agree to KhaleeFood's <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a>
          </label>
        </div>

        <button type="submit" class="submit-btn" id="submit-btn">
          Create my account 
        </button>
      </form>

      <?php endif; ?>
    </div>

    <div class="auth-footer">
      Already have an account? <a href="<?= BASE_URL ?>/login.php">Sign in here</a>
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

// Role toggle
function setRole(role){
  document.getElementById('role-input').value=role;
  document.querySelectorAll('.role-tab').forEach(t=>t.classList.remove('active'));
  event.target.closest('.role-tab').classList.add('active');
  document.getElementById('owner-info').classList.toggle('show', role==='owner');
}

// Password visibility toggle
function togglePw(fieldId, btnId){
  const f=document.getElementById(fieldId);
  f.type = f.type==='password'?'text':'password';
}

// Password strength
const pwInput=document.getElementById('password');
const bars=[document.getElementById('b1'),document.getElementById('b2'),document.getElementById('b3'),document.getElementById('b4')];
const pwLabel=document.getElementById('pw-label');
const pwStrength=document.getElementById('pw-strength');

pwInput.addEventListener('input',()=>{
  const v=pwInput.value;
  if(!v){pwStrength.style.display='none';return;}
  pwStrength.style.display='block';

  let score=0;
  if(v.length>=6) score++;
  if(v.length>=10) score++;
  if(/[A-Z]/.test(v)&&/[0-9]/.test(v)) score++;
  if(/[^A-Za-z0-9]/.test(v)) score++;

  const labels=['','Weak','Fair','Good','Strong'];
  const cls=['','weak','fair','good','strong'];
  bars.forEach((b,i)=>{
    b.className='pw-bar';
    if(i<score) b.classList.add(cls[score]);
  });
  pwLabel.textContent=labels[score]||'';
  pwLabel.style.color=score<=1?'var(--err)':score===2?'#F59E0B':score===3?'#3B82F6':'var(--suc)';
});

// Real-time confirm check
document.getElementById('confirm').addEventListener('input',function(){
  const match=this.value===pwInput.value;
  this.className='form-input '+(this.value?(match?'success-field':'error'):'');
});

// Terms check before submit
document.getElementById('reg-form')?.addEventListener('submit',function(e){
  if(!document.getElementById('terms').checked){
    e.preventDefault();
    alert('Please agree to the Terms of Service to continue.');
  }
  const btn=document.getElementById('submit-btn');
  btn.textContent='Creating account...';
  btn.classList.add('loading');
});
</script>
</body>
</html>

