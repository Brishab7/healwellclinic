<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.view');

$cid = clinic_id();
$user = current_user();

// Archive / restore (never hard-delete: clinical & financial history must survive)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('patients.manage')) { http_response_code(403); exit('Access denied.'); }
    $id = (int)($_POST['id'] ?? 0);
    $action = input('action');
    $patient = q_one('SELECT * FROM patients WHERE id=? AND clinic_id=?', [$id, $cid]);
    if ($patient && in_array($action, ['archive', 'restore'], true)) {
        q('UPDATE patients SET is_archived=? WHERE id=? AND clinic_id=?', [$action === 'archive' ? 1 : 0, $id, $cid]);
        log_activity($action, 'patients', $id, ($action === 'archive' ? 'Archived' : 'Restored') . ' patient ' . $patient['full_name']);
        flash('success', 'Patient ' . ($action === 'archive' ? 'archived' : 'restored') . ': ' . $patient['full_name']);
    }
    redirect('modules/patients/' . (input('show') === 'archived' ? '?show=archived' : ''));
}

$q = input('q');
$show = input('show', 'active');
$where = ['p.clinic_id = ?'];
$params = [$cid];
$where[] = $show === 'archived' ? 'p.is_archived = 1' : 'p.is_archived = 0';
if ($q !== '') {
    $where[] = '(p.full_name LIKE ? OR p.phone LIKE ? OR p.alt_phone LIKE ? OR p.patient_code LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($user['role'] === 'doctor') {
    $where[] = '(EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=p.id AND a.doctor_id=?) OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=p.id AND t.doctor_id=?))';
    $params[] = my_doctor_id() ?? 0;
    $params[] = my_doctor_id() ?? 0;
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(20);
$total = (int)q_val("SELECT COUNT(*) FROM patients p WHERE $whereSql", $params);
$patients = q_all(
    "SELECT p.*,
       (SELECT COALESCE(SUM(total-paid_amount),0) FROM invoices i WHERE i.patient_id=p.id AND i.status IN ('unpaid','partially_paid')) AS due,
       (SELECT MAX(appointment_date) FROM appointments a WHERE a.patient_id=p.id AND a.status='completed') AS last_visit
     FROM patients p WHERE $whereSql ORDER BY p.id DESC LIMIT $perPage OFFSET $offset",
    $params
);

$pageTitle = 'Patients';
$pageSubtitle = $user['role'] === 'doctor' ? 'Patients assigned to you' : 'Register, search and manage patient records';
$activeNav = 'patients';
$pageActions = can('patients.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/patients/form.php')) . '">+ Register patient</a>' : '';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:220px"><label>Search name / phone / patient ID</label>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="e.g. Ram, 98560…, HW-P-000001"></div>
    <div class="field"><label>Show</label>
      <select name="show">
        <option value="active" <?= $show !== 'archived' ? 'selected' : '' ?>>Active patients</option>
        <option value="archived" <?= $show === 'archived' ? 'selected' : '' ?>>Archived</option>
      </select></div>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== '' || $show === 'archived'): ?><a class="btn btn-ghost" href="<?= e(url('modules/patients/')) ?>">Clear</a><?php endif; ?>
  </form>

  <?php if (!$patients): ?>
    <div class="empty-state"><h2>No patients found</h2>
      <p><?= $q !== '' ? 'Try a different name, phone number or patient ID.' : 'Register your first patient to get started.' ?></p>
      <?php if (can('patients.manage')): ?><a class="btn btn-primary" href="<?= e(url('modules/patients/form.php')) ?>">+ Register patient</a><?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Patient</th><th>Phone</th><th>Age / Gender</th><th>Registered</th><th>Last visit</th><?php if (can('billing.view')): ?><th>Due</th><?php endif; ?><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($patients as $p): $age = age_from_dob($p['dob']); ?>
      <tr>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $p['id'])) ?>"><strong><?= e($p['full_name']) ?></strong></a><br>
          <span class="muted small"><?= e($p['patient_code']) ?></span></td>
        <td class="nowrap"><?= e($p['phone']) ?></td>
        <td><?= $age !== null ? $age . ' yrs' : '—' ?> / <?= e(ucfirst($p['gender'] ?? '—')) ?></td>
        <td class="nowrap"><?= e(fmt_date($p['registered_on'])) ?></td>
        <td class="nowrap"><?= e(fmt_date($p['last_visit'])) ?></td>
        <?php if (can('billing.view')): ?><td><?= (float)$p['due'] > 0 ? '<strong>' . e(money($p['due'])) . '</strong>' : '<span class="muted">—</span>' ?></td><?php endif; ?>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/patients/view.php?id=' . $p['id'])) ?>">View</a>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/appointments/form.php?patient_id=' . $p['id'])) ?>">Book</a>
          <?php if (can('patients.manage')): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/patients/form.php?id=' . $p['id'])) ?>">Edit</a>
            <form method="post" data-confirm="<?= $p['is_archived'] ? 'Restore this patient to the active list?' : 'Archive this patient? History is kept, they just leave the active list.' ?>">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="action" value="<?= $p['is_archived'] ? 'restore' : 'archive' ?>">
              <input type="hidden" name="show" value="<?= e($show) ?>">
              <button class="btn btn-sm btn-ghost" type="submit"><?= $p['is_archived'] ? 'Restore' : 'Archive' ?></button>
            </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'show' => $show]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
