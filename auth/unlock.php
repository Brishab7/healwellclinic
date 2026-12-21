<?php
// Screen-lock unlock: the session is still signed in, but every protected
// page bounces here (require_login) until the PIN — or, as a fallback, the
// account password — is entered. PIN attempts share the login lockout
// counters (5 wrong = 60-second lock), so the two screens cannot be
// alternated to dodge the limit.
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/auth_layout.php';

if (!current_user()) {
    redirect('auth/login.php');
}
if (!session_is_locked()) {
    post_login_redirect();
}
if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 8 * 3600) {
    logout_user();
    session_start();
    flash('error', 'Session timed out. Please log in again.');
    redirect('auth/login.php');
}
$sessionUser = current_user();
try {
    $record = q_one('SELECT * FROM users WHERE id = ? LIMIT 1', [$sessionUser['id']]);
} catch (Throwable $ex) {
    $record = null;
}
if (!$record || !(int)$record['is_active']
    || !hash_equals((string)($sessionUser['pw_fingerprint'] ?? ''), hash('sha256', $record['password_hash']))) {
    logout_user();
    session_start();
    flash('error', 'Your session is no longer valid. Please log in again.');
    redirect('auth/login.php');
}
$hasPin = pin_columns_exist() && !empty($record['pin_hash']);
$mode = $hasPin ? 'pin' : 'password';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mode = input('mode') === 'password' ? 'password' : 'pin';
    try {
        if ($mode === 'pin' && $hasPin) {
            $error = verify_user_pin($record, (string)($_POST['pin'] ?? ''), 'unlock');
        } elseif ($mode === 'password') {
            if (password_verify((string)($_POST['password'] ?? ''), $record['password_hash'])) {
                $error = null;
            } else {
                log_activity('unlock_failed', 'auth', $record['id'], 'Wrong password at unlock for ' . $record['name']);
                record_login_history('failed', (string)$record['email'], (int)$record['id'], (int)$record['clinic_id']);
                $error = 'Incorrect password.';
            }
        } else {
            $error = 'No PIN is set for this account. Unlock with your password.';
            $mode = 'password';
        }
    } catch (Throwable $ex) {
        $error = 'Database connection failed. Check config/config.php and that MySQL is running.';
    }
    if ($error === null) {
        unset($_SESSION['locked'], $_SESSION['locked_at']);
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['last_activity'] = time();
        $_SESSION['user']['has_pin'] = $hasPin;
        log_activity('session_unlock', 'auth', $record['id'],
            $record['name'] . ' unlocked the screen (' . $mode . ')');
        post_login_redirect();
    }
}
$flashes = take_flashes();

auth_layout_start('Screen locked', 'Screen locked', 'Welcome back, ' . $record['name'] . '. Enter your ' . ($hasPin ? 'PIN' : 'password') . ' to continue where you left off.');
?>
<?php foreach ($flashes as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

<div class="lock-identity">
  <span class="avatar avatar-lg"><?= e(mb_strtoupper(mb_substr((string)$record['name'], 0, 1))) ?></span>
  <div><strong><?= e($record['name']) ?></strong><br>
  <span class="muted small"><?= e(role_label((string)$record['role'])) ?></span></div>
</div>

<?php if ($hasPin): ?>
<div class="login-tabs" role="tablist" aria-label="Unlock method">
  <button type="button" role="tab" class="login-tab<?= $mode === 'pin' ? ' active' : '' ?>"
          data-login-tab="pin" aria-selected="<?= $mode === 'pin' ? 'true' : 'false' ?>">PIN</button>
  <button type="button" role="tab" class="login-tab<?= $mode === 'password' ? ' active' : '' ?>"
          data-login-tab="password" aria-selected="<?= $mode === 'password' ? 'true' : 'false' ?>">Password</button>
</div>

<form method="post" data-guard-submit data-login-panel="pin" data-pin-form<?= $mode === 'pin' ? '' : ' hidden' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="mode" value="pin">
  <?php pin_input_html('pin', 'unlockPin', 'Enter your PIN', $mode === 'pin'); ?>
  <?php pin_keypad_html(); ?>
  <button type="submit" class="btn btn-primary btn-block">Unlock</button>
</form>
<?php endif; ?>

<form method="post" data-guard-submit data-login-panel="password"<?= $hasPin && $mode === 'pin' ? ' hidden' : '' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="mode" value="password">
  <div class="field">
    <label for="unlockPassword">Password</label>
    <input id="unlockPassword" type="password" name="password" required autocomplete="current-password" placeholder="Your password">
  </div>
  <button type="submit" class="btn btn-primary btn-block">Unlock with password</button>
  <?php if (!$hasPin): ?>
    <p class="hint auth-hint">Your PIN was removed, so unlock with your password. You can set a new PIN in My profile.</p>
  <?php endif; ?>
</form>

<form method="post" action="<?= e(url('auth/logout.php')) ?>" class="auth-skip">
  <?= csrf_field() ?>
  <button type="submit" class="btn btn-ghost btn-block">Log out / switch user</button>
</form>
<?php auth_layout_end(); ?>
