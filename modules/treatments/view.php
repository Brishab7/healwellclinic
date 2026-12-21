<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('treatments.view');
$cid = clinic_id();
$user = current_user();
$id = (int)($_GET['id'] ?? 0);
$plan = q_one(
    "SELECT t.*, p.full_name AS patient_name, p.patient_code, p.phone, d.full_name AS doctor_name, s.name AS service_name
     FROM treatment_plans t JOIN patients p ON p.id=t.patient_id JOIN doctors d ON d.id=t.doctor_id
     LEFT JOIN services s ON s.id=t.service_id WHERE t.id=? AND t.clinic_id=?",
    [$id, $cid]
);
if (!$plan) { http_response_code(404); exit('Treatment plan not found.'); }
if ($user['role'] === 'doctor' && (int)$plan['doctor_id'] !== (my_doctor_id() ?? 0)) {
    http_response_code(403); exit('Access denied: not your treatment plan.');
}
$sessions = q_all(
    "SELECT s.*, d.full_name AS doctor_name FROM therapy_sessions s JOIN doctors d ON d.id=s.doctor_id
     WHERE s.clinic_id=? AND s.treatment_plan_id=? ORDER BY s.session_no, s.id",
    [$cid, $id]
);
$done = count(array_filter($sessions, function ($s) { return $s['status'] === 'completed'; }));
$missed = count(array_filter($sessions, function ($s) { return $s['status'] === 'missed'; }));
$planned = (int)$plan['planned_sessions'];
$remaining = max(0, $planned - $done);
$pct = $planned > 0 ? min(100, round($done / $planned * 100)) : 0;
// Package money view (if this patient bought sessions): invoiced package items vs payments — informational only.
$package = q_one(
    "SELECT COALESCE(SUM(ii.line_total),0) AS package_value, COALESCE(SUM(ii.sessions_included * ii.quantity),0) AS sessions_bought
     FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id
     WHERE ii.clinic_id=? AND i.patient_id=? AND i.status<>'cancelled' AND ii.sessions_included > 1",
    [$cid, $plan['patient_id']]
);

$pageTitle = 'Treatment plan — ' . $plan['patient_name'];
$pageSubtitle = $plan['main_complaint'] . ' · ' . $plan['patient_code'];
$activeNav = 'treatments';
$pageActions = '<a class="btn btn-ghost" href="' . e(url('modules/treatments/form.php?id=' . $id)) . '">Edit plan</a>'
    . '<a class="btn btn-primary" href="' . e(url('modules/sessions/form.php?plan_id=' . $id)) . '">+ Record session</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Planned sessions</div><div class="stat-value"><?= $planned ?></div></div>
  <div class="stat-card green"><div class="stat-label">Completed</div><div class="stat-value"><?= $done ?></div></div>
  <div class="stat-card amber"><div class="stat-label">Remaining</div><div class="stat-value"><?= $remaining ?></div>
    <div class="stat-sub"><?= $missed ?> missed</div></div>
  <div class="stat-card blue"><div class="stat-label">Progress</div><div class="stat-value"><?= $pct ?>%</div>
    <div class="progress"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div></div>
  <?php if ($package && (float)$package['package_value'] > 0): ?>
  <div class="stat-card"><div class="stat-label">Package value bought</div>
    <div class="stat-value" style="font-size:20px"><?= e(money($package['package_value'])) ?></div>
    <div class="stat-sub"><?= (int)$package['sessions_bought'] ?> sessions in packages (billing tab shows paid/due)</div></div>
  <?php endif; ?>
</div>

<div class="card"><h2>Plan details</h2>
  <dl class="dl">
    <div><dt>Patient</dt><dd><a href="<?= e(url('modules/patients/view.php?id=' . $plan['patient_id'])) ?>"><?= e($plan['patient_name']) ?></a> · <?= e($plan['phone']) ?></dd></div>
    <div><dt>Physiotherapist</dt><dd><?= e($plan['doctor_name']) ?></dd></div>
    <div><dt>Service</dt><dd><?= e($plan['service_name'] ?: '—') ?></dd></div>
    <div><dt>Status</dt><dd><?= status_badge($plan['status']) ?></dd></div>
    <div><dt>Main complaint</dt><dd><?= e($plan['main_complaint']) ?></dd></div>
    <div><dt>Diagnosis</dt><dd><?= e($plan['diagnosis'] ?: '—') ?></dd></div>
    <div><dt>Affected area</dt><dd><?= e($plan['affected_area'] ?: '—') ?></dd></div>
    <div><dt>Frequency</dt><dd><?= e($plan['frequency'] ?: '—') ?></dd></div>
    <div><dt>Start</dt><dd><?= e(fmt_date($plan['start_date'])) ?></dd></div>
    <div><dt>Expected completion</dt><dd><?= e(fmt_date($plan['expected_end_date'])) ?></dd></div>
    <div><dt>Initial assessment</dt><dd><?= nl2br(e($plan['initial_assessment'] ?: '—')) ?></dd></div>
    <div><dt>Objectives</dt><dd><?= nl2br(e($plan['objectives'] ?: '—')) ?></dd></div>
    <div><dt>Recommended therapy</dt><dd><?= nl2br(e($plan['recommended_therapy'] ?: '—')) ?></dd></div>
  </dl>
</div>

<div class="card">
  <div class="card-head"><h2>Therapy sessions</h2>
    <a class="btn btn-sm btn-primary" href="<?= e(url('modules/sessions/form.php?plan_id=' . $id)) ?>">+ Record session</a></div>
  <?php if (!$sessions): ?><p class="muted">No sessions recorded yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>#</th><th>Date</th><th>Therapy performed</th><th>Condition before → after</th><th>Response</th><th>Home exercise</th><th>Next visit</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s): ?>
      <tr>
        <td><?= (int)$s['session_no'] ?></td>
        <td class="nowrap"><?= e(fmt_date($s['session_date'])) ?><?= $s['duration_min'] ? '<br><span class="muted small">' . (int)$s['duration_min'] . ' min</span>' : '' ?></td>
        <td><?= nl2br(e($s['therapy_performed'] ?: '—')) ?><?= $s['treatment_notes'] ? '<br><span class="muted small">' . nl2br(e($s['treatment_notes'])) . '</span>' : '' ?></td>
        <td><?= e($s['condition_before'] ?: '—') ?> → <?= e($s['condition_after'] ?: '—') ?>
          <?php if (isset($s['pain_before']) && ($s['pain_before'] !== null || $s['pain_after'] !== null)): ?>
            <br><span class="muted small">Pain <?= $s['pain_before'] !== null ? (int)$s['pain_before'] : '—' ?> → <?= $s['pain_after'] !== null ? (int)$s['pain_after'] : '—' ?>/10</span>
          <?php endif; ?></td>
        <td><?= e($s['patient_response'] ?: '—') ?></td>
        <td><?= nl2br(e($s['home_exercise'] ?: '—')) ?></td>
        <td class="nowrap"><?= e(fmt_date($s['next_appointment_date'])) ?></td>
        <td><?= status_badge($s['status']) ?></td>
        <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/sessions/form.php?id=' . $s['id'])) ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
