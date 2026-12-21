<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('settings.manage');
$cid = clinic_id();
$errors = [];
$keys = ['clinic_name', 'clinic_address', 'clinic_phone', 'clinic_mobile', 'clinic_email', 'clinic_website',
    'consultation_fee', 'currency', 'open_time', 'close_time', 'default_duration_min', 'tax_percent',
    'invoice_footer', 'invoice_prefix', 'receipt_prefix', 'patient_prefix'];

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
$closed = array_filter(explode(',', setting('closed_days', '6')), 'strlen');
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
        <div class="field"><label>Clinic name *</label><input name="clinic_name" required value="<?= e(setting('clinic_name')) ?>"></div>
        <div class="field"><label>Address</label><input name="clinic_address" value="<?= e(setting('clinic_address')) ?>"></div>
        <div class="field"><label>Landline</label><input name="clinic_phone" value="<?= e(setting('clinic_phone')) ?>"></div>
        <div class="field"><label>Mobile / WhatsApp</label><input name="clinic_mobile" value="<?= e(setting('clinic_mobile')) ?>"></div>
        <div class="field"><label>Email</label><input type="email" name="clinic_email" value="<?= e(setting('clinic_email')) ?>"></div>
        <div class="field"><label>Website</label><input name="clinic_website" value="<?= e(setting('clinic_website')) ?>"></div>
      </div>
    </fieldset>
    <fieldset><legend>Operations</legend>
      <div class="form-grid">
        <div class="field"><label>Opening time</label><input type="time" name="open_time" value="<?= e(substr(setting('open_time', '08:00'), 0, 5)) ?>"></div>
        <div class="field"><label>Closing time</label><input type="time" name="close_time" value="<?= e(substr(setting('close_time', '20:00'), 0, 5)) ?>"></div>
        <div class="field"><label>Default appointment duration (min)</label>
          <input type="number" name="default_duration_min" min="5" max="240" value="<?= e(setting('default_duration_min', '30')) ?>"></div>
        <div class="field"><label>Consultation fee (NPR)</label>
          <input type="number" name="consultation_fee" min="0" step="0.01" value="<?= e(setting('consultation_fee', '600')) ?>">
          <div class="hint">Also set the Initial Consultation price in Services &amp; Prices.</div></div>
        <div class="field"><label>Default tax %</label>
          <input type="number" name="tax_percent" min="0" max="100" step="0.01" value="<?= e(setting('tax_percent', '0')) ?>"></div>
        <div class="field"><label>Currency</label><input name="currency" value="<?= e(setting('currency', 'NPR')) ?>"></div>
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
        <div class="field"><label>Invoice prefix</label><input name="invoice_prefix" value="<?= e(setting('invoice_prefix', 'HW-INV-')) ?>"></div>
        <div class="field"><label>Receipt prefix</label><input name="receipt_prefix" value="<?= e(setting('receipt_prefix', 'HW-RCT-')) ?>"></div>
        <div class="field"><label>Patient ID prefix</label><input name="patient_prefix" value="<?= e(setting('patient_prefix', 'HW-P-')) ?>"></div>
      </div>
      <div class="field"><label>Invoice footer</label><textarea name="invoice_footer" rows="2"><?= e(setting('invoice_footer')) ?></textarea></div>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save settings</button></div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
