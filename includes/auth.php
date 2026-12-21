<?php
// Authentication: secure sessions, password_hash verification, idle timeout,
// optional 4-6 digit PIN login (select user + keypad), manual/inactivity
// screen lock, and a 5-attempt / 60-second PIN lockout.
//
// PIN storage: only password_hash() output in users.pin_hash (added by
// database/migration-2026-12-21-pin.sql). The plain PIN is never stored,
// logged or put in the session. When that migration has not been applied yet
// every PIN feature degrades quietly (pin_columns_exist() === false): PIN UI
// is hidden with a notice and email/password login works exactly as before.

/** Seconds of inactivity before a PIN-protected session locks itself. */
define('HW_PIN_IDLE_LOCK_SECONDS', 5 * 60);
/** Wrong PIN entries allowed before the 60-second lockout starts. */
define('HW_PIN_MAX_ATTEMPTS', 5);
define('HW_PIN_LOCKOUT_SECONDS', 60);

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** True once migration-2026-12-21-pin.sql has been applied (all 3 columns). */
function pin_columns_exist(): bool
{
    static $exists = null;
    if ($exists === null) {
        try {
            $exists = (int)q_val(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                   AND COLUMN_NAME IN ('pin_hash', 'pin_attempts', 'pin_locked_until')"
            ) === 3;
        } catch (Throwable $ex) {
            $exists = false;
        }
    }
    return $exists;
}

/** Validate a candidate PIN's shape. Returns an error message or null. */
function pin_format_error(string $pin): ?string
{
    if (!preg_match('/^\d{4,6}$/', $pin)) {
        return 'PIN must be 4 to 6 digits.';
    }
    if (preg_match('/^(\d)\1+$/', $pin)) {
        return 'That PIN is too easy to guess. Choose a less obvious PIN.';
    }
    if (strpos('0123456789', $pin) !== false || strpos('9876543210', $pin) !== false) {
        return 'That PIN is too easy to guess. Choose a less obvious PIN.';
    }
    return null;
}

/** Active users who have set a PIN, for the login-page user picker. Name + role only, never email. */
function pin_login_users(): array
{
    if (!pin_columns_exist()) {
        return [];
    }
    try {
        return q_all(
            "SELECT id, name, role FROM users
             WHERE is_active = 1 AND pin_hash IS NOT NULL AND pin_hash <> ''
             ORDER BY name"
        );
    } catch (Throwable $ex) {
        return [];
    }
}

function session_is_locked(): bool
{
    return !empty($_SESSION['locked']);
}

/** Lock the current session (manual button or inactivity). Caller redirects to auth/unlock.php. */
function lock_session(string $reason = 'manual'): void
{
    if (!current_user()) {
        return;
    }
    $_SESSION['locked'] = true;
    $_SESSION['locked_at'] = time();
    log_activity('session_lock', 'auth', current_user()['id'],
        current_user()['name'] . ' locked the screen (' . $reason . ')');
}

/**
 * Redirect after a successful login/unlock/set-PIN: back to the page the user
 * was heading to (stored server-side by require_login), else the dashboard.
 * Only plain local paths are honoured, never an external or auth URL.
 */
function post_login_redirect(): void
{
    $target = (string)($_SESSION['after_login'] ?? '');
    unset($_SESSION['after_login']);
    if ($target !== ''
        && preg_match('#^/[A-Za-z0-9/_\-.%]*(?:\?[A-Za-z0-9=&_\-.%]*)?$#', $target)
        && strpos($target, '//') === false
        && strpos($target, 'auth/login') === false
        && strpos($target, 'auth/unlock') === false
        && strpos($target, 'auth/set-pin') === false
        && strpos($target, 'auth/lock') === false) {
        header('Location: ' . $target);
        exit;
    }
    redirect('modules/dashboard/');
}

/** Build the authenticated session for a verified user row (password or PIN). */
function establish_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'clinic_id' => (int)$user['clinic_id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'pw_fingerprint' => hash('sha256', $user['password_hash']),
        'has_pin' => pin_columns_exist() && !empty($user['pin_hash']),
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['last_activity'] = time();
    unset($_SESSION['locked'], $_SESSION['locked_at'],
        $_SESSION['pin_setup_pending'], $_SESSION['pin_prompt_skipped']);
}

function require_login(): void
{
    if (!current_user()) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('auth/login.php');
    }
    // Idle timeout: 8 hours (full logout, PIN or not).
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 8 * 3600) {
        logout_user();
        session_start();
        flash('error', 'Session timed out. Please log in again.');
        redirect('auth/login.php');
    }
    // Re-validate against the database on every request: deactivation, role change
    // or an admin password reset must take effect immediately, not at next login.
    $sessionUser = current_user();
    $pinSelect = pin_columns_exist() ? ', pin_hash' : '';
    $fresh = q_one('SELECT id, clinic_id, name, email, role, is_active, password_hash' . $pinSelect . ' FROM users WHERE id = ?', [$sessionUser['id']]);
    $fingerprint = $fresh ? hash('sha256', $fresh['password_hash']) : '';
    if (!$fresh || !(int)$fresh['is_active']
        || !hash_equals((string)($sessionUser['pw_fingerprint'] ?? ''), $fingerprint)) {
        logout_user();
        session_start();
        flash('error', 'Your session is no longer valid. Please log in again.');
        redirect('auth/login.php');
    }
    $hasPin = pin_columns_exist() && !empty($fresh['pin_hash']);
    $_SESSION['user'] = [
        'id' => (int)$fresh['id'],
        'clinic_id' => (int)$fresh['clinic_id'],
        'name' => $fresh['name'],
        'email' => $fresh['email'],
        'role' => $fresh['role'],
        'pw_fingerprint' => $fingerprint,
        'has_pin' => $hasPin,
    ];
    // Screen lock: a locked session can only reach the unlock screen until
    // the PIN (or password) is entered again.
    if (session_is_locked()) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? ($_SESSION['after_login'] ?? '');
        redirect('auth/unlock.php');
    }
    // Inactivity lock after 5 minutes for PIN-protected sessions. Only GET
    // requests lock: a form POST after a long edit is the user actively
    // working, and bouncing it would destroy the entered data. The browser
    // idle timer in assets/js/app.js locks an open page at the same interval.
    if ($hasPin
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && isset($_SESSION['last_activity'])
        && time() - $_SESSION['last_activity'] > HW_PIN_IDLE_LOCK_SECONDS) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        lock_session('inactivity');
        redirect('auth/unlock.php');
    }
    $_SESSION['last_activity'] = time();
}

function attempt_login(string $email, string $password): ?string
{
    $user = q_one('SELECT * FROM users WHERE email = ? LIMIT 1', [$email]);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        log_activity('login_failed', 'auth', null, 'Failed login for ' . $email);
        record_login_history('failed', $email, $user['id'] ?? null, isset($user['clinic_id']) ? (int)$user['clinic_id'] : null);
        return 'Invalid email or password.';
    }
    if (!(int)$user['is_active']) {
        log_activity('login_blocked', 'auth', $user['id'], 'Inactive account tried to log in: ' . $email);
        record_login_history('blocked', $email, (int)$user['id'], (int)$user['clinic_id']);
        return 'This account is deactivated. Contact the clinic admin.';
    }
    establish_session($user);
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    log_activity('login', 'auth', $user['id'], $user['name'] . ' logged in');
    record_login_history('success', $email, (int)$user['id'], (int)$user['clinic_id']);
    // First password login without a PIN: prompt to set one (set-or-skip on
    // auth/set-pin.php). Skipping only silences it for this session; the
    // header reminder and the next password login prompt again.
    if (pin_columns_exist() && empty($user['pin_hash']) && empty($_SESSION['pin_prompt_skipped'])) {
        $_SESSION['pin_setup_pending'] = true;
    }
    return null;
}

/**
 * Verify a PIN against a user row, enforcing the shared lockout counters.
 * Used by PIN login and by the unlock screen, so attempts cannot be split
 * across the two to dodge the limit. Returns an error message or null.
 * $context is 'login' or 'unlock' (audit wording only).
 */
function verify_user_pin(array $user, string $pin, string $context): ?string
{
    if (!pin_columns_exist()) {
        return 'PIN login is not enabled yet. Log in with your email and password.';
    }
    if (empty($user['pin_hash'])) {
        return 'No PIN is set for this account. Log in with your password, then set a PIN.';
    }
    $lockedUntil = !empty($user['pin_locked_until']) ? strtotime((string)$user['pin_locked_until']) : false;
    if ($lockedUntil !== false && $lockedUntil > time()) {
        $wait = max(1, $lockedUntil - time());
        log_activity('pin_locked_out', 'auth', $user['id'],
            'PIN ' . $context . ' refused during lockout for ' . $user['name'] . ' (' . $wait . 's left)');
        if ($context === 'login') {
            record_login_history('blocked', (string)$user['email'], (int)$user['id'], (int)$user['clinic_id']);
        }
        return 'Too many wrong PIN attempts. Wait ' . $wait . ' second' . ($wait === 1 ? '' : 's') . ' and try again, or log in with your password.';
    }
    if ($lockedUntil !== false) {
        // Lockout has expired: start the attempt count fresh.
        q('UPDATE users SET pin_attempts = 0, pin_locked_until = NULL WHERE id = ?', [$user['id']]);
        $user['pin_attempts'] = 0;
    }
    if (preg_match('/^\d{4,6}$/', $pin) && password_verify($pin, (string)$user['pin_hash'])) {
        q('UPDATE users SET pin_attempts = 0, pin_locked_until = NULL WHERE id = ?', [$user['id']]);
        return null;
    }
    // Wrong PIN: count atomically, then lock for 60s on the 5th failure.
    q('UPDATE users SET pin_attempts = pin_attempts + 1 WHERE id = ?', [$user['id']]);
    $attempts = (int)q_val('SELECT pin_attempts FROM users WHERE id = ?', [$user['id']]);
    if ($attempts >= HW_PIN_MAX_ATTEMPTS) {
        // PHP-side timestamp so the comparison above is timezone-consistent
        // whatever timezone MySQL itself is configured with.
        q('UPDATE users SET pin_locked_until = ? WHERE id = ?',
            [date('Y-m-d H:i:s', time() + HW_PIN_LOCKOUT_SECONDS), $user['id']]);
        log_activity('pin_locked_out', 'auth', $user['id'],
            'PIN locked for ' . HW_PIN_LOCKOUT_SECONDS . 's after ' . $attempts . ' wrong attempts (' . $context . ') for ' . $user['name']);
        if ($context === 'login') {
            record_login_history('blocked', (string)$user['email'], (int)$user['id'], (int)$user['clinic_id']);
        }
        return 'Too many wrong PIN attempts. PIN entry is locked for ' . HW_PIN_LOCKOUT_SECONDS . ' seconds. You can still log in with your password.';
    }
    log_activity('pin_' . $context . '_failed', 'auth', $user['id'],
        'Wrong PIN at ' . $context . ' for ' . $user['name'] . ' (attempt ' . $attempts . ' of ' . HW_PIN_MAX_ATTEMPTS . ')');
    if ($context === 'login') {
        record_login_history('failed', (string)$user['email'], (int)$user['id'], (int)$user['clinic_id']);
    }
    $left = HW_PIN_MAX_ATTEMPTS - $attempts;
    return 'Incorrect PIN. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left before a ' . HW_PIN_LOCKOUT_SECONDS . '-second lock.';
}

/** PIN login: selected user + PIN. Returns an error message or null on success. */
function attempt_pin_login(int $userId, string $pin): ?string
{
    if (!pin_columns_exist()) {
        return 'PIN login is not enabled yet. Log in with your email and password.';
    }
    if ($userId <= 0) {
        return 'Select your name, then enter your PIN.';
    }
    $user = q_one('SELECT * FROM users WHERE id = ? LIMIT 1', [$userId]);
    if (!$user || empty($user['pin_hash'])) {
        // Same wording whether the account exists or simply has no PIN.
        log_activity('pin_login_failed', 'auth', $user['id'] ?? null, 'PIN login for account without a PIN (id ' . $userId . ')');
        record_login_history('failed', (string)($user['email'] ?? ''), $user['id'] ?? null, isset($user['clinic_id']) ? (int)$user['clinic_id'] : null);
        return 'PIN login is not available for this account. Log in with your password.';
    }
    if (!(int)$user['is_active']) {
        log_activity('login_blocked', 'auth', $user['id'], 'Inactive account tried PIN login: ' . $user['email']);
        record_login_history('blocked', (string)$user['email'], (int)$user['id'], (int)$user['clinic_id']);
        return 'This account is deactivated. Contact the clinic admin.';
    }
    $error = verify_user_pin($user, $pin, 'login');
    if ($error !== null) {
        return $error;
    }
    establish_session($user);
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    log_activity('pin_login', 'auth', $user['id'], $user['name'] . ' logged in with PIN');
    record_login_history('success', (string)$user['email'], (int)$user['id'], (int)$user['clinic_id']);
    return null;
}

/** Set/replace a user's PIN (hash only) and clear lockout counters. Error or null. */
function set_user_pin(int $userId, int $clinicId, string $pin, bool $isChange): ?string
{
    if (!pin_columns_exist()) {
        return 'PIN features are not enabled yet. Ask the admin to apply database/migration-2026-12-21-pin.sql.';
    }
    $error = pin_format_error($pin);
    if ($error !== null) {
        return $error;
    }
    q('UPDATE users SET pin_hash = ?, pin_attempts = 0, pin_locked_until = NULL WHERE id = ? AND clinic_id = ?',
        [password_hash($pin, PASSWORD_DEFAULT), $userId, $clinicId]);
    if (current_user() && (int)current_user()['id'] === $userId) {
        $_SESSION['user']['has_pin'] = true;
        unset($_SESSION['pin_setup_pending'], $_SESSION['pin_prompt_skipped']);
    }
    log_activity($isChange ? 'pin_change' : 'pin_set', 'auth', $userId,
        ($isChange ? 'PIN changed' : 'PIN set') . ' for user id ' . $userId);
    return null;
}

/** Remove a user's PIN (self-service or admin reset). Error or null. */
function clear_user_pin(int $userId, int $clinicId, string $action): ?string
{
    if (!pin_columns_exist()) {
        return 'PIN features are not enabled yet. Ask the admin to apply database/migration-2026-12-21-pin.sql.';
    }
    q('UPDATE users SET pin_hash = NULL, pin_attempts = 0, pin_locked_until = NULL WHERE id = ? AND clinic_id = ?',
        [$userId, $clinicId]);
    if (current_user() && (int)current_user()['id'] === $userId) {
        $_SESSION['user']['has_pin'] = false;
    }
    log_activity($action, 'auth', $userId, 'PIN cleared for user id ' . $userId);
    return null;
}

function logout_user(): void
{
    $user = current_user();
    if ($user) {
        log_activity('logout', 'auth', $user['id'], $user['name'] . ' logged out');
        record_login_history('logout', (string)($user['email'] ?? ''), (int)$user['id'], (int)($user['clinic_id'] ?? clinic_id()));
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
