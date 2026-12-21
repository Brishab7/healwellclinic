<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('treatments.manage');
$cid = clinic_id();
$user = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$session = null;
if ($id) {
    $session = q_one('SELECT * FROM therapy_sessions WHERE id=? AND clinic_id=?', [$id, $cid]);
    if (!$session) { http_response_code(404); exit('Session not found.'); }
    if ($user['role'] === 'doctor' && (int)$session['doctor_id'] !== (my_doctor_id() ?? 0)) {
        http_response_code(403); exit('Access denied: not your session.');
    }
}
$planId = (int)($_GET['plan_id'] ?? $_POST['treatment_plan_id'] ?? ($session['treatment_plan_id'] ?? 0));
$planWhere = $user['role'] === 'doctor' ? ' AND t.doctor_id=' . (int)(my_doctor_id() ?? 0) : '';
$plans = q_all(
    "SELECT t.id, t.main_complaint, t.planned_sessions, p.full_name AS patient_name,
       (SELECT COUNT(*) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.status='completed') AS done
     FROM treatment_plans t JOIN patients p ON p.id=t.patient_id
     WHERE t.clinic_id=? AND t.status IN ('active','paused') $planWhere ORDER BY t.id DESC LIMIT 300",
    [$cid]
);
if ($planId && !array_filter($plans, function ($p) use ($planId) { return (int)$p['id'] === $planId; })) {
    // Editing a session of a completed plan, or plan just completed: still allow loading it.
    $extra = q_one(
        "SELECT t.id, t.main_complaint, t.planned_sessions, p.full_name AS patient_name,
           (SELECT COUNT(*) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.status='completed') AS done
         FROM treatment_plans t JOIN patients p ON p.id=t.patient_id
         WHERE t.id=? AND t.clinic_id=? $planWhere",
        [$planId, $cid]
    );
    if ($extra) { array_unshift($plans, $extra); }
}
$errors = [];
$values = $session ?? ['treatment_plan_id' => $planId, 'session_date' => date('Y-m-d'), 'status' => 'completed', 'duration_min' => 45];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $planId = (int)($_POST['treatment_plan_id'] ?? 0);
    $plan = q_one('SELECT * FROM treatment_plans WHERE id=? AND clinic_id=?', [$planId, $cid]);
    if (!$plan) { $errors[] = 'Select a treatment plan.'; }
    if ($plan && $user['role'] === 'doctor' && (int)$plan['doctor_id'] !== (my_doctor_id() ?? 0)) {
        $errors[] = 'Access denied: not your treatment plan.';
    }
    $date = input('session_date');
    if (!valid_date($date)) { $errors[] = 'Enter a valid session date.'; }
    $next = input('next_appointment_date');
    if ($next !== '' && !valid_date($next)) { $errors[] = 'Next appointment date is invalid.'; }
    $status = input('status', 'completed');
    if (!in_array($status, ['scheduled', 'completed', 'missed', 'cancelled'], true)) { $errors[] = 'Invalid status.'; }
    $duration = (int)($_POST['duration_min'] ?? 0);
    if ($duration < 0 || $duration > 600) { $errors[] = 'Duration must be 0–600 minutes.'; }
    $hasPain = db_column_exists('therapy_sessions', 'pain_before');
    $painBeforeRaw = input('pain_before');
    $painAfterRaw = input('pain_after');
    $painBefore = $painBeforeRaw === '' ? null : (int)$painBeforeRaw;
    $painAfter = $painAfterRaw === '' ? null : (int)$painAfterRaw;
    $sets = input('exercise_sets') === '' ? null : (int)input('exercise_sets');
    $reps = input('exercise_reps') === '' ? null : (int)input('exercise_reps');
    $intensity = input('intensity');
    $exerciseId = (int)($_POST['exercise_id'] ?? 0);
    foreach ([['Sets', $sets, 50], ['Reps', $reps, 500]] as [$label, $val, $max]) {
        if ($val !== null && ($val < 0 || $val > $max)) { $errors[] = $label . ' must be 0–' . $max . '.'; }
    }
    if ($intensity !== '' && !in_array($intensity, ['low', 'moderate', 'high'], true)) { $errors[] = 'Invalid intensity.'; }
    if (($lenErr = too_long('Equipment used', input('equipment_used'), 255))) { $errors[] = $lenErr; }
    foreach ([['Pain before', $painBefore, $painBeforeRaw], ['Pain after', $painAfter, $painAfterRaw]] as [$label, $pain, $raw]) {
        if ($pain !== null && ($pain < 0 || $pain > 10 || (string)$pain !== $raw)) {
            $errors[] = $label . ' must be a whole number from 0 to 10.';
        }
    }

    if (!$errors) {
        $oldPlanId = $session ? (int)$session['treatment_plan_id'] : 0;
        $data = [$planId, $plan['patient_id'], $plan['doctor_id'], $date,
            input('therapy_performed') ?: null, $duration > 0 ? $duration : null,
            input('condition_before') ?: null, input('treatment_notes') ?: null,
            input('patient_response') ?: null, input('condition_after') ?: null,
            input('home_exercise') ?: null, $next ?: null, $status];
        try {
            // Pain scores saved via follow-up update below, keeping historic
            // INSERT/UPDATE shapes untouched for pre-migration installs.
            if ($id) {
                // Moving a session to another plan: renumber it there so session_no stays unique.
                $sessionNo = (int)$session['session_no'];
                if ($oldPlanId !== $planId) {
                    $sessionNo = (int)q_val('SELECT COALESCE(MAX(session_no),0) FROM therapy_sessions WHERE clinic_id=? AND treatment_plan_id=?', [$cid, $planId]) + 1;
                }
                q('UPDATE therapy_sessions SET treatment_plan_id=?, patient_id=?, doctor_id=?, session_no=?, session_date=?,
                   therapy_performed=?, duration_min=?, condition_before=?, treatment_notes=?, patient_response=?,
                   condition_after=?, home_exercise=?, next_appointment_date=?, status=? WHERE id=? AND clinic_id=?',
                    array_merge([$planId, $plan['patient_id'], $plan['doctor_id'], $sessionNo],
                        array_slice($data, 3), [$id, $cid]));
                log_activity('update', 'sessions', $id, 'Therapy session updated for plan #' . $planId);
                flash('success', 'Session updated.');
            } else {
                $sessionNo = (int)q_val('SELECT COALESCE(MAX(session_no),0) FROM therapy_sessions WHERE clinic_id=? AND treatment_plan_id=?', [$cid, $planId]) + 1;
                q('INSERT INTO therapy_sessions (clinic_id, treatment_plan_id, patient_id, doctor_id, session_no, session_date,
                   therapy_performed, duration_min, condition_before, treatment_notes, patient_response, condition_after,
                   home_exercise, next_appointment_date, status, created_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    array_merge([$cid, $planId, $plan['patient_id'], $plan['doctor_id'], $sessionNo],
                        array_slice($data, 3), [$user['id']]));
                $id = (int)db()->lastInsertId();
                log_activity('create', 'sessions', $id, 'Session #' . $sessionNo . ' recorded for plan #' . $planId . ' (' . $status . ')');
                flash('success', 'Session #' . $sessionNo . ' recorded.');
            }
            if ($hasPain && $id) {
                q('UPDATE therapy_sessions SET pain_before = ?, pain_after = ? WHERE id = ? AND clinic_id = ?',
                    [$painBefore, $painAfter, $id, $cid]);
            }
            if ($id && db_column_exists('therapy_sessions', 'exercise_sets')) {
                $validExercise = $exerciseId > 0 && db_table_exists('exercise_library')
                    && q_one('SELECT id FROM exercise_library WHERE id = ? AND clinic_id = ?', [$exerciseId, $cid]);
                q('UPDATE therapy_sessions SET exercise_sets = ?, exercise_reps = ?, intensity = ?,
                     equipment_used = ?, exercise_id = ? WHERE id = ? AND clinic_id = ?',
                    [$sets, $reps, $intensity ?: null, input('equipment_used') ?: null,
                     $validExercise ? $exerciseId : null, $id, $cid]);
            }
            // Keep plan status in sync on create, edit and move (both plans when moved).
            if (recount_treatment_plan($planId) === 'completed') {
                flash('info', 'All planned sessions completed — treatment plan marked Completed.');
            }
            if ($oldPlanId && $oldPlanId !== $planId) {
                recount_treatment_plan($oldPlanId);
            }
        } catch (Throwable $ex) {
            $errors[] = 'Could not save session: ' . $ex->getMessage();
        }
        if (!$errors) {
            redirect('modules/treatments/view.php?id=' . $planId);
        }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit therapy session' : 'Record therapy session';
$pageSubtitle = 'Clinical record — admin and doctors only';
$activeNav = 'treatments';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if (!$plans): ?><div class="alert alert-warning">No active treatment plans. <a href="<?= e(url('modules/treatments/form.php')) ?>">Create a plan first</a>.</div><?php endif; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Treatment plan *</label>
        <select name="treatment_plan_id" required><option value="0">Select plan…</option>
          <?php foreach ($plans as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $planId === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['patient_name']) ?> — <?= e($p['main_complaint']) ?> (<?= (int)$p['done'] ?>/<?= (int)$p['planned_sessions'] ?> done)</option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Session date *</label><input type="date" name="session_date" required value="<?= $v('session_date') ?>"></div>
      <div class="field"><label>Duration (minutes)</label><input type="number" name="duration_min" min="0" max="600" value="<?= $v('duration_min') ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <?php foreach (['completed', 'scheduled', 'missed', 'cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= ($values['status'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Next appointment date</label><input type="date" name="next_appointment_date" value="<?= $v('next_appointment_date') ?>"></div>
      <?php if (db_column_exists('therapy_sessions', 'pain_before')): ?>
      <div class="field"><label>Pain before session (0–10)</label>
        <select name="pain_before"><option value="">—</option>
          <?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= (string)($values['pain_before'] ?? '') === (string)$i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
      <div class="field"><label>Pain after session (0–10)</label>
        <select name="pain_after"><option value="">—</option>
          <?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= (string)($values['pain_after'] ?? '') === (string)$i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
      <?php endif; ?>
    </div>
    <div class="field"><label>Therapy performed</label><textarea name="therapy_performed" rows="2" placeholder="e.g. IFT 15 min, lumbar mobilization, core strengthening"><?= $v('therapy_performed') ?></textarea></div>
    <div class="form-grid">
      <div class="field"><label>Sets</label><input type="number" name="exercise_sets" min="0" max="50" value="<?= $v('exercise_sets') ?>"></div>
      <div class="field"><label>Reps</label><input type="number" name="exercise_reps" min="0" max="500" value="<?= $v('exercise_reps') ?>"></div>
      <div class="field"><label>Intensity</label>
        <select name="intensity"><option value="">—</option>
          <?php foreach (['low', 'moderate', 'high'] as $level): ?>
            <option value="<?= $level ?>" <?= ($values['intensity'] ?? '') === $level ? 'selected' : '' ?>><?= ucfirst($level) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Equipment used</label><input name="equipment_used" maxlength="255" value="<?= $v('equipment_used') ?>" placeholder="e.g. Resistance band, dumbbell 2 kg"></div>
      <?php if (db_table_exists('exercise_library')): ?>
      <div class="field"><label>Exercise (library)</label>
        <select name="exercise_id"><option value="0">— None —</option>
          <?php foreach (q_all('SELECT id, name, body_region FROM exercise_library WHERE clinic_id = ? AND is_active = 1 ORDER BY body_region, name LIMIT 300', [$cid]) as $ex): ?>
            <option value="<?= (int)$ex['id'] ?>" <?= (int)($values['exercise_id'] ?? 0) === (int)$ex['id'] ? 'selected' : '' ?>><?= e($ex['name']) ?> (<?= e($ex['body_region']) ?>)</option>
          <?php endforeach; ?></select>
        <div class="hint">Manage exercises in Exercise Library. Duration is recorded above.</div></div>
      <?php endif; ?>
    </div>
    <div class="form-grid">
      <div class="field"><label>Condition before</label><textarea name="condition_before" rows="2"><?= $v('condition_before') ?></textarea></div>
      <div class="field"><label>Condition after</label><textarea name="condition_after" rows="2"><?= $v('condition_after') ?></textarea></div>
      <div class="field"><label>Patient response</label><textarea name="patient_response" rows="2"><?= $v('patient_response') ?></textarea></div>
      <div class="field"><label>Treatment notes</label><textarea name="treatment_notes" rows="2"><?= $v('treatment_notes') ?></textarea></div>
    </div>
    <div class="field"><label>Home exercise recommendations</label><textarea name="home_exercise" rows="2"><?= $v('home_exercise') ?></textarea></div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save session' : 'Record session' ?></button>
      <a class="btn btn-ghost" href="<?= e(url($planId ? 'modules/treatments/view.php?id=' . $planId : 'modules/treatments/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
