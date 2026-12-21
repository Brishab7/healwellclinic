<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/auth_layout.php';

// Already signed in: locked sessions go to the unlock screen, others onward.
if (current_user()) {
    redirect(session_is_locked() ? 'auth/unlock.php' : 'modules/dashboard/');
}

$pinReady = false;
$pinUsers = [];
try {
    $pinReady = pin_columns_exist();
    $pinUsers = $pinReady ? pin_login_users() : [];
} catch (Throwable $ex) {
    $pinReady = false;
    $pinUsers = [];
}
$pinAvailable = $pinReady && $pinUsers !== [];
$mode = 'password';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mode = input('mode') === 'pin' ? 'pin' : 'password';
    try {
        if ($mode === 'pin') {
            $error = attempt_pin_login((int)($_POST['pin_user_id'] ?? 0), (string)($_POST['pin'] ?? ''));
        } else {
            $email = input('email');
            $password = (string)($_POST['password'] ?? '');
            $error = ($email === '' || $password === '')
                ? 'Enter your email and password.'
                : attempt_login($email, $password);
        }
    } catch (Throwable $ex) {
        $error = 'Database connection failed. Check config/config.php and that MySQL is running.';
    }
    if ($error === null) {
        // Password login without a PIN prompts set-or-skip first.
        if (!empty($_SESSION['pin_setup_pending'])) {
            redirect('auth/set-pin.php');
        }
        post_login_redirect();
    }
}
$flashes = take_flashes();
$selectedPinUser = (int)($_POST['pin_user_id'] ?? 0);

auth_layout_start('Login', 'Welcome back', 'Sign in to the HealWell clinic workspace.');
?>
<?php foreach ($flashes as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

<?php if ($pinAvailable): ?>
<div class="login-tabs" role="tablist" aria-label="Sign-in method">
  <button type="button" role="tab" class="login-tab<?= $mode === 'password' ? ' active' : '' ?>"
          data-login-tab="password" aria-selected="<?= $mode === 'password' ? 'true' : 'false' ?>">Email &amp; password</button>
  <button type="button" role="tab" class="login-tab<?= $mode === 'pin' ? ' active' : '' ?>"
          data-login-tab="pin" aria-selected="<?= $mode === 'pin' ? 'true' : 'false' ?>">PIN</button>
</div>
<?php endif; ?>

<form method="post" data-guard-submit data-login-panel="password"<?= $pinAvailable && $mode === 'pin' ? ' hidden' : '' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="mode" value="password">
  <div class="field">
    <label for="email">Email (username)</label>
    <input id="email" type="email" name="email" required autocomplete="username" value="<?= e(input('email')) ?>" placeholder="you@healwell.example">
  </div>
  <div class="field">
    <label for="password">Password</label>
    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Your password">
  </div>
  <button type="submit" class="btn btn-primary btn-block">Log in</button>
  <?php if ($pinReady && !$pinAvailable): ?>
    <p class="hint auth-hint">PIN sign-in appears here once a team member sets a PIN (you will be offered one after logging in).</p>
  <?php elseif (!$pinReady): ?>
    <p class="hint auth-hint">PIN sign-in is not enabled yet — ask the admin to apply <code>database/migration-2026-12-21-pin.sql</code>. Email &amp; password login works as usual.</p>
  <?php endif; ?>
</form>

<?php if ($pinAvailable): ?>
<form method="post" data-guard-submit data-login-panel="pin" data-pin-form<?= $mode === 'pin' ? '' : ' hidden' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="mode" value="pin">
  <div class="field">
    <label>Who is signing in?</label>
    <div class="pin-user-grid" role="radiogroup" aria-label="Select your name">
      <?php foreach ($pinUsers as $pinUser): ?>
        <label class="pin-user-chip">
          <input type="radio" name="pin_user_id" value="<?= (int)$pinUser['id'] ?>"
                 <?= $selectedPinUser === (int)$pinUser['id'] ? 'checked' : '' ?> required>
          <span class="avatar"><?= e(mb_strtoupper(mb_substr((string)$pinUser['name'], 0, 1))) ?></span>
          <span class="pin-user-meta"><strong><?= e($pinUser['name']) ?></strong>
            <small><?= e(role_label((string)$pinUser['role'])) ?></small></span>
        </label>
      <?php endforeach; ?>
    </div>
  </div>
  <?php pin_input_html('pin', 'loginPin', 'Enter your PIN'); ?>
  <?php pin_keypad_html(); ?>
  <button type="submit" class="btn btn-primary btn-block">Log in with PIN</button>
  <p class="hint auth-hint">Forgot your PIN? Use Email &amp; password, then change it in My profile.</p>
</form>
<?php endif; ?>
<?php auth_layout_end(); ?>
