<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('physio.view');

$cid = clinic_id();
$user = current_user();
if (!db_table_exists('physio_assessments')) {
    http_response_code(503);
    exit('Physio tables are not installed yet. Import database/migration-2026-12-21.sql first (backup before).');
}
$id = (int)($_GET['id'] ?? 0);
$assessment = q_one(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, p.phone, p.dob, p.gender, d.full_name AS doctor_name
     FROM physio_assessments a JOIN patients p ON p.id = a.patient_id
     LEFT JOIN doctors d ON d.id = a.doctor_id
     WHERE a.id = ? AND a.clinic_id = ?",
    [$id, $cid]
);
if (!$assessment) { http_response_code(404); exit('Assessment not found.'); }
if ($user['role'] === 'doctor' && (int)$assessment['doctor_id'] !== (my_doctor_id() ?? 0)) {
    http_response_code(403); exit('Access denied: not your assessment.');
}
$sessions = q_all(
    'SELECT * FROM physio_sessions WHERE clinic_id = ? AND assessment_id = ? ORDER BY session_date, id',
    [$cid, $id]
);
$initialPain = $assessment['pain_scale'] !== null ? (int)$assessment['pain_scale'] : null;
$latestPain = null;
foreach ($sessions as $s) {
    if ($s['pain_after'] !== null) { $latestPain = (int)$s['pain_after']; }
}
$age = age_from_dob($assessment['dob']);
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Recovery Summary · <?= e($assessment['patient_name']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body style="padding:26px">
<div class="no-print" style="max-width:820px;margin:0 auto 16px;display:flex;gap:10px">
  <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save PDF</button>
  <a class="btn btn-ghost" href="<?= e(url('modules/physio/view.php?id=' . $id)) ?>">Back to assessment</a>
</div>
<div class="invoice-sheet">
  <div class="invoice-head">
    <div style="display:flex;gap:12px;align-items:center">
      <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="HealWell logo" width="46" height="46">
      <div>
        <h2><?= e(setting('clinic_name', 'HealWell Physiotherapy')) ?></h2>
        <div><?= e(setting('clinic_address')) ?></div>
        <div><?= e(setting('clinic_phone')) ?> · <?= e(setting('clinic_mobile')) ?></div>
      </div>
    </div>
    <div style="text-align:right"><h2>RECOVERY SUMMARY</h2>
      <div><?= e(fmt_date(date('Y-m-d'))) ?></div></div>
  </div>

  <dl class="dl">
    <div><dt>Patient</dt><dd><?= e($assessment['patient_name']) ?> (<?= e($assessment['patient_code']) ?>)<?= $age !== null ? ' · ' . $age . ' yrs' : '' ?> · <?= e($assessment['phone']) ?></dd></div>
    <div><dt>Physiotherapist</dt><dd><?= e($assessment['doctor_name'] ?: '—') ?></dd></div>
    <div><dt>Assessment date</dt><dd><?= e(fmt_date($assessment['assessment_date'])) ?> · Status: <?= e(ucfirst($assessment['status'])) ?></dd></div>
    <div><dt>Chief complaint</dt><dd><?= e($assessment['chief_complaint']) ?></dd></div>
    <div><dt>Diagnosis</dt><dd><?= e($assessment['diagnosis'] ?: '—') ?></dd></div>
    <div><dt>Pain progress</dt><dd><strong><?= $initialPain !== null ? $initialPain . '/10' : '—' ?> → <?= $latestPain !== null ? $latestPain . '/10' : '—' ?></strong>
      (<?= e($assessment['pain_location'] ?: 'location not recorded') ?>)</dd></div>
    <div><dt>Goals</dt><dd><?= nl2br(e($assessment['goals'] ?: '—')) ?></dd></div>
    <div><dt>Treatment plan</dt><dd><?= nl2br(e($assessment['treatment_plan'] ?: '—')) ?></dd></div>
    <div><dt>Home exercise</dt><dd><?= nl2br(e($assessment['home_exercise'] ?: '—')) ?></dd></div>
    <div><dt>Next review</dt><dd><?= e(fmt_date($assessment['review_date'])) ?></dd></div>
  </dl>

  <h2 class="mt">Session progress (<?= count($sessions) ?> session(s))</h2>
  <?php if (!$sessions): ?><p class="muted">No sessions recorded yet.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date</th><th>Pain before → after</th><th>Therapy / progress</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s): ?>
      <tr><td class="nowrap"><?= e(fmt_date($s['session_date'])) ?></td>
        <td class="nowrap"><?= $s['pain_before'] !== null ? (int)$s['pain_before'] : '—' ?> → <?= $s['pain_after'] !== null ? (int)$s['pain_after'] : '—' ?></td>
        <td><?= nl2br(e($s['therapy_performed'] ?: '—')) ?><?= $s['progress_notes'] ? '<br>' . nl2br(e($s['progress_notes'])) : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>

  <p class="mt muted">This summary is for the patient’s records. Continue home exercises as advised and contact the clinic if pain worsens.</p>
  <div class="signature"><div>Patient signature</div><div>Physiotherapist signature (HealWell)</div></div>
</div>
</body></html>
