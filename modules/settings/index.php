<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('settings.manage');
$cid = clinic_id();
$errors = [];
$keys = ['clinic_name', 'clinic_address', 'clinic_phone', 'clinic_mobile', 'clinic_email', 'clinic_website',
    'consultation_fee', 'currency', 'open_time', 'close_time', 'default_duration_min', 'tax_percent',
    'invoice_footer', 'clinic_pan', 'invoice_prefix', 'receipt_prefix', 'patient_prefix'];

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
$pageTitle = 'Clinic Settings';
$pageSubtitle = 'Clinic identity, working hours and invoice configuration · Admin only';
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
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save settings</button></div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
