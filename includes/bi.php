<?php
// Business-intelligence metrics (2026-12-21 advanced). All figures are computed
// live from real records with prepared statements; nothing is estimated or
// invented. Definitions are documented here and shown on the BI page so the
// numbers can be hand-checked:
//  - Retention / repeat rate: of patients with a completed appointment in the
//    period, % who also had a completed appointment before the period OR at
//    least two completed appointments inside it.
//  - Cancellation / no-show rate: that status / all appointments in period.
//  - Avg revenue per patient: collected payments in period / distinct patients
//    who paid in period (refunds are negative payment rows, so they reduce it).
//  - Doctor utilization: booked (non-cancelled/no-show/rescheduled) minutes in
//    period / available minutes (doctor working days x daily hours, excluding
//    clinic closed weekdays and closed holidays when that table exists).
//  - Room utilization: booked minutes in that room / clinic open minutes in
//    period (open weekdays x clinic hours, excluding closed holidays).
// A doctor caller passes their own doctor id: appointment metrics are then
// scoped to them and finance figures must be hidden by the caller.

function bi_open_minutes(string $from, string $to, array $workingWeekdays, string $startTime, string $endTime): int
{
    $perDay = max(0, (int)((strtotime($endTime) - strtotime($startTime)) / 60));
    if ($perDay === 0) {
        return 0;
    }
    $closedDays = array_filter(array_map('trim', explode(',', setting('closed_days', '6'))), 'strlen');
    $holidays = [];
    if (db_table_exists('clinic_holidays')) {
        try {
            foreach (q_all('SELECT holiday_date FROM clinic_holidays WHERE clinic_id = ? AND is_closed = 1 AND holiday_date BETWEEN ? AND ?',
                [clinic_id(), $from, $to]) as $h) {
                $holidays[$h['holiday_date']] = true;
            }
        } catch (Throwable $ex) {
        }
    }
    $minutes = 0;
    for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $weekday = date('w', strtotime($d));
        if (!in_array($weekday, $workingWeekdays, true) || in_array($weekday, $closedDays, true) || isset($holidays[$d])) {
            continue;
        }
        $minutes += $perDay;
    }
    return $minutes;
}

function bi_metrics(string $from, string $to, ?int $doctorId = null): array
{
    $cid = clinic_id();
    $docSql = $doctorId !== null ? ' AND doctor_id = ?' : '';
    $docParams = $doctorId !== null ? [$doctorId] : [];

    $statusCounts = [];
    foreach (q_all("SELECT status, COUNT(*) c FROM appointments
                    WHERE clinic_id = ? AND appointment_date BETWEEN ? AND ?$docSql GROUP BY status",
        array_merge([$cid, $from, $to], $docParams)) as $r) {
        $statusCounts[$r['status']] = (int)$r['c'];
    }
    $totalAppts = array_sum($statusCounts);
    $completed = $statusCounts['completed'] ?? 0;
    $pct = function (int $n) use ($totalAppts): float {
        return $totalAppts > 0 ? round($n / $totalAppts * 100, 1) : 0.0;
    };

    // Retention / repeat-patient rate (see definition above).
    $docSqlA = $doctorId !== null ? ' AND a.doctor_id = ?' : '';
    $seenPatients = (int)q_val(
        "SELECT COUNT(DISTINCT a.patient_id) FROM appointments a
         WHERE a.clinic_id = ? AND a.status = 'completed' AND a.appointment_date BETWEEN ? AND ?$docSqlA",
        array_merge([$cid, $from, $to], $docParams)
    );
    $returningPatients = (int)q_val(
        "SELECT COUNT(*) FROM (
            SELECT a.patient_id FROM appointments a
            WHERE a.clinic_id = ? AND a.status = 'completed' AND a.appointment_date BETWEEN ? AND ?$docSqlA
            GROUP BY a.patient_id
            HAVING COUNT(*) >= 2 OR EXISTS (
                SELECT 1 FROM appointments b WHERE b.clinic_id = a.clinic_id
                  AND b.patient_id = a.patient_id AND b.status = 'completed'
                  AND b.appointment_date < ?)
         ) t",
        array_merge([$cid, $from, $to], $docParams, [$from])
    );

    $newPatients = (int)q_val('SELECT COUNT(*) FROM patients WHERE clinic_id = ? AND registered_on BETWEEN ? AND ?',
        [$cid, $from, $to]);

    // Finance (caller hides these for doctor role).
    $collected = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id = ? AND paid_on BETWEEN ? AND ?',
        [$cid, $from, $to]);
    $payingPatients = (int)q_val('SELECT COUNT(DISTINCT patient_id) FROM payments WHERE clinic_id = ? AND paid_on BETWEEN ? AND ? AND amount > 0',
        [$cid, $from, $to]);
    $invoiced = (float)q_val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE clinic_id = ? AND status <> 'cancelled' AND invoice_date BETWEEN ? AND ?",
        [$cid, $from, $to]);
    $refunded = 0.0;
    $advances = 0.0;
    if (db_column_exists('payments', 'payment_type')) {
        $refunded = abs((float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id = ? AND payment_type = 'refund' AND paid_on BETWEEN ? AND ?",
            [$cid, $from, $to]));
        $advances = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id = ? AND payment_type = 'advance' AND paid_on BETWEEN ? AND ?",
            [$cid, $from, $to]);
    }
    $outstanding = (float)q_val("SELECT COALESCE(SUM(total - paid_amount),0) FROM invoices WHERE clinic_id = ? AND status IN ('unpaid','partially_paid')",
        [$cid]);

    // Doctor utilization.
    $doctorRows = [];
    $doctors = q_all('SELECT * FROM doctors WHERE clinic_id = ? AND is_active = 1' . ($doctorId !== null ? ' AND id = ?' : '') . ' ORDER BY full_name',
        $doctorId !== null ? [$cid, $doctorId] : [$cid]);
    foreach ($doctors as $doc) {
        $bookedMin = (int)q_val(
            "SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time)) / 60),0) FROM appointments
             WHERE clinic_id = ? AND doctor_id = ? AND appointment_date BETWEEN ? AND ?
               AND status NOT IN ('cancelled','no_show','rescheduled')",
            [$cid, $doc['id'], $from, $to]
        );
        $days = array_values(array_filter(array_map('trim', explode(',', (string)$doc['working_days'])), 'strlen'));
        $availableMin = bi_open_minutes($from, $to, $days ?: ['0', '1', '2', '3', '4', '5'], $doc['start_time'], $doc['end_time']);
        $doctorRows[] = [
            'name' => $doc['full_name'],
            'booked_min' => $bookedMin,
            'available_min' => $availableMin,
            'utilization' => $availableMin > 0 ? round($bookedMin / $availableMin * 100, 1) : 0.0,
            'completed' => (int)q_val("SELECT COUNT(*) FROM appointments WHERE clinic_id = ? AND doctor_id = ? AND status = 'completed' AND appointment_date BETWEEN ? AND ?",
                [$cid, $doc['id'], $from, $to]),
        ];
    }

    // Room utilization (room is a label on appointments; list = Settings/rooms table).
    $roomRows = [];
    if (db_column_exists('appointments', 'room')) {
        $openMin = bi_open_minutes($from, $to, ['0', '1', '2', '3', '4', '5', '6'],
            setting('open_time', '08:00'), setting('close_time', '20:00'));
        $roomNames = clinic_rooms();
        foreach (q_all("SELECT DISTINCT room FROM appointments WHERE clinic_id = ? AND room IS NOT NULL AND room <> '' AND appointment_date BETWEEN ? AND ?",
            [$cid, $from, $to]) as $r) {
            if (!in_array($r['room'], $roomNames, true)) {
                $roomNames[] = $r['room'];
            }
        }
        foreach ($roomNames as $room) {
            $bookedMin = (int)q_val(
                "SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time)) / 60),0) FROM appointments
                 WHERE clinic_id = ? AND room = ? AND appointment_date BETWEEN ? AND ?
                   AND status NOT IN ('cancelled','no_show','rescheduled')" . ($doctorId !== null ? ' AND doctor_id = ?' : ''),
                $doctorId !== null ? [$cid, $room, $from, $to, $doctorId] : [$cid, $room, $from, $to]
            );
            $roomRows[] = [
                'name' => $room,
                'booked_min' => $bookedMin,
                'available_min' => $openMin,
                'utilization' => $openMin > 0 ? round($bookedMin / $openMin * 100, 1) : 0.0,
            ];
        }
    }

    // Average in-session pain improvement (physio sessions, when present).
    $avgPainDrop = null;
    if (db_table_exists('physio_sessions')) {
        try {
            $val = q_val('SELECT AVG(pain_before - pain_after) FROM physio_sessions
                          WHERE clinic_id = ? AND session_date BETWEEN ? AND ?
                            AND pain_before IS NOT NULL AND pain_after IS NOT NULL',
                [$cid, $from, $to]);
            $avgPainDrop = $val !== null ? round((float)$val, 1) : null;
        } catch (Throwable $ex) {
        }
    }

    return [
        'from' => $from, 'to' => $to,
        'total_appointments' => $totalAppts,
        'completed' => $completed,
        'completion_rate' => $pct($completed),
        'cancellation_rate' => $pct($statusCounts['cancelled'] ?? 0),
        'no_show_rate' => $pct($statusCounts['no_show'] ?? 0),
        'status_counts' => $statusCounts,
        'seen_patients' => $seenPatients,
        'returning_patients' => $returningPatients,
        'retention_rate' => $seenPatients > 0 ? round($returningPatients / $seenPatients * 100, 1) : 0.0,
        'new_patients' => $newPatients,
        'collected' => $collected,
        'invoiced' => $invoiced,
        'collection_rate' => $invoiced > 0 ? round($collected / $invoiced * 100, 1) : 0.0,
        'paying_patients' => $payingPatients,
        'avg_revenue_per_patient' => $payingPatients > 0 ? round($collected / $payingPatients, 2) : 0.0,
        'refunded' => $refunded,
        'advances' => $advances,
        'outstanding' => $outstanding,
        'doctors' => $doctorRows,
        'rooms' => $roomRows,
        'avg_pain_drop' => $avgPainDrop,
    ];
}
