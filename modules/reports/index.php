<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('reports.financial');
$cid = clinic_id();
$from = valid_date(input('from')) ? input('from') : date('Y-m-01');
$to = valid_date(input('to')) ? input('to') : date('Y-m-d');
if ($from > $to) { [$from, $to] = [$to, $from]; }

// Invoiced vs collected — always shown separately, never mixed.
$invoiced = (float)q_val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE clinic_id=? AND status<>'cancelled' AND invoice_date BETWEEN ? AND ?", [$cid, $from, $to]);
$collected = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on BETWEEN ? AND ?', [$cid, $from, $to]);
$expenses = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ?', [$cid, $from, $to]);
$outstanding = (float)q_val("SELECT COALESCE(SUM(total-paid_amount),0) FROM invoices WHERE clinic_id=? AND status IN ('unpaid','partially_paid')", [$cid]);
$newPatients = (int)q_val('SELECT COUNT(*) FROM patients WHERE clinic_id=? AND registered_on BETWEEN ? AND ?', [$cid, $from, $to]);
$totalPatients = (int)q_val('SELECT COUNT(*) FROM patients WHERE clinic_id=? AND is_archived=0', [$cid]);

$daily = q_all(
    "SELECT paid_on AS day, COALESCE(SUM(amount),0) collected, COUNT(*) payments FROM payments
     WHERE clinic_id=? AND paid_on BETWEEN ? AND ? GROUP BY paid_on ORDER BY paid_on",
    [$cid, $from, $to]
);
$serviceWise = q_all(
    "SELECT ii.description, COUNT(*) items, COALESCE(SUM(ii.quantity),0) qty, COALESCE(SUM(ii.line_total),0) invoiced
     FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id
     WHERE ii.clinic_id=? AND i.status<>'cancelled' AND i.invoice_date BETWEEN ? AND ?
     GROUP BY ii.description ORDER BY invoiced DESC",
    [$cid, $from, $to]
);
$outstandingList = q_all(
    "SELECT i.invoice_no, i.invoice_date, i.total, i.paid_amount, p.full_name, p.phone,
            DATEDIFF(CURDATE(), i.invoice_date) AS age_days
     FROM invoices i JOIN patients p ON p.id=i.patient_id
     WHERE i.clinic_id=? AND i.status IN ('unpaid','partially_paid')
     ORDER BY i.invoice_date ASC LIMIT 100",
    [$cid]
);
$patientTrend = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime(date('Y-m-01') . " -$i months"));
    $end = date('Y-m-t', strtotime($start));
    $patientTrend[] = [
        'label' => date('M Y', strtotime($start)),
        'value' => (int)q_val('SELECT COUNT(*) FROM patients WHERE clinic_id=? AND registered_on BETWEEN ? AND ?', [$cid, $start, $end]),
    ];
}
$maxTrend = max(1, max(array_column($patientTrend, 'value')));
$apptStats = [];
foreach (q_all('SELECT status, COUNT(*) c FROM appointments WHERE clinic_id=? AND appointment_date BETWEEN ? AND ? GROUP BY status', [$cid, $from, $to]) as $r) {
    $apptStats[$r['status']] = (int)$r['c'];
}
$apptTotal = array_sum($apptStats);
$rate = function (string $status) use ($apptStats, $apptTotal) {
    return $apptTotal > 0 ? round(($apptStats[$status] ?? 0) / $apptTotal * 100, 1) : 0;
};
$doctorPerf = q_all(
    "SELECT d.full_name,
       COUNT(a.id) total,
       SUM(a.status='completed') completed,
       SUM(a.status='no_show') no_shows,
       SUM(a.status='cancelled') cancelled
     FROM doctors d LEFT JOIN appointments a ON a.doctor_id=d.id AND a.appointment_date BETWEEN ? AND ?
     WHERE d.clinic_id=? GROUP BY d.id, d.full_name ORDER BY total DESC",
    [$from, $to, $cid]
);
$peakHours = q_all(
    "SELECT HOUR(start_time) hr, COUNT(*) c FROM appointments
     WHERE clinic_id=? AND appointment_date BETWEEN ? AND ? AND status<>'cancelled'
     GROUP BY HOUR(start_time) ORDER BY c DESC LIMIT 5",
    [$cid, $from, $to]
);
$expenseByCat = q_all(
    'SELECT category, COALESCE(SUM(amount),0) total FROM expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC',
    [$cid, $from, $to]
);

// CSV export (date-filtered; outstanding/equipment-supplies are current-state snapshots).
// csv_row() neutralises spreadsheet formula injection in patient/item names.
$export = input('export');
$exportTypes = ['daily', 'services', 'outstanding', 'payments', 'invoices', 'appointments',
    'patients', 'expenses', 'inventory', 'attendance'];
if (in_array($export, $exportTypes, true)) {
    if ($export === 'inventory' && !can('inventory.view')) {
        http_response_code(403);
        exit('Equipment & Supplies export is admin + staff only.');
    }
    if ($export === 'inventory' && !db_table_exists('inventory_items')) {
        http_response_code(503);
        exit('Equipment & Supplies tables are not installed yet. Import database/migration-2026-12-21.sql first.');
    }
    if ($export === 'attendance' && !db_table_exists('staff_attendance')) {
        http_response_code(503);
        exit('Attendance tables are not installed yet. Import database/migration-2026-12-21.sql first.');
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="healwell-report-' . $export . '-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    if ($export === 'daily') {
        csv_row($out, ['Date', 'Collected (NPR)', 'Payments']);
        foreach ($daily as $r) { csv_row($out, [$r['day'], $r['collected'], $r['payments']]); }
    } elseif ($export === 'services') {
        csv_row($out, ['Service', 'Items sold', 'Quantity', 'Invoiced (NPR)']);
        foreach ($serviceWise as $r) { csv_row($out, [$r['description'], $r['items'], $r['qty'], $r['invoiced']]); }
    } elseif ($export === 'payments') {
        csv_row($out, ['Receipt', 'Date', 'Patient', 'Patient ID', 'Phone', 'Invoice', 'Method', 'Reference', 'Amount (NPR)', 'Received by']);
        foreach (q_all(
            "SELECT pay.receipt_no, pay.paid_on, p.full_name, p.patient_code, p.phone, i.invoice_no,
                    pay.method, pay.reference, pay.amount, u.name AS receiver
             FROM payments pay JOIN patients p ON p.id = pay.patient_id
             JOIN invoices i ON i.id = pay.invoice_id LEFT JOIN users u ON u.id = pay.received_by
             WHERE pay.clinic_id = ? AND pay.paid_on BETWEEN ? AND ? ORDER BY pay.paid_on, pay.id",
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['receipt_no'], $r['paid_on'], $r['full_name'], $r['patient_code'], $r['phone'],
                $r['invoice_no'], payment_method_label($r['method']), $r['reference'], $r['amount'], $r['receiver']]);
        }
    } elseif ($export === 'invoices') {
        csv_row($out, ['Invoice', 'Date', 'Patient', 'Patient ID', 'Phone', 'Subtotal', 'Discount %', 'Discount',
            setting('tax_label', 'Tax') . ' %', setting('tax_label', 'Tax'), 'Total', 'Paid', 'Due', 'Status']);
        foreach (q_all(
            "SELECT i.*, p.full_name, p.patient_code, p.phone FROM invoices i
             JOIN patients p ON p.id = i.patient_id
             WHERE i.clinic_id = ? AND i.invoice_date BETWEEN ? AND ? ORDER BY i.invoice_date, i.id",
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['invoice_no'], $r['invoice_date'], $r['full_name'], $r['patient_code'], $r['phone'],
                $r['subtotal'], $r['discount_percent'], $r['discount_amount'], $r['tax_percent'], $r['tax_amount'],
                $r['total'], $r['paid_amount'], (float)$r['total'] - (float)$r['paid_amount'], $r['status']]);
        }
    } elseif ($export === 'appointments') {
        $roomCol = db_column_exists('appointments', 'room') ? 'a.room' : "'' AS room";
        csv_row($out, ['Date', 'Start', 'End', 'Patient', 'Patient ID', 'Phone', 'Doctor', 'Room', 'Type', 'Reason', 'Source', 'Status']);
        foreach (q_all(
            "SELECT a.appointment_date, a.start_time, a.end_time, p.full_name, p.patient_code, p.phone,
                    d.full_name AS doctor_name, $roomCol, a.type, a.reason, a.booking_source, a.status
             FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN doctors d ON d.id = a.doctor_id
             WHERE a.clinic_id = ? AND a.appointment_date BETWEEN ? AND ?
             ORDER BY a.appointment_date, a.start_time",
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['appointment_date'], $r['start_time'], $r['end_time'], $r['full_name'],
                $r['patient_code'], $r['phone'], $r['doctor_name'], $r['room'], $r['type'], $r['reason'],
                $r['booking_source'], $r['status']]);
        }
    } elseif ($export === 'patients') {
        csv_row($out, ['Patient ID', 'Name', 'Phone', 'Alt phone', 'Email', 'Gender', 'DOB', 'Address',
            'Referral source', 'Registered on', 'Archived']);
        foreach (q_all(
            'SELECT patient_code, full_name, phone, alt_phone, email, gender, dob, address,
                    referral_source, registered_on, is_archived
             FROM patients WHERE clinic_id = ? AND registered_on BETWEEN ? AND ? ORDER BY registered_on, id',
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['patient_code'], $r['full_name'], $r['phone'], $r['alt_phone'], $r['email'],
                $r['gender'], $r['dob'], $r['address'], $r['referral_source'], $r['registered_on'],
                $r['is_archived'] ? 'yes' : 'no']);
        }
    } elseif ($export === 'expenses') {
        csv_row($out, ['Date', 'Category', 'Description', 'Amount (NPR)', 'Method', 'Reference', 'Salary?', 'Staff', 'Recorded by']);
        foreach (q_all(
            "SELECT e.expense_date, e.category, e.description, e.amount, e.method, e.reference,
                    e.is_salary, s.full_name AS staff_name, u.name AS recorder
             FROM expenses e LEFT JOIN staff s ON s.id = e.staff_id LEFT JOIN users u ON u.id = e.recorded_by
             WHERE e.clinic_id = ? AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date, e.id",
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['expense_date'], $r['category'], $r['description'], $r['amount'],
                payment_method_label($r['method']), $r['reference'], $r['is_salary'] ? 'yes' : 'no',
                $r['staff_name'], $r['recorder']]);
        }
    } elseif ($export === 'inventory') {
        csv_row($out, ['Item', 'SKU', 'Category', 'Quantity', 'Unit', 'Reorder level', 'Unit cost',
            'Selling price', 'Stock value at cost', 'Batch', 'Expiry', 'Supplier', 'Location']);
        foreach (q_all(
            "SELECT i.*, s.name AS supplier_name FROM inventory_items i
             LEFT JOIN suppliers s ON s.id = i.supplier_id
             WHERE i.clinic_id = ? AND i.is_active = 1 ORDER BY i.category, i.name",
            [$cid]
        ) as $r) {
            csv_row($out, [$r['name'], $r['sku'], $r['category'], $r['quantity'], $r['unit'], $r['reorder_level'],
                $r['unit_cost'], $r['selling_price'], round((float)$r['quantity'] * (float)$r['unit_cost'], 2),
                $r['batch_no'], $r['expiry_date'], $r['supplier_name'], $r['location']]);
        }
    } elseif ($export === 'attendance') {
        csv_row($out, ['Date', 'Staff', 'Position', 'Status', 'Check in', 'Check out', 'Note']);
        foreach (q_all(
            "SELECT a.attendance_date, s.full_name, s.position, a.status, a.check_in, a.check_out, a.notes
             FROM staff_attendance a JOIN staff s ON s.id = a.staff_id
             WHERE a.clinic_id = ? AND a.attendance_date BETWEEN ? AND ?
             ORDER BY a.attendance_date, s.full_name",
            [$cid, $from, $to]
        ) as $r) {
            csv_row($out, [$r['attendance_date'], $r['full_name'], $r['position'], $r['status'],
                $r['check_in'], $r['check_out'], $r['notes']]);
        }
    } else { // outstanding (all-time ageing; on-page list is capped at 100, export is not)
        $exportRows = q_all(
            "SELECT i.invoice_no, i.invoice_date, i.total, i.paid_amount, p.full_name, p.phone,
                    DATEDIFF(CURDATE(), i.invoice_date) AS age_days
             FROM invoices i JOIN patients p ON p.id = i.patient_id
             WHERE i.clinic_id = ? AND i.status IN ('unpaid','partially_paid')
             ORDER BY i.invoice_date ASC",
            [$cid]
        );
        csv_row($out, ['Invoice', 'Date', 'Patient', 'Phone', 'Total', 'Paid', 'Due', 'Age (days)']);
        foreach ($exportRows as $r) {
            csv_row($out, [$r['invoice_no'], $r['invoice_date'], $r['full_name'], $r['phone'], $r['total'], $r['paid_amount'],
                (float)$r['total'] - (float)$r['paid_amount'], $r['age_days']]);
        }
    }
    fclose($out);
    log_activity('export', 'reports', null, 'CSV export: ' . $export . ' ' . $from . ' to ' . $to);
    exit;
}

$pageTitle = 'Reports & Analytics';
$pageSubtitle = fmt_date($from) . ' – ' . fmt_date($to) . ' · Invoiced revenue and cash collected are shown separately';
$activeNav = 'reports';
$pageActions = '<button class="btn btn-ghost no-print" type="button" data-print>Print report</button>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<form method="get" class="toolbar no-print">
  <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn btn-primary" type="submit">Apply range</button>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-t') ?>">This month</a>
  <a class="btn btn-ghost" href="?from=<?= date('Y-01-01') ?>&to=<?= date('Y-12-31') ?>">This year</a>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&to=<?= date('Y-m-d') ?>">Last 7 days</a>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-d', strtotime('-29 days')) ?>&to=<?= date('Y-m-d') ?>">Last 30 days</a>
</form>

<div class="card no-print">
  <h2>CSV exports <span class="muted small">(use the date range above; outstanding &amp; equipment/supplies are current snapshots)</span></h2>
  <div class="row-actions">
    <?php foreach (['payments' => 'Payments', 'invoices' => 'Invoices', 'appointments' => 'Appointments',
        'patients' => 'New patients', 'expenses' => 'Expenses', 'attendance' => 'Attendance',
        'inventory' => 'Equipment & supplies stock', 'daily' => 'Daily collection', 'services' => 'Service revenue',
        'outstanding' => 'Outstanding'] as $key => $label): ?>
      <a class="btn btn-sm btn-ghost" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=<?= $key ?>"><?= $label ?> CSV</a>
    <?php endforeach; ?>
  </div>
</div>

<div class="stat-grid">
  <div class="stat-card blue"><div class="stat-label">Invoiced (billed)</div><div class="stat-value" style="font-size:20px"><?= e(money($invoiced)) ?></div></div>
  <div class="stat-card green"><div class="stat-label">Collected (cash in)</div><div class="stat-value" style="font-size:20px"><?= e(money($collected)) ?></div></div>
  <div class="stat-card red"><div class="stat-label">Outstanding (all time)</div><div class="stat-value" style="font-size:20px"><?= e(money($outstanding)) ?></div></div>
  <div class="stat-card amber"><div class="stat-label">Expenses</div><div class="stat-value" style="font-size:20px"><?= e(money($expenses)) ?></div></div>
  <div class="stat-card"><div class="stat-label">Net (collected − expenses)</div><div class="stat-value" style="font-size:20px"><?= e(money($collected - $expenses)) ?></div></div>
  <div class="stat-card"><div class="stat-label">Patients</div><div class="stat-value"><?= $totalPatients ?></div>
    <div class="stat-sub"><?= $newPatients ?> new in period</div></div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><h2>Daily collection</h2>
      <a class="btn btn-sm btn-ghost no-print" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=daily">CSV</a></div>
    <?php if (!$daily): ?><p class="muted">No payments in this period.</p><?php else: ?>
    <div class="table-wrap"><table class="data"><thead><tr><th>Date</th><th>Payments</th><th>Collected</th></tr></thead><tbody>
      <?php foreach ($daily as $r): ?><tr><td><?= e(fmt_date($r['day'])) ?></td><td><?= (int)$r['payments'] ?></td><td><?= e(money($r['collected'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h2>Service-wise invoiced revenue</h2>
      <a class="btn btn-sm btn-ghost no-print" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=services">CSV</a></div>
    <?php if (!$serviceWise): ?><p class="muted">No invoices in this period.</p><?php else: ?>
    <div class="table-wrap"><table class="data"><thead><tr><th>Service</th><th>Sold</th><th>Qty</th><th>Invoiced</th></tr></thead><tbody>
      <?php foreach ($serviceWise as $r): ?><tr><td><?= e($r['description']) ?></td><td><?= (int)$r['items'] ?></td>
        <td><?= rtrim(rtrim(number_format($r['qty'], 2), '0'), '.') ?></td><td><?= e(money($r['invoiced'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <h2 class="mt">Expenses by category</h2>
    <?php if (!$expenseByCat): ?><p class="muted">No expenses in this period.</p><?php else: ?>
    <ul class="list-rows"><?php foreach ($expenseByCat as $r): ?>
      <li><span><?= e($r['category']) ?></span><strong><?= e(money($r['total'])) ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>New patient trend (6 months)</h2>
    <div class="bar-chart">
      <?php foreach ($patientTrend as $m): ?>
      <div class="bar-col"><span class="bar-value"><?= $m['value'] ?></span>
        <div class="bar" style="height:<?= max(3, round($m['value'] / $maxTrend * 110)) ?>px"></div>
        <span class="bar-label"><?= e($m['label']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card">
    <h2>Appointment performance</h2>
    <ul class="list-rows">
      <li><span>Total appointments</span><strong><?= $apptTotal ?></strong></li>
      <li><span>Completed</span><strong><?= $apptStats['completed'] ?? 0 ?> (<?= $rate('completed') ?>%)</strong></li>
      <li><span>No-show</span><strong><?= $apptStats['no_show'] ?? 0 ?> (<?= $rate('no_show') ?>%)</strong></li>
      <li><span>Cancelled</span><strong><?= $apptStats['cancelled'] ?? 0 ?> (<?= $rate('cancelled') ?>%)</strong></li>
      <li><span>Pending / booked</span><strong><?= ($apptStats['booked'] ?? 0) + ($apptStats['confirmed'] ?? 0) + ($apptStats['pending_approval'] ?? 0) ?></strong></li>
    </ul>
    <h2 class="mt">Doctor workload</h2>
    <?php if (!$doctorPerf): ?><p class="muted">No doctors.</p><?php else: ?>
    <div class="table-wrap"><table class="data"><thead><tr><th>Doctor</th><th>Total</th><th>Completed</th><th>No-show</th><th>Cancelled</th></tr></thead><tbody>
      <?php foreach ($doctorPerf as $r): ?><tr><td><?= e($r['full_name']) ?></td><td><?= (int)$r['total'] ?></td>
        <td><?= (int)$r['completed'] ?></td><td><?= (int)$r['no_shows'] ?></td><td><?= (int)$r['cancelled'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <?php if ($peakHours): ?>
    <p class="muted mt">Peak hours: <?php foreach ($peakHours as $h): ?>
      <span class="badge badge-info"><?= e(fmt_time(str_pad((string)$h['hr'], 2, '0', STR_PAD_LEFT) . ':00')) ?> · <?= (int)$h['c'] ?></span>
    <?php endforeach; ?></p>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Outstanding balances (ageing)</h2>
    <a class="btn btn-sm btn-ghost no-print" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=outstanding">CSV</a></div>
  <?php if (!$outstandingList): ?><p class="muted">No outstanding balance. </p><?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Invoice</th><th>Date</th><th>Patient</th><th>Phone</th><th>Total</th><th>Paid</th><th>Due</th><th>Age</th></tr></thead>
    <tbody>
    <?php foreach ($outstandingList as $r): ?>
      <tr><td><?= e($r['invoice_no']) ?></td><td class="nowrap"><?= e(fmt_date($r['invoice_date'])) ?></td>
        <td><?= e($r['full_name']) ?></td><td><?= e($r['phone']) ?></td>
        <td><?= e(money($r['total'])) ?></td><td><?= e(money($r['paid_amount'])) ?></td>
        <td><strong><?= e(money((float)$r['total'] - (float)$r['paid_amount'])) ?></strong></td>
        <td><?= (int)$r['age_days'] ?> day(s)</td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
