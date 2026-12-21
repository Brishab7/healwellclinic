<?php
// Manual screen lock (topbar button / user menu / browser idle timer).
// POST + CSRF only; the session stays signed in behind auth/unlock.php.
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/dashboard/');
}
verify_csrf();
if (!current_user()) {
    redirect('auth/login.php');
}
if (!pin_columns_exist() || empty(current_user()['has_pin'])) {
    flash('info', 'Set a login PIN first (My profile → Login PIN), then you can lock the screen.');
    redirect('modules/settings/profile.php#login-pin');
}
$reason = input('reason') === 'inactivity' ? 'inactivity' : 'manual';
if (!session_is_locked()) {
    lock_session($reason);
}
redirect('auth/unlock.php');
