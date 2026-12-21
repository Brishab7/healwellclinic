<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('physio.view');

$cid = clinic_id();
$user = current_user();
$pageTitle = 'Physio Assessments';
$pageSubtitle = 'Pain, ROM, strength, posture, diagnosis, goals and recovery progress · Clinical — admin/doctor only';
$activeNav = 'physio';
$pageActions = can('physio.manage')
    ? '<a class="btn btn-primary" href="' . e(url('modules/physio/form.php')) . '">+ New assessment</a>' : '';

if (!db_table_exists('physio_assessments')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Physio tables are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}

$q = input('q');
$status = input('status');
$where = ['a.clinic_id = ?'];
$params = [$cid];
if ($user['role'] === 'doctor') {
    $where[] = 'a.doctor_id = ?';
    $params[] = my_doctor_id() ?? 0;
}
if (in_array($status, ['active', 'completed', 'discharged', 'paused'], true)) {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(p.full_name LIKE ? OR p.phone LIKE ? OR p.patient_code LIKE ? OR a.chief_complaint LIKE ? OR a.diagnosis LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(20);
$total = (int)q_val(
    "SELECT COUNT(*) FROM physio_assessments a JOIN patients p ON p.id = a.patient_id WHERE $whereSql",
    $params
);
$rows = q_all(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, p.phone, d.full_name AS doctor_name,
       (SELECT COUNT(*) FROM physio_sessions s WHERE s.assessment_id = a.id) AS session_count,
       (SELECT s2.pain_after FROM physio_sessions s2 WHERE s2.assessment_id = a.id
          AND s2.pain_after IS NOT NULL ORDER BY s2.session_date DESC, s2.id DESC LIMIT 1) AS latest_pain
     FROM physio_assessments a
     JOIN patients p ON p.id = a.patient_id
     LEFT JOIN doctors d ON d.id = a.doctor_id
     WHERE $whereSql ORDER BY a.assessment_date DESC, a.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$doctorSql = $user['role'] === 'doctor' ? ' AND doctor_id = ' . (int)(my_doctor_id() ?? 0) : '';
$activeCount = (int)q_val("SELECT COUNT(*) FROM physio_assessments WHERE clinic_id = ? AND status = 'active'$doctorSql", [$cid]);
$reviewDue = (int)q_val(
    "SELECT COUNT(*) FROM physio_assessments WHERE clinic_id = ? AND status = 'active'
       AND review_date IS NOT NULL AND review_date <= CURDATE()$doctorSql",
    [$cid]
);

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Active assessments</div><div class="stat-value"><?= $activeCount ?></div></div>
  <div class="stat-card <?= $reviewDue > 0 ? 'amber' : 'green' ?>"><div class="stat-label">Review due / overdue</div><div class="stat-value"><?= $reviewDue ?></div></div>
  <div class="stat-card blue"><div class="stat-label">Records (this filter)</div><div class="stat-value"><?= $total ?></div></div>
</div>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:220px"><label>Search patient / complaint / diagnosis</label>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, phone, patient ID, back pain…"></div>
    <div class="field"><label>Status</label>
      <select name="status"><option value="">All statuses</option>
        <?php foreach (['active', 'paused', 'completed', 'discharged'] as $s): ?>
          <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= e(url('modules/physio/')) ?>">Clear</a><?php endif; ?>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><h2>No physio assessments</h2>
      <p>Record the first assessment: pain scale/location/duration, ROM, strength, posture, diagnosis and goals.</p>
      <?php if (can('physio.manage')): ?><a class="btn btn-primary" href="<?= e(url('modules/physio/form.php')) ?>">+ New assessment</a><?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Patient</th><th>Complaint / Diagnosis</th><th>Pain (start → latest)</th><th>Sessions</th><th>Physio</th><th>Review</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('modules/physio/view.php?id=' . $r['id'])) ?>"><strong><?= e($r['patient_name']) ?></strong></a><br>
          <span class="muted small"><?= e($r['patient_code']) ?> · <?= e($r['phone']) ?> · <?= e(fmt_date($r['assessment_date'])) ?></span></td>
        <td><?= e($r['chief_complaint']) ?><br><span class="muted small"><?= e($r['diagnosis'] ?: '—') ?><?= $r['pain_location'] ? ' · ' . e($r['pain_location']) : '' ?></span></td>
        <td class="nowrap"><?= $r['pain_scale'] !== null ? (int)$r['pain_scale'] . '/10' : '—' ?>
          → <?= $r['latest_pain'] !== null ? (int)$r['latest_pain'] . '/10' : '—' ?></td>
        <td><?= (int)$r['session_count'] ?></td>
        <td><?= e($r['doctor_name'] ?: '—') ?></td>
        <td class="nowrap"><?= e(fmt_date($r['review_date'])) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/physio/view.php?id=' . $r['id'])) ?>">Open</a>
          <?php if (can('physio.manage')): ?><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/physio/form.php?id=' . $r['id'])) ?>">Edit</a><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'status' => $status]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
