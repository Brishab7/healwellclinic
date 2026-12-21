<?php
// Application bootstrap: session, config, database, helpers, auth, permissions.
// Every page starts with: require_once __DIR__ . '/../../includes/bootstrap.php'; (path depth varies)

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/clinic_ops.php';
require_once __DIR__ . '/bi.php';
require_once __DIR__ . '/notifications.php';

$config = app_config();
date_default_timezone_set($config['timezone'] ?? 'Asia/Kathmandu');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('HWSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Not installed yet -> send to installer (setup.php defines HEALWELL_SETUP before including pieces it needs).
if ($config === null && !defined('HEALWELL_SETUP')) {
    header('Location: ' . url('setup.php'));
    exit;
}

// Security headers for HTML pages.
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}
