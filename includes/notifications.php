<?php
// Internal notification centre: derived live from real data (no dummy notifications),
// plus persistent per-user notifications with read/unread state (user_notifications).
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

    if (can('inventory.view') && db_table_exists('inventory_items')) {
        try {
            $low = (int)q_val('SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1 AND quantity <= reorder_level', [$cid]);
            if ($low > 0) {
                $items[] = ['type' => 'warning', 'title' => 'Low stock: ' . $low . ' item(s)',
                    'body' => 'At/below reorder level — check Equipment & Supplies', 'link' => 'modules/inventory/?filter=low', 'sort' => '8low'];
            }
            $expired = (int)q_val('SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1 AND expiry_date < CURDATE() AND quantity > 0', [$cid]);
            if ($expired > 0) {
                $items[] = ['type' => 'danger', 'title' => 'Expired stock: ' . $expired . ' item(s)',
                    'body' => 'Remove expired items from stock', 'link' => 'modules/inventory/?filter=expired', 'sort' => '8expired'];
            }
            $expiring = (int)q_val('SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)', [$cid]);
            if ($expiring > 0) {
                $items[] = ['type' => 'warning', 'title' => 'Expiring within 30 days: ' . $expiring . ' item(s)',
                    'body' => 'Plan use/reorder before expiry', 'link' => 'modules/inventory/?filter=expiring', 'sort' => '8expiring'];
            }
        } catch (Throwable $ex) {
            // Pre-migration install: stock alerts simply do not appear.
        }
    }

    if (can('attendance.approve') && db_table_exists('leave_requests')) {
        try {
            $pendingLeave = (int)q_val("SELECT COUNT(*) FROM leave_requests WHERE clinic_id = ? AND status = 'pending'", [$cid]);
            if ($pendingLeave > 0) {
                $items[] = ['type' => 'warning', 'title' => 'Leave approval pending: ' . $pendingLeave,
                    'body' => 'Review in Attendance & Leave', 'link' => 'modules/attendance/', 'sort' => '8leave'];
            }
        } catch (Throwable $ex) {
        }
    }

    if (can('physio.view') && db_table_exists('physio_assessments')) {
        try {
            $reviewParams = [$cid];
            $reviewFilter = '';
            if ($user && $user['role'] === 'doctor') {
                $reviewFilter = ' AND doctor_id = ?';
                $reviewParams[] = my_doctor_id() ?? 0;
            }
            $reviewDue = (int)q_val(
                "SELECT COUNT(*) FROM physio_assessments WHERE clinic_id = ? AND status = 'active'
                   AND review_date IS NOT NULL AND review_date <= CURDATE()$reviewFilter",
                $reviewParams
            );
            if ($reviewDue > 0) {
                $items[] = ['type' => 'info', 'title' => 'Physio review due: ' . $reviewDue . ' patient(s)',
                    'body' => 'Re-assess pain/ROM and update goals', 'link' => 'modules/physio/', 'sort' => '8physio'];
            }
        } catch (Throwable $ex) {
        }
    }

    $openTasks = my_open_tasks_count();
    if ($openTasks > 0) {
        $items[] = ['type' => 'info', 'title' => 'Open tasks for you: ' . $openTasks,
            'body' => 'Assigned to you or your role', 'link' => 'modules/tasks/', 'sort' => '7tasks'];
    }
    foreach (active_announcements(3) as $ann) {
        $items[] = ['type' => 'info', 'title' => 'Announcement: ' . $ann['title'],
            'body' => mb_substr(strip_tags((string)$ann['body']), 0, 120), 'link' => 'modules/tasks/', 'sort' => '6ann' . $ann['id']];
    }

    usort($items, function ($a, $b) {
        return strcmp($a['sort'], $b['sort']);
    });
    return array_slice($items, 0, $limit);
}

function notifications_count(): int
{
    try {
        return count(notifications_list(50)) + unread_notifications_count();
    } catch (Throwable $ex) {
        return 0;
    }
}
