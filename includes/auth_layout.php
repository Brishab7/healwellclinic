<?php
// Shared split-screen shell for auth pages (login, set PIN, unlock screen):
// HealWell green brand panel on the left, the form panel on the right.
// On phones the brand panel collapses to a compact header above the form.

function auth_layout_start(string $title, string $heading, string $subheading): void
{
    $clinicName = 'HealWell Physiotherapy';
    $clinicAddress = 'Malepatan, Pokhara-05';
    $clinicPhone = '061-552233';
    try {
        $clinicName = setting('clinic_name', $clinicName) ?: $clinicName;
        $clinicAddress = setting('clinic_address', $clinicAddress) ?: $clinicAddress;
        $clinicPhone = setting('clinic_phone', $clinicPhone) ?: $clinicPhone;
    } catch (Throwable $ex) {
        // Pre-install / DB down: branding defaults above still render.
    }
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · HEALWELL Clinic Management</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<script>(function(){try{var t=localStorage.getItem('hw-theme');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
</head>
<body class="auth-page">
<div class="auth-split">
  <aside class="auth-brand">
    <div class="auth-brand-top">
      <img src="<?= e(url('assets/images/healwell-logo.svg')) ?>" alt="HealWell logo" width="72" height="72"
           onerror="this.onerror=null;this.src='<?= e(url('assets/images/logo.svg')) ?>'">
      <div>
        <strong>HEALWELL</strong>
        <span>Physiotherapy &amp; Sports Rehabilitation</span>
      </div>
    </div>
    <div class="auth-brand-mid">
      <h2>Clinic care,<br>beautifully organised.</h2>
      <p>Patients, appointments, treatment plans, billing and reports —
         one secure workspace for the whole clinic team.</p>
      <ul class="auth-brand-points">
        <li>Fast PIN sign-in at the front desk</li>
        <li>Screen locks itself when you step away</li>
        <li>Role-based access for every team member</li>
      </ul>
    </div>
    <div class="auth-brand-foot">
      <?= e($clinicName) ?><br>
      <?= e($clinicAddress) ?> · <?= e($clinicPhone) ?>
    </div>
  </aside>
  <main class="auth-panel">
    <div class="auth-card">
      <h1><?= e($heading) ?></h1>
      <p class="auth-sub"><?= e($subheading) ?></p>
    <?php
}

function auth_layout_end(): void
{
    ?>
      <p class="login-foot">Authorized clinic staff only. Patient records are confidential.</p>
    </div>
  </main>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}

/** On-screen PIN keypad. Buttons feed the form's [data-pin-input] field via app.js. */
function pin_keypad_html(): void
{
    ?>
    <div class="pin-keypad" role="group" aria-label="PIN keypad">
      <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $digit): ?>
        <button type="button" class="pin-key" data-pin-key="<?= $digit ?>"><?= $digit ?></button>
      <?php endforeach; ?>
      <button type="button" class="pin-key pin-key-soft" data-pin-key="clear" aria-label="Clear PIN">C</button>
      <button type="button" class="pin-key" data-pin-key="0">0</button>
      <button type="button" class="pin-key pin-key-soft" data-pin-key="back" aria-label="Delete last digit">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 5H9L2 12l7 7h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1z"/><path d="M12 9.5l5 5M17 9.5l-5 5"/></svg>
      </button>
    </div>
    <?php
}

/** Masked PIN entry field (also typeable / no-JS friendly). */
function pin_input_html(string $name, string $id, string $label, bool $autofocus = false): void
{
    ?>
    <div class="field pin-field">
      <label for="<?= e($id) ?>"><?= e($label) ?></label>
      <input id="<?= e($id) ?>" type="password" name="<?= e($name) ?>" data-pin-input
             inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6"
             autocomplete="off" placeholder="• • • •" <?= $autofocus ? 'autofocus' : '' ?>>
      <div class="hint">4 to 6 digits. Use the keypad or type.</div>
    </div>
    <?php
}
