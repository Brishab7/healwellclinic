<?php
// Shared layout: sidebar + topbar. Pages set $pageTitle, $pageSubtitle, $activeNav before including.
$user = current_user();
$pageTitle = $pageTitle ?? 'HEALWELL';
$pageSubtitle = $pageSubtitle ?? '';
$activeNav = $activeNav ?? '';

if (!function_exists('nav_icon')) {
function nav_icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'patients' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.2 3.4-5 6.5-5s5.7 1.8 6.5 5"/><path d="M16 5.5a3.5 3.5 0 0 1 0 5.8M18.5 15.3c1.6.7 2.7 2.2 3 4.2"/>',
        'appointments' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'doctors' => '<path d="M5 3v5a4 4 0 0 0 8 0V3"/><path d="M9 12v3a5 5 0 0 0 10 0v-1"/><circle cx="19" cy="11" r="2"/>',
        'treatments' => '<path d="M3 12h4l2.5-6 4 12L16 12h5"/>',
        'services' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'billing' => '<path d="M6 2h12v20l-2-1.5L14 22l-2-1.5L10 22l-2-1.5L6 22z"/><path d="M9 7h6M9 11h6"/>',
        'documents' => '<path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5"/>',
        'expenses' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
        'staff' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'reports' => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"/>',
        'users' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>',
        'backup' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'activity' => '<path d="M12 8v5l3 2"/><circle cx="12" cy="12" r="9"/>',
        'bell' => '<path d="M18 16v-5a6 6 0 1 0-12 0v5l-2 3h16z"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'physio' => '<circle cx="13" cy="4" r="2"/><path d="M13 8l-3 5 3 3v5M10 13l-3 2M13 16l4 2 1 4M9 9l4-1 3 3"/>',
        'inventory' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'attendance' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M9 16l2 2 4-4"/>',
        'queue' => '<path d="M4 6h16M4 12h16M4 18h10"/><circle cx="19" cy="18" r="2"/>',
        'exercises' => '<path d="M6.5 6.5v11M17.5 6.5v11M3 9v6M21 9v6M6.5 12h11"/>',
        'tasks' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 12l3 3 5-6"/>',
        'communications' => '<path d="M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5z"/>',
        'bi' => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
        'portal' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>',
        'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1.6"/>',
    ];
    $p = $paths[$name] ?? $paths['dashboard'];
    return '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
}

$navItems = [
    ['dashboard', 'Dashboard', 'modules/dashboard/', 'dashboard.view'],
    ['patients', 'Patients', 'modules/patients/', 'patients.view'],
    ['appointments', 'Appointments', 'modules/appointments/', 'appointments.view'],
    ['doctors', 'Doctors', 'modules/doctors/', 'doctors.view'],
    ['treatments', 'Treatment Plans', 'modules/treatments/', 'treatments.view'],
    ['physio', 'Physio Assessment', 'modules/physio/', 'physio.view'],
    ['queue', 'Patient Queue', 'modules/queue/', 'queue.view'],
    ['inventory', 'Equipment & Supplies', 'modules/inventory/', 'inventory.view'],
    ['exercises', 'Exercise Library', 'modules/exercises/', 'exercises.view'],
    ['tasks', 'Tasks & Announcements', 'modules/tasks/', 'tasks.view'],
    ['communications', 'Communication Log', 'modules/communications/', 'communications.view'],
    ['bi', 'Insights (BI)', 'modules/bi/', 'bi.view'],
    ['portal', 'Patient Portal', 'modules/portal/', 'portal.view'],
    ['attendance', 'Attendance & Leave', 'modules/attendance/', 'attendance.view'],
    ['services', 'Services & Prices', 'modules/services/', 'services.view'],
    ['billing', 'Billing & Payments', 'modules/billing/', 'billing.view'],
    ['documents', 'Documents', 'modules/documents/', 'documents.view'],
    ['expenses', 'Expenses', 'modules/expenses/', 'expenses.view'],
    ['staff', 'Staff', 'modules/staff/', 'staff.view'],
    ['reports', 'Reports', 'modules/reports/', 'reports.financial'],
    ['notifications', 'Notifications', 'modules/notifications/', 'notifications.view'],
    ['activity', 'Activity Log', 'modules/activity/', 'activity.view'],
    ['backup', 'Backup', 'modules/backups/', 'backup.manage'],
    ['users', 'Users & Roles', 'modules/users/', 'users.manage'],
    ['settings', 'Settings', 'modules/settings/', 'settings.manage'],
];
$clinicName = setting('clinic_name', 'HealWell Physiotherapy');
$notifCount = $user ? notifications_count() : 0;
// Branding/theme from Settings (validated hex only — never raw CSS from the DB).
$brandName = setting('brand_name', 'HEALWELL') ?: 'HEALWELL';
$brandTagline = setting('brand_tagline', 'Clinic Management') ?: 'Clinic Management';
$themeDefault = in_array(setting('theme_default', 'light'), ['light', 'dark'], true) ? setting('theme_default', 'light') : 'light';
$brandPrimary = preg_match('/^#[0-9a-fA-F]{6}$/', setting('brand_primary_color', '')) ? setting('brand_primary_color') : '';
$brandAccent = preg_match('/^#[0-9a-fA-F]{6}$/', setting('brand_accent_color', '')) ? setting('brand_accent_color') : '';
// PIN state for the lock button / reminder banner (hidden pre-migration).
$pinReady = $user ? pin_columns_exist() : false;
$hasPin = $pinReady && !empty($user['has_pin']);
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($themeDefault) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · HEALWELL Clinic Management</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<?php if ($brandPrimary || $brandAccent): ?><style>:root{<?= $brandPrimary ? '--blue:' . e($brandPrimary) . ';--blue-dark:' . e($brandPrimary) . ';' : '' ?><?= $brandAccent ? '--teal:' . e($brandAccent) . ';--teal-dark:' . e($brandAccent) . ';--sidebar-active:' . e($brandAccent) . ';' : '' ?>}</style><?php endif; ?>
<script>
(function(){try{var t=localStorage.getItem('hw-theme');if(t){document.documentElement.setAttribute('data-theme',t);}
if(localStorage.getItem('hw-sidebar')==='collapsed'){document.documentElement.classList.add('sidebar-collapsed');}}catch(e){}})();
</script>
</head>
<body<?= $hasPin ? ' data-pin-idle-lock="' . HW_PIN_IDLE_LOCK_SECONDS . '"' : '' ?>>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('modules/dashboard/')) ?>">
      <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="HealWell logo" width="38" height="38">
      <span class="brand-text"><strong><?= e($brandName) ?></strong><small><?= e($brandTagline) ?></small></span>
    </a>
    <nav class="sidebar-nav" aria-label="Main">
      <?php foreach ($navItems as [$key, $label, $path, $perm]): ?>
        <?php if (can($perm)): ?>
          <a href="<?= e(url($path)) ?>" class="nav-link<?= $activeNav === $key ? ' active' : '' ?>">
            <?= nav_icon($key === 'notifications' ? 'bell' : $key) ?>
            <span><?= e($label) ?></span>
            <?php if ($key === 'notifications' && $notifCount > 0): ?><span class="nav-badge"><?= (int)$notifCount ?></span><?php endif; ?>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="clinic-mini"><?= e($clinicName) ?><br><span><?= e(setting('clinic_address')) ?></span></div>
    </div>
  </aside>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <div class="main-wrap">
    <header class="topbar">
      <button class="icon-btn" id="sidebarToggle" aria-label="Toggle sidebar" type="button">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
      <form class="global-search" method="get" action="<?= e(url('modules/patients/')) ?>" role="search">
        <input type="search" name="q" placeholder="Search patient by name, phone or ID…" aria-label="Search patient">
      </form>
      <div class="topbar-actions">
        <a class="icon-btn has-badge" href="<?= e(url('modules/notifications/')) ?>" aria-label="Notifications">
          <?= nav_icon('bell') ?>
          <?php if ($notifCount > 0): ?><span class="dot-badge"><?= (int)$notifCount ?></span><?php endif; ?>
        </a>
        <?php if ($hasPin): ?>
        <form method="post" action="<?= e(url('auth/lock.php')) ?>" id="lockScreenForm" class="topbar-lock-form">
          <?= csrf_field() ?>
          <input type="hidden" name="reason" value="manual" id="lockReason">
          <button class="icon-btn" type="submit" aria-label="Lock screen" title="Lock screen (PIN to unlock)">
            <?= nav_icon('lock') ?>
          </button>
        </form>
        <?php endif; ?>
        <button class="icon-btn" id="themeToggle" aria-label="Toggle dark mode" type="button">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M20 13.5A8.5 8.5 0 1 1 10.5 4a7 7 0 0 0 9.5 9.5z"/></svg>
        </button>
        <div class="user-menu">
          <button class="user-chip" id="userMenuBtn" type="button" aria-haspopup="true">
            <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1))) ?></span>
            <span class="user-meta"><strong><?= e($user['name'] ?? '') ?></strong><small><?= e(role_label((string)($user['role'] ?? ''))) ?></small></span>
          </button>
          <div class="user-dropdown" id="userDropdown">
            <a href="<?= e(url('modules/settings/profile.php')) ?>">My profile &amp; password</a>
            <?php if ($pinReady): ?><a href="<?= e(url('modules/settings/profile.php#login-pin')) ?>"><?= $hasPin ? 'Change login PIN' : 'Set login PIN' ?></a><?php endif; ?>
            <?php if ($hasPin): ?>
            <form method="post" action="<?= e(url('auth/lock.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="reason" value="manual">
              <button type="submit" class="dropdown-btn">Lock screen</button>
            </form>
            <?php endif; ?>
            <?php if (can('settings.manage')): ?><a href="<?= e(url('modules/settings/')) ?>">Clinic settings</a><?php endif; ?>
            <form method="post" action="<?= e(url('auth/logout.php')) ?>">
              <?= csrf_field() ?>
              <button type="submit" class="dropdown-btn">Log out</button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main class="content">
      <div class="page-head">
        <div>
          <nav class="breadcrumbs"><a href="<?= e(url('modules/dashboard/')) ?>">Home</a> <span>/</span> <span><?= e($pageTitle) ?></span></nav>
          <h1><?= e($pageTitle) ?></h1>
          <?php if ($pageSubtitle): ?><p class="subtitle"><?= e($pageSubtitle) ?></p><?php endif; ?>
        </div>
        <div class="page-actions"><?= $pageActions ?? '' ?></div>
      </div>

      <?php foreach (take_flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
      <?php endforeach; ?>
      <?php if ($pinReady && !$hasPin): ?>
        <div class="pin-reminder" role="note">
          <span><strong>Set a login PIN</strong> for fast front-desk sign-in and automatic screen lock.</span>
          <a class="btn btn-sm btn-primary" href="<?= e(url('modules/settings/profile.php#login-pin')) ?>">Set PIN</a>
        </div>
      <?php endif; ?>
