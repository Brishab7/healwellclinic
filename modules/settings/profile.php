<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
$cid = clinic_id();
$user = current_user();
$record = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$user['id'], $cid]);
if (!$record) { logout_user(); redirect('auth/login.php'); }
$errors = [];
$pinReady = pin_columns_exist();
$hasPin = $pinReady && !empty($record['pin_hash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    if ($action === 'profile') {
        $name = input('name');
        $phone = input('phone');
        if ($name === '') { $errors[] = 'Name is required.'; }
        foreach ([['Name', $name, 190], ['Phone', $phone, 60]] as [$label, $val, $max]) {
            if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
        }
        if (!$errors) {
            q('UPDATE users SET name=?, phone=? WHERE id=? AND clinic_id=?', [$name, $phone ?: null, $user['id'], $cid]);
            $_SESSION['user']['name'] = $name;
            log_activity('update', 'profile', $user['id'], 'Profile updated');
            flash('success', 'Profile updated.');
            redirect('modules/settings/profile.php');
        }
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $record['password_hash'])) { $errors[] = 'Current password is wrong.'; }
        if (strlen($new) < 8) { $errors[] = 'New password must be at least 8 characters.'; }
        if ($new !== $confirm) { $errors[] = 'New passwords do not match.'; }
        if (!$errors) {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            q('UPDATE users SET password_hash=? WHERE id=? AND clinic_id=?',
                [$newHash, $user['id'], $cid]);
            $_SESSION['user']['pw_fingerprint'] = hash('sha256', $newHash);
            session_regenerate_id(true);
            log_activity('password_change', 'profile', $user['id'], 'Password changed');
            flash('success', 'Password changed.');
            redirect('modules/settings/profile.php');
        }
    } elseif ($action === 'pin' || $action === 'pin_remove') {
        // Set/change/remove the login PIN. Identity check: current PIN or
        // account password (password is the only option when no PIN exists,
        // and the recovery path when the PIN is forgotten).
        if (!$pinReady) {
            $errors[] = 'PIN features are not enabled yet. Ask the admin to apply database/migration-2026-12-21-pin.sql.';
        } else {
            $verify = (string)($_POST['verify_secret'] ?? '');
            $identityOk = password_verify($verify, $record['password_hash'])
                || ($hasPin && preg_match('/^\d{4,6}$/', $verify)
                    && password_verify($verify, (string)$record['pin_hash']));
            if (!$identityOk) {
                $errors[] = $hasPin ? 'Current PIN or password is wrong.' : 'Current password is wrong.';
                log_activity('pin_change_failed', 'auth', $user['id'], 'Wrong current PIN/password on PIN ' . ($action === 'pin' ? 'change' : 'remove'));
            } elseif ($action === 'pin_remove') {
                $err = clear_user_pin((int)$user['id'], $cid, 'pin_removed');
                if ($err !== null) { $errors[] = $err; }
                if (!$errors) {
                    flash('success', 'Login PIN removed. Sign in with email & password; screen lock is off until you set a new PIN.');
                    redirect('modules/settings/profile.php#login-pin');
                }
            } else {
                $newPin = (string)($_POST['new_pin'] ?? '');
                if ($newPin !== (string)($_POST['confirm_pin'] ?? '')) {
                    $errors[] = 'The two new PINs do not match.';
                } else {
                    $err = set_user_pin((int)$user['id'], $cid, $newPin, $hasPin);
                    if ($err !== null) { $errors[] = $err; }
                }
                if (!$errors) {
                    flash('success', $hasPin ? 'Login PIN changed.' : 'Login PIN set. You can now sign in by selecting your name and entering your PIN.');
                    redirect('modules/settings/profile.php#login-pin');
                }
            }
        }
    }
    $record = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$user['id'], $cid]);
    $hasPin = $pinReady && !empty($record['pin_hash']);
}

$pageTitle = 'My Profile';
$pageSubtitle = ucfirst($user['role']) . ' · ' . $user['email'];
$activeNav = 'settings';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="grid-2">
  <div class="card">
    <h2>Profile details</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="field"><label>Name</label><input name="name" required value="<?= e($record['name']) ?>"></div>
      <div class="field"><label>Email (login)</label><input value="<?= e($record['email']) ?>" disabled>
        <div class="hint">Email changes are done by admin in Users &amp; Roles.</div></div>
      <div class="field"><label>Phone</label><input name="phone" value="<?= e($record['phone'] ?? '') ?>"></div>
      <div class="field"><label>Role</label><input value="<?= e(ucfirst($record['role'])) ?>" disabled></div>
      <div class="field"><label>Last login</label><input value="<?= e($record['last_login_at'] ? date('d M Y h:i A', strtotime($record['last_login_at'])) : '—') ?>" disabled></div>
      <button class="btn btn-primary" type="submit">Save profile</button>
    </form>
  </div>
  <div class="card">
    <h2>Change password</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="field"><label>Current password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
      <div class="field"><label>New password (min 8 characters)</label><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label>Confirm new password</label><input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
      <button class="btn btn-primary" type="submit">Change password</button>
    </form>
  </div>
</div>

<div class="card" id="login-pin">
  <h2>Login PIN</h2>
  <?php if (!$pinReady): ?>
    <div class="alert alert-info">PIN sign-in and screen lock are not enabled yet. Ask the admin to apply
      <code>database/migration-2026-12-21-pin.sql</code> (after the earlier 2026-12-21 migrations).
      Email &amp; password login is unaffected.</div>
  <?php else: ?>
    <p class="muted"><?= $hasPin
        ? 'A PIN is set for your account. Use it to sign in quickly (select your name + PIN) and to unlock the screen after it locks — manually, or automatically after 5 minutes away.'
        : 'No PIN yet. Set a 4–6 digit PIN for fast sign-in (select your name + PIN) and automatic screen lock after 5 minutes away. Your password keeps working as a backup.' ?></p>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="pin">
      <div class="form-grid">
        <div class="field"><label><?= $hasPin ? 'Current PIN or password' : 'Current password' ?></label>
          <input type="password" name="verify_secret" required autocomplete="current-password"></div>
        <div class="field"><label>New PIN (4–6 digits)</label>
          <input type="password" name="new_pin" required inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6" autocomplete="off"></div>
        <div class="field"><label>Confirm new PIN</label>
          <input type="password" name="confirm_pin" required inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6" autocomplete="off"></div>
      </div>
      <div class="hint" style="margin-bottom:12px">Avoid easy PINs like 1234, 0000 or your birth year. Five wrong PIN entries lock PIN entry for 60 seconds.</div>
      <button class="btn btn-primary" type="submit"><?= $hasPin ? 'Change PIN' : 'Set PIN' ?></button>
    </form>
    <?php if ($hasPin): ?>
    <form method="post" data-confirm="Remove your login PIN? PIN sign-in and screen lock will turn off until you set a new PIN." style="margin-top:14px">
      <?= csrf_field() ?><input type="hidden" name="action" value="pin_remove">
      <div class="field" style="max-width:320px"><label>Current PIN or password (to remove)</label>
        <input type="password" name="verify_secret" required autocomplete="current-password"></div>
      <button class="btn btn-ghost" type="submit">Remove PIN</button>
    </form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
