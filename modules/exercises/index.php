<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('exercises.view');

$cid = clinic_id();
$user = current_user();
$errors = [];
$pageTitle = 'Exercise Library';
$pageSubtitle = 'Reusable exercises with body region, sets/reps/duration, intensity and equipment · Assessment templates below';
$activeNav = 'exercises';

if (!db_table_exists('exercise_library')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Exercise library tables are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21-advanced.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? q_one('SELECT * FROM exercise_library WHERE id = ? AND clinic_id = ?', [$editId, $cid]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    if (!can('exercises.manage')) { http_response_code(403); exit('Access denied.'); }

    if ($action === 'save_exercise') {
        $id = (int)($_POST['id'] ?? 0);
        $name = input('name');
        $region = input('body_region');
        $intensity = input('intensity', 'moderate');
        $sets = input('default_sets') === '' ? null : (int)input('default_sets');
        $reps = input('default_reps') === '' ? null : (int)input('default_reps');
        $duration = input('default_duration_min') === '' ? null : (int)input('default_duration_min');
        if ($name === '') { $errors[] = 'Exercise name is required.'; }
        if (!in_array($region, body_regions(), true)) { $errors[] = 'Select a valid body region.'; }
        if (!in_array($intensity, ['low', 'moderate', 'high'], true)) { $errors[] = 'Invalid intensity.'; }
        foreach ([['Sets', $sets, 50], ['Reps', $reps, 500], ['Duration (min)', $duration, 600]] as [$label, $val, $max]) {
            if ($val !== null && ($val < 0 || $val > $max)) { $errors[] = $label . ' must be 0–' . $max . '.'; }
        }
        foreach ([['Exercise name', $name, 190], ['Category', input('category'), 120],
                  ['Equipment', input('equipment'), 255]] as [$label, $val, $max]) {
            if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
        }
        if (!$errors) {
            $data = [$name, $region, input('category') ?: null, input('instructions') ?: null,
                $sets, $reps, $duration, $intensity, input('equipment') ?: null,
                input('precautions') ?: null, !empty($_POST['is_active']) ? 1 : 0];
            if ($id) {
                q('UPDATE exercise_library SET name = ?, body_region = ?, category = ?, instructions = ?,
                     default_sets = ?, default_reps = ?, default_duration_min = ?, intensity = ?,
                     equipment = ?, precautions = ?, is_active = ? WHERE id = ? AND clinic_id = ?',
                    array_merge($data, [$id, $cid]));
                log_activity('update', 'exercises', $id, 'Exercise updated: ' . $name);
                flash('success', 'Exercise updated: ' . $name);
            } else {
                q('INSERT INTO exercise_library (clinic_id, name, body_region, category, instructions,
                     default_sets, default_reps, default_duration_min, intensity, equipment, precautions, is_active, created_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    array_merge([$cid], $data, [$user['id']]));
                log_activity('create', 'exercises', (int)db()->lastInsertId(), 'Exercise added: ' . $name);
                flash('success', 'Exercise added: ' . $name);
            }
            redirect('modules/exercises/');
        }
        $edit = array_merge($edit ?? [], $_POST);
        $editId = $id;
    } elseif ($action === 'toggle_exercise') {
        $id = (int)($_POST['id'] ?? 0);
        q('UPDATE exercise_library SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?', [$id, $cid]);
        log_activity('update', 'exercises', $id, 'Exercise #' . $id . ' active toggled');
        flash('success', 'Exercise visibility updated.');
        redirect('modules/exercises/');
    } elseif ($action === 'save_template') {
        if (!db_table_exists('assessment_templates')) {
            flash('error', 'Assessment template table is not installed yet (advanced migration).');
            redirect('modules/exercises/');
        }
        $name = input('template_name');
        $region = input('template_region');
        $fields = input('template_fields');
        if ($name === '') { $errors[] = 'Template name is required.'; }
        if (!in_array($region, body_regions(), true)) { $errors[] = 'Select a valid template body region.'; }
        if (($lenErr = too_long('Template name', $name, 190))) { $errors[] = $lenErr; }
        if (!$errors) {
            q('INSERT INTO assessment_templates (clinic_id, name, body_region, template_fields, instructions, created_by)
               VALUES (?, ?, ?, ?, ?, ?)',
                [$cid, $name, $region, $fields ?: null, input('template_instructions') ?: null, $user['id']]);
            log_activity('create', 'physio', (int)db()->lastInsertId(), 'Assessment template created: ' . $name);
            flash('success', 'Assessment template created: ' . $name);
            redirect('modules/exercises/');
        }
    } elseif ($action === 'toggle_template') {
        $id = (int)($_POST['id'] ?? 0);
        if (db_table_exists('assessment_templates')) {
            q('UPDATE assessment_templates SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?', [$id, $cid]);
            log_activity('update', 'physio', $id, 'Assessment template #' . $id . ' active toggled');
        }
        flash('success', 'Template visibility updated.');
        redirect('modules/exercises/');
    }
}

$q = input('q');
$regionFilter = input('body_region');
$where = ['clinic_id = ?'];
$params = [$cid];
if (!can('exercises.manage')) {
    $where[] = 'is_active = 1';
}
if (in_array($regionFilter, body_regions(), true)) {
    $where[] = 'body_region = ?';
    $params[] = $regionFilter;
}
if ($q !== '') {
    $where[] = '(name LIKE ? OR category LIKE ? OR equipment LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$exercises = q_all('SELECT * FROM exercise_library WHERE ' . implode(' AND ', $where)
    . ' ORDER BY body_region, name LIMIT 300', $params);
$templates = db_table_exists('assessment_templates')
    ? q_all('SELECT * FROM assessment_templates WHERE clinic_id = ? ORDER BY body_region, name', [$cid])
    : [];
$v = function (string $key, string $default = '') use ($edit) {
    return e(is_scalar($edit[$key] ?? null) ? $edit[$key] : $default);
};

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:200px"><label>Search exercise / equipment</label>
      <input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label>Body region</label>
      <select name="body_region"><option value="">All regions</option>
        <?php foreach (body_regions() as $region): ?>
          <option <?= $regionFilter === $region ? 'selected' : '' ?>><?= e($region) ?></option>
        <?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>

  <?php if (!$exercises): ?>
    <div class="empty-state"><h2>No exercises yet</h2>
      <p>Add your standard exercises once, then reuse them in therapy/physio sessions with sets, reps and intensity.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Exercise</th><th>Body region</th><th>Default dose</th><th>Intensity</th><th>Equipment</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($exercises as $ex): ?>
      <tr>
        <td><strong><?= e($ex['name']) ?></strong><?= $ex['is_active'] ? '' : ' ' . status_badge('inactive') ?>
          <?php if ($ex['category']): ?><br><span class="muted small"><?= e($ex['category']) ?></span><?php endif; ?>
          <?php if ($ex['instructions']): ?><br><span class="muted small"><?= e(mb_substr($ex['instructions'], 0, 140)) ?></span><?php endif; ?></td>
        <td><?= e($ex['body_region']) ?></td>
        <td class="nowrap"><?= $ex['default_sets'] !== null ? (int)$ex['default_sets'] . ' sets' : '' ?>
          <?= $ex['default_reps'] !== null ? '× ' . (int)$ex['default_reps'] . ' reps' : '' ?>
          <?= $ex['default_duration_min'] !== null ? '· ' . (int)$ex['default_duration_min'] . ' min' : '' ?></td>
        <td><?= e(ucfirst($ex['intensity'])) ?></td>
        <td><?= e($ex['equipment'] ?: '—') ?></td>
        <td><div class="row-actions">
          <?php if (can('exercises.manage')): ?>
          <a class="btn btn-sm btn-ghost" href="?edit=<?= (int)$ex['id'] ?>">Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_exercise">
            <input type="hidden" name="id" value="<?= (int)$ex['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $ex['is_active'] ? 'Hide' : 'Show' ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>

<?php if (can('exercises.manage')): ?>
<div class="grid-2">
  <div class="card">
    <h2><?= $editId ? 'Edit exercise' : 'Add exercise' ?></h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_exercise">
      <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
      <div class="field"><label>Name *</label><input name="name" required maxlength="190" value="<?= $v('name') ?>" placeholder="e.g. McKenzie press-up"></div>
      <div class="form-grid">
        <div class="field"><label>Body region *</label>
          <select name="body_region">
            <?php foreach (body_regions() as $region): ?>
              <option <?= ($edit['body_region'] ?? '') === $region ? 'selected' : '' ?>><?= e($region) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Category</label><input name="category" maxlength="120" value="<?= $v('category') ?>" placeholder="Strengthening / Mobility / Balance…"></div>
        <div class="field"><label>Default sets</label><input type="number" name="default_sets" min="0" max="50" value="<?= $v('default_sets') ?>"></div>
        <div class="field"><label>Default reps</label><input type="number" name="default_reps" min="0" max="500" value="<?= $v('default_reps') ?>"></div>
        <div class="field"><label>Default duration (min)</label><input type="number" name="default_duration_min" min="0" max="600" value="<?= $v('default_duration_min') ?>"></div>
        <div class="field"><label>Intensity</label>
          <select name="intensity">
            <?php foreach (['low', 'moderate', 'high'] as $level): ?>
              <option value="<?= $level ?>" <?= ($edit['intensity'] ?? 'moderate') === $level ? 'selected' : '' ?>><?= ucfirst($level) ?></option>
            <?php endforeach; ?></select></div>
      </div>
      <div class="field"><label>Equipment</label><input name="equipment" maxlength="255" value="<?= $v('equipment') ?>" placeholder="e.g. Resistance band, dumbbell 2 kg, none"></div>
      <div class="field"><label>Instructions</label><textarea name="instructions" rows="3"><?= $v('instructions') ?></textarea></div>
      <div class="field"><label>Precautions</label><textarea name="precautions" rows="2"><?= $v('precautions') ?></textarea></div>
      <label class="checkline mb"><input type="checkbox" name="is_active" value="1"
        <?= !$editId || !empty($edit['is_active']) ? 'checked' : '' ?>> Active</label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editId ? 'Save exercise' : 'Add exercise' ?></button>
        <?php if ($editId): ?><a class="btn btn-ghost" href="<?= e(url('modules/exercises/')) ?>">Cancel edit</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Assessment templates</h2>
    <p class="muted small">Templates appear in the physio assessment form. List the extra fields to
    capture for a body region, one per line (e.g. “SLR right (degrees)”). Values are saved with the assessment.</p>
    <?php if ($templates): ?>
    <ul class="list-rows">
    <?php foreach ($templates as $tpl): ?>
      <li><span><strong><?= e($tpl['name']) ?></strong> <?= $tpl['is_active'] ? '' : status_badge('inactive') ?><br>
        <span class="muted small"><?= e($tpl['body_region']) ?> · <?= e(mb_substr(str_replace("\n", ', ', (string)$tpl['template_fields']), 0, 120)) ?></span></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_template">
          <input type="hidden" name="id" value="<?= (int)$tpl['id'] ?>">
          <button class="btn btn-sm btn-ghost" type="submit"><?= $tpl['is_active'] ? 'Hide' : 'Show' ?></button></form></li>
    <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_template">
      <div class="field"><label>Template name *</label><input name="template_name" required maxlength="190" placeholder="e.g. Lumbar spine assessment"></div>
      <div class="field"><label>Body region *</label>
        <select name="template_region">
          <?php foreach (body_regions() as $region): ?><option><?= e($region) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Template fields (one per line)</label>
        <textarea name="template_fields" rows="4" placeholder="SLR right (degrees)&#10;SLR left (degrees)&#10;Slump test"></textarea></div>
      <div class="field"><label>Instructions</label><textarea name="template_instructions" rows="2"></textarea></div>
      <button class="btn btn-primary" type="submit">Create template</button>
    </form>
  </div>
</div>
<?php endif; ?>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
