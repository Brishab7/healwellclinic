<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('appointments.view');

$cid = clinic_id();
$user = current_user();
$statuses = ['booked', 'confirmed', 'checked_in', 'in_progress', 'completed', 'no_show', 'cancelled', 'rescheduled', 'pending_approval'];

// Status change (server-side permission + doctor ownership check)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('appointments.manage')) { http_response_code(403); exit('Access denied.'); }
    $id = (int)($_POST['id'] ?? 0);
    $status = input('status');
    $appt = q_one('SELECT * FROM appointments WHERE id=? AND clinic_id=?', [$id, $cid]);
    if ($appt && in_array($status, $statuses, true)) {
        if ($user['role'] === 'doctor' && (int)$appt['doctor_id'] !== (my_doctor_id() ?? 0)) {
            http_response_code(403); exit('Access denied: not your appointment.');
        }
        q('UPDATE appointments SET status=?, updated_by=? WHERE id=? AND clinic_id=?', [$status, $user['id'], $id, $cid]);
        log_activity('status', 'appointments', $id, 'Appointment #' . $id . ' marked ' . str_replace('_', ' ', $status));
        flash('success', 'Appointment marked ' . ucwords(str_replace('_', ' ', $status)) . '.');
    }
    redirect('modules/appointments/?' . http_build_query(array_filter([
        'date' => input('return_date'), 'view' => input('return_view'), 'status' => input('return_status'),
    ])));
}

$view = input('view', 'list');
if (!in_array($view, ['list', 'week'], true)) { $view = 'list'; }
$date = valid_date(input('date')) ? input('date') : date('Y-m-d');
$statusFilter = input('status');
$doctorFilter = (int)($_GET['doctor_id'] ?? 0);
$q = input('q');

$where = ['a.clinic_id = ?'];
$params = [$cid];
if ($user['role'] === 'doctor') {
    $where[] = 'a.doctor_id = ?';
    $params[] = my_doctor_id() ?? 0;
} elseif ($doctorFilter > 0) {
    $where[] = 'a.doctor_id = ?';
    $params[] = $doctorFilter;
}
if ($statusFilter !== '' && in_array($statusFilter, $statuses, true)) {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(p.full_name LIKE ? OR p.phone LIKE ? OR p.patient_code LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));
$weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));
if ($view === 'week') {
    $where[] = 'a.appointment_date BETWEEN ? AND ?';
    $params[] = $weekStart; $params[] = $weekEnd;
} else {
    $where[] = 'a.appointment_date = ?';
    $params[] = $date;
}
$whereSql = implode(' AND ', $where);
$rows = q_all(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, p.phone, d.full_name AS doctor_name
     FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id
     WHERE $whereSql ORDER BY a.appointment_date, a.start_time LIMIT 300",
    $params
);
$doctors = q_all('SELECT id, full_name FROM doctors WHERE clinic_id=? AND is_active=1 ORDER BY full_name', [$cid]);

$pageTitle = 'Appointments';
$pageSubtitle = $view === 'week'
    ? 'Week of ' . fmt_date($weekStart) . ' – ' . fmt_date($weekEnd)
    : fmt_date($date) . ' · Clinic hours ' . fmt_time(setting('open_time', '08:00')) . ' – ' . fmt_time(setting('close_time', '20:00')) . ', Saturday closed';
$activeNav = 'appointments';
$pageActions = '<a class="btn btn-primary" href="' . e(url('modules/appointments/form.php')) . '">+ Book appointment</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <form method="get" class="toolbar">
    <input type="hidden" name="view" value="<?= e($view) ?>">
    <div class="field"><label>Date</label><input type="date" name="date" value="<?= e($date) ?>"></div>
    <?php if ($user['role'] !== 'doctor'): ?>
    <div class="field"><label>Doctor</label>
      <select name="doctor_id"><option value="0">All doctors</option>
        <?php foreach ($doctors as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $doctorFilter === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['full_name']) ?></option><?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="field"><label>Status</label>
      <select name="status"><option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field" style="flex:1;min-width:180px"><label>Search patient</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name / phone / ID"></div>
    <button class="btn btn-primary" type="submit">Filter</button>
    <a class="btn btn-ghost" href="?date=<?= date('Y-m-d') ?>&view=<?= e($view) ?>">Today</a>
    <span style="margin-left:auto" class="row-actions">
      <a class="btn <?= $view === 'list' ? 'btn-primary' : 'btn-ghost' ?>" href="?view=list&date=<?= e($date) ?>">Day list</a>
      <a class="btn <?= $view === 'week' ? 'btn-primary' : 'btn-ghost' ?>" href="?view=week&date=<?= e($date) ?>">Week view</a>
    </span>
  </form>

  <?php if ($view === 'week'): ?>
    <div class="week-grid">
      <?php for ($i = 0; $i < 7; $i++): $day = date('Y-m-d', strtotime($weekStart . " +$i days")); ?>
      <div class="week-day<?= $day === date('Y-m-d') ? ' today' : '' ?>">
        <h4><?= e(date('D d M', strtotime($day))) ?><?= date('w', strtotime($day)) === '6' ? ' · Closed' : '' ?></h4>
        <?php $dayRows = array_filter($rows, function ($r) use ($day) { return $r['appointment_date'] === $day; }); ?>
        <?php if (!$dayRows): ?><span class="muted small">No appointments</span><?php endif; ?>
        <?php foreach ($dayRows as $r): ?>
          <a class="week-appt<?= $r['status'] === 'cancelled' ? ' cancelled' : '' ?>" href="<?= e(url('modules/appointments/form.php?id=' . $r['id'])) ?>">
            <strong><?= e(fmt_time($r['start_time'])) ?></strong> <?= e($r['patient_name']) ?><br>
            <span class="muted"><?= e($r['doctor_name']) ?> · <?= e(ucwords(str_replace('_', ' ', $r['status']))) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endfor; ?>
    </div>
  <?php elseif (!$rows): ?>
    <div class="empty-state"><h2>No appointments</h2><p>Nothing booked for this filter. <a href="<?= e(url('modules/appointments/form.php?date=' . $date)) ?>">Book an appointment</a>.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Type / Reason</th><th>Source</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><strong><?= e(fmt_time($r['start_time'])) ?></strong><br><span class="muted small">to <?= e(fmt_time($r['end_time'])) ?></span></td>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $r['patient_id'] . '&tab=appointments')) ?>"><strong><?= e($r['patient_name']) ?></strong></a><br>
          <span class="muted small"><?= e($r['patient_code']) ?> · <?= e($r['phone']) ?></span></td>
        <td><?= e($r['doctor_name']) ?></td>
        <td><?= e($r['type']) ?><br><span class="muted small"><?= e($r['reason'] ?: '—') ?></span></td>
        <td><?= e(ucwords(str_replace('_', ' ', $r['booking_source']))) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/appointments/form.php?id=' . $r['id'])) ?>">Edit / Reschedule</a>
          <?php if (can('appointments.manage') && !in_array($r['status'], ['completed', 'cancelled'], true)): ?>
          <form method="post" style="display:flex;gap:5px">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="return_date" value="<?= e($date) ?>">
            <input type="hidden" name="return_view" value="<?= e($view) ?>">
            <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
            <select name="status" aria-label="Change status" style="padding:5px;border:1px solid var(--border);border-radius:7px;background:var(--card);color:var(--text)">
              <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-teal" type="submit">Set</button>
          </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
