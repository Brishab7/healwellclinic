<?php
// Printable patient consent form + discharge summary, with optional recording.
// Consent recording: patients.manage (reception/admin collect the signature).
// Discharge recording/viewing: patients.clinical (admin/doctor) — it contains diagnosis/outcome.
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.view');

$cid = clinic_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$type = input('type', 'consent');
if (!in_array($type, ['consent', 'discharge'], true)) { $type = 'consent'; }
$patient = patient_or_403($id);
if ($type === 'discharge' && !can('patients.clinical')) {
    http_response_code(403);
    exit('Access denied: discharge summaries are clinical (admin/doctor only).');
}
$hasConsents = db_table_exists('patient_consents');
$hasDischarges = db_table_exists('patient_discharges');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($type === 'consent') {
        if (!can('patients.manage')) { http_response_code(403); exit('Access denied.'); }
        if (!$hasConsents) { $errors[] = 'Consent table is not installed yet. Import database/migration-2026-12-21.sql first.'; }
        $consentType = input('consent_type', 'treatment');
        $status = input('status', 'given');
        $date = valid_date(input('consented_on')) ? input('consented_on') : date('Y-m-d');
        if (!in_array($consentType, ['treatment', 'data', 'photo', 'other'], true)) { $errors[] = 'Invalid consent type.'; }
        if (!in_array($status, ['given', 'withdrawn'], true)) { $errors[] = 'Invalid consent status.'; }
        if (($lenErr = too_long('Agreed by', input('agreed_by_name'), 190))
            || ($lenErr = too_long('Relationship', input('relationship'), 80))) {
            $errors[] = $lenErr;
        }
        if (!$errors) {
            q('INSERT INTO patient_consents (clinic_id, patient_id, consent_type, consent_text, agreed_by_name,
               relationship, status, consented_on, notes, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $id, $consentType, input('consent_text') ?: setting('consent_text'),
                 input('agreed_by_name') ?: $patient['full_name'], input('relationship') ?: 'Self',
                 $status, $date, input('notes') ?: null, current_user()['id']]);
            log_activity('consent_' . $status, 'patients', $id,
                'Consent ' . $status . ' (' . $consentType . ') for ' . $patient['full_name']);
            flash('success', 'Consent recorded for ' . $patient['full_name'] . '.');
            redirect('modules/patients/print.php?id=' . $id . '&type=consent');
        }
    } else {
        if (!can('patients.clinical')) { http_response_code(403); exit('Access denied.'); }
        if (!$hasDischarges) { $errors[] = 'Discharge table is not installed yet. Import database/migration-2026-12-21.sql first.'; }
        $date = valid_date(input('discharge_date')) ? input('discharge_date') : date('Y-m-d');
        $followUp = input('follow_up_date');
        $doctorId = (int)($_POST['doctor_id'] ?? 0);
        if ($followUp !== '' && !valid_date($followUp)) { $errors[] = 'Follow-up date is invalid.'; }
        if ($doctorId > 0 && !q_one('SELECT id FROM doctors WHERE id = ? AND clinic_id = ?', [$doctorId, $cid])) {
            $errors[] = 'Selected doctor was not found.';
        }
        if (($lenErr = too_long('Diagnosis', input('diagnosis'), 255))) { $errors[] = $lenErr; }
        if (!$errors) {
            q('INSERT INTO patient_discharges (clinic_id, patient_id, doctor_id, discharge_date, diagnosis,
               treatment_summary, outcome, home_advice, follow_up_date, recorded_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $id, $doctorId ?: null, $date, input('diagnosis') ?: null,
                 input('treatment_summary') ?: null, input('outcome') ?: null,
                 input('home_advice') ?: null, $followUp ?: null, current_user()['id']]);
            log_activity('discharge', 'patients', $id, 'Discharge summary recorded for ' . $patient['full_name']);
            flash('success', 'Discharge summary recorded for ' . $patient['full_name'] . '.');
            redirect('modules/patients/print.php?id=' . $id . '&type=discharge');
        }
    }
}

$latestConsent = $hasConsents
    ? q_one('SELECT * FROM patient_consents WHERE clinic_id = ? AND patient_id = ? ORDER BY consented_on DESC, id DESC LIMIT 1', [$cid, $id])
    : null;
$latestDischarge = $hasDischarges
    ? q_one("SELECT d.*, doc.full_name AS doctor_name FROM patient_discharges d
             LEFT JOIN doctors doc ON doc.id = d.doctor_id
             WHERE d.clinic_id = ? AND d.patient_id = ? ORDER BY d.discharge_date DESC, d.id DESC LIMIT 1", [$cid, $id])
    : null;
$doctors = q_all('SELECT id, full_name FROM doctors WHERE clinic_id = ? AND is_active = 1 ORDER BY full_name', [$cid]);
$age = age_from_dob($patient['dob']);
$title = $type === 'consent' ? 'CONSENT FORM' : 'DISCHARGE SUMMARY';
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($patient['full_name']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body style="padding:26px">
<div class="no-print" style="max-width:820px;margin:0 auto 16px">
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px">
    <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save PDF</button>
    <a class="btn btn-ghost" href="<?= e(url('modules/patients/view.php?id=' . $id . '&tab=timeline')) ?>">Back to patient</a>
    <a class="btn btn-ghost" href="<?= e(url('modules/patients/print.php?id=' . $id . '&type=consent')) ?>">Consent form</a>
    <?php if (can('patients.clinical')): ?><a class="btn btn-ghost" href="<?= e(url('modules/patients/print.php?id=' . $id . '&type=discharge')) ?>">Discharge summary</a><?php endif; ?>
  </div>
  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <?php foreach (take_flashes() as $flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endforeach; ?>

  <?php if ($type === 'consent' && can('patients.manage')): ?>
  <div class="card">
    <h2>Record consent <?= $hasConsents ? '' : '(table not installed — print-only until migration is applied)' ?></h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="type" value="consent">
      <div class="form-grid">
        <div class="field"><label>Consent type</label>
          <select name="consent_type">
            <option value="treatment">Treatment</option><option value="data">Data / records</option>
            <option value="photo">Photo / video</option><option value="other">Other</option>
          </select></div>
        <div class="field"><label>Status</label>
          <select name="status"><option value="given">Given</option><option value="withdrawn">Withdrawn</option></select></div>
        <div class="field"><label>Agreed by (name)</label><input name="agreed_by_name" value="<?= e($patient['full_name']) ?>"></div>
        <div class="field"><label>Relationship</label><input name="relationship" value="Self"></div>
        <div class="field"><label>Date</label><input type="date" name="consented_on" value="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="field"><label>Consent wording (snapshot saved with the record)</label>
        <textarea name="consent_text" rows="3"><?= e(setting('consent_text', 'I consent to physiotherapy assessment and treatment at HealWell, and to my clinical records being stored securely by the clinic for my care.')) ?></textarea></div>
      <button class="btn btn-primary" type="submit">Save consent record</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if ($type === 'discharge' && can('patients.clinical')): ?>
  <div class="card">
    <h2>Record discharge summary <?= $hasDischarges ? '' : '(table not installed — print-only until migration is applied)' ?></h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="type" value="discharge">
      <div class="form-grid">
        <div class="field"><label>Discharge date</label><input type="date" name="discharge_date" value="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label>Doctor / Physiotherapist</label>
          <select name="doctor_id"><option value="0">— Not assigned —</option>
            <?php foreach ($doctors as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>Diagnosis</label><input name="diagnosis"></div>
        <div class="field"><label>Follow-up date</label><input type="date" name="follow_up_date"></div>
      </div>
      <div class="field"><label>Treatment summary</label><textarea name="treatment_summary" rows="3"></textarea></div>
      <div class="field"><label>Outcome / condition at discharge</label><textarea name="outcome" rows="2"></textarea></div>
      <div class="field"><label>Home advice / exercises</label><textarea name="home_advice" rows="2"></textarea></div>
      <button class="btn btn-primary" type="submit">Save discharge summary</button>
    </form>
  </div>
  <?php endif; ?>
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
    <div style="text-align:right"><h2><?= e($title) ?></h2><div><?= e(fmt_date(date('Y-m-d'))) ?></div></div>
  </div>

  <dl class="dl">
    <div><dt>Patient</dt><dd><?= e($patient['full_name']) ?> (<?= e($patient['patient_code']) ?>)<?= $age !== null ? ' · ' . $age . ' yrs' : '' ?><?= $patient['gender'] ? ' · ' . e(ucfirst($patient['gender'])) : '' ?></dd></div>
    <div><dt>Phone</dt><dd><?= e($patient['phone']) ?><?= $patient['address'] ? ' · ' . e($patient['address']) : '' ?></dd></div>
    <div><dt>Emergency contact</dt><dd><?= e($patient['emergency_contact'] ?: '—') ?></dd></div>
  </dl>

  <?php if ($type === 'consent'): ?>
    <p class="mt" style="font-size:16px;line-height:1.7">
      <?= nl2br(e($latestConsent['consent_text']
          ?: setting('consent_text', 'I consent to physiotherapy assessment and treatment at HealWell, and to my clinical records being stored securely by the clinic for my care.'))) ?>
    </p>
    <p>I understand the nature of the treatment, its expected benefits, possible discomforts/risks,
       and alternatives explained to me. I understand I may withdraw this consent at any time by informing the clinic.</p>
    <?php if ($latestConsent): ?>
    <dl class="dl mt">
      <div><dt>Recorded consent</dt><dd><?= e(ucfirst($latestConsent['consent_type'])) ?> — <?= e(ucfirst($latestConsent['status'])) ?> on <?= e(fmt_date($latestConsent['consented_on'])) ?></dd></div>
      <div><dt>Agreed by</dt><dd><?= e($latestConsent['agreed_by_name'] ?: $patient['full_name']) ?> (<?= e($latestConsent['relationship'] ?: 'Self') ?>)</dd></div>
    </dl>
    <?php endif; ?>
    <div class="signature"><div>Patient / guardian signature &amp; date</div><div>Clinic representative signature</div></div>
  <?php else: ?>
    <?php if ($latestDischarge): ?>
    <dl class="dl mt">
      <div><dt>Discharge date</dt><dd><?= e(fmt_date($latestDischarge['discharge_date'])) ?></dd></div>
      <div><dt>Doctor / Physiotherapist</dt><dd><?= e($latestDischarge['doctor_name'] ?: '—') ?></dd></div>
      <div><dt>Diagnosis</dt><dd><?= e($latestDischarge['diagnosis'] ?: '—') ?></dd></div>
      <div><dt>Treatment summary</dt><dd><?= nl2br(e($latestDischarge['treatment_summary'] ?: '—')) ?></dd></div>
      <div><dt>Outcome at discharge</dt><dd><?= nl2br(e($latestDischarge['outcome'] ?: '—')) ?></dd></div>
      <div><dt>Home advice / exercises</dt><dd><?= nl2br(e($latestDischarge['home_advice'] ?: '—')) ?></dd></div>
      <div><dt>Follow-up</dt><dd><?= e(fmt_date($latestDischarge['follow_up_date'])) ?></dd></div>
    </dl>
    <?php else: ?>
    <p class="mt muted">No discharge summary recorded yet — fill the form above (not printed) and save, then print this page.
       Blank lines below are for handwriting if needed.</p>
    <dl class="dl mt">
      <div><dt>Diagnosis</dt><dd>________________________________________</dd></div>
      <div><dt>Treatment summary</dt><dd>________________________________________<br>________________________________________</dd></div>
      <div><dt>Outcome at discharge</dt><dd>________________________________________</dd></div>
      <div><dt>Home advice</dt><dd>________________________________________</dd></div>
      <div><dt>Follow-up date</dt><dd>________________________________________</dd></div>
    </dl>
    <?php endif; ?>
    <p class="mt muted">Please continue home exercises as advised. Contact the clinic if pain increases, numbness/weakness develops, or you have any concern.</p>
    <div class="signature"><div>Patient signature</div><div>Physiotherapist signature (HealWell)</div></div>
  <?php endif; ?>
</div>
</body></html>
