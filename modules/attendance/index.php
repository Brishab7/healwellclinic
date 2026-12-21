<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('attendance.view');

$cid = clinic_id();
$pageTitle = 'Attendance & Leave';
$pageSubtitle = 'Daily staff attendance and leave requests · Marking: admin/receptionist · Leave approval: admin';
$activeNav = 'attendance';

if (!db_table_exists('staff_attendance')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Attendance tables are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}
$errors = [];
$statuses = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late',
    'half_day' => 'Half day', 'leave' => 'On leave', 'holiday' => 'Holiday'];
$leaveTypes = ['sick' => 'Sick leave', 'casual' => 'Casual leave', 'annual' => 'Annual leave',
    'unpaid' => 'Unpaid leave', 'other' => 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');

    if ($action === 'mark') {
        if (!can('attendance.manage')) { http_response_code(403); exit('Access denied.'); }
        $date = input('attendance_date');
        if (!valid_date($date)) {
            $errors[] = 'Enter a valid attendance date.';
        } else {
            $statusByStaff = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
            $inByStaff = is_array($_POST['check_in'] ?? null) ? $_POST['check_in'] : [];
            $outByStaff = is_array($_POST['check_out'] ?? null) ? $_POST['check_out'] : [];
            $noteByStaff = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
            $marked = 0;
            try {
                db()->beginTransaction();
                foreach ($statusByStaff as $staffId => $status) {
                    $staffId = (int)$staffId;
                    if (!isset($statuses[$status])) { continue; }
                    if (!q_one('SELECT id FROM staff WHERE id = ? AND clinic_id = ?', [$staffId, $cid])) { continue; }
                    $checkIn = is_scalar($inByStaff[$staffId] ?? null) ? trim((string)$inByStaff[$staffId]) : '';
                    $checkOut = is_scalar($outByStaff[$staffId] ?? null) ? trim((string)$outByStaff[$staffId]) : '';
                    if (($checkIn !== '' && !valid_time($checkIn)) || ($checkOut !== '' && !valid_time($checkOut))) {
                        throw new RuntimeException('Check-in/out times must be valid times.');
                    }
                    $note = is_scalar($noteByStaff[$staffId] ?? null) ? mb_substr(trim((string)$noteByStaff[$staffId]), 0, 255) : '';
                    q('INSERT INTO staff_attendance (clinic_id, staff_id, attendance_date, status, check_in, check_out, notes, recorded_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE status = VALUES(status), check_in = VALUES(check_in),
                         check_out = VALUES(check_out), notes = VALUES(notes), recorded_by = VALUES(recorded_by)',
                        [$cid, $staffId, $date, $status, $checkIn !== '' ? $checkIn . ':00' : null,
                         $checkOut !== '' ? $checkOut . ':00' : null, $note !== '' ? $note : null, current_user()['id']]);
                    $marked++;
                }
                db()->commit();
                log_activity('mark', 'attendance', null, 'Attendance marked for ' . $date . ' (' . $marked . ' staff)');
                flash('success', 'Attendance saved for ' . fmt_date($date) . ' (' . $marked . ' staff).');
                redirect('modules/attendance/?date=' . $date);
            } catch (Throwable $ex) {
                if (db()->inTransaction()) { db()->rollBack(); }
                $errors[] = 'Could not save attendance: ' . $ex->getMessage();
            }
        }
    } elseif ($action === 'leave_create') {
        if (!can('attendance.manage')) { http_response_code(403); exit('Access denied.'); }
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $type = input('leave_type', 'casual');
        $start = input('start_date');
        $end = input('end_date');
        if (!q_one('SELECT id FROM staff WHERE id = ? AND clinic_id = ?', [$staffId, $cid])) {
            $errors[] = 'Select a valid staff member.';
        }
        if (!isset($leaveTypes[$type])) { $errors[] = 'Invalid leave type.'; }
        if (!valid_date($start) || !valid_date($end)) { $errors[] = 'Enter valid leave dates.'; }
        if (valid_date($start) && valid_date($end) && $end < $start) { $errors[] = 'Leave end date cannot be before start date.'; }
        if (($lenErr = too_long('Reason', input('reason'), 255))) { $errors[] = $lenErr; }
        if (!$errors) {
            $days = (int)((strtotime($end) - strtotime($start)) / 86400) + 1;
            if (!empty($_POST['half_day']) && $start === $end) { $days = 0.5; }
            q('INSERT INTO leave_requests (clinic_id, staff_id, leave_type, start_date, end_date, days, reason, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $staffId, $type, $start, $end, $days, input('reason') ?: null, current_user()['id']]);
            $leaveId = (int)db()->lastInsertId();
            log_activity('create', 'attendance', $leaveId, 'Leave requested: ' . $leaveTypes[$type] . ' ' . $start . ' to ' . $end);
            flash('success', 'Leave request saved as Pending — admin approves it below.');
            redirect('modules/attendance/');
        }
    } elseif (in_array($action, ['leave_approve', 'leave_reject', 'leave_cancel'], true)) {
        // Approve/reject is admin-only; cancel is allowed for attendance managers.
        if ($action === 'leave_cancel') {
            if (!can('attendance.manage')) { http_response_code(403); exit('Access denied.'); }
        } elseif (!can('attendance.approve')) {
            http_response_code(403); exit('Access denied: only admin can approve/reject leave.');
        }
        $leaveId = (int)($_POST['leave_id'] ?? 0);
        $leave = q_one(
            "SELECT l.*, s.full_name FROM leave_requests l JOIN staff s ON s.id = l.staff_id
             WHERE l.id = ? AND l.clinic_id = ?",
            [$leaveId, $cid]
        );
        if (!$leave) {
            $errors[] = 'Leave request was not found.';
        } elseif ($leave['status'] !== 'pending' && $action !== 'leave_cancel') {
            $errors[] = 'This leave request was already ' . $leave['status'] . '.';
        } else {
            $newStatus = ['leave_approve' => 'approved', 'leave_reject' => 'rejected', 'leave_cancel' => 'cancelled'][$action];
            try {
                db()->beginTransaction();
                q('UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND clinic_id = ?',
                    [$newStatus, current_user()['id'], $leaveId, $cid]);
                if ($newStatus === 'approved') {
                    // Mirror approved leave into daily attendance (without overwriting a marked present day).
                    $day = strtotime($leave['start_date']);
                    $last = strtotime($leave['end_date']);
                    $guard = 0;
                    while ($day <= $last && $guard < 366) {
                        q("INSERT IGNORE INTO staff_attendance (clinic_id, staff_id, attendance_date, status, notes, recorded_by)
                           VALUES (?, ?, ?, 'leave', ?, ?)",
                            [$cid, $leave['staff_id'], date('Y-m-d', $day),
                             $leaveTypes[$leave['leave_type']] ?? 'Leave', current_user()['id']]);
                        $day = strtotime('+1 day', $day);
                        $guard++;
                    }
                }
                db()->commit();
                log_activity($newStatus, 'attendance', $leaveId, 'Leave ' . $newStatus . ' for ' . $leave['full_name']);
                flash('success', 'Leave ' . $newStatus . ' for ' . $leave['full_name'] . '.');
                redirect('modules/attendance/');
            } catch (Throwable $ex) {
                if (db()->inTransaction()) { db()->rollBack(); }
                $errors[] = 'Could not update leave: ' . $ex->getMessage();
            }
        }
    }
}

$date = valid_date(input('date')) ? input('date') : date('Y-m-d');
$month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : date('Y-m');
$monthStart = $month . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));

$staff = q_all(
    "SELECT s.id, s.full_name, s.position, s.department, a.status, a.check_in, a.check_out, a.notes
     FROM staff s LEFT JOIN staff_attendance a
       ON a.staff_id = s.id AND a.clinic_id = s.clinic_id AND a.attendance_date = ?
     WHERE s.clinic_id = ? AND s.status = 'active' ORDER BY s.full_name",
    [$date, $cid]
);
$summary = q_all(
    "SELECT s.full_name,
       SUM(a.status = 'present') AS present_days, SUM(a.status = 'late') AS late_days,
       SUM(a.status = 'absent') AS absent_days, SUM(a.status = 'half_day') AS half_days,
       SUM(a.status = 'leave') AS leave_days
     FROM staff s LEFT JOIN staff_attendance a
       ON a.staff_id = s.id AND a.attendance_date BETWEEN ? AND ?
     WHERE s.clinic_id = ? AND s.status = 'active'
     GROUP BY s.id, s.full_name ORDER BY s.full_name",
    [$monthStart, $monthEnd, $cid]
);
$leaves = q_all(
    "SELECT l.*, s.full_name, s.position, u.name AS reviewer FROM leave_requests l
     JOIN staff s ON s.id = l.staff_id LEFT JOIN users u ON u.id = l.reviewed_by
     WHERE l.clinic_id = ? ORDER BY (l.status = 'pending') DESC, l.start_date DESC LIMIT 50",
    [$cid]
);
$pendingCount = (int)q_val("SELECT COUNT(*) FROM leave_requests WHERE clinic_id = ? AND status = 'pending'", [$cid]);

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($pendingCount > 0): ?><div class="alert alert-warning"><?= $pendingCount ?> leave request(s) pending admin approval.</div><?php endif; ?>
<?php if (!$staff): ?>
  <div class="alert alert-warning">No active staff records yet.
    <?php if (can('staff.manage')): ?><a href="<?= e(url('modules/staff/')) ?>">Add staff first</a>.<?php else: ?>Ask admin to add staff records.<?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h2>Daily attendance — <?= e(fmt_date($date)) ?></h2></div>
  <form method="get" class="toolbar">
    <div class="field"><label>Date</label><input type="date" name="date" value="<?= e($date) ?>"></div>
    <button class="btn btn-primary" type="submit">Show</button>
    <a class="btn btn-ghost" href="?date=<?= date('Y-m-d') ?>">Today</a>
  </form>

  <?php if ($staff): ?>
  <form method="post" data-guard-submit>
    <?= csrf_field() ?><input type="hidden" name="action" value="mark">
    <input type="hidden" name="attendance_date" value="<?= e($date) ?>">
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Staff</th><th>Status</th><th>Check in</th><th>Check out</th><th>Note</th></tr></thead>
      <tbody>
      <?php foreach ($staff as $s): ?>
        <tr>
          <td><strong><?= e($s['full_name']) ?></strong><br><span class="muted small"><?= e($s['position']) ?><?= $s['department'] ? ' · ' . e($s['department']) : '' ?></span></td>
          <td>
            <?php if (can('attendance.manage')): ?>
            <select name="status[<?= (int)$s['id'] ?>]" aria-label="Status for <?= e($s['full_name']) ?>">
              <?php foreach ($statuses as $k => $label): ?>
                <option value="<?= $k ?>" <?= ($s['status'] ?? 'present') === $k ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?></select>
            <?php else: ?><?= $s['status'] ? status_badge($s['status']) : '<span class="muted">Not marked</span>' ?><?php endif; ?>
          </td>
          <td><?php if (can('attendance.manage')): ?><input type="time" name="check_in[<?= (int)$s['id'] ?>]" value="<?= e(substr((string)($s['check_in'] ?? ''), 0, 5)) ?>"><?php else: ?><?= e(fmt_time($s['check_in'])) ?><?php endif; ?></td>
          <td><?php if (can('attendance.manage')): ?><input type="time" name="check_out[<?= (int)$s['id'] ?>]" value="<?= e(substr((string)($s['check_out'] ?? ''), 0, 5)) ?>"><?php else: ?><?= e(fmt_time($s['check_out'])) ?><?php endif; ?></td>
          <td><?php if (can('attendance.manage')): ?><input name="notes[<?= (int)$s['id'] ?>]" value="<?= e($s['notes'] ?? '') ?>" maxlength="255"><?php else: ?><?= e($s['notes'] ?: '—') ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php if (can('attendance.manage')): ?>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save attendance</button></div>
    <?php endif; ?>
  </form>
  <?php endif; ?>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><h2>Monthly summary</h2></div>
    <form method="get" class="toolbar">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <div class="field"><label>Month</label><input type="month" name="month" value="<?= e($month) ?>"></div>
      <button class="btn btn-primary" type="submit">Show</button>
    </form>
    <?php if (!$summary): ?><p class="muted">No active staff.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Staff</th><th>Present</th><th>Late</th><th>Absent</th><th>Half</th><th>Leave</th></tr></thead>
      <tbody>
      <?php foreach ($summary as $r): ?>
        <tr><td><?= e($r['full_name']) ?></td>
          <td><?= (int)$r['present_days'] ?></td><td><?= (int)$r['late_days'] ?></td>
          <td><?= (int)$r['absent_days'] ?></td><td><?= (int)$r['half_days'] ?></td>
          <td><?= (int)$r['leave_days'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <?php if (can('attendance.manage') && $staff): ?>
  <div class="card">
    <h2>New leave request</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="leave_create">
      <div class="form-grid">
        <div class="field"><label>Staff member *</label>
          <select name="staff_id" required><option value="0">Select staff…</option>
            <?php foreach ($staff as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['full_name']) ?> (<?= e($s['position']) ?>)</option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>Leave type</label>
          <select name="leave_type">
            <?php foreach ($leaveTypes as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>From *</label><input type="date" name="start_date" required value="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label>To *</label><input type="date" name="end_date" required value="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="field"><label>Reason</label><input name="reason" maxlength="255"></div>
      <label class="checkline mb"><input type="checkbox" name="half_day" value="1"> Half day (single date only)</label>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Submit leave request</button></div>
    </form>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Leave requests</h2>
  <?php if (!$leaves): ?><p class="muted">No leave requests yet.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Staff</th><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($leaves as $l): ?>
      <tr>
        <td><strong><?= e($l['full_name']) ?></strong><br><span class="muted small"><?= e($l['position']) ?></span></td>
        <td><?= e($leaveTypes[$l['leave_type']] ?? ucfirst($l['leave_type'])) ?></td>
        <td class="nowrap"><?= e(fmt_date($l['start_date'])) ?> – <?= e(fmt_date($l['end_date'])) ?></td>
        <td><?= rtrim(rtrim(number_format((float)$l['days'], 2), '0'), '.') ?></td>
        <td><?= e($l['reason'] ?: '—') ?><?= $l['reviewer'] ? '<br><span class="muted small">Reviewed by ' . e($l['reviewer']) . '</span>' : '' ?></td>
        <td><?= status_badge($l['status']) ?></td>
        <td><div class="row-actions">
          <?php if ($l['status'] === 'pending' && can('attendance.approve')): ?>
          <form method="post" data-confirm="Approve this leave? Days will be marked On leave in attendance.">
            <?= csrf_field() ?><input type="hidden" name="action" value="leave_approve"><input type="hidden" name="leave_id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-sm btn-teal" type="submit">Approve</button></form>
          <form method="post" data-confirm="Reject this leave request?">
            <?= csrf_field() ?><input type="hidden" name="action" value="leave_reject"><input type="hidden" name="leave_id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Reject</button></form>
          <?php endif; ?>
          <?php if (in_array($l['status'], ['pending', 'approved'], true) && can('attendance.manage')): ?>
          <form method="post" data-confirm="Cancel this leave request?">
            <?= csrf_field() ?><input type="hidden" name="action" value="leave_cancel"><input type="hidden" name="leave_id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Cancel</button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
