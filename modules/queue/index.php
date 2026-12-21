<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('queue.view');

$cid = clinic_id();
$user = current_user();
$date = valid_date(input('date')) ? input('date') : date('Y-m-d');
$hasQueue = db_column_exists('appointments', 'queue_status');

$pageTitle = 'Patient Queue';
$pageSubtitle = 'Waiting-room flow for ' . fmt_date($date) . ' · Not arrived → Waiting → Called → In room → In treatment → Completed';
$activeNav = 'queue';

if (!$hasQueue) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Queue columns are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21-advanced.sql</code> (backup first), then reload. '
        . 'Appointments keep working without it.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('queue.manage')) { http_response_code(403); exit('Access denied.'); }
    $id = (int)($_POST['id'] ?? 0);
    $queueStatus = input('queue_status');
    if (!isset(queue_statuses()[$queueStatus])) {
        flash('error', 'Invalid queue status.');
        redirect('modules/queue/?date=' . $date);
    }
    $appt = q_one('SELECT * FROM appointments WHERE id = ? AND clinic_id = ?', [$id, $cid]);
    if (!$appt) { http_response_code(404); exit('Appointment not found.'); }
    if ($user['role'] === 'doctor' && (int)$appt['doctor_id'] !== (my_doctor_id() ?? 0)) {
        http_response_code(403); exit('Access denied: not your appointment.');
    }
    // Keep appointment status in sync for the states that overlap.
    $apptStatus = $appt['status'];
    if ($queueStatus === 'waiting' || $queueStatus === 'called' || $queueStatus === 'in_room') {
        $apptStatus = 'checked_in';
    } elseif ($queueStatus === 'in_treatment') {
        $apptStatus = 'in_progress';
    } elseif ($queueStatus === 'completed') {
        $apptStatus = 'completed';
    } elseif ($queueStatus === 'no_show') {
        $apptStatus = 'no_show';
    }
    $queueNo = $appt['queue_no'];
    if ($queueStatus === 'waiting' && empty($queueNo)) {
        $queueNo = (int)q_val('SELECT COALESCE(MAX(queue_no),0) FROM appointments WHERE clinic_id = ? AND appointment_date = ?',
            [$cid, $appt['appointment_date']]) + 1;
    }
    q('UPDATE appointments SET queue_status = ?, queue_no = ?, status = ?, updated_by = ?,
         checked_in_at = CASE WHEN ? IN (\'waiting\',\'called\',\'in_room\') AND checked_in_at IS NULL THEN NOW() ELSE checked_in_at END,
         called_at = CASE WHEN ? = \'called\' THEN NOW() ELSE called_at END
       WHERE id = ? AND clinic_id = ?',
        [$queueStatus, $queueNo, $apptStatus, $user['id'], $queueStatus, $queueStatus, $id, $cid]);
    log_activity('queue', 'appointments', $id, 'Queue: appointment #' . $id . ' -> ' . queue_statuses()[$queueStatus]);
    flash('success', 'Queue updated: ' . queue_statuses()[$queueStatus] . ($queueNo ? ' · Token #' . $queueNo : ''));
    redirect('modules/queue/?date=' . $appt['appointment_date']);
}

$where = ['a.clinic_id = ?', 'a.appointment_date = ?', "a.status NOT IN ('cancelled','rescheduled')"];
$params = [$cid, $date];
if ($user['role'] === 'doctor') {
    $where[] = 'a.doctor_id = ?';
    $params[] = my_doctor_id() ?? 0;
}
$rows = q_all(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, p.phone, d.full_name AS doctor_name
     FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN doctors d ON d.id = a.doctor_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(a.queue_status,'in_treatment','in_room','called','waiting','not_arrived','completed','left','no_show'),
              a.queue_no IS NULL, a.queue_no, a.start_time",
    $params
);
$counts = [];
foreach ($rows as $r) {
    $counts[$r['queue_status']] = ($counts[$r['queue_status']] ?? 0) + 1;
}

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <?php foreach (['waiting', 'called', 'in_room', 'in_treatment', 'completed', 'not_arrived'] as $qs): ?>
  <div class="stat-card"><div class="stat-label"><?= e(queue_statuses()[$qs]) ?></div>
    <div class="stat-value"><?= (int)($counts[$qs] ?? 0) ?></div></div>
  <?php endforeach; ?>
</div>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field"><label>Date</label><input type="date" name="date" value="<?= e($date) ?>"></div>
    <button class="btn btn-primary" type="submit">Show</button>
    <a class="btn btn-ghost" href="?date=<?= date('Y-m-d') ?>">Today</a>
    <a class="btn btn-ghost" href="<?= e(url('modules/appointments/?date=' . $date)) ?>">Appointments</a>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><h2>No queue for this date</h2><p>No active appointments. Book one from Appointments.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Token</th><th>Time</th><th>Patient</th><th>Doctor / Room</th><th>Queue status</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= $r['queue_no'] ? '#' . (int)$r['queue_no'] : '—' ?></strong></td>
        <td class="nowrap"><?= e(fmt_time($r['start_time'])) ?></td>
        <td><strong><?= e($r['patient_name']) ?></strong><br>
          <span class="muted small"><?= e($r['patient_code']) ?> · <?= e($r['phone']) ?></span></td>
        <td><?= e($r['doctor_name']) ?><?= !empty($r['room']) ? '<br><span class="muted small">' . e($r['room']) . '</span>' : '' ?></td>
        <td><?= status_badge($r['queue_status']) ?>
          <?php if (!empty($r['checked_in_at'])): ?><br><span class="muted small">In <?= e(date('h:i A', strtotime($r['checked_in_at']))) ?></span><?php endif; ?></td>
        <td>
          <?php if (can('queue.manage')): ?>
          <form method="post" style="display:flex;gap:5px">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="date" value="<?= e($date) ?>">
            <select name="queue_status" aria-label="Queue status">
              <?php foreach (queue_statuses() as $k => $label): ?>
                <option value="<?= $k ?>" <?= $r['queue_status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-teal" type="submit">Set</button>
          </form>
          <?php else: ?><span class="muted small">View only</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <p class="muted small mt">Marking Waiting issues the next token number for the day.
  Queue changes also update the appointment status (checked-in / in-progress / completed / no-show).</p>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
