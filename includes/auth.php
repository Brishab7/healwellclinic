<?php
// Authentication: secure sessions, password_hash verification, idle timeout.

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    if (!current_user()) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('auth/login.php');
    }
    // Idle timeout: 8 hours.
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 8 * 3600) {
        logout_user();
        session_start();
        flash('error', 'Session timed out. Please log in again.');
        redirect('auth/login.php');
    }
    // Re-validate against the database on every request: deactivation, role change
    // or an admin password reset must take effect immediately, not at next login.
    $sessionUser = current_user();
    $fresh = q_one('SELECT id, clinic_id, name, email, role, is_active, password_hash FROM users WHERE id = ?', [$sessionUser['id']]);
    $fingerprint = $fresh ? hash('sha256', $fresh['password_hash']) : '';
    if (!$fresh || !(int)$fresh['is_active']
        || !hash_equals((string)($sessionUser['pw_fingerprint'] ?? ''), $fingerprint)) {
        logout_user();
        session_start();
        flash('error', 'Your session is no longer valid. Please log in again.');
        redirect('auth/login.php');
    }
    $_SESSION['user'] = [
        'id' => (int)$fresh['id'],
        'clinic_id' => (int)$fresh['clinic_id'],
        'name' => $fresh['name'],
        'email' => $fresh['email'],
        'role' => $fresh['role'],
        'pw_fingerprint' => $fingerprint,
    ];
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
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'clinic_id' => (int)$user['clinic_id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'pw_fingerprint' => hash('sha256', $user['password_hash']),
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['last_activity'] = time();
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    log_activity('login', 'auth', $user['id'], $user['name'] . ' logged in');
    record_login_history('success', $email, (int)$user['id'], (int)$user['clinic_id']);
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
