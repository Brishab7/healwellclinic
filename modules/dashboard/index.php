<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('dashboard.view');

$cid = clinic_id();
$user = current_user();
$today = date('Y-m-d');
$range = input('range', 'today');
if (!in_array($range, ['today', 'week', 'month', 'custom'], true)) { $range = 'today'; }
$from = $today; $to = $today;
if ($range === 'week') { $from = date('Y-m-d', strtotime('monday this week')); $to = date('Y-m-d', strtotime('sunday this week')); }
if ($range === 'month') { $from = date('Y-m-01'); $to = date('Y-m-t'); }
if ($range === 'custom') {
    $from = valid_date(input('from')) ? input('from') : $today;
    $to = valid_date(input('to')) ? input('to') : $today;
    if ($from > $to) { [$from, $to] = [$to, $from]; }
}

$doctorId = my_doctor_id();
$apptDoctorSql = $user['role'] === 'doctor' ? ' AND doctor_id = ' . (int)($doctorId ?? 0) : '';

$totalPatients = (int)q_val("SELECT COUNT(*) FROM patients WHERE clinic_id=? AND is_archived=0", [$cid]);
if ($user['role'] === 'doctor') {
    $totalPatients = (int)q_val(
        "SELECT COUNT(DISTINCT p.id) FROM patients p
         WHERE p.clinic_id=? AND p.is_archived=0 AND (
           EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=p.id AND a.doctor_id=?)
           OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=p.id AND t.doctor_id=?))",
        [$cid, $doctorId ?? 0, $doctorId ?? 0]
    );
}
$newPatients = $user['role'] === 'doctor'
    ? (int)q_val(
        "SELECT COUNT(DISTINCT p.id) FROM patients p
         WHERE p.clinic_id=? AND p.registered_on BETWEEN ? AND ? AND (
           EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=p.id AND a.doctor_id=?)
           OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=p.id AND t.doctor_id=?))",
        [$cid, $from, $to, $doctorId ?? 0, $doctorId ?? 0]
    )
    : (int)q_val("SELECT COUNT(*) FROM patients WHERE clinic_id=? AND registered_on BETWEEN ? AND ?", [$cid, $from, $to]);
$apptCounts = [];
foreach (q_all("SELECT status, COUNT(*) c FROM appointments WHERE clinic_id=? AND appointment_date=? $apptDoctorSql GROUP BY status", [$cid, $today]) as $r) {
    $apptCounts[$r['status']] = (int)$r['c'];
}
$todayAppts = array_sum($apptCounts);
$completedToday = $apptCounts['completed'] ?? 0;
$pendingToday = ($apptCounts['booked'] ?? 0) + ($apptCounts['confirmed'] ?? 0) + ($apptCounts['checked_in'] ?? 0) + ($apptCounts['in_progress'] ?? 0) + ($apptCounts['pending_approval'] ?? 0);
$cancelledToday = $apptCounts['cancelled'] ?? 0;
$activePlans = (int)q_val(
    "SELECT COUNT(*) FROM treatment_plans WHERE clinic_id=? AND status='active'" . ($user['role'] === 'doctor' ? ' AND doctor_id=' . (int)($doctorId ?? 0) : ''),
    [$cid]
);

$showFinance = can('finance.summary');
$todayCollection = $monthRevenue = $outstanding = $pendingInvoices = null;
if ($showFinance || $user['role'] === 'receptionist') {
    $todayCollection = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on=?", [$cid, $today]);
}
if ($showFinance) {
    $monthRevenue = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on BETWEEN ? AND ?", [$cid, date('Y-m-01'), date('Y-m-t')]);
    $outstanding = (float)q_val("SELECT COALESCE(SUM(total-paid_amount),0) FROM invoices WHERE clinic_id=? AND status IN ('unpaid','partially_paid')", [$cid]);
    $pendingInvoices = (int)q_val("SELECT COUNT(*) FROM invoices WHERE clinic_id=? AND status IN ('unpaid','partially_paid')", [$cid]);
}

$schedule = !can('appointments.view') ? [] : q_all(
    "SELECT a.*, p.full_name AS patient_name, p.patient_code, d.full_name AS doctor_name
     FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id
     WHERE a.clinic_id=? AND a.appointment_date=?" . ($user['role'] === 'doctor' ? ' AND a.doctor_id=' . (int)($doctorId ?? 0) : '') . "
     ORDER BY a.start_time LIMIT 12",
    [$cid, $today]
);
$recentPatients = $user['role'] === 'doctor'
    ? q_all(
        "SELECT DISTINCT p.id, p.patient_code, p.full_name, p.phone, p.registered_on FROM patients p
         WHERE p.clinic_id=? AND p.is_archived=0 AND (
           EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=p.id AND a.doctor_id=?)
           OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=p.id AND t.doctor_id=?))
         ORDER BY p.id DESC LIMIT 6",
        [$cid, $doctorId ?? 0, $doctorId ?? 0]
    )
    : q_all(
        "SELECT id, patient_code, full_name, phone, registered_on FROM patients WHERE clinic_id=? AND is_archived=0 ORDER BY id DESC LIMIT 6",
        [$cid]
    );
$recentPayments = can('billing.view') ? q_all(
    "SELECT pay.*, p.full_name AS patient_name, i.invoice_no FROM payments pay
     JOIN patients p ON p.id=pay.patient_id JOIN invoices i ON i.id=pay.invoice_id
     WHERE pay.clinic_id=? ORDER BY pay.id DESC LIMIT 6",
    [$cid]
) : [];
$outstandingList = $showFinance ? q_all(
    "SELECT i.id, i.invoice_no, i.total, i.paid_amount, p.full_name FROM invoices i JOIN patients p ON p.id=i.patient_id
     WHERE i.clinic_id=? AND i.status IN ('unpaid','partially_paid') ORDER BY i.invoice_date ASC LIMIT 6",
    [$cid]
) : [];

// Charts: visits last 7 days + collected revenue last 6 months + popular services
$visitDays = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $visitDays[] = [
        'label' => date('D', strtotime($d)),
        'value' => (int)q_val("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND appointment_date=? AND status='completed' $apptDoctorSql", [$cid, $d]),
    ];
}
$maxVisit = max(1, max(array_column($visitDays, 'value')));
$revenueMonths = [];
if ($showFinance) {
    for ($i = 5; $i >= 0; $i--) {
        $start = date('Y-m-01', strtotime(date('Y-m-01') . " -$i months"));
        $end = date('Y-m-t', strtotime($start));
        $revenueMonths[] = [
            'label' => date('M', strtotime($start)),
            'value' => (float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on BETWEEN ? AND ?", [$cid, $start, $end]),
        ];
    }
}
$maxRevenue = $revenueMonths ? max(1, max(array_column($revenueMonths, 'value'))) : 1;
$popular = !can('billing.view') ? [] : q_all(
    "SELECT ii.description, COUNT(*) c FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id
     WHERE ii.clinic_id=? AND i.status<>'cancelled' GROUP BY ii.description ORDER BY c DESC LIMIT 5",
    [$cid]
);
$workload = !can('appointments.view') ? [] : q_all(
    "SELECT d.full_name, COUNT(a.id) c FROM doctors d LEFT JOIN appointments a
       ON a.doctor_id=d.id AND a.appointment_date=? AND a.status NOT IN ('cancelled','no_show','rescheduled')
     WHERE d.clinic_id=? AND d.is_active=1 GROUP BY d.id, d.full_name ORDER BY c DESC LIMIT 6",
    [$today, $cid]
);
$notifications = notifications_list(6);
$announcements = active_announcements(3);
$myTasks = my_open_tasks_count();
$biMonth = null;
if (can('bi.view')) {
    try {
        $biMonth = bi_metrics(date('Y-m-01'), date('Y-m-d'),
            $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : null);
    } catch (Throwable $ex) {
        $biMonth = null;
    }
}

$pageTitle = 'Dashboard';
$pageSubtitle = 'Welcome back, ' . $user['name'] . ' · ' . date('l, d M Y');
$activeNav = 'dashboard';
$pageActions = (can('patients.manage') ? '<a class="btn btn-ghost" href="' . e(url('modules/patients/form.php')) . '">+ New patient</a>' : '')
    . (can('appointments.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/appointments/form.php')) . '">+ New appointment</a>' : '')
    . (can('inventory.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/inventory/')) . '">Equipment &amp; Supplies</a>' : '')
    . (can('reports.financial') && !can('appointments.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/reports/')) . '">Financial reports</a>' : '');
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<form method="get" class="toolbar no-print">
  <div class="field"><label>Period (new patients)</label>
    <select name="range" onchange="this.form.submit()">
      <?php foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'custom' => 'Custom range'] as $k => $label): ?>
        <option value="<?= $k ?>" <?= $range === $k ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select></div>
  <?php if ($range === 'custom'): ?>
    <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn btn-primary" type="submit">Apply</button>
  <?php endif; ?>
</form>

<div class="stat-grid">
  <div class="stat-card"><div class="stat-label"><?= $user['role'] === 'doctor' ? 'My patients' : 'Total patients' ?></div>
    <div class="stat-value"><?= $totalPatients ?></div><div class="stat-sub"><?= $newPatients ?> new in selected period</div></div>
  <div class="stat-card blue"><div class="stat-label">Today's appointments</div>
    <div class="stat-value"><?= $todayAppts ?></div><div class="stat-sub"><?= $completedToday ?> completed · <?= $pendingToday ?> pending · <?= $cancelledToday ?> cancelled</div></div>
  <div class="stat-card green"><div class="stat-label">Active treatment plans</div>
    <div class="stat-value"><?= $activePlans ?></div><div class="stat-sub">Ongoing physiotherapy plans</div></div>
  <?php if ($todayCollection !== null): ?>
  <div class="stat-card amber"><div class="stat-label">Today's collection</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($todayCollection)) ?></div><div class="stat-sub">Payments received today</div></div>
  <?php endif; ?>
  <?php if ($showFinance): ?>
  <div class="stat-card blue"><div class="stat-label">Monthly revenue (collected)</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($monthRevenue)) ?></div><div class="stat-sub"><?= e(date('F Y')) ?></div></div>
  <div class="stat-card red"><div class="stat-label">Outstanding balance</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($outstanding)) ?></div><div class="stat-sub"><?= $pendingInvoices ?> unpaid / partial invoice(s)</div></div>
  <?php endif; ?>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><h2>Today's schedule</h2><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/appointments/?date=' . $today)) ?>">All appointments</a></div>
    <?php if (!$schedule): ?><p class="muted">No appointments today. <a href="<?= e(url('modules/appointments/form.php')) ?>">Book one</a>.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data"><thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($schedule as $a): ?>
      <tr><td class="nowrap"><?= e(fmt_time($a['start_time'])) ?></td>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $a['patient_id'])) ?>"><?= e($a['patient_name']) ?></a><br><span class="muted small"><?= e($a['patient_code']) ?></span></td>
        <td><?= e($a['doctor_name']) ?></td><td><?= status_badge($a['status']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>Notifications</h2><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/notifications/')) ?>">View all</a></div>
    <?php if (!$notifications): ?><p class="muted">Nothing needs attention right now.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($notifications as $n): ?>
      <li><span><strong><?= e($n['title']) ?></strong><br><span class="muted small"><?= e($n['body']) ?></span></span>
        <a class="btn btn-sm btn-ghost" href="<?= e(url($n['link'])) ?>">Open</a></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>Completed visits — last 7 days</h2>
    <div class="bar-chart">
      <?php foreach ($visitDays as $d): ?>
      <div class="bar-col"><span class="bar-value"><?= $d['value'] ?></span>
        <div class="bar" style="height:<?= max(3, round($d['value'] / $maxVisit * 110)) ?>px"></div>
        <span class="bar-label"><?= e($d['label']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if ($showFinance): ?>
  <div class="card">
    <h2>Collected revenue — last 6 months</h2>
    <div class="bar-chart">
      <?php foreach ($revenueMonths as $m): ?>
      <div class="bar-col"><span class="bar-value"><?= number_format($m['value']) ?></span>
        <div class="bar" style="height:<?= max(3, round($m['value'] / $maxRevenue * 110)) ?>px"></div>
        <span class="bar-label"><?= e($m['label']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php else: ?>
  <div class="card">
    <h2>Doctor workload today</h2>
    <?php if (!$workload): ?><p class="muted">No active doctors yet.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($workload as $w): ?><li><span><?= e($w['full_name']) ?></span><strong><?= (int)$w['c'] ?> appointment(s)</strong></li><?php endforeach; ?>
    </ul><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($announcements || $myTasks > 0): ?>
<div class="card">
  <div class="card-head"><h2>Announcements &amp; my tasks</h2>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/tasks/')) ?>">Tasks &amp; announcements</a></div>
  <?php if ($myTasks > 0): ?><p><strong><?= $myTasks ?> open task(s)</strong> assigned to you or your role.</p><?php endif; ?>
  <?php if ($announcements): ?><ul class="list-rows">
    <?php foreach ($announcements as $ann): ?>
    <li><span><strong><?= e($ann['title']) ?></strong><br><span class="muted small"><?= e(mb_substr($ann['body'], 0, 160)) ?></span></span></li>
    <?php endforeach; ?></ul><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($biMonth): ?>
<div class="card">
  <div class="card-head"><h2>Insights — this month<?= $user['role'] === 'doctor' ? ' (your appointments)' : '' ?></h2>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/bi/')) ?>">Full BI</a></div>
  <div class="stat-grid">
    <div class="stat-card green"><div class="stat-label">Retention / repeat</div>
      <div class="stat-value"><?= $biMonth['retention_rate'] ?>%</div></div>
    <div class="stat-card red"><div class="stat-label">Cancellation rate</div>
      <div class="stat-value"><?= $biMonth['cancellation_rate'] ?>%</div></div>
    <div class="stat-card amber"><div class="stat-label">No-show rate</div>
      <div class="stat-value"><?= $biMonth['no_show_rate'] ?>%</div></div>
    <?php if ($showFinance): ?>
    <div class="stat-card blue"><div class="stat-label">Avg revenue / patient</div>
      <div class="stat-value" style="font-size:21px"><?= e(money($biMonth['avg_revenue_per_patient'])) ?></div></div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="grid-3">
  <div class="card">
    <div class="card-head"><h2>Recent patients</h2><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/patients/')) ?>">All</a></div>
    <?php if (!$recentPatients): ?><p class="muted">No patients registered yet.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($recentPatients as $p): ?>
      <li><span><a href="<?= e(url('modules/patients/view.php?id=' . $p['id'])) ?>"><?= e($p['full_name']) ?></a><br>
        <span class="muted small"><?= e($p['patient_code']) ?> · <?= e($p['phone']) ?></span></span>
        <span class="muted small"><?= e(fmt_date($p['registered_on'])) ?></span></li>
      <?php endforeach; ?></ul><?php endif; ?>
  </div>

  <?php if (can('billing.view')): ?>
  <div class="card">
    <div class="card-head"><h2>Recent payments</h2><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/billing/')) ?>">Billing</a></div>
    <?php if (!$recentPayments): ?><p class="muted">No payments recorded yet.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($recentPayments as $pay): ?>
      <li><span><?= e($pay['patient_name']) ?><br><span class="muted small"><?= e($pay['receipt_no']) ?> · <?= e(ucfirst($pay['method'])) ?></span></span>
        <strong><?= e(money($pay['amount'])) ?></strong></li>
      <?php endforeach; ?></ul><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($showFinance): ?>
  <div class="card">
    <h2>Outstanding payments</h2>
    <?php if (!$outstandingList): ?><p class="muted">No outstanding balance. </p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($outstandingList as $i): ?>
      <li><span><a href="<?= e(url('modules/billing/view.php?id=' . $i['id'])) ?>"><?= e($i['full_name']) ?></a><br>
        <span class="muted small"><?= e($i['invoice_no']) ?></span></span>
        <strong><?= e(money((float)$i['total'] - (float)$i['paid_amount'])) ?></strong></li>
      <?php endforeach; ?></ul><?php endif; ?>
    <h2 class="mt">Popular treatments</h2>
    <?php if (!$popular): ?><p class="muted">No invoices yet.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($popular as $s): ?><li><span><?= e($s['description']) ?></span><strong><?= (int)$s['c'] ?>×</strong></li><?php endforeach; ?>
    </ul><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
