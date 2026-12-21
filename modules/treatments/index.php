<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('treatments.view');
$cid = clinic_id();
$user = current_user();
$statusFilter = input('status');
$q = input('q');

$where = ['t.clinic_id = ?'];
$params = [$cid];
if ($user['role'] === 'doctor') { $where[] = 't.doctor_id = ?'; $params[] = my_doctor_id() ?? 0; }
if (in_array($statusFilter, ['active', 'completed', 'paused', 'cancelled'], true)) {
    $where[] = 't.status = ?'; $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(p.full_name LIKE ? OR p.patient_code LIKE ? OR t.main_complaint LIKE ? OR t.diagnosis LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(20);
$total = (int)q_val("SELECT COUNT(*) FROM treatment_plans t JOIN patients p ON p.id=t.patient_id WHERE $whereSql", $params);
$plans = q_all(
    "SELECT t.*, p.full_name AS patient_name, p.patient_code, d.full_name AS doctor_name,
       (SELECT COUNT(*) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.status='completed') AS done,
       (SELECT MAX(session_date) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.status='completed') AS last_visit,
       (SELECT MIN(next_appointment_date) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.next_appointment_date >= CURDATE()) AS next_visit
     FROM treatment_plans t JOIN patients p ON p.id=t.patient_id JOIN doctors d ON d.id=t.doctor_id
     WHERE $whereSql ORDER BY (t.status='active') DESC, t.id DESC LIMIT $perPage OFFSET $offset",
    $params
);

$pageTitle = 'Treatment Plans';
$pageSubtitle = $user['role'] === 'doctor' ? 'Your assigned treatment plans' : 'Physiotherapy plans, session progress and follow-ups';
$activeNav = 'treatments';
$pageActions = '<a class="btn btn-primary" href="' . e(url('modules/treatments/form.php')) . '">+ New treatment plan</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:220px"><label>Search patient / complaint / diagnosis</label>
      <input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label>Status</label>
      <select name="status"><option value="">All</option>
        <?php foreach (['active', 'completed', 'paused', 'cancelled'] as $s): ?>
          <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$plans): ?>
    <div class="empty-state"><h2>No treatment plans</h2><p>Create a plan after assessment to track sessions and progress.</p>
    <a class="btn btn-primary" href="<?= e(url('modules/treatments/form.php')) ?>">+ New treatment plan</a></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Patient</th><th>Complaint / Diagnosis</th><th>Physio</th><th>Sessions</th><th>Progress</th><th>Last / Next visit</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($plans as $t): $pct = $t['planned_sessions'] > 0 ? min(100, round($t['done'] / $t['planned_sessions'] * 100)) : 0; ?>
      <tr>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $t['patient_id'] . '&tab=treatments')) ?>"><strong><?= e($t['patient_name']) ?></strong></a><br>
          <span class="muted small"><?= e($t['patient_code']) ?></span></td>
        <td><?= e($t['main_complaint']) ?><br><span class="muted small"><?= e($t['diagnosis'] ?: '—') ?></span></td>
        <td><?= e($t['doctor_name']) ?></td>
        <td class="nowrap"><?= (int)$t['done'] ?> / <?= (int)$t['planned_sessions'] ?> done<br>
          <span class="muted small"><?= max(0, $t['planned_sessions'] - $t['done']) ?> remaining</span></td>
        <td><div class="progress"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div><span class="small muted"><?= $pct ?>%</span></td>
        <td class="nowrap"><?= e(fmt_date($t['last_visit'])) ?><br><span class="muted small">Next: <?= e(fmt_date($t['next_visit'])) ?></span></td>
        <td><?= status_badge($t['status']) ?></td>
        <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/treatments/view.php?id=' . $t['id'])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'status' => $statusFilter]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
