<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('doctors.manage');
$cid = clinic_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$doctor = $id ? q_one('SELECT * FROM doctors WHERE id=? AND clinic_id=?', [$id, $cid]) : null;
if ($id && !$doctor) { http_response_code(404); exit('Doctor not found.'); }
$errors = [];
$values = $doctor ?? ['working_days' => '0,1,2,3,4,5', 'start_time' => '08:00', 'end_time' => '20:00', 'is_active' => 1];
// Include the currently linked login even if deactivated, so saving never silently unlinks it.
$doctorUsers = q_all(
    "SELECT id, name, email, is_active FROM users
     WHERE clinic_id=? AND role='doctor' AND (is_active=1 OR id=?) ORDER BY name",
    [$cid, (int)($doctor['user_id'] ?? 0)]
);
$dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $name = input('full_name');
    if ($name === '') { $errors[] = 'Doctor name is required.'; }
    $rawDays = $_POST['working_days'] ?? [];
    $days = array_values(array_intersect(array_map('strval', is_array($rawDays) ? $rawDays : []), ['0', '1', '2', '3', '4', '5', '6']));
    if (!$days) { $errors[] = 'Select at least one working day.'; }
    $start = input('start_time', '08:00');
    $end = input('end_time', '20:00');
    if (valid_time($start)) { $start = substr($start, 0, 5); }
    if (valid_time($end)) { $end = substr($end, 0, 5); }
    if (!valid_time($start) || !valid_time($end) || $end <= $start) { $errors[] = 'Working hours are invalid.'; }
    foreach ([['Doctor name', $name, 190], ['Qualification', input('qualification'), 190],
              ['Specialization', input('specialization'), 190], ['Registration no.', input('registration_no'), 120],
              ['Phone', input('phone'), 60], ['Email', input('email'), 190]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    $userId = (int)($_POST['user_id'] ?? 0) ?: null;
    if ($userId && !q_one("SELECT id FROM users WHERE id=? AND clinic_id=? AND role='doctor'", [$userId, $cid])) {
        $errors[] = 'Linked login must be a doctor-role user.';
        $userId = null;
    }
    if ($userId) {
        $linkedElsewhere = q_one('SELECT id, full_name FROM doctors WHERE clinic_id=? AND user_id=? AND id<>?', [$cid, $userId, $id]);
        if ($linkedElsewhere) {
            $errors[] = 'That login is already linked to ' . $linkedElsewhere['full_name']
                . '. One login can only be linked to one doctor record.';
        }
    }
    $email = input('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email or leave blank.'; }

    if (!$errors) {
      try {
        $data = [$userId, $name, input('qualification') ?: null, input('specialization') ?: null,
            input('registration_no') ?: null, input('phone') ?: null, $email ?: null,
            implode(',', $days), $start . ':00', $end . ':00', isset($_POST['is_active']) ? 1 : 0];
        if ($id) {
            q('UPDATE doctors SET user_id=?, full_name=?, qualification=?, specialization=?, registration_no=?, phone=?,
               email=?, working_days=?, start_time=?, end_time=?, is_active=? WHERE id=? AND clinic_id=?',
                array_merge($data, [$id, $cid]));
            log_activity('update', 'doctors', $id, 'Updated doctor ' . $name);
            flash('success', 'Doctor updated: ' . $name);
        } else {
            q('INSERT INTO doctors (clinic_id, user_id, full_name, qualification, specialization, registration_no, phone,
               email, working_days, start_time, end_time, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge([$cid], $data));
            $id = (int)db()->lastInsertId();
            log_activity('create', 'doctors', $id, 'Added doctor ' . $name);
            flash('success', 'Doctor added: ' . $name);
        }
        redirect('modules/doctors/');
      } catch (Throwable $ex) {
        $errors[] = 'Could not save doctor: ' . $ex->getMessage();
      }
    }
    $values['working_days'] = implode(',', $days);
    $values['is_active'] = isset($_POST['is_active']) ? 1 : 0;
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$selectedDays = array_filter(explode(',', (string)($values['working_days'] ?? '')), 'strlen');
$pageTitle = $id ? 'Edit doctor' : 'Add doctor';
$pageSubtitle = 'Link a doctor-role login so they see only their own patients and appointments';
$activeNav = 'doctors';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Full name *</label><input name="full_name" required value="<?= $v('full_name') ?>" placeholder="e.g. Binay Baral"></div>
      <div class="field"><label>Qualification</label><input name="qualification" value="<?= $v('qualification') ?>" placeholder="Bachelor in Physiotherapy"></div>
      <div class="field"><label>Specialization</label><input name="specialization" value="<?= $v('specialization') ?>" placeholder="Sports / Neuro / Orthopaedic rehabilitation"></div>
      <div class="field"><label>Registration no.</label><input name="registration_no" value="<?= $v('registration_no') ?>"></div>
      <div class="field"><label>Phone</label><input name="phone" value="<?= $v('phone') ?>"></div>
      <div class="field"><label>Email</label><input type="email" name="email" value="<?= $v('email') ?>"></div>
      <div class="field"><label>Linked login user (doctor role)</label>
        <select name="user_id"><option value="0">— No login —</option>
          <?php foreach ($doctorUsers as $u): ?>
            <option value="<?= (int)$u['id'] ?>" <?= (int)($values['user_id'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?> (<?= e($u['email']) ?>)<?= empty($u['is_active']) ? ' (inactive)' : '' ?></option>
          <?php endforeach; ?></select>
        <div class="hint">Create the login first in Users &amp; Roles with role “Doctor”.</div></div>
      <div class="field"><label>Start time</label><input type="time" name="start_time" value="<?= e(substr(is_scalar($values['start_time'] ?? null) ? (string)$values['start_time'] : '08:00', 0, 5)) ?>"></div>
      <div class="field"><label>End time</label><input type="time" name="end_time" value="<?= e(substr(is_scalar($values['end_time'] ?? null) ? (string)$values['end_time'] : '20:00', 0, 5)) ?>"></div>
    </div>
    <div class="field"><label>Working days</label>
      <div style="display:flex;gap:14px;flex-wrap:wrap">
        <?php foreach ($dayNames as $num => $label): ?>
          <label class="checkline"><input type="checkbox" name="working_days[]" value="<?= $num ?>" <?= in_array((string)$num, $selectedDays, true) ? 'checked' : '' ?>> <?= $label ?></label>
        <?php endforeach; ?>
      </div>
      <div class="hint">Clinic is closed Saturday by default (Settings). Appointments outside these days/hours are blocked.</div>
    </div>
    <label class="checkline mb"><input type="checkbox" name="is_active" value="1" <?= !empty($values['is_active']) ? 'checked' : '' ?>> Active (available for booking)</label>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save changes' : 'Add doctor' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('modules/doctors/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
