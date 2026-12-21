<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('doctors.view');
$cid = clinic_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('doctors.manage')) { http_response_code(403); exit('Access denied.'); }
    $id = (int)($_POST['id'] ?? 0);
    $doctor = q_one('SELECT * FROM doctors WHERE id=? AND clinic_id=?', [$id, $cid]);
    if ($doctor) {
        q('UPDATE doctors SET is_active = 1 - is_active WHERE id=? AND clinic_id=?', [$id, $cid]);
        log_activity('update', 'doctors', $id, 'Doctor ' . $doctor['full_name'] . ' ' . ($doctor['is_active'] ? 'deactivated' : 'activated'));
        flash('success', 'Doctor ' . ($doctor['is_active'] ? 'deactivated' : 'activated') . '.');
    }
    redirect('modules/doctors/');
}

$doctors = q_all(
    "SELECT d.*, u.email AS login_email,
       (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id=d.id AND a.appointment_date=CURDATE() AND a.status NOT IN ('cancelled','no_show','rescheduled')) AS today_count,
       (SELECT COUNT(*) FROM treatment_plans t WHERE t.doctor_id=d.id AND t.status='active') AS active_plans
     FROM doctors d LEFT JOIN users u ON u.id=d.user_id
     WHERE d.clinic_id=? ORDER BY d.is_active DESC, d.full_name",
    [$cid]
);
$dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

$pageTitle = 'Doctors & Physiotherapists';
$pageSubtitle = 'Clinical team, working days and login linking';
$activeNav = 'doctors';
$pageActions = can('doctors.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/doctors/form.php')) . '">+ Add doctor</a>' : '';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <?php if (!$doctors): ?>
    <div class="empty-state"><h2>No doctors yet</h2><p>Add the physiotherapist(s) so appointments and treatment plans can be assigned.</p>
    <?php if (can('doctors.manage')): ?><a class="btn btn-primary" href="<?= e(url('modules/doctors/form.php')) ?>">+ Add doctor</a><?php endif; ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Doctor</th><th>Qualification / Specialization</th><th>Contact</th><th>Working days & hours</th><th>Today</th><th>Active plans</th><th>Status</th><?php if (can('doctors.manage')): ?><th>Actions</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($doctors as $d): ?>
      <tr>
        <td><strong><?= e($d['full_name']) ?></strong>
          <?php if ($d['registration_no']): ?><br><span class="muted small">Reg: <?= e($d['registration_no']) ?></span><?php endif; ?>
          <br><span class="muted small"><?= $d['login_email'] ? 'Login: ' . e($d['login_email']) : 'No login linked' ?></span></td>
        <td><?= e($d['qualification'] ?: '—') ?><br><span class="muted small"><?= e($d['specialization'] ?: '') ?></span></td>
        <td><?= e($d['phone'] ?: '—') ?><br><span class="muted small"><?= e($d['email'] ?: '') ?></span></td>
        <td><?= e(implode(', ', array_map(function ($n) use ($dayNames) { return $dayNames[(int)$n] ?? $n; }, array_filter(explode(',', $d['working_days']), 'strlen')))) ?>
          <br><span class="muted small"><?= e(fmt_time($d['start_time'])) ?> – <?= e(fmt_time($d['end_time'])) ?></span></td>
        <td><?= (int)$d['today_count'] ?> appt(s)</td>
        <td><?= (int)$d['active_plans'] ?></td>
        <td><?= status_badge($d['is_active'] ? 'active' : 'inactive') ?></td>
        <?php if (can('doctors.manage')): ?>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/doctors/form.php?id=' . $d['id'])) ?>">Edit</a>
          <form method="post" data-confirm="<?= $d['is_active'] ? 'Deactivate this doctor? Existing appointments stay, new bookings will not list them.' : 'Activate this doctor?' ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $d['is_active'] ? 'Deactivate' : 'Activate' ?></button>
          </form>
        </div></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
