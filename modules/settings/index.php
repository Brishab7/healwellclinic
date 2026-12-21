<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('settings.manage');
$cid = clinic_id();
$errors = [];
$keys = ['clinic_name', 'clinic_address', 'clinic_phone', 'clinic_mobile', 'clinic_email', 'clinic_website',
    'consultation_fee', 'currency', 'open_time', 'close_time', 'default_duration_min', 'tax_percent',
    'invoice_footer', 'clinic_pan', 'invoice_prefix', 'receipt_prefix', 'patient_prefix',
    // 2026-12-21: billing configuration, rooms, theme/branding, consent text.
    'default_discount_percent', 'max_discount_percent', 'tax_label', 'default_payment_method',
    'clinic_rooms', 'brand_name', 'brand_tagline', 'brand_primary_color', 'brand_accent_color',
    'theme_default', 'consent_text',
    // 2026-12-21 advanced: policies + patient-portal note (departments/rooms/holidays are tables below).
    'cancellation_policy', 'late_policy', 'refund_policy', 'portal_welcome_note'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') !== '') {
    // Departments / rooms / holidays CRUD (tables from the advanced migration).
    verify_csrf();
    $action = input('action');
    $needTable = ['add_department' => 'clinic_departments', 'toggle_department' => 'clinic_departments',
        'add_room' => 'clinic_rooms', 'toggle_room' => 'clinic_rooms',
        'add_holiday' => 'clinic_holidays', 'delete_holiday' => 'clinic_holidays'][$action] ?? null;
    if ($needTable === null) {
        flash('error', 'Unknown settings action.');
        redirect('modules/settings/');
    }
    if (!db_table_exists($needTable)) {
        flash('error', 'That table is not installed yet. Import database/migration-2026-12-21-advanced.sql first (backup before).');
        redirect('modules/settings/');
    }
    if ($action === 'add_department') {
        $name = input('department_name');
        if ($name === '' || too_long('Department name', $name, 120)) {
            flash('error', 'Enter a department name (max 120 characters).');
        } elseif (q_one('SELECT id FROM clinic_departments WHERE clinic_id = ? AND name = ?', [$cid, $name])) {
            flash('error', 'That department already exists.');
        } else {
            q('INSERT INTO clinic_departments (clinic_id, name, description) VALUES (?, ?, ?)',
                [$cid, $name, input('department_description') ?: null]);
            log_activity('create', 'settings', (int)db()->lastInsertId(), 'Department added: ' . $name);
            flash('success', 'Department added: ' . $name);
        }
    } elseif ($action === 'toggle_department') {
        q('UPDATE clinic_departments SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?',
            [(int)($_POST['id'] ?? 0), $cid]);
        flash('success', 'Department visibility updated.');
    } elseif ($action === 'add_room') {
        $name = input('room_name');
        $deptId = (int)($_POST['department_id'] ?? 0);
        $capacity = max(1, min(100, (int)($_POST['capacity'] ?? 1)));
        if ($name === '' || too_long('Room name', $name, 80)) {
            flash('error', 'Enter a room name (max 80 characters).');
        } elseif ($deptId > 0 && !q_one('SELECT id FROM clinic_departments WHERE id = ? AND clinic_id = ?', [$deptId, $cid])) {
            flash('error', 'Selected department was not found.');
        } elseif (q_one('SELECT id FROM clinic_rooms WHERE clinic_id = ? AND name = ?', [$cid, $name])) {
            flash('error', 'That room already exists.');
        } else {
            q('INSERT INTO clinic_rooms (clinic_id, department_id, name, capacity) VALUES (?, ?, ?, ?)',
                [$cid, $deptId ?: null, $name, $capacity]);
            log_activity('create', 'settings', (int)db()->lastInsertId(), 'Room added: ' . $name);
            flash('success', 'Room added: ' . $name . ' (now used in appointment booking).');
        }
    } elseif ($action === 'toggle_room') {
        q('UPDATE clinic_rooms SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?',
            [(int)($_POST['id'] ?? 0), $cid]);
        flash('success', 'Room visibility updated.');
    } elseif ($action === 'add_holiday') {
        $date = input('holiday_date');
        $name = input('holiday_name');
        if (!valid_date($date) || $name === '' || too_long('Holiday name', $name, 120)) {
            flash('error', 'Enter a valid holiday date and name.');
        } else {
            q('INSERT INTO clinic_holidays (clinic_id, holiday_date, name, is_closed) VALUES (?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE name = VALUES(name), is_closed = VALUES(is_closed)',
                [$cid, $date, $name, !empty($_POST['is_closed']) ? 1 : 0]);
            log_activity('create', 'settings', null, 'Holiday saved: ' . $date . ' ' . $name);
            flash('success', 'Holiday saved: ' . fmt_date($date) . ' — ' . $name
                . (!empty($_POST['is_closed']) ? ' (clinic closed, bookings blocked)' : ' (note only)'));
        }
    } elseif ($action === 'delete_holiday') {
        q('DELETE FROM clinic_holidays WHERE id = ? AND clinic_id = ?', [(int)($_POST['id'] ?? 0), $cid]);
        log_activity('delete', 'settings', (int)($_POST['id'] ?? 0), 'Holiday removed');
        flash('success', 'Holiday removed.');
    }
    redirect('modules/settings/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $open = input('open_time');
    $close = input('close_time');
    if (!valid_time($open) || !valid_time($close) || $close <= $open) { $errors[] = 'Clinic opening/closing times are invalid.'; }
    if (input('clinic_name') === '') { $errors[] = 'Clinic name is required.'; }
    $email = input('clinic_email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Clinic email is invalid.'; }
    $rawClosed = $_POST['closed_days'] ?? [];
    $closedDays = array_values(array_intersect(array_map('strval', is_array($rawClosed) ? $rawClosed : []), ['0', '1', '2', '3', '4', '5', '6']));
    foreach ([['Clinic name', input('clinic_name'), 190], ['Address', input('clinic_address'), 255],
              ['Landline', input('clinic_phone'), 60], ['Mobile', input('clinic_mobile'), 60],
              ['Email', $email, 190], ['Website', input('clinic_website'), 190],
              ['Currency', input('currency'), 10]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if (count($closedDays) >= 7) { $errors[] = 'Clinic cannot be closed every day.'; }
    // Numeric/prefix settings are used by money(), appointments and ID generation:
    // an empty or over-long value saved here breaks those modules later.
    $fee = input('consultation_fee');
    if (!is_numeric($fee) || (float)$fee < 0 || (float)$fee > 9999999999.99) { $errors[] = 'Consultation fee must be a number (0 or more).'; }
    $tax = input('tax_percent');
    if (!is_numeric($tax) || (float)$tax < 0 || (float)$tax > 100) { $errors[] = 'Default tax % must be between 0 and 100.'; }
    $duration = input('default_duration_min');
    if (!ctype_digit($duration) || (int)$duration < 5 || (int)$duration > 240) { $errors[] = 'Default appointment duration must be 5–240 minutes.'; }
    if (input('currency') === '') { $errors[] = 'Currency cannot be empty (e.g. NPR).'; }
    foreach ([['Invoice prefix', input('invoice_prefix')], ['Receipt prefix', input('receipt_prefix')],
              ['Patient ID prefix', input('patient_prefix')]] as [$label, $val]) {
        if ($val === '' || mb_strlen($val) > 20 || !preg_match('/^[A-Za-z0-9\-]+$/', $val)) {
            $errors[] = $label . ' must be 1–20 characters: letters, numbers and hyphens only.';
        }
    }
    // Billing / branding validation (values feed money, invoice and header CSS).
    foreach ([['Default discount %', 'default_discount_percent'], ['Max discount %', 'max_discount_percent']] as [$label, $key]) {
        $val = input($key);
        if (!is_numeric($val) || (float)$val < 0 || (float)$val > 100) {
            $errors[] = $label . ' must be between 0 and 100.';
        }
    }
    if (is_numeric(input('default_discount_percent')) && is_numeric(input('max_discount_percent'))
        && (float)input('default_discount_percent') > (float)input('max_discount_percent')) {
        $errors[] = 'Default discount % cannot be more than max discount %.';
    }
    if (!isset(payment_methods()[input('default_payment_method', 'cash')])) {
        $errors[] = 'Invalid default payment method.';
    }
    foreach ([['Brand primary colour', 'brand_primary_color'], ['Brand accent colour', 'brand_accent_color']] as [$label, $key]) {
        $val = input($key);
        if ($val !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $val)) {
            $errors[] = $label . ' must be a hex colour like #0b4f7c (or blank for default).';
        }
    }
    if (!in_array(input('theme_default', 'light'), ['light', 'dark'], true)) {
        $errors[] = 'Default theme must be light or dark.';
    }
    foreach ([['Tax label', input('tax_label'), 40], ['Clinic rooms', input('clinic_rooms'), 500],
              ['Brand name', input('brand_name'), 60], ['Brand tagline', input('brand_tagline'), 80]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if (!$errors) {
      try {
        db()->beginTransaction();
        foreach ($keys as $key) {
            q('INSERT INTO settings (clinic_id, setting_key, setting_value) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
                [$cid, $key, input($key)]);
        }
        q('INSERT INTO settings (clinic_id, setting_key, setting_value) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$cid, 'closed_days', implode(',', $closedDays)]);
        q('INSERT INTO settings (clinic_id, setting_key, setting_value) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$cid, 'tax_enabled', !empty($_POST['tax_enabled']) ? '1' : '0']);
        q('INSERT INTO settings (clinic_id, setting_key, setting_value) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$cid, 'portal_enabled', !empty($_POST['portal_enabled']) ? '1' : '0']);
        // Keep the Initial Consultation service price in sync with the fee setting.
        q("UPDATE services SET price=? WHERE clinic_id=? AND name='Initial Consultation'",
            [(float)input('consultation_fee'), $cid]);
        q('UPDATE clinics SET name=?, address=?, phone=?, mobile=?, email=?, website=? WHERE id=?',
            [input('clinic_name'), input('clinic_address'), input('clinic_phone'), input('clinic_mobile'),
             $email, input('clinic_website'), $cid]);
        db()->commit();
        log_activity('update', 'settings', null, 'Clinic settings updated');
        flash('success', 'Settings saved.');
        redirect('modules/settings/');
      } catch (Throwable $ex) {
        if (db()->inTransaction()) { db()->rollBack(); }
        $errors[] = 'Could not save settings: ' . $ex->getMessage();
      }
    }
}

$dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
// On a validation error, show what was typed instead of silently reverting to saved values.
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$closed = $isPost
    ? array_values(array_intersect(array_map('strval', is_array($_POST['closed_days'] ?? null) ? $_POST['closed_days'] : []), ['0','1','2','3','4','5','6']))
    : array_filter(explode(',', setting('closed_days', '6')), 'strlen');
$sv = function (string $key, string $default = '') use ($isPost) {
    return $isPost ? input($key) : setting($key, $default);
};
$departments = db_table_exists('clinic_departments')
    ? q_all('SELECT * FROM clinic_departments WHERE clinic_id = ? ORDER BY name', [$cid]) : [];
$roomsList = db_table_exists('clinic_rooms')
    ? q_all('SELECT r.*, d.name AS department_name FROM clinic_rooms r
             LEFT JOIN clinic_departments d ON d.id = r.department_id
             WHERE r.clinic_id = ? ORDER BY r.name', [$cid]) : [];
$holidays = db_table_exists('clinic_holidays')
    ? q_all('SELECT * FROM clinic_holidays WHERE clinic_id = ? ORDER BY holiday_date', [$cid]) : [];
$opsInstalled = db_table_exists('clinic_departments') && db_table_exists('clinic_rooms') && db_table_exists('clinic_holidays');
$pageTitle = 'Clinic Settings';
$pageSubtitle = 'Clinic identity, hours, departments/rooms/holidays, policies and invoice configuration · Admin only';
$activeNav = 'settings';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <div class="card">
    <fieldset><legend>Clinic information</legend>
      <div class="form-grid">
        <div class="field"><label>Clinic name *</label><input name="clinic_name" required value="<?= e($sv('clinic_name')) ?>"></div>
        <div class="field"><label>Address</label><input name="clinic_address" value="<?= e($sv('clinic_address')) ?>"></div>
        <div class="field"><label>Landline</label><input name="clinic_phone" value="<?= e($sv('clinic_phone')) ?>"></div>
        <div class="field"><label>Mobile / WhatsApp</label><input name="clinic_mobile" value="<?= e($sv('clinic_mobile')) ?>"></div>
        <div class="field"><label>Email</label><input type="email" name="clinic_email" value="<?= e($sv('clinic_email')) ?>"></div>
        <div class="field"><label>Website</label><input name="clinic_website" value="<?= e($sv('clinic_website')) ?>"></div>
        <div class="field"><label>PAN No. (letterhead / bill print)</label><input name="clinic_pan" value="<?= e($sv('clinic_pan')) ?>"><div class="hint">Printed on the HealWell letterhead bill. Set the correct PAN here.</div></div>
      </div>
    </fieldset>
    <fieldset><legend>Operations</legend>
      <div class="form-grid">
        <div class="field"><label>Opening time</label><input type="time" name="open_time" value="<?= e(substr($sv('open_time', '08:00'), 0, 5)) ?>"></div>
        <div class="field"><label>Closing time</label><input type="time" name="close_time" value="<?= e(substr($sv('close_time', '20:00'), 0, 5)) ?>"></div>
        <div class="field"><label>Default appointment duration (min)</label>
          <input type="number" name="default_duration_min" min="5" max="240" value="<?= e($sv('default_duration_min', '30')) ?>"></div>
        <div class="field"><label>Consultation fee (NPR)</label>
          <input type="number" name="consultation_fee" min="0" step="0.01" value="<?= e($sv('consultation_fee', '600')) ?>">
          <div class="hint">Saving also updates the Initial Consultation price in Services &amp; Prices.</div></div>
        <div class="field"><label>Default tax %</label>
          <input type="number" name="tax_percent" min="0" max="100" step="0.01" value="<?= e($sv('tax_percent', '0')) ?>"></div>
        <div class="field"><label>Clinic rooms (comma separated)</label>
          <input name="clinic_rooms" value="<?= e($sv('clinic_rooms', 'Room 1, Room 2, Gym Area')) ?>">
          <div class="hint">Used in appointment booking; room double-booking is blocked automatically.</div></div>
        <div class="field"><label>Currency</label><input name="currency" value="<?= e($sv('currency', 'NPR')) ?>"></div>
      </div>
      <div class="field"><label>Closed days</label>
        <div style="display:flex;gap:14px;flex-wrap:wrap">
          <?php foreach ($dayNames as $num => $label): ?>
            <label class="checkline"><input type="checkbox" name="closed_days[]" value="<?= $num ?>" <?= in_array((string)$num, $closed, true) ? 'checked' : '' ?>> <?= $label ?></label>
          <?php endforeach; ?>
        </div>
        <div class="hint">HealWell: Sunday–Friday open, Saturday closed. Appointments on closed days are blocked.</div>
      </div>
    </fieldset>
    <fieldset><legend>Invoice numbering &amp; footer</legend>
      <div class="form-grid">
        <div class="field"><label>Invoice prefix</label><input name="invoice_prefix" value="<?= e($sv('invoice_prefix', 'HW-INV-')) ?>"></div>
        <div class="field"><label>Receipt prefix</label><input name="receipt_prefix" value="<?= e($sv('receipt_prefix', 'HW-RCT-')) ?>"></div>
        <div class="field"><label>Patient ID prefix</label><input name="patient_prefix" value="<?= e($sv('patient_prefix', 'HW-P-')) ?>"></div>
      </div>
      <div class="field"><label>Invoice footer</label><textarea name="invoice_footer" rows="2"><?= e($sv('invoice_footer')) ?></textarea></div>
    </fieldset>
    <fieldset><legend>Billing — discount, tax &amp; payment methods</legend>
      <div class="form-grid">
        <div class="field"><label>Default discount % (new invoices)</label>
          <input type="number" name="default_discount_percent" min="0" max="100" step="0.01" value="<?= e($sv('default_discount_percent', '0')) ?>"></div>
        <div class="field"><label>Max discount % (non-admin limit)</label>
          <input type="number" name="max_discount_percent" min="0" max="100" step="0.01" value="<?= e($sv('max_discount_percent', '100')) ?>">
          <div class="hint">Receptionist/accountant cannot exceed this; admin can override.</div></div>
        <div class="field"><label>Tax label</label>
          <input name="tax_label" value="<?= e($sv('tax_label', 'Tax')) ?>" placeholder="Tax / VAT">
          <div class="hint">Shown on invoices, bills and reports.</div></div>
        <div class="field"><label>Default payment method</label>
          <select name="default_payment_method">
            <?php foreach (payment_methods() as $k => $label): ?>
              <option value="<?= $k ?>" <?= $sv('default_payment_method', 'cash') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?></select>
          <div class="hint">Cash, eSewa, Khalti, FonePay and bank are all recorded per payment.</div></div>
      </div>
      <label class="checkline mb"><input type="checkbox" name="tax_enabled" value="1"
        <?= ($isPost ? !empty($_POST['tax_enabled']) : setting('tax_enabled', '1') !== '0') ? 'checked' : '' ?>>
        Charge tax on invoices (uncheck to hide tax everywhere and force 0%)</label>
    </fieldset>
    <fieldset><legend>Theme &amp; branding</legend>
      <div class="form-grid">
        <div class="field"><label>Brand name (sidebar)</label><input name="brand_name" value="<?= e($sv('brand_name', 'HEALWELL')) ?>"></div>
        <div class="field"><label>Brand tagline</label><input name="brand_tagline" value="<?= e($sv('brand_tagline', 'Clinic Management')) ?>"></div>
        <div class="field"><label>Primary colour (hex, blank = default blue)</label>
          <input name="brand_primary_color" value="<?= e($sv('brand_primary_color')) ?>" placeholder="#0b4f7c" pattern="#[0-9a-fA-F]{6}"></div>
        <div class="field"><label>Accent colour (hex, blank = default teal)</label>
          <input name="brand_accent_color" value="<?= e($sv('brand_accent_color')) ?>" placeholder="#0e9594" pattern="#[0-9a-fA-F]{6}"></div>
        <div class="field"><label>Default theme (new browsers)</label>
          <select name="theme_default">
            <option value="light" <?= $sv('theme_default', 'light') === 'light' ? 'selected' : '' ?>>Light</option>
            <option value="dark" <?= $sv('theme_default', 'light') === 'dark' ? 'selected' : '' ?>>Dark</option>
          </select>
          <div class="hint">Each user can still toggle light/dark in the top bar; their choice is remembered.</div></div>
      </div>
    </fieldset>
    <fieldset><legend>Policies &amp; patient portal note</legend>
      <div class="form-grid">
        <div class="field"><label>Cancellation policy</label>
          <textarea name="cancellation_policy" rows="2" placeholder="e.g. Please cancel at least 4 hours before your appointment."><?= e($sv('cancellation_policy')) ?></textarea></div>
        <div class="field"><label>Late-arrival policy</label>
          <textarea name="late_policy" rows="2" placeholder="e.g. Arriving 15+ minutes late may shorten or reschedule your session."><?= e($sv('late_policy')) ?></textarea></div>
        <div class="field"><label>Refund policy</label>
          <textarea name="refund_policy" rows="2" placeholder="e.g. Unused package sessions are refundable within 30 days, admin approval required."><?= e($sv('refund_policy')) ?></textarea></div>
        <div class="field"><label>Patient portal welcome note</label>
          <textarea name="portal_welcome_note" rows="2"><?= e($sv('portal_welcome_note', 'Welcome to HealWell. Your appointments, balance and home exercises will appear here.')) ?></textarea></div>
      </div>
      <label class="checkline mb"><input type="checkbox" name="portal_enabled" value="1"
        <?= ($isPost ? !empty($_POST['portal_enabled']) : setting('portal_enabled', '0') === '1') ? 'checked' : '' ?>>
        Patient portal preview enabled (staff preview only — patient login is not live yet)</label>
    </fieldset>
    <fieldset><legend>Patient consent text</legend>
      <div class="field"><label>Default consent wording (printed on consent form)</label>
        <textarea name="consent_text" rows="3"><?= e($sv('consent_text', 'I consent to physiotherapy assessment and treatment at HealWell, and to my clinical records being stored securely by the clinic for my care.')) ?></textarea></div>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save settings</button></div>
  </div>
</form>

<div class="card">
  <h2>Departments, rooms &amp; holidays</h2>
  <?php if (!$opsInstalled): ?>
    <div class="alert alert-warning">These tables are not installed yet. Import
    <code>database/migration-2026-12-21-advanced.sql</code> (backup first), then reload.
    Until then, the comma-separated Clinic rooms setting above is used.</div>
  <?php else: ?>
  <div class="grid-2">
    <div>
      <h3>Departments</h3>
      <?php if ($departments): ?><ul class="list-rows">
        <?php foreach ($departments as $d): ?>
        <li><span><strong><?= e($d['name']) ?></strong> <?= $d['is_active'] ? '' : status_badge('inactive') ?>
          <?php if ($d['description']): ?><br><span class="muted small"><?= e($d['description']) ?></span><?php endif; ?></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_department">
            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $d['is_active'] ? 'Hide' : 'Show' ?></button></form></li>
        <?php endforeach; ?></ul><?php endif; ?>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><input type="hidden" name="action" value="add_department">
        <div class="field"><label>New department</label><input name="department_name" maxlength="120" placeholder="e.g. Physiotherapy / Sports Rehab"></div>
        <div class="field"><label>Description</label><input name="department_description" maxlength="255"></div>
        <button class="btn btn-primary" type="submit">Add department</button>
      </form>

      <h3 class="mt">Rooms</h3>
      <p class="muted small">Active rooms here replace the comma-separated list in booking and room-utilization reports.</p>
      <?php if ($roomsList): ?><ul class="list-rows">
        <?php foreach ($roomsList as $r): ?>
        <li><span><strong><?= e($r['name']) ?></strong> <?= $r['is_active'] ? '' : status_badge('inactive') ?><br>
          <span class="muted small"><?= e($r['department_name'] ?: 'No department') ?> · capacity <?= (int)$r['capacity'] ?></span></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_room">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $r['is_active'] ? 'Hide' : 'Show' ?></button></form></li>
        <?php endforeach; ?></ul><?php endif; ?>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><input type="hidden" name="action" value="add_room">
        <div class="form-grid">
          <div class="field"><label>New room</label><input name="room_name" maxlength="80" placeholder="e.g. Room 1 / Gym Area"></div>
          <div class="field"><label>Department</label>
            <select name="department_id"><option value="0">— None —</option>
              <?php foreach ($departments as $d): ?>
                <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Capacity</label><input type="number" name="capacity" min="1" max="100" value="1"></div>
        </div>
        <button class="btn btn-primary" type="submit">Add room</button>
      </form>
    </div>

    <div>
      <h3>Holidays</h3>
      <p class="muted small">Closed holidays block new bookings on that date (existing appointments stay untouched).</p>
      <?php if ($holidays): ?><ul class="list-rows">
        <?php foreach ($holidays as $h): ?>
        <li><span><strong><?= e(fmt_date($h['holiday_date'])) ?></strong> — <?= e($h['name']) ?>
          <?= $h['is_closed'] ? '<span class="badge badge-danger">Closed</span>' : '<span class="badge badge-muted">Note only</span>' ?></span>
          <form method="post" data-confirm="Remove this holiday?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_holiday">
            <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Remove</button></form></li>
        <?php endforeach; ?></ul><?php endif; ?>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><input type="hidden" name="action" value="add_holiday">
        <div class="form-grid">
          <div class="field"><label>Date</label><input type="date" name="holiday_date" required></div>
          <div class="field"><label>Name</label><input name="holiday_name" maxlength="120" placeholder="e.g. Dashain / Tihar / New Year"></div>
        </div>
        <label class="checkline mb"><input type="checkbox" name="is_closed" value="1" checked> Clinic closed (block bookings)</label>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save holiday</button></div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
