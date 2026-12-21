<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('appointments.manage');

$cid = clinic_id();
$user = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$appt = null;
if ($id) {
    $appt = q_one('SELECT * FROM appointments WHERE id=? AND clinic_id=?', [$id, $cid]);
    if (!$appt) { http_response_code(404); exit('Appointment not found.'); }
    if ($user['role'] === 'doctor' && (int)$appt['doctor_id'] !== (my_doctor_id() ?? 0)) {
        http_response_code(403); exit('Access denied: not your appointment.');
    }
}
// Include the appointment's current patient/doctor (and a preselected patient) even if
// since archived/deactivated, so editing never silently drops or reassigns them.
$keepPatientId = (int)($appt['patient_id'] ?? ($_GET['patient_id'] ?? 0));
$keepDoctorId = (int)($appt['doctor_id'] ?? 0);
$patients = q_all(
    'SELECT id, full_name, patient_code, phone, is_archived FROM patients
     WHERE clinic_id=? AND (is_archived=0 OR id=?) ORDER BY full_name LIMIT 1000',
    [$cid, $keepPatientId]
);
$doctors = q_all(
    'SELECT * FROM doctors WHERE clinic_id=? AND (is_active=1 OR id=?) ORDER BY full_name',
    [$cid, $keepDoctorId]
);
$statuses = ['booked', 'confirmed', 'checked_in', 'in_progress', 'completed', 'no_show', 'cancelled', 'rescheduled', 'pending_approval'];
$errors = [];
$values = $appt ?? [
    'patient_id' => (int)($_GET['patient_id'] ?? 0),
    'doctor_id' => $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : 0,
    'appointment_date' => valid_date(input('date')) ? input('date') : date('Y-m-d'),
    'start_time' => '10:00', 'end_time' => '',
    'type' => 'Consultation', 'room' => '', 'reason' => '', 'notes' => '',
    'booking_source' => 'walk_in', 'status' => 'booked',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId = $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : (int)($_POST['doctor_id'] ?? 0);
    $date = input('appointment_date');
    $start = input('start_time');
    $duration = min(720, max(5, (int)($_POST['duration_min'] ?? setting('default_duration_min', '30'))));
    $end = input('end_time');
    if ($end === '' && valid_time($start)) {
        $end = date('H:i', strtotime($start) + $duration * 60);
        $values['end_time'] = $end;
    }
    if (valid_time($start)) { $start = substr($start, 0, 5); }
    if (valid_time($end)) { $end = substr($end, 0, 5); }
    $status = input('status', 'booked');
    $source = input('booking_source', 'walk_in');
    $hasRoom = db_column_exists('appointments', 'room');
    $room = $hasRoom ? input('room') : '';
    if (($lenErr = too_long('Room', $room, 80))) { $errors[] = $lenErr; }

    // Walk-in quick registration: validate here, insert only after ALL checks pass
    // (inside the transaction below), so a rejected booking never leaves an orphan
    // or duplicate patient behind.
    $walkInName = input('new_patient_name');
    $walkInPhone = input('new_patient_phone');
    $isWalkIn = $patientId === 0 && $walkInName !== '';
    if ($isWalkIn) {
        if ($walkInPhone === '') {
            $errors[] = 'Walk-in patient phone number is required.';
        } elseif (!can('patients.manage')) {
            $errors[] = 'Your role cannot register new patients. Ask reception to register first.';
        } elseif (($lenErr = too_long('Walk-in name', $walkInName, 190)) || ($lenErr = too_long('Walk-in phone', $walkInPhone, 40))) {
            $errors[] = $lenErr;
        } else {
            $existing = null;
            $normWalkIn = normalize_phone($walkInPhone);
            foreach (q_all(
                'SELECT id, full_name, patient_code, phone, alt_phone FROM patients
                 WHERE clinic_id = ? AND (phone LIKE ? OR alt_phone LIKE ?) ORDER BY id DESC LIMIT 20',
                [$cid, '%' . substr($normWalkIn, -7), '%' . substr($normWalkIn, -7)]
            ) as $cand) {
                if (normalize_phone((string)$cand['phone']) === $normWalkIn
                    || normalize_phone((string)($cand['alt_phone'] ?? '')) === $normWalkIn) {
                    $existing = $cand;
                    break;
                }
            }
            if ($existing) {
                $errors[] = 'A patient with this phone already exists: ' . $existing['full_name']
                    . ' (' . $existing['patient_code'] . '). Select them above instead of walk-in registration.';
            }
        }
    }

    if ($patientId <= 0 && !$isWalkIn) { $errors[] = 'Select a patient (or fill walk-in name + phone).'; }
    if ($patientId > 0 && !q_one('SELECT id FROM patients WHERE id=? AND clinic_id=?', [$patientId, $cid])) {
        $errors[] = 'Selected patient was not found. Refresh and try again.';
    }
    if ($doctorId <= 0) { $errors[] = 'Select a doctor/physiotherapist. Add doctors first if the list is empty.'; }
    if (($lenErr = too_long('Reason for visit', input('reason'), 255))) { $errors[] = $lenErr; }
    if (!valid_date($date)) { $errors[] = 'Enter a valid appointment date.'; }
    if (!valid_time($start) || !valid_time($end)) { $errors[] = 'Enter valid start and end times.'; }
    if (valid_time($start) && valid_time($end) && $end <= $start) { $errors[] = 'End time must be after start time.'; }
    if (!in_array($status, $statuses, true)) { $errors[] = 'Invalid status.'; }
    if (!in_array($source, ['walk_in', 'phone', 'website', 'other'], true)) { $errors[] = 'Invalid booking source.'; }

    if (!$errors) {
        // Working days / hours (clinic settings; Saturday closed by default)
        $closedDays = array_filter(array_map('trim', explode(',', setting('closed_days', '6'))), 'strlen');
        $weekday = (string)date('w', strtotime($date));
        $doctor = q_one('SELECT * FROM doctors WHERE id=? AND clinic_id=?', [$doctorId, $cid]);
        $terminal = in_array($status, ['cancelled', 'no_show', 'completed', 'rescheduled'], true);
        if (!$doctor) {
            $errors[] = 'Selected doctor not found.';
        } elseif (!$doctor['is_active'] && !($id && (int)$appt['doctor_id'] === $doctorId)) {
            $errors[] = $doctor['full_name'] . ' is deactivated and cannot take new appointments.';
        } elseif (!$terminal) {
            $holiday = clinic_holiday_on($date);
            if ($holiday && (int)$holiday['is_closed'] === 1) {
                $errors[] = 'Clinic is closed on ' . fmt_date($date) . ' (' . $holiday['name'] . '). Choose another day.';
            }
            if (in_array($weekday, $closedDays, true) && !in_array($status, ['cancelled'], true)) {
                $errors[] = 'Clinic is closed on ' . date('l', strtotime($date)) . 's. Choose another day (Sun–Fri, ' . fmt_time(setting('open_time', '08:00')) . ' – ' . fmt_time(setting('close_time', '20:00')) . ').';
            }
            $doctorDays = array_filter(array_map('trim', explode(',', $doctor['working_days'])), 'strlen');
            if ($doctorDays && !in_array($weekday, $doctorDays, true)) {
                $errors[] = $doctor['full_name'] . ' does not work on ' . date('l', strtotime($date)) . 's.';
            }
            $open = setting('open_time', '08:00');
            $close = setting('close_time', '20:00');
            if (substr($start, 0, 5) < substr($open, 0, 5) || substr($end, 0, 5) > substr($close, 0, 5)) {
                $errors[] = 'Outside clinic hours (' . fmt_time($open) . ' – ' . fmt_time($close) . ').';
            }
            if (substr($start, 0, 5) < substr($doctor['start_time'], 0, 5) || substr($end, 0, 5) > substr($doctor['end_time'], 0, 5)) {
                $errors[] = 'Outside ' . $doctor['full_name'] . "'s working hours (" . fmt_time($doctor['start_time']) . ' – ' . fmt_time($doctor['end_time']) . ').';
            }
        }
        // Overlap prevention for the same doctor (cancelled/no-show slots are free)
        if (!$errors && !in_array($status, ['cancelled', 'no_show', 'completed', 'rescheduled'], true)) {
            $clash = q_one(
                "SELECT a.id, a.start_time, a.end_time, p.full_name FROM appointments a JOIN patients p ON p.id=a.patient_id
                 WHERE a.clinic_id=? AND a.doctor_id=? AND a.appointment_date=? AND a.id<>?
                   AND a.status NOT IN ('cancelled','no_show','rescheduled')
                   AND a.start_time < ? AND a.end_time > ? LIMIT 1",
                [$cid, $doctorId, $date, $id, $end . ':00', $start . ':00']
            );
            if ($clash) {
                $errors[] = 'Time clash: doctor already has ' . $clash['full_name'] . ' at ' . fmt_time($clash['start_time']) . ' – ' . fmt_time($clash['end_time']) . '. Choose another slot.';
            }
            // Room conflict: same room, overlapping time, any doctor.
            if (!$errors && $hasRoom && $room !== '') {
                $roomClash = q_one(
                    "SELECT a.id, a.start_time, a.end_time, p.full_name, d.full_name AS doctor_name
                     FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id
                     WHERE a.clinic_id=? AND a.room=? AND a.appointment_date=? AND a.id<>?
                       AND a.status NOT IN ('cancelled','no_show','rescheduled')
                       AND a.start_time < ? AND a.end_time > ? LIMIT 1",
                    [$cid, $room, $date, $id, $end . ':00', $start . ':00']
                );
                if ($roomClash) {
                    $errors[] = 'Room clash: ' . $room . ' is already booked for ' . $roomClash['full_name']
                        . ' with ' . $roomClash['doctor_name'] . ' at ' . fmt_time($roomClash['start_time'])
                        . ' – ' . fmt_time($roomClash['end_time']) . '. Choose another room or time.';
                }
            }
        }
    }

    if (!$errors) {
        try {
            db()->beginTransaction();
            if ($isWalkIn) {
                q('INSERT INTO patients (clinic_id, patient_code, full_name, phone, registered_on, created_by) VALUES (?, ?, ?, ?, CURDATE(), ?)',
                    [$cid, 'TMP-' . bin2hex(random_bytes(6)), $walkInName, $walkInPhone, $user['id']]);
                $patientId = (int)db()->lastInsertId();
                $code = setting('patient_prefix', 'HW-P-') . str_pad((string)$patientId, 6, '0', STR_PAD_LEFT);
                q('UPDATE patients SET patient_code=? WHERE id=? AND clinic_id=?', [$code, $patientId, $cid]);
                log_activity('create', 'patients', $patientId, 'Walk-in patient registered: ' . $walkInName . ' (' . $code . ')');
            }
            $data = [$patientId, $doctorId, $date, $start . ':00', $end . ':00', input('type', 'Consultation'),
                input('reason') ?: null, input('notes') ?: null, $source, $status];
            if ($id) {
                if ($hasRoom) {
                    q('UPDATE appointments SET patient_id=?, doctor_id=?, appointment_date=?, start_time=?, end_time=?, type=?,
                       room=?, reason=?, notes=?, booking_source=?, status=?, updated_by=? WHERE id=? AND clinic_id=?',
                        [$patientId, $doctorId, $date, $start . ':00', $end . ':00', input('type', 'Consultation'),
                         $room ?: null, input('reason') ?: null, input('notes') ?: null, $source, $status,
                         $user['id'], $id, $cid]);
                } else {
                    q('UPDATE appointments SET patient_id=?, doctor_id=?, appointment_date=?, start_time=?, end_time=?, type=?,
                       reason=?, notes=?, booking_source=?, status=?, updated_by=? WHERE id=? AND clinic_id=?',
                        array_merge($data, [$user['id'], $id, $cid]));
                }
                log_activity('update', 'appointments', $id, 'Appointment #' . $id . ' updated/rescheduled to ' . $date . ' ' . $start);
                flash('success', 'Appointment updated.');
            } else {
                if ($hasRoom) {
                    q('INSERT INTO appointments (clinic_id, patient_id, doctor_id, appointment_date, start_time, end_time, type,
                       room, reason, notes, booking_source, status, created_by, updated_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$cid, $patientId, $doctorId, $date, $start . ':00', $end . ':00', input('type', 'Consultation'),
                         $room ?: null, input('reason') ?: null, input('notes') ?: null, $source, $status,
                         $user['id'], $user['id']]);
                } else {
                    q('INSERT INTO appointments (clinic_id, patient_id, doctor_id, appointment_date, start_time, end_time, type,
                       reason, notes, booking_source, status, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        array_merge([$cid], $data, [$user['id'], $user['id']]));
                }
                $id = (int)db()->lastInsertId();
                log_activity('create', 'appointments', $id, 'Appointment booked for ' . $date . ' ' . $start);
                flash('success', 'Appointment booked.');
            }
            // Advanced columns (department / queue) saved as a follow-up update so
            // booking keeps working on a pre-migration database.
            if (db_column_exists('appointments', 'department_id')) {
                $deptId = (int)($_POST['department_id'] ?? 0);
                if ($deptId > 0 && q_one('SELECT id FROM clinic_departments WHERE id = ? AND clinic_id = ?', [$deptId, $cid])) {
                    q('UPDATE appointments SET department_id = ? WHERE id = ? AND clinic_id = ?', [$deptId, $id, $cid]);
                } elseif ($deptId === 0) {
                    q('UPDATE appointments SET department_id = NULL WHERE id = ? AND clinic_id = ?', [$id, $cid]);
                }
            }
            if (db_column_exists('appointments', 'queue_status')) {
                $queueMap = ['checked_in' => 'waiting', 'in_progress' => 'in_treatment',
                    'completed' => 'completed', 'no_show' => 'no_show'];
                if (isset($queueMap[$status])) {
                    q('UPDATE appointments SET queue_status = ? WHERE id = ? AND clinic_id = ?',
                        [$queueMap[$status], $id, $cid]);
                }
            }
            db()->commit();
        } catch (Throwable $ex) {
            if (db()->inTransaction()) { db()->rollBack(); }
            $errors[] = 'Could not save appointment: ' . $ex->getMessage();
        }
        if (!$errors) {
            redirect('modules/appointments/?date=' . $date);
        }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit / reschedule appointment' : 'Book appointment';
$pageSubtitle = 'Clinic hours ' . fmt_time(setting('open_time', '08:00')) . ' – ' . fmt_time(setting('close_time', '20:00')) . ' · Saturday closed · overlaps are blocked automatically';
$activeNav = 'appointments';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if (!$doctors): ?><div class="alert alert-warning">No active doctors yet. <?php if (can('doctors.manage')): ?><a href="<?= e(url('modules/doctors/form.php')) ?>">Add a doctor first</a>.<?php else: ?>Ask admin to add doctors.<?php endif; ?></div><?php endif; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Patient *</label>
        <select name="patient_id">
          <option value="0">— Walk-in new patient (fill below) —</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($values['patient_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?> · <?= e($p['phone']) ?>)<?= !empty($p['is_archived']) ? ' (archived)' : '' ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label>Walk-in name (only for new patient)</label><input name="new_patient_name" value="<?= e($_POST['new_patient_name'] ?? '') ?>"></div>
      <div class="field"><label>Walk-in phone</label><input name="new_patient_phone" value="<?= e($_POST['new_patient_phone'] ?? '') ?>"></div>
      <div class="field"><label>Doctor / Physiotherapist *</label>
        <?php if ($user['role'] === 'doctor'): ?>
          <input value="<?= e(q_val('SELECT full_name FROM doctors WHERE id=?', [my_doctor_id() ?? 0]) ?: 'Not linked — ask admin to link your user to a doctor record') ?>" disabled>
        <?php else: ?>
        <select name="doctor_id" required><option value="0">Select doctor…</option>
          <?php foreach ($doctors as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= (int)($values['doctor_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
              <?= e($d['full_name']) ?><?= $d['specialization'] ? ' — ' . e($d['specialization']) : '' ?><?= empty($d['is_active']) ? ' (inactive)' : '' ?></option>
          <?php endforeach; ?></select>
        <?php endif; ?></div>
      <div class="field"><label>Date *</label><input type="date" name="appointment_date" required value="<?= $v('appointment_date') ?>"></div>
      <div class="field"><label>Start time *</label><input type="time" name="start_time" required value="<?= e(substr(is_scalar($values['start_time'] ?? null) ? (string)$values['start_time'] : '10:00', 0, 5)) ?>"></div>
      <div class="field"><label>Duration (minutes)</label><input type="number" name="duration_min" min="5" step="5" value="<?= e($_POST['duration_min'] ?? setting('default_duration_min', '30')) ?>">
        <div class="hint">Used if end time is left blank.</div></div>
      <div class="field"><label>End time</label><input type="time" name="end_time" value="<?= e(substr(is_scalar($values['end_time'] ?? null) ? (string)$values['end_time'] : '', 0, 5)) ?>"></div>
      <div class="field"><label>Appointment type</label>
        <select name="type">
          <?php foreach (['Consultation', 'Therapy Session', 'Follow-up', 'Assessment', 'Package Session'] as $t): ?>
            <option <?= ($values['type'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?></select></div>
      <?php if (db_column_exists('appointments', 'room')): ?>
      <div class="field"><label>Room</label>
        <input name="room" list="roomList" value="<?= $v('room') ?>" placeholder="e.g. Room 1">
        <datalist id="roomList"><?php foreach (clinic_rooms() as $room): ?><option value="<?= e($room) ?>"><?php endforeach; ?></datalist>
        <div class="hint">Room double-booking at overlapping times is blocked. Room list: Settings → Clinic rooms.</div></div>
      <?php endif; ?>
      <div class="field"><label>Booking source</label>
        <select name="booking_source">
          <?php foreach (['walk_in' => 'Walk-in', 'phone' => 'Phone', 'website' => 'Website', 'other' => 'Other'] as $k => $label): ?>
            <option value="<?= $k ?>" <?= ($values['booking_source'] ?? '') === $k ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <?php foreach ($statuses as $s): ?>
            <option value="<?= $s ?>" <?= ($values['status'] ?? '') === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Reason for visit</label><input name="reason" value="<?= $v('reason') ?>"></div>
      <?php if (clinic_departments()): ?>
      <div class="field"><label>Department</label>
        <select name="department_id"><option value="0">— None —</option>
          <?php foreach (clinic_departments() as $dept): ?>
            <option value="<?= (int)$dept['id'] ?>" <?= (int)($values['department_id'] ?? 0) === (int)$dept['id'] ? 'selected' : '' ?>><?= e($dept['name']) ?></option>
          <?php endforeach; ?></select></div>
      <?php endif; ?>
    </div>
    <div class="field"><label>Notes</label><textarea name="notes" rows="3"><?= $v('notes') ?></textarea></div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save appointment' : 'Book appointment' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('modules/appointments/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
