<?php
// Internal notification centre: derived live from real data (no dummy notifications).
// SMS/WhatsApp delivery is Phase 3 and needs a real provider — nothing here claims messages were sent.

function notifications_list(int $limit = 30): array
{
    $cid = clinic_id();
    $user = current_user();
    $items = [];
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    $doctorFilter = '';
    $params = [$cid, $today, $tomorrow];
    if ($user && $user['role'] === 'doctor') {
        $doctorFilter = ' AND a.doctor_id = ?';
        $params[] = my_doctor_id() ?? 0;
    }

    foreach (q_all(
        "SELECT a.id, a.appointment_date, a.start_time, a.status, p.full_name
         FROM appointments a JOIN patients p ON p.id = a.patient_id
         WHERE a.clinic_id = ? AND a.appointment_date BETWEEN ? AND ?
           AND a.status IN ('booked','confirmed','pending_approval','cancelled') $doctorFilter
         ORDER BY a.appointment_date, a.start_time LIMIT 15",
        $params
    ) as $r) {
        $when = $r['appointment_date'] === $today ? 'Today' : 'Tomorrow';
        $items[] = [
            'type' => $r['status'] === 'cancelled' ? 'danger' : ($r['status'] === 'pending_approval' ? 'warning' : 'info'),
            'title' => $r['status'] === 'cancelled' ? 'Appointment cancelled' : ($r['status'] === 'pending_approval' ? 'Website booking needs approval' : 'Upcoming appointment'),
            'body' => $r['full_name'] . ' · ' . $when . ' ' . fmt_time($r['start_time']),
            'link' => 'modules/appointments/?date=' . $r['appointment_date'],
            'sort' => $r['appointment_date'] . $r['start_time'],
        ];
    }

    if (can('billing.view')) {
        foreach (q_all(
            "SELECT i.id, i.invoice_no, i.total, i.paid_amount, p.full_name
             FROM invoices i JOIN patients p ON p.id = i.patient_id
             WHERE i.clinic_id = ? AND i.status IN ('unpaid','partially_paid')
             ORDER BY i.invoice_date ASC LIMIT 10",
            [$cid]
        ) as $r) {
            $due = (float)$r['total'] - (float)$r['paid_amount'];
            $items[] = [
                'type' => 'warning',
                'title' => 'Pending payment ' . money($due),
                'body' => $r['full_name'] . ' · Invoice ' . $r['invoice_no'],
                'link' => 'modules/billing/view.php?id=' . $r['id'],
                'sort' => '9' . $r['invoice_no'],
            ];
        }
    }

    if (can('treatments.view')) {
        $followParams = [$cid, date('Y-m-d', strtotime('+3 days'))];
        $followFilter = '';
        if ($user && $user['role'] === 'doctor') {
            $followFilter = ' AND s.doctor_id = ?';
            $followParams[] = my_doctor_id() ?? 0;
        }
        foreach (q_all(
            "SELECT s.next_appointment_date, p.full_name, p.id AS patient_id
             FROM therapy_sessions s JOIN patients p ON p.id = s.patient_id
             WHERE s.clinic_id = ? AND s.next_appointment_date IS NOT NULL
               AND s.next_appointment_date <= ? AND s.status = 'completed' $followFilter
             ORDER BY s.next_appointment_date ASC LIMIT 10",
            $followParams
        ) as $r) {
            $items[] = [
                'type' => 'info',
                'title' => 'Treatment follow-up due',
                'body' => $r['full_name'] . ' · ' . fmt_date($r['next_appointment_date']),
                'link' => 'modules/patients/view.php?id=' . $r['patient_id'] . '&tab=sessions',
                'sort' => $r['next_appointment_date'],
            ];
        }
    }

    usort($items, function ($a, $b) {
        return strcmp($a['sort'], $b['sort']);
    });
    return array_slice($items, 0, $limit);
}

function notifications_count(): int
{
    try {
        return count(notifications_list(50));
    } catch (Throwable $ex) {
        return 0;
    }
}
