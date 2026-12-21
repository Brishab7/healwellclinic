<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
$cid = clinic_id();
$user = current_user();
$record = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$user['id'], $cid]);
if (!$record) { logout_user(); redirect('auth/login.php'); }
$errors = [];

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
    }
    $record = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$user['id'], $cid]);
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
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
