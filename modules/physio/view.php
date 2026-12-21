<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('physio.view');

$cid = clinic_id();
$user = current_user();
if (!db_table_exists('physio_assessments')) {
    http_response_code(503);
    exit('Physio tables are not installed yet. Import database/migration-2026-12-21.sql first (backup before).');
}
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$assessment = q_one(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, p.phone, d.full_name AS doctor_name
     FROM physio_assessments a JOIN patients p ON p.id = a.patient_id
     LEFT JOIN doctors d ON d.id = a.doctor_id
     WHERE a.id = ? AND a.clinic_id = ?",
    [$id, $cid]
);
if (!$assessment) { http_response_code(404); exit('Assessment not found.'); }
if ($user['role'] === 'doctor' && (int)$assessment['doctor_id'] !== (my_doctor_id() ?? 0)) {
    http_response_code(403); exit('Access denied: not your assessment.');
}
$errors = [];

// Record a physio session with pain before/after (server-side permission re-checked).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('physio.manage')) { http_response_code(403); exit('Access denied.'); }
    $date = input('session_date');
    $next = input('next_session_date');
    $painBeforeRaw = input('pain_before');
    $painAfterRaw = input('pain_after');
    $painBefore = $painBeforeRaw === '' ? null : (int)$painBeforeRaw;
    $painAfter = $painAfterRaw === '' ? null : (int)$painAfterRaw;
    if (!valid_date($date)) { $errors[] = 'Enter a valid session date.'; }
    if ($next !== '' && !valid_date($next)) { $errors[] = 'Next session date is invalid.'; }
    foreach ([['Pain before', $painBefore, $painBeforeRaw], ['Pain after', $painAfter, $painAfterRaw]] as [$label, $pain, $raw]) {
        if ($pain !== null && ($pain < 0 || $pain > 10 || (string)$pain !== $raw)) {
            $errors[] = $label . ' must be a whole number from 0 to 10.';
        }
    }
    $sets = input('exercise_sets') === '' ? null : (int)input('exercise_sets');
    $reps = input('exercise_reps') === '' ? null : (int)input('exercise_reps');
    $doseDuration = input('duration_min') === '' ? null : (int)input('duration_min');
    $intensity = input('intensity');
    $exerciseId = (int)($_POST['exercise_id'] ?? 0);
    foreach ([['Sets', $sets, 50], ['Reps', $reps, 500], ['Duration (min)', $doseDuration, 600]] as [$label, $val, $max]) {
        if ($val !== null && ($val < 0 || $val > $max)) { $errors[] = $label . ' must be 0–' . $max . '.'; }
    }
    if ($intensity !== '' && !in_array($intensity, ['low', 'moderate', 'high'], true)) { $errors[] = 'Invalid intensity.'; }
    if (($lenErr = too_long('Equipment used', input('equipment_used'), 255))) { $errors[] = $lenErr; }
    if (!$errors) {
        try {
            q('INSERT INTO physio_sessions (clinic_id, assessment_id, patient_id, session_date, pain_before, pain_after,
               therapy_performed, rom_progress, strength_progress, progress_notes, home_exercise, next_session_date, recorded_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $id, $assessment['patient_id'], $date, $painBefore, $painAfter,
                 input('therapy_performed') ?: null, input('rom_progress') ?: null,
                 input('strength_progress') ?: null, input('progress_notes') ?: null,
                 input('home_exercise') ?: null, $next ?: null, $user['id']]);
            if (db_column_exists('physio_sessions', 'exercise_sets')) {
                $newSessionId = (int)db()->lastInsertId();
                $validExercise = $exerciseId > 0 && db_table_exists('exercise_library')
                    && q_one('SELECT id FROM exercise_library WHERE id = ? AND clinic_id = ?', [$exerciseId, $cid]);
                q('UPDATE physio_sessions SET exercise_sets = ?, exercise_reps = ?, duration_min = ?,
                     intensity = ?, equipment_used = ?, exercise_id = ? WHERE id = ? AND clinic_id = ?',
                    [$sets, $reps, $doseDuration, $intensity ?: null, input('equipment_used') ?: null,
                     $validExercise ? $exerciseId : null, $newSessionId, $cid]);
            }
            log_activity('create', 'physio', $id, 'Physio session recorded for ' . $assessment['patient_name']
                . ' (pain ' . ($painBefore ?? '—') . ' → ' . ($painAfter ?? '—') . ')');
            flash('success', 'Physio session recorded.');
            redirect('modules/physio/view.php?id=' . $id);
        } catch (Throwable $ex) {
            $errors[] = 'Could not save session: ' . $ex->getMessage();
        }
    }
}

$sessions = q_all(
    "SELECT s.*, u.name AS recorder FROM physio_sessions s LEFT JOIN users u ON u.id = s.recorded_by
     WHERE s.clinic_id = ? AND s.assessment_id = ? ORDER BY s.session_date, s.id",
    [$cid, $id]
);
// Recovery summary: starting pain vs latest recorded pain-after.
$initialPain = $assessment['pain_scale'] !== null ? (int)$assessment['pain_scale'] : null;
$latestPain = null;
$painPairs = 0;
$painDropTotal = 0;
foreach ($sessions as $s) {
    if ($s['pain_after'] !== null) { $latestPain = (int)$s['pain_after']; }
    if ($s['pain_before'] !== null && $s['pain_after'] !== null) {
        $painPairs++;
        $painDropTotal += (int)$s['pain_before'] - (int)$s['pain_after'];
    }
}
$overallChange = ($initialPain !== null && $latestPain !== null) ? $initialPain - $latestPain : null;
$avgSessionDrop = $painPairs > 0 ? round($painDropTotal / $painPairs, 1) : null;

$pageTitle = 'Physio assessment — ' . $assessment['patient_name'];
$pageSubtitle = $assessment['chief_complaint'] . ' · ' . $assessment['patient_code'] . ' · ' . fmt_date($assessment['assessment_date']);
$activeNav = 'physio';
$pageActions = '<a class="btn btn-ghost" target="_blank" href="' . e(url('modules/physio/print.php?id=' . $id)) . '">Print recovery summary</a>'
    . '<a class="btn btn-ghost" href="' . e(url('modules/patients/view.php?id=' . $assessment['patient_id'] . '&tab=timeline')) . '">Patient timeline</a>'
    . (can('physio.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/physio/form.php?id=' . $id)) . '">Edit assessment</a>' : '');
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Pain at assessment</div>
    <div class="stat-value"><?= $initialPain !== null ? $initialPain . '/10' : '—' ?></div>
    <div class="stat-sub"><?= e($assessment['pain_location'] ?: '') ?></div></div>
  <div class="stat-card <?= $latestPain !== null && $initialPain !== null && $latestPain < $initialPain ? 'green' : '' ?>">
    <div class="stat-label">Latest pain (after session)</div>
    <div class="stat-value"><?= $latestPain !== null ? $latestPain . '/10' : '—' ?></div>
    <div class="stat-sub"><?= $overallChange !== null ? ($overallChange > 0 ? 'Improved by ' . $overallChange . ' point(s)' : ($overallChange < 0 ? 'Worse by ' . abs($overallChange) . ' point(s) — review plan' : 'No change yet')) : 'Record a session to track recovery' ?></div></div>
  <div class="stat-card blue"><div class="stat-label">Physio sessions</div><div class="stat-value"><?= count($sessions) ?></div>
    <div class="stat-sub"><?= $avgSessionDrop !== null ? 'Avg in-session pain drop: ' . $avgSessionDrop : '' ?></div></div>
  <div class="stat-card amber"><div class="stat-label">Status / Review</div>
    <div class="stat-value" style="font-size:20px"><?= status_badge($assessment['status']) ?></div>
    <div class="stat-sub">Review: <?= e(fmt_date($assessment['review_date'])) ?></div></div>
</div>

<?php if ($initialPain !== null): ?>
<div class="card"><h2>Pain scale at assessment</h2>
  <div class="pain-scale" aria-label="Pain <?= $initialPain ?> out of 10">
    <?php for ($i = 0; $i <= 10; $i++): ?><span class="pain-dot<?= $i <= $initialPain ? ' on' : '' ?>"><?= $i ?></span><?php endfor; ?>
    <span class="muted small">0 = no pain · 10 = worst pain</span>
  </div>
</div>
<?php endif; ?>

<div class="card"><h2>Assessment details</h2>
  <dl class="dl">
    <div><dt>Patient</dt><dd><a href="<?= e(url('modules/patients/view.php?id=' . $assessment['patient_id'])) ?>"><?= e($assessment['patient_name']) ?></a> · <?= e($assessment['phone']) ?></dd></div>
    <div><dt>Physiotherapist</dt><dd><?= e($assessment['doctor_name'] ?: '—') ?></dd></div>
    <div><dt>Chief complaint</dt><dd><?= e($assessment['chief_complaint']) ?></dd></div>
    <?php if (!empty($assessment['body_region'])): ?>
    <div><dt>Body region</dt><dd><?= e($assessment['body_region']) ?></dd></div>
    <?php endif; ?>
    <?php if (!empty($assessment['template_data'])): ?>
    <div><dt>Template measurements</dt><dd><?= nl2br(e($assessment['template_data'])) ?></dd></div>
    <?php endif; ?>
    <div><dt>Pain location / duration / type</dt><dd><?= e(trim(($assessment['pain_location'] ?: '—') . ' · ' . ($assessment['pain_duration'] ?: '—') . ' · ' . ($assessment['pain_type'] ?: '—'))) ?></dd></div>
    <div><dt>Aggravating factors</dt><dd><?= nl2br(e($assessment['aggravating_factors'] ?: '—')) ?></dd></div>
    <div><dt>Relieving factors</dt><dd><?= nl2br(e($assessment['relieving_factors'] ?: '—')) ?></dd></div>
    <div><dt>Range of motion</dt><dd><?= nl2br(e($assessment['rom_notes'] ?: '—')) ?></dd></div>
    <div><dt>Muscle strength</dt><dd><?= nl2br(e($assessment['strength_notes'] ?: '—')) ?></dd></div>
    <div><dt>Posture</dt><dd><?= nl2br(e($assessment['posture_notes'] ?: '—')) ?></dd></div>
    <div><dt>Special tests</dt><dd><?= nl2br(e($assessment['special_tests'] ?: '—')) ?></dd></div>
    <div><dt>Diagnosis</dt><dd><?= e($assessment['diagnosis'] ?: '—') ?></dd></div>
    <div><dt>Goals</dt><dd><?= nl2br(e($assessment['goals'] ?: '—')) ?></dd></div>
    <div><dt>Treatment plan</dt><dd><?= nl2br(e($assessment['treatment_plan'] ?: '—')) ?></dd></div>
    <div><dt>Precautions</dt><dd><?= nl2br(e($assessment['precautions'] ?: '—')) ?></dd></div>
    <div><dt>Home exercise</dt><dd><?= nl2br(e($assessment['home_exercise'] ?: '—')) ?></dd></div>
  </dl>
</div>

<div class="grid-2">
  <div class="card">
    <h2>Sessions &amp; recovery</h2>
    <?php if (!$sessions): ?><p class="muted">No physio sessions recorded yet. Record pain before/after each session to build the recovery summary.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Date</th><th>Pain before → after</th><th>Therapy / progress</th><th>Next</th></tr></thead>
      <tbody>
      <?php foreach ($sessions as $s): ?>
        <tr>
          <td class="nowrap"><?= e(fmt_date($s['session_date'])) ?><br><span class="muted small"><?= e($s['recorder'] ?: '') ?></span></td>
          <td class="nowrap"><strong><?= $s['pain_before'] !== null ? (int)$s['pain_before'] : '—' ?> → <?= $s['pain_after'] !== null ? (int)$s['pain_after'] : '—' ?></strong>
            <?php if ($s['pain_before'] !== null && $s['pain_after'] !== null): ?>
              <br><span class="muted small"><?= (int)$s['pain_after'] < (int)$s['pain_before'] ? '▼ improved' : ((int)$s['pain_after'] > (int)$s['pain_before'] ? '▲ worse' : 'same') ?></span>
            <?php endif; ?></td>
          <td><?= nl2br(e($s['therapy_performed'] ?: '—')) ?>
            <?php if ($s['rom_progress']): ?><br><span class="muted small">ROM: <?= e($s['rom_progress']) ?></span><?php endif; ?>
            <?php if ($s['strength_progress']): ?><br><span class="muted small">Strength: <?= e($s['strength_progress']) ?></span><?php endif; ?>
            <?php if ($s['progress_notes']): ?><br><span class="muted small"><?= e($s['progress_notes']) ?></span><?php endif; ?>
            <?php if ($s['home_exercise']): ?><br><span class="muted small">Home: <?= e($s['home_exercise']) ?></span><?php endif; ?>
            <?php if (!empty($s['exercise_sets']) || !empty($s['exercise_reps']) || !empty($s['duration_min'])): ?>
              <br><span class="muted small">Dose: <?= !empty($s['exercise_sets']) ? (int)$s['exercise_sets'] . ' sets' : '' ?>
              <?= !empty($s['exercise_reps']) ? '× ' . (int)$s['exercise_reps'] . ' reps' : '' ?>
              <?= !empty($s['duration_min']) ? '· ' . (int)$s['duration_min'] . ' min' : '' ?>
              <?= !empty($s['intensity']) ? '· ' . e(ucfirst($s['intensity'])) . ' intensity' : '' ?>
              <?= !empty($s['equipment_used']) ? '· ' . e($s['equipment_used']) : '' ?></span>
            <?php endif; ?></td>
          <td class="nowrap"><?= e(fmt_date($s['next_session_date'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <?php if (can('physio.manage')): ?>
  <div class="card no-print">
    <h2>Record physio session</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="form-grid">
        <div class="field"><label>Session date *</label><input type="date" name="session_date" required value="<?= e($_POST['session_date'] ?? date('Y-m-d')) ?>"></div>
        <div class="field"><label>Pain before (0–10)</label>
          <select name="pain_before"><option value="">—</option>
            <?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= (string)($_POST['pain_before'] ?? '') === (string)$i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div class="field"><label>Pain after (0–10)</label>
          <select name="pain_after"><option value="">—</option>
            <?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= (string)($_POST['pain_after'] ?? '') === (string)$i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div class="field"><label>Next session date</label><input type="date" name="next_session_date" value="<?= e($_POST['next_session_date'] ?? '') ?>"></div>
      </div>
      <div class="field"><label>Therapy performed</label><textarea name="therapy_performed" rows="2" placeholder="e.g. IFT 15 min, mobilization, core strengthening"><?= e($_POST['therapy_performed'] ?? '') ?></textarea></div>
      <div class="form-grid">
        <div class="field"><label>Sets</label><input type="number" name="exercise_sets" min="0" max="50" value="<?= e($_POST['exercise_sets'] ?? '') ?>"></div>
        <div class="field"><label>Reps</label><input type="number" name="exercise_reps" min="0" max="500" value="<?= e($_POST['exercise_reps'] ?? '') ?>"></div>
        <div class="field"><label>Duration (min)</label><input type="number" name="duration_min" min="0" max="600" value="<?= e($_POST['duration_min'] ?? '') ?>"></div>
        <div class="field"><label>Intensity</label>
          <select name="intensity"><option value="">—</option>
            <?php foreach (['low', 'moderate', 'high'] as $level): ?>
              <option value="<?= $level ?>" <?= ($_POST['intensity'] ?? '') === $level ? 'selected' : '' ?>><?= ucfirst($level) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Equipment used</label><input name="equipment_used" maxlength="255" value="<?= e($_POST['equipment_used'] ?? '') ?>" placeholder="e.g. Resistance band, IFT"></div>
        <?php if (db_table_exists('exercise_library')): ?>
        <div class="field"><label>Exercise (library)</label>
          <select name="exercise_id"><option value="0">— None —</option>
            <?php foreach (q_all('SELECT id, name, body_region FROM exercise_library WHERE clinic_id = ? AND is_active = 1 ORDER BY body_region, name LIMIT 300', [$cid]) as $ex): ?>
              <option value="<?= (int)$ex['id'] ?>"><?= e($ex['name']) ?> (<?= e($ex['body_region']) ?>)</option>
            <?php endforeach; ?></select></div>
        <?php endif; ?>
      </div>
      <div class="form-grid">
        <div class="field"><label>ROM progress</label><input name="rom_progress" value="<?= e($_POST['rom_progress'] ?? '') ?>" placeholder="e.g. Flexion 40° → 55°"></div>
        <div class="field"><label>Strength progress</label><input name="strength_progress" value="<?= e($_POST['strength_progress'] ?? '') ?>" placeholder="e.g. Quads 4/5 → 4+/5"></div>
      </div>
      <div class="field"><label>Progress notes</label><textarea name="progress_notes" rows="2"><?= e($_POST['progress_notes'] ?? '') ?></textarea></div>
      <div class="field"><label>Home exercise updated</label><textarea name="home_exercise" rows="2"><?= e($_POST['home_exercise'] ?? '') ?></textarea></div>
      <button class="btn btn-primary" type="submit">Save session</button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
