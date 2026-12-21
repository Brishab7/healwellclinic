<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (current_user()) {
    redirect('modules/dashboard/');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = input('email');
    $password = (string)($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        try {
            $error = attempt_login($email, $password);
        } catch (Throwable $ex) {
            $error = 'Database connection failed. Check config/config.php and that MySQL is running.';
        }
        if ($error === null) {
            redirect('modules/dashboard/');
        }
    }
}
$flashes = take_flashes();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · HEALWELL Clinic Management</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<script>(function(){try{var t=localStorage.getItem('hw-theme');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
</head>
<body class="login-page">
<div class="login-card">
  <div class="login-brand">
    <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="HealWell logo" width="58" height="58">
    <h1>HEALWELL</h1>
    <p>Physiotherapy &amp; Sports Rehabilitation<br>Clinic Management System</p>
  </div>
  <?php foreach ($flashes as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" data-guard-submit>
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Email</label>
      <input id="email" type="email" name="email" required autocomplete="username" value="<?= e(input('email')) ?>">
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" type="password" name="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px">Log in</button>
  </form>
  <p class="login-foot">Authorized clinic staff only. Patient records are confidential.<br>
  Malepatan, Pokhara-05 · 061-552233</p>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
