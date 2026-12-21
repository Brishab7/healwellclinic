<?php
// HEALWELL one-time installer.
// Creates tables from database/schema.sql, seeds verified clinic data from database/seed.sql,
// writes config/config.php and creates the FIRST admin with a password YOU choose here.
// There is no default/hardcoded password. DELETE this file immediately after installation.
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Kathmandu');

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$configFile = __DIR__ . '/config/config.php';
$existingConfig = file_exists($configFile) ? require $configFile : null;
if (!is_array($existingConfig)) {
    $existingConfig = null;
}
$alreadyInstalled = false;
$dbError = null;

if ($existingConfig) {
    try {
        $pdo = new PDO(
            "mysql:host={$existingConfig['db_host']};dbname={$existingConfig['db_name']};charset=utf8mb4",
            $existingConfig['db_user'],
            $existingConfig['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $count = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        $alreadyInstalled = $count > 0;
    } catch (Throwable $ex) {
        $dbError = 'Existing config found but database is not reachable yet: ' . $ex->getMessage();
    }
}

if (empty($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = false;

if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['setup_csrf'], (string)($_POST['_csrf'] ?? ''))) {
        $errors[] = 'Invalid form token. Refresh and try again.';
    }
    $dbHost = trim((string)($_POST['db_host'] ?? ($existingConfig['db_host'] ?? 'localhost')));
    $dbName = trim((string)($_POST['db_name'] ?? ($existingConfig['db_name'] ?? '')));
    $dbUser = trim((string)($_POST['db_user'] ?? ($existingConfig['db_user'] ?? '')));
    $dbPass = (string)($_POST['db_pass'] ?? '');
    // Retry after a partial install: the password field is rendered empty, so reuse the
    // saved password when the submitted host/name/user still match the existing config.
    if ($dbPass === '' && $existingConfig
        && $dbHost === ($existingConfig['db_host'] ?? '')
        && $dbName === ($existingConfig['db_name'] ?? '')
        && $dbUser === ($existingConfig['db_user'] ?? '')) {
        $dbPass = (string)($existingConfig['db_pass'] ?? '');
    }
    $adminName = trim((string)($_POST['admin_name'] ?? ''));
    $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
    $adminPass = (string)($_POST['admin_password'] ?? '');
    $adminPass2 = (string)($_POST['admin_password_confirm'] ?? '');

    if ($dbName === '' || $dbUser === '') { $errors[] = 'Database name and username are required.'; }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) { $errors[] = 'Database name may only contain letters, numbers and underscores.'; }
    if ($adminName === '') { $errors[] = 'Admin name is required.'; }
    if (mb_strlen($adminName) > 190 || mb_strlen($adminEmail) > 190) { $errors[] = 'Admin name and email must be 190 characters or less.'; }
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid admin email.'; }
    if (strlen($adminPass) < 8) { $errors[] = 'Admin password must be at least 8 characters.'; }
    if ($adminPass !== $adminPass2) { $errors[] = 'Admin passwords do not match.'; }

    if (!$errors) {
        try {
            // Try to create the database (works on XAMPP; on InfinityFree it already exists and this is skipped).
            try {
                $server = new PDO("mysql:host=$dbHost;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $server->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (Throwable $ignored) {
                // Shared hosting usually pre-creates the database and forbids CREATE DATABASE.
            }
            $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            $runSqlFile = function (string $file) use ($pdo): void {
                $sql = file_get_contents($file);
                $lines = array_filter(explode("\n", $sql), function ($line) {
                    return strpos(trim($line), '--') !== 0;
                });
                foreach (explode(";\n", implode("\n", $lines)) as $statement) {
                    $statement = trim($statement);
                    if ($statement !== '') {
                        $pdo->exec($statement);
                    }
                }
            };

            $runSqlFile(__DIR__ . '/database/schema.sql');

            // 2026-12-21 upgrade tables/columns. Fresh schema.sql already contains
            // them, and a retried/partial install may too, so duplicate-column/key
            // errors (1060/1061) are ignored; any other error still aborts setup.
            // The PIN migration is information_schema-guarded, so it is a no-op
            // when schema.sql already created the PIN columns.
            foreach (['migration-2026-12-21.sql', 'migration-2026-12-21-pin.sql'] as $migrationName) {
            $migrationFile = __DIR__ . '/database/' . $migrationName;
            if (is_file($migrationFile)) {
                $migrationSql = file_get_contents($migrationFile);
                $migrationLines = array_filter(explode("\n", $migrationSql), function ($line) {
                    return strpos(trim($line), '--') !== 0;
                });
                foreach (explode(";\n", implode("\n", $migrationLines)) as $statement) {
                    $statement = trim($statement);
                    if ($statement === '') {
                        continue;
                    }
                    try {
                        $pdo->exec($statement);
                    } catch (PDOException $ex) {
                        $code = (int)($ex->errorInfo[1] ?? 0);
                        if (!in_array($code, [1060, 1061], true)) {
                            throw $ex;
                        }
                    }
                }
            }
            }

            $serviceCount = (int)$pdo->query('SELECT COUNT(*) FROM services WHERE clinic_id = 1')->fetchColumn();
            if ($serviceCount === 0) {
                $runSqlFile(__DIR__ . '/database/seed.sql');
            }

            $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($adminCount > 0) {
                throw new RuntimeException('An admin account already exists. Setup is locked.');
            }

            // Write config BEFORE creating the admin: if this fails (folder not writable)
            // no admin exists yet, so fixing permissions and re-running setup still works.
            // Always write the submitted credentials, so a retry that corrected the
            // database details cannot leave config.php pointing at the old database.
            $configPhp = "<?php\n// Created by setup.php on " . date('Y-m-d H:i') . ". Keep private — contains the database password.\nreturn "
                . var_export([
                    'db_host' => $dbHost,
                    'db_name' => $dbName,
                    'db_user' => $dbUser,
                    'db_pass' => $dbPass,
                    'db_charset' => 'utf8mb4',
                    'timezone' => 'Asia/Kathmandu',
                    'max_upload_bytes' => 5 * 1024 * 1024,
                ], true) . ";\n";
            if (file_put_contents($configFile, $configPhp) === false) {
                throw new RuntimeException('Could not write config/config.php. Make the config folder writable, or copy config.sample.php to config.php and fill it manually, then re-run setup.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO users (clinic_id, name, email, password_hash, role) VALUES (1, ?, ?, ?, 'admin')"
            );
            $stmt->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT)]);
            $adminId = (int)$pdo->lastInsertId();

            $log = $pdo->prepare(
                "INSERT INTO activity_logs (clinic_id, user_id, username, action, module, record_id, summary, ip_address)
                 VALUES (1, ?, ?, 'install', 'system', ?, 'System installed, first admin created', ?)"
            );
            $log->execute([$adminId, $adminName, (string)$adminId, $_SERVER['REMOTE_ADDR'] ?? null]);
            $success = true;
        } catch (Throwable $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install · HEALWELL Clinic Management</title>
<link rel="icon" href="assets/images/logo.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="login-page">
<div class="login-card" style="max-width:560px">
  <div class="login-brand">
    <img src="assets/images/logo.svg" alt="HealWell logo" width="58" height="58">
    <h1>HEALWELL</h1>
    <p>Clinic Management System — one-time installation</p>
  </div>

  <?php if ($alreadyInstalled): ?>
    <div class="alert alert-warning"><strong>Already installed.</strong> An admin account exists, so setup is locked.</div>
    <p><strong>Delete <code>setup.php</code> from the server now</strong>, then log in.</p>
    <p><a class="btn btn-primary" href="auth/login.php">Go to login</a></p>
  <?php elseif ($success): ?>
    <div class="alert alert-success"><strong>Installation complete.</strong> Clinic data, services and your admin account are ready.</div>
    <div class="alert alert-warning"><strong>Important:</strong> delete <code>setup.php</code> from the server right now so nobody can re-run the installer.</div>
    <p>Next steps: log in, set treatment prices in <em>Services &amp; Prices</em>, add doctors, then register your first patient.</p>
    <p><a class="btn btn-primary" href="auth/login.php">Go to login</a></p>
  <?php else: ?>
    <?php if ($dbError): ?><div class="alert alert-warning"><?= e($dbError) ?></div><?php endif; ?>
    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e($_SESSION['setup_csrf']) ?>">
      <fieldset>
        <legend>Database (MySQL)</legend>
        <div class="form-grid">
          <div class="field"><label>DB host</label><input name="db_host" value="<?= e($_POST['db_host'] ?? $existingConfig['db_host'] ?? 'localhost') ?>" required>
            <div class="hint">XAMPP: localhost. InfinityFree: the MySQL hostname from your control panel (e.g. sql123.infinityfree.com).</div></div>
          <div class="field"><label>DB name</label><input name="db_name" value="<?= e($_POST['db_name'] ?? $existingConfig['db_name'] ?? 'healwell_clinic') ?>" required></div>
          <div class="field"><label>DB username</label><input name="db_user" value="<?= e($_POST['db_user'] ?? $existingConfig['db_user'] ?? 'root') ?>" required></div>
          <div class="field"><label>DB password</label><input type="password" name="db_pass" value="">
            <div class="hint">XAMPP default is empty. This is stored only in config/config.php on your server.</div></div>
        </div>
      </fieldset>
      <fieldset>
        <legend>First admin account (you choose the password)</legend>
        <div class="form-grid">
          <div class="field"><label>Your name</label><input name="admin_name" value="<?= e($_POST['admin_name'] ?? '') ?>" required></div>
          <div class="field"><label>Email (login)</label><input type="email" name="admin_email" value="<?= e($_POST['admin_email'] ?? '') ?>" required></div>
          <div class="field"><label>Password (min 8 characters)</label><input type="password" name="admin_password" required minlength="8"></div>
          <div class="field"><label>Confirm password</label><input type="password" name="admin_password_confirm" required minlength="8"></div>
        </div>
      </fieldset>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px">Install HEALWELL</button>
      <p class="login-foot">Free hosting (InfinityFree) is for demo/testing with fictional data only.<br>
      Real patient records need secure paid hosting with HTTPS and backups.</p>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
