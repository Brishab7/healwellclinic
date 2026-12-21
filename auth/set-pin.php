<?php
// Set-or-skip PIN prompt shown after a password login when the account has
// no PIN yet. Skipping silences the prompt for this session only; the header
// reminder stays and the next password login prompts again.
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/auth_layout.php';

if (!current_user()) {
    redirect('auth/login.php');
}
if (session_is_locked()) {
    redirect('auth/unlock.php');
}
$user = current_user();
// Fresh DB check (not just the session flag): a PIN set in another session
// must not be silently overwritten here without an identity check.
$freshPin = null;
if (pin_columns_exist()) {
    try {
        $freshPin = q_val('SELECT pin_hash FROM users WHERE id = ?', [$user['id']]);
    } catch (Throwable $ex) {
        $freshPin = null;
    }
}
if (!pin_columns_exist() || !empty($user['has_pin']) || !empty($freshPin)) {
    unset($_SESSION['pin_setup_pending']);
    post_login_redirect();
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    if ($action === 'skip') {
        $_SESSION['pin_prompt_skipped'] = true;
        unset($_SESSION['pin_setup_pending']);
        log_activity('pin_setup_skipped', 'auth', $user['id'], $user['name'] . ' skipped PIN setup');
        flash('info', 'No PIN set yet. You can set one anytime in My profile → Login PIN for faster sign-in and screen lock.');
        post_login_redirect();
    }
    $pin = (string)($_POST['pin'] ?? '');
    $confirm = (string)($_POST['pin_confirm'] ?? '');
    if ($pin !== $confirm) {
        $error = 'The two PINs do not match. Enter the same PIN twice.';
    } else {
        try {
            $error = set_user_pin((int)$user['id'], (int)$user['clinic_id'], $pin, false);
        } catch (Throwable $ex) {
            $error = 'Could not save the PIN. Please try again.';
        }
    }
    if ($error === null) {
        flash('success', 'PIN set. Next time, sign in by selecting your name and entering your PIN.');
        post_login_redirect();
    }
}
$flashes = take_flashes();

auth_layout_start('Set your PIN', 'Set a login PIN', 'Hi ' . $user['name'] . ' — a PIN makes front-desk sign-in fast and lets the screen lock itself when you step away.');
?>
<?php foreach ($flashes as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

<form method="post" data-guard-submit data-pin-form>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="set">
  <?php pin_input_html('pin', 'newPin', 'New PIN', true); ?>
  <?php pin_input_html('pin_confirm', 'confirmPin', 'Confirm PIN'); ?>
  <?php pin_keypad_html(); ?>
  <button type="submit" class="btn btn-primary btn-block">Set PIN and continue</button>
  <p class="hint auth-hint">Choose 4–6 digits only you know — not 1234 or your birth year.
     Your password keeps working as a backup.</p>
</form>
<form method="post" class="auth-skip">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="skip">
  <button type="submit" class="btn btn-ghost btn-block">Skip for now</button>
</form>
<?php auth_layout_end(); ?>
