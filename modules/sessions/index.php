<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('treatments.view');
$cid = clinic_id();
$user = current_user();
$where = 's.clinic_id = ?';
$params = [$cid];
if ($user['role'] === 'doctor') { $where .= ' AND s.doctor_id = ?'; $params[] = my_doctor_id() ?? 0; }
[$page, $perPage, $offset] = page_params(25);
$total = (int)q_val("SELECT COUNT(*) FROM therapy_sessions s WHERE $where", $params);
$rows = q_all(
    "SELECT s.*, p.full_name AS patient_name, t.main_complaint, d.full_name AS doctor_name
     FROM therapy_sessions s JOIN patients p ON p.id=s.patient_id
     JOIN treatment_plans t ON t.id=s.treatment_plan_id JOIN doctors d ON d.id=s.doctor_id
     WHERE $where ORDER BY s.session_date DESC, s.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$pageTitle = 'Therapy Sessions';
$pageSubtitle = 'Recent sessions across all treatment plans';
$activeNav = 'treatments';
$pageActions = '<a class="btn btn-primary" href="' . e(url('modules/sessions/form.php')) . '">+ Record session</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <?php if (!$rows): ?><div class="empty-state"><h2>No sessions yet</h2><p>Record the first therapy session from a treatment plan.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date</th><th>Patient</th><th>Plan</th><th>#</th><th>Therapy</th><th>Physio</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= e(fmt_date($r['session_date'])) ?></td>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $r['patient_id'] . '&tab=sessions')) ?>"><?= e($r['patient_name']) ?></a></td>
        <td><?= e($r['main_complaint']) ?></td><td><?= (int)$r['session_no'] ?></td>
        <td><?= e(mb_strimwidth((string)($r['therapy_performed'] ?? '—'), 0, 70, '…')) ?></td>
        <td><?= e($r['doctor_name']) ?></td><td><?= status_badge($r['status']) ?></td>
        <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/treatments/view.php?id=' . $r['treatment_plan_id'])) ?>">Plan</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
