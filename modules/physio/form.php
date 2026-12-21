<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('physio.manage');

$cid = clinic_id();
$user = current_user();
if (!db_table_exists('physio_assessments')) {
    http_response_code(503);
    exit('Physio tables are not installed yet. Import database/migration-2026-12-21.sql first (backup before).');
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$assessment = null;
if ($id) {
    $assessment = q_one('SELECT * FROM physio_assessments WHERE id = ? AND clinic_id = ?', [$id, $cid]);
    if (!$assessment) { http_response_code(404); exit('Assessment not found.'); }
    if ($user['role'] === 'doctor' && (int)$assessment['doctor_id'] !== (my_doctor_id() ?? 0)) {
        http_response_code(403); exit('Access denied: not your assessment.');
    }
}
$keepPatientId = (int)($assessment['patient_id'] ?? ($_GET['patient_id'] ?? 0));
$patients = q_all(
    'SELECT id, full_name, patient_code, phone, is_archived FROM patients
     WHERE clinic_id = ? AND (is_archived = 0 OR id = ?) ORDER BY full_name LIMIT 1000',
    [$cid, $keepPatientId]
);
$doctors = q_all('SELECT id, full_name, specialization, is_active FROM doctors WHERE clinic_id = ? ORDER BY full_name', [$cid]);
$plans = q_all(
    "SELECT t.id, t.patient_id, t.main_complaint, p.full_name AS patient_name
     FROM treatment_plans t JOIN patients p ON p.id = t.patient_id
     WHERE t.clinic_id = ? AND t.status IN ('active','paused') ORDER BY t.id DESC LIMIT 300",
    [$cid]
);
$templates = db_table_exists('assessment_templates')
    ? q_all('SELECT * FROM assessment_templates WHERE clinic_id = ? AND is_active = 1 ORDER BY body_region, name', [$cid])
    : [];
$hasTemplateCols = db_column_exists('physio_assessments', 'template_id');
$errors = [];
$values = $assessment ?? [
    'patient_id' => $keepPatientId,
    'doctor_id' => $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : 0,
    'treatment_plan_id' => 0,
    'assessment_date' => date('Y-m-d'),
    'status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId = $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : (int)($_POST['doctor_id'] ?? 0);
    $planId = (int)($_POST['treatment_plan_id'] ?? 0);
    $date = input('assessment_date');
    $reviewDate = input('review_date');
    $painRaw = input('pain_scale');
    $pain = $painRaw === '' ? null : (int)$painRaw;
    $status = input('status', 'active');

    if ($patientId <= 0 || !q_one('SELECT id FROM patients WHERE id = ? AND clinic_id = ?', [$patientId, $cid])) {
        $errors[] = 'Select a valid patient.';
    }
    if ($doctorId > 0 && !q_one('SELECT id FROM doctors WHERE id = ? AND clinic_id = ?', [$doctorId, $cid])) {
        $errors[] = 'Selected doctor/physiotherapist was not found.';
    }
    if ($user['role'] === 'doctor' && $doctorId <= 0) {
        $errors[] = 'Your login is not linked to a doctor record. Ask admin to link it in Doctors → Edit.';
    }
    if ($planId > 0) {
        $plan = q_one('SELECT id, patient_id FROM treatment_plans WHERE id = ? AND clinic_id = ?', [$planId, $cid]);
        if (!$plan) {
            $errors[] = 'Selected treatment plan was not found.';
        } elseif ((int)$plan['patient_id'] !== $patientId) {
            $errors[] = 'That treatment plan belongs to a different patient.';
        }
    }
    if (input('chief_complaint') === '') { $errors[] = 'Chief complaint is required.'; }
    if (!valid_date($date)) { $errors[] = 'Enter a valid assessment date.'; }
    if ($reviewDate !== '' && !valid_date($reviewDate)) { $errors[] = 'Review date is invalid.'; }
    if ($pain !== null && ($pain < 0 || $pain > 10 || (string)$pain !== $painRaw)) {
        $errors[] = 'Pain scale must be a whole number from 0 to 10.';
    }
    if (!in_array($status, ['active', 'completed', 'discharged', 'paused'], true)) { $errors[] = 'Invalid status.'; }
    $templateId = (int)($_POST['template_id'] ?? 0);
    $template = null;
    if ($templateId > 0) {
        $template = db_table_exists('assessment_templates')
            ? q_one('SELECT * FROM assessment_templates WHERE id = ? AND clinic_id = ?', [$templateId, $cid])
            : null;
        if (!$template && db_table_exists('assessment_templates')) { $errors[] = 'Selected assessment template was not found.'; }
    }
    $bodyRegion = input('body_region');
    if ($bodyRegion !== '' && !in_array($bodyRegion, body_regions(), true)) { $errors[] = 'Invalid body region.'; }
    if ($bodyRegion === '' && $template) { $bodyRegion = $template['body_region']; }
    // Template field values: one "Field: value" per line, length-capped.
    $templateData = mb_substr(input('template_data'), 0, 5000);
    foreach ([['Chief complaint', input('chief_complaint'), 255], ['Pain location', input('pain_location'), 190],
              ['Pain duration', input('pain_duration'), 120], ['Pain type', input('pain_type'), 120],
              ['Diagnosis', input('diagnosis'), 255]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }

    if (!$errors) {
        $data = [
            $patientId, $doctorId ?: null, $planId ?: null, $date, input('chief_complaint'),
            $pain, input('pain_location') ?: null, input('pain_duration') ?: null, input('pain_type') ?: null,
            input('aggravating_factors') ?: null, input('relieving_factors') ?: null,
            input('rom_notes') ?: null, input('strength_notes') ?: null, input('posture_notes') ?: null,
            input('special_tests') ?: null, input('diagnosis') ?: null, input('goals') ?: null,
            input('precautions') ?: null, input('treatment_plan') ?: null, input('home_exercise') ?: null,
            $reviewDate ?: null, $status,
        ];
        try {
            if ($id) {
                q('UPDATE physio_assessments SET patient_id = ?, doctor_id = ?, treatment_plan_id = ?, assessment_date = ?,
                   chief_complaint = ?, pain_scale = ?, pain_location = ?, pain_duration = ?, pain_type = ?,
                   aggravating_factors = ?, relieving_factors = ?, rom_notes = ?, strength_notes = ?, posture_notes = ?,
                   special_tests = ?, diagnosis = ?, goals = ?, precautions = ?, treatment_plan = ?, home_exercise = ?,
                   review_date = ?, status = ? WHERE id = ? AND clinic_id = ?',
                    array_merge($data, [$id, $cid]));
                log_activity('update', 'physio', $id, 'Physio assessment updated: ' . input('chief_complaint'));
                flash('success', 'Physio assessment updated.');
            } else {
                q('INSERT INTO physio_assessments (clinic_id, patient_id, doctor_id, treatment_plan_id, assessment_date,
                   chief_complaint, pain_scale, pain_location, pain_duration, pain_type, aggravating_factors,
                   relieving_factors, rom_notes, strength_notes, posture_notes, special_tests, diagnosis, goals,
                   precautions, treatment_plan, home_exercise, review_date, status, assessed_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    array_merge([$cid], $data, [$user['id']]));
                $id = (int)db()->lastInsertId();
                log_activity('create', 'physio', $id, 'Physio assessment created: ' . input('chief_complaint')
                    . ($pain !== null ? ' (pain ' . $pain . '/10)' : ''));
                flash('success', 'Physio assessment saved. Record session pain before/after from the assessment page.');
            }
            if ($hasTemplateCols && $id) {
                q('UPDATE physio_assessments SET template_id = ?, body_region = ?, template_data = ?
                   WHERE id = ? AND clinic_id = ?',
                    [$templateId ?: null, $bodyRegion ?: null, $templateData ?: null, $id, $cid]);
            }
            redirect('modules/physio/view.php?id=' . $id);
        } catch (Throwable $ex) {
            $errors[] = 'Could not save assessment: ' . $ex->getMessage();
        }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit physio assessment' : 'New physio assessment';
$pageSubtitle = 'Structured clinical assessment — pain, ROM, strength, posture, diagnosis, goals, treatment plan';
$activeNav = 'physio';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <fieldset><legend>Patient &amp; visit</legend>
      <div class="form-grid">
        <div class="field"><label>Patient *</label>
          <select name="patient_id" required><option value="0">Select patient…</option>
            <?php foreach ($patients as $p): ?>
              <option value="<?= (int)$p['id'] ?>" <?= (int)($values['patient_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
                <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?> · <?= e($p['phone']) ?>)<?= !empty($p['is_archived']) ? ' (archived)' : '' ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Doctor / Physiotherapist</label>
          <?php if ($user['role'] === 'doctor'): ?>
            <input value="<?= e(q_val('SELECT full_name FROM doctors WHERE id = ?', [my_doctor_id() ?? 0]) ?: 'Not linked — ask admin to link your user') ?>" disabled>
          <?php else: ?>
          <select name="doctor_id"><option value="0">— Not assigned —</option>
            <?php foreach ($doctors as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= (int)($values['doctor_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                <?= e($d['full_name']) ?><?= $d['specialization'] ? ' — ' . e($d['specialization']) : '' ?><?= empty($d['is_active']) ? ' (inactive)' : '' ?></option>
            <?php endforeach; ?></select>
          <?php endif; ?></div>
        <div class="field"><label>Linked treatment plan (optional)</label>
          <select name="treatment_plan_id"><option value="0">— None —</option>
            <?php foreach ($plans as $t): ?>
              <option value="<?= (int)$t['id'] ?>" <?= (int)($values['treatment_plan_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>>
                <?= e($t['patient_name']) ?> — <?= e($t['main_complaint']) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Assessment date *</label><input type="date" name="assessment_date" required value="<?= $v('assessment_date') ?>"></div>
        <div class="field"><label>Body region</label>
          <select name="body_region"><option value="">— Select region —</option>
            <?php foreach (body_regions() as $region): ?>
              <option <?= ($values['body_region'] ?? '') === $region ? 'selected' : '' ?>><?= e($region) ?></option>
            <?php endforeach; ?></select></div>
        <?php if ($templates): ?>
        <div class="field"><label>Assessment template</label>
          <select name="template_id"><option value="0">— No template —</option>
            <?php foreach ($templates as $tpl): ?>
              <option value="<?= (int)$tpl['id'] ?>" <?= (int)($values['template_id'] ?? 0) === (int)$tpl['id'] ? 'selected' : '' ?>>
                <?= e($tpl['name']) ?> (<?= e($tpl['body_region']) ?>)</option>
            <?php endforeach; ?></select>
          <div class="hint">Templates are managed in Exercise Library → Assessment templates.</div></div>
        <?php endif; ?>
        <div class="field"><label>Review date</label><input type="date" name="review_date" value="<?= $v('review_date') ?>"></div>
        <div class="field"><label>Status</label>
          <select name="status">
            <?php foreach (['active', 'paused', 'completed', 'discharged'] as $s): ?>
              <option value="<?= $s ?>" <?= ($values['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?></select></div>
      </div>
    </fieldset>

    <fieldset><legend>Pain assessment</legend>
      <div class="form-grid">
        <div class="field"><label>Chief complaint *</label><input name="chief_complaint" required value="<?= $v('chief_complaint') ?>" placeholder="e.g. Low back pain since 3 weeks"></div>
        <div class="field"><label>Pain scale (0 = none, 10 = worst)</label>
          <select name="pain_scale"><option value="">— Not recorded —</option>
            <?php for ($i = 0; $i <= 10; $i++): ?>
              <option value="<?= $i ?>" <?= (string)($values['pain_scale'] ?? '') === (string)$i ? 'selected' : '' ?>><?= $i ?>/10</option>
            <?php endfor; ?></select></div>
        <div class="field"><label>Pain location</label><input name="pain_location" value="<?= $v('pain_location') ?>" placeholder="e.g. Right lumbar, radiating to calf"></div>
        <div class="field"><label>Pain duration / onset</label><input name="pain_duration" value="<?= $v('pain_duration') ?>" placeholder="e.g. 3 weeks, gradual onset"></div>
        <div class="field"><label>Pain type</label><input name="pain_type" value="<?= $v('pain_type') ?>" placeholder="Sharp / dull / burning / stiffness"></div>
      </div>
      <div class="form-grid">
        <div class="field"><label>Aggravating factors</label><textarea name="aggravating_factors" rows="2"><?= $v('aggravating_factors') ?></textarea></div>
        <div class="field"><label>Relieving factors</label><textarea name="relieving_factors" rows="2"><?= $v('relieving_factors') ?></textarea></div>
      </div>
    </fieldset>

    <?php if ($templates): ?>
    <fieldset><legend>Template fields</legend>
      <div class="field"><label>Template measurements (one “Field: value” per line)</label>
        <textarea name="template_data" rows="4" placeholder="SLR right (degrees): 45&#10;SLR left (degrees): 70&#10;Slump test: positive right"><?= $v('template_data') ?></textarea>
        <div class="hint">Use the field names from the selected template so results stay comparable between visits.</div></div>
    </fieldset>
    <?php endif; ?>

    <fieldset><legend>Examination</legend>
      <div class="form-grid">
        <div class="field"><label>Range of motion (ROM)</label>
          <textarea name="rom_notes" rows="3" placeholder="e.g. Lumbar flexion 40°, extension 15°, SLR R 45° / L 70°"><?= $v('rom_notes') ?></textarea></div>
        <div class="field"><label>Muscle strength</label>
          <textarea name="strength_notes" rows="3" placeholder="e.g. Quadriceps R 4/5, L 5/5; core weak"><?= $v('strength_notes') ?></textarea></div>
        <div class="field"><label>Posture</label>
          <textarea name="posture_notes" rows="3" placeholder="e.g. Forward head, rounded shoulders, pelvic tilt"><?= $v('posture_notes') ?></textarea></div>
        <div class="field"><label>Special tests / palpation</label>
          <textarea name="special_tests" rows="3" placeholder="e.g. Slump test +, tenderness L4-L5"><?= $v('special_tests') ?></textarea></div>
      </div>
    </fieldset>

    <fieldset><legend>Diagnosis, goals &amp; treatment plan</legend>
      <div class="field"><label>Diagnosis / clinical impression</label><input name="diagnosis" value="<?= $v('diagnosis') ?>"></div>
      <div class="form-grid">
        <div class="field"><label>Goals (short + long term)</label>
          <textarea name="goals" rows="3" placeholder="e.g. Pain 7→3 in 2 weeks; sit 1 hour pain-free; return to football in 6 weeks"><?= $v('goals') ?></textarea></div>
        <div class="field"><label>Treatment plan</label>
          <textarea name="treatment_plan" rows="3" placeholder="e.g. IFT + lumbar mobilization 3x/week x 3 weeks, core strengthening, posture correction"><?= $v('treatment_plan') ?></textarea></div>
        <div class="field"><label>Precautions / red flags</label><textarea name="precautions" rows="2"><?= $v('precautions') ?></textarea></div>
        <div class="field"><label>Home exercise programme</label><textarea name="home_exercise" rows="2"><?= $v('home_exercise') ?></textarea></div>
      </div>
    </fieldset>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save assessment' : 'Save assessment' ?></button>
      <a class="btn btn-ghost" href="<?= e(url($id ? 'modules/physio/view.php?id=' . $id : 'modules/physio/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
