<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('portal.view');

// Patient portal (staff preview / readiness page).
// There is deliberately NO patient login yet: patient accounts need their own
// credential store, consent wording and HTTPS hosting before real records are
// exposed. This page lets staff preview exactly what a patient would see
// (own appointments, balance, home exercise) and track portal readiness per
// patient (not_invited / invited / active / disabled) without faking a login.
$cid = clinic_id();
$user = current_user();
$hasPortalStatus = db_column_exists('patients', 'portal_status');
$portalEnabled = setting('portal_enabled', '0') === '1';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('portal.manage')) { http_response_code(403); exit('Access denied.'); }
    if (!$hasPortalStatus) {
        flash('error', 'Portal status column is not installed yet. Import database/migration-2026-12-21-advanced.sql first.');
        redirect('modules/portal/');
    }
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $status = input('portal_status');
    if (!in_array($status, ['not_invited', 'invited', 'active', 'disabled'], true)) {
        flash('error', 'Invalid portal status.');
        redirect('modules/portal/');
    }
    $patient = q_one('SELECT id, full_name FROM patients WHERE id = ? AND clinic_id = ?', [$patientId, $cid]);
    if (!$patient) { http_response_code(404); exit('Patient not found.'); }
    q('UPDATE patients SET portal_status = ? WHERE id = ? AND clinic_id = ?', [$status, $patientId, $cid]);
    log_activity('update', 'portal', $patientId, 'Portal status for ' . $patient['full_name'] . ' -> ' . $status);
    log_communication($patientId, 'other', 'internal', 'Patient portal status: ' . $status,
        'Portal readiness updated by ' . $user['name'] . '. No patient login exists yet.');
    flash('success', 'Portal status updated for ' . $patient['full_name'] . ': ' . ucwords(str_replace('_', ' ', $status)));
    redirect('modules/portal/?patient_id=' . $patientId);
}

$previewId = (int)($_GET['patient_id'] ?? 0);
$preview = null;
$previewAppts = [];
$previewDue = 0.0;
$previewExercise = null;
if ($previewId > 0) {
    $preview = $user['role'] === 'doctor'
        ? patient_or_403($previewId)
        : q_one('SELECT * FROM patients WHERE id = ? AND clinic_id = ?', [$previewId, $cid]);
    if (!$preview) { http_response_code(404); exit('Patient not found.'); }
    $previewAppts = q_all(
        "SELECT a.appointment_date, a.start_time, a.status, a.type, d.full_name AS doctor_name
         FROM appointments a JOIN doctors d ON d.id = a.doctor_id
         WHERE a.clinic_id = ? AND a.patient_id = ? AND a.appointment_date >= CURDATE()
           AND a.status NOT IN ('cancelled','no_show','rescheduled')
         ORDER BY a.appointment_date, a.start_time LIMIT 5",
        [$cid, $previewId]
    );
    if (can('billing.view')) {
        $previewDue = (float)q_val(
            "SELECT COALESCE(SUM(total - paid_amount),0) FROM invoices
             WHERE clinic_id = ? AND patient_id = ? AND status IN ('unpaid','partially_paid')",
            [$cid, $previewId]
        );
    }
    if (db_table_exists('physio_assessments')) {
        $previewExercise = q_val(
            "SELECT home_exercise FROM physio_assessments
             WHERE clinic_id = ? AND patient_id = ? AND home_exercise IS NOT NULL AND home_exercise <> ''
             ORDER BY assessment_date DESC, id DESC LIMIT 1",
            [$cid, $previewId]
        );
    }
}
$patients = $user['role'] === 'doctor'
    ? q_all("SELECT DISTINCT p.id, p.full_name, p.patient_code FROM patients p
             WHERE p.clinic_id = ? AND p.is_archived = 0 AND (
               EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = p.id AND a.doctor_id = ?)
               OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id = p.id AND t.doctor_id = ?))
             ORDER BY p.full_name LIMIT 1000", [$cid, my_doctor_id() ?? 0, my_doctor_id() ?? 0])
    : q_all('SELECT id, full_name, patient_code' . ($hasPortalStatus ? ', portal_status' : '')
        . ' FROM patients WHERE clinic_id = ? AND is_archived = 0 ORDER BY full_name LIMIT 1000', [$cid]);
$portalCounts = [];
if ($hasPortalStatus) {
    foreach (q_all('SELECT portal_status, COUNT(*) c FROM patients WHERE clinic_id = ? AND is_archived = 0 GROUP BY portal_status', [$cid]) as $r) {
        $portalCounts[$r['portal_status']] = (int)$r['c'];
    }
}

$pageTitle = 'Patient Portal';
$pageSubtitle = 'Staff preview & readiness — patient login is not enabled yet (see note below)';
$activeNav = 'portal';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="alert alert-warning">
  <strong>Patient login is not live yet.</strong>
  Portal setting: <strong><?= $portalEnabled ? 'Enabled in Settings (preview only)' : 'Disabled in Settings' ?></strong>.
  Before patients sign in, the clinic needs secure HTTPS hosting, separate patient
  credentials (never staff passwords), consent wording and a password-reset flow.
  Use this page to preview the patient view and track who is ready to invite.
  Welcome note shown to patients later: “<?= e(setting('portal_welcome_note', 'Welcome to HealWell. Your appointments, balance and home exercises will appear here.')) ?>”
</div>

<?php if ($hasPortalStatus): ?>
<div class="stat-grid">
  <?php foreach (['not_invited' => 'Not invited', 'invited' => 'Invited', 'active' => 'Active', 'disabled' => 'Disabled'] as $k => $label): ?>
  <div class="stat-card"><div class="stat-label"><?= $label ?></div>
    <div class="stat-value"><?= (int)($portalCounts[$k] ?? 0) ?></div></div>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="alert alert-warning">Portal status tracking needs <code>database/migration-2026-12-21-advanced.sql</code> (backup first).</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <h2>Preview a patient view</h2>
    <form method="get" class="toolbar">
      <div class="field" style="flex:1;min-width:220px"><label>Patient</label>
        <select name="patient_id"><option value="0">Select patient…</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $previewId === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)<?= isset($p['portal_status']) ? ' · ' . e(ucwords(str_replace('_', ' ', $p['portal_status']))) : '' ?></option>
          <?php endforeach; ?></select></div>
      <button class="btn btn-primary" type="submit">Preview</button>
    </form>

    <?php if ($preview): ?>
    <h3 class="mt">What <?= e($preview['full_name']) ?> would see</h3>
    <dl class="dl">
      <div><dt>Patient ID</dt><dd><?= e($preview['patient_code']) ?></dd></div>
      <div><dt>Upcoming appointments</dt><dd>
        <?php if (!$previewAppts): ?>None booked.
        <?php else: foreach ($previewAppts as $a): ?>
          <?= e(fmt_date($a['appointment_date'])) ?> <?= e(fmt_time($a['start_time'])) ?> ·
          <?= e($a['type']) ?> with <?= e($a['doctor_name']) ?> (<?= e(ucwords(str_replace('_', ' ', $a['status']))) ?>)<br>
        <?php endforeach; endif; ?></dd></div>
      <?php if (can('billing.view')): ?>
      <div><dt>Balance due</dt><dd><?= e(money($previewDue)) ?></dd></div>
      <?php endif; ?>
      <div><dt>Home exercise</dt><dd><?= $previewExercise ? nl2br(e($previewExercise)) : 'Not recorded yet.' ?></dd></div>
      <div><dt>Clinic</dt><dd><?= e(setting('clinic_name', 'HealWell')) ?> · <?= e(setting('clinic_address')) ?> · <?= e(setting('clinic_phone')) ?></dd></div>
    </dl>
    <p class="muted small">Clinical notes, other patients and internal tasks are never part of the patient view.</p>
    <?php endif; ?>
  </div>

  <?php if (can('portal.manage') && $hasPortalStatus): ?>
  <div class="card">
    <h2>Portal readiness</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <div class="field"><label>Patient</label>
        <select name="patient_id" required><option value="0">Select patient…</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $previewId === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)</option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Status</label>
        <select name="portal_status">
          <option value="not_invited">Not invited</option>
          <option value="invited">Invited (ready when login launches)</option>
          <option value="active">Active</option>
          <option value="disabled">Disabled</option>
        </select>
        <div class="hint">Tracking only — this does not create a patient password or send an invite.</div></div>
      <button class="btn btn-primary" type="submit">Save status</button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
