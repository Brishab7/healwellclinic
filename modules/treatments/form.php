<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('treatments.manage');
$cid = clinic_id();
$user = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$plan = null;
if ($id) {
    $plan = q_one('SELECT * FROM treatment_plans WHERE id=? AND clinic_id=?', [$id, $cid]);
    if (!$plan) { http_response_code(404); exit('Treatment plan not found.'); }
    if ($user['role'] === 'doctor' && (int)$plan['doctor_id'] !== (my_doctor_id() ?? 0)) {
        http_response_code(403); exit('Access denied: not your treatment plan.');
    }
}
// Keep the plan's current patient/doctor/service selectable even if since archived/deactivated.
$patients = q_all(
    'SELECT id, full_name, patient_code, is_archived FROM patients
     WHERE clinic_id=? AND (is_archived=0 OR id=?) ORDER BY full_name LIMIT 1000',
    [$cid, (int)($plan['patient_id'] ?? ($_GET['patient_id'] ?? 0))]
);
$doctors = q_all(
    'SELECT id, full_name, is_active FROM doctors WHERE clinic_id=? AND (is_active=1 OR id=?) ORDER BY full_name',
    [$cid, (int)($plan['doctor_id'] ?? 0)]
);
$services = q_all(
    'SELECT id, name, is_active FROM services WHERE clinic_id=? AND (is_active=1 OR id=?) ORDER BY name',
    [$cid, (int)($plan['service_id'] ?? 0)]
);
$errors = [];
$values = $plan ?? [
    'patient_id' => (int)($_GET['patient_id'] ?? 0),
    'doctor_id' => $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : 0,
    'planned_sessions' => 10, 'start_date' => date('Y-m-d'), 'status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId = $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : (int)($_POST['doctor_id'] ?? 0);
    $complaint = input('main_complaint');
    $planned = (int)($_POST['planned_sessions'] ?? 0);
    $start = input('start_date');
    $expected = input('expected_end_date');
    $status = input('status', 'active');
    if ($patientId <= 0 || !q_one('SELECT id FROM patients WHERE id=? AND clinic_id=?', [$patientId, $cid])) { $errors[] = 'Select a valid patient.'; }
    if ($doctorId <= 0) { $errors[] = 'Select the assigned physiotherapist.'; }
    $doctorRow = $doctorId > 0 ? q_one('SELECT id, is_active, full_name FROM doctors WHERE id=? AND clinic_id=?', [$doctorId, $cid]) : null;
    if ($doctorId > 0 && !$doctorRow) { $errors[] = 'Selected physiotherapist was not found. Refresh and try again.'; }
    if ($doctorRow && !$doctorRow['is_active'] && !($id && (int)$plan['doctor_id'] === $doctorId)) {
        $errors[] = $doctorRow['full_name'] . ' is deactivated and cannot take new treatment plans.';
    }
    foreach ([['Main complaint', $complaint, 255], ['Diagnosis', input('diagnosis'), 255],
              ['Affected body area', input('affected_area'), 190], ['Frequency', input('frequency'), 80]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($complaint === '') { $errors[] = 'Main complaint is required.'; }
    if ($planned < 1 || $planned > 500) { $errors[] = 'Planned sessions must be between 1 and 500.'; }
    if (!valid_date($start)) { $errors[] = 'Enter a valid start date.'; }
    if ($expected !== '' && !valid_date($expected)) { $errors[] = 'Expected completion date is invalid.'; }
    if (!in_array($status, ['active', 'completed', 'paused', 'cancelled'], true)) { $errors[] = 'Invalid status.'; }
    $serviceId = (int)($_POST['service_id'] ?? 0) ?: null;
    if ($serviceId && !q_one('SELECT id FROM services WHERE id=? AND clinic_id=?', [$serviceId, $cid])) {
        $errors[] = 'Selected service was not found. Refresh and try again.';
    }
    // Reducing planned sessions to/below the completed count completes an active/paused plan.
    if ($id && in_array($status, ['active', 'paused'], true)) {
        $doneCount = (int)q_val("SELECT COUNT(*) FROM therapy_sessions WHERE clinic_id=? AND treatment_plan_id=? AND status='completed'", [$cid, $id]);
        if ($doneCount >= $planned && $planned >= 1) { $status = 'completed'; }
    }

    if (!$errors) {
      try {
        $data = [$patientId, $doctorId, $serviceId, $complaint, input('diagnosis') ?: null,
            input('affected_area') ?: null, input('initial_assessment') ?: null, input('objectives') ?: null,
            input('recommended_therapy') ?: null, $planned, input('frequency') ?: null,
            $start, $expected ?: null, $status];
        if ($id) {
            q('UPDATE treatment_plans SET patient_id=?, doctor_id=?, service_id=?, main_complaint=?, diagnosis=?,
               affected_area=?, initial_assessment=?, objectives=?, recommended_therapy=?, planned_sessions=?,
               frequency=?, start_date=?, expected_end_date=?, status=? WHERE id=? AND clinic_id=?',
                array_merge($data, [$id, $cid]));
            log_activity('update', 'treatments', $id, 'Treatment plan updated: ' . $complaint);
            flash('success', 'Treatment plan updated.');
        } else {
            q('INSERT INTO treatment_plans (clinic_id, patient_id, doctor_id, service_id, main_complaint, diagnosis,
               affected_area, initial_assessment, objectives, recommended_therapy, planned_sessions, frequency,
               start_date, expected_end_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge([$cid], $data, [$user['id']]));
            $id = (int)db()->lastInsertId();
            log_activity('create', 'treatments', $id, 'Treatment plan created: ' . $complaint . ' (' . $planned . ' sessions)');
            flash('success', 'Treatment plan created.');
        }
        redirect('modules/treatments/view.php?id=' . $id);
      } catch (Throwable $ex) {
        $errors[] = 'Could not save treatment plan: ' . $ex->getMessage();
      }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit treatment plan' : 'New treatment plan';
$pageSubtitle = 'Clinical plan — visible to admin and doctors only';
$activeNav = 'treatments';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Patient *</label>
        <select name="patient_id" required><option value="0">Select patient…</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($values['patient_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)<?= !empty($p['is_archived']) ? ' (archived)' : '' ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Assigned physiotherapist *</label>
        <?php if ($user['role'] === 'doctor'): ?>
          <input value="<?= e(q_val('SELECT full_name FROM doctors WHERE id=?', [my_doctor_id() ?? 0]) ?: 'Not linked — ask admin') ?>" disabled>
        <?php else: ?>
        <select name="doctor_id" required><option value="0">Select…</option>
          <?php foreach ($doctors as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= (int)($values['doctor_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['full_name']) ?><?= empty($d['is_active']) ? ' (inactive)' : '' ?></option>
          <?php endforeach; ?></select><?php endif; ?></div>
      <div class="field"><label>Related service</label>
        <select name="service_id"><option value="0">— None —</option>
          <?php foreach ($services as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)($values['service_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?><?= empty($s['is_active']) ? ' (inactive)' : '' ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Main complaint *</label><input name="main_complaint" required value="<?= $v('main_complaint') ?>" placeholder="e.g. Lower back pain since 2 months"></div>
      <div class="field"><label>Diagnosis</label><input name="diagnosis" value="<?= $v('diagnosis') ?>"></div>
      <div class="field"><label>Affected body area</label><input name="affected_area" value="<?= $v('affected_area') ?>"></div>
      <div class="field"><label>Planned sessions *</label><input type="number" name="planned_sessions" min="1" max="500" required value="<?= $v('planned_sessions') ?>"></div>
      <div class="field"><label>Frequency</label><input name="frequency" value="<?= $v('frequency') ?>" placeholder="e.g. 3× per week"></div>
      <div class="field"><label>Start date *</label><input type="date" name="start_date" required value="<?= $v('start_date') ?>"></div>
      <div class="field"><label>Expected completion</label><input type="date" name="expected_end_date" value="<?= $v('expected_end_date') ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <?php foreach (['active', 'completed', 'paused', 'cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= ($values['status'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?></select></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Initial assessment</label><textarea name="initial_assessment" rows="3"><?= $v('initial_assessment') ?></textarea></div>
      <div class="field"><label>Treatment objectives</label><textarea name="objectives" rows="3"><?= $v('objectives') ?></textarea></div>
      <div class="field"><label>Recommended therapy</label><textarea name="recommended_therapy" rows="3"><?= $v('recommended_therapy') ?></textarea></div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save plan' : 'Create plan' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('modules/treatments/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
