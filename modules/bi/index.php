<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('bi.view');

$user = current_user();
$from = valid_date(input('from')) ? input('from') : date('Y-m-01');
$to = valid_date(input('to')) ? input('to') : date('Y-m-d');
if ($from > $to) { [$from, $to] = [$to, $from]; }

// Doctor: own operational metrics only, finance figures hidden entirely.
$doctorId = $user['role'] === 'doctor' ? (my_doctor_id() ?? 0) : null;
$showFinance = can('finance.summary');
$m = bi_metrics($from, $to, $doctorId);

$pageTitle = 'Insights (BI)';
$pageSubtitle = 'Retention, cancellation/no-show, revenue per patient, doctor & room utilization · '
    . fmt_date($from) . ' – ' . fmt_date($to) . ($doctorId ? ' · Your appointments only' : '');
$activeNav = 'bi';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<form method="get" class="toolbar no-print">
  <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn btn-primary" type="submit">Apply</button>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">This month</a>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-d', strtotime('-90 days')) ?>&to=<?= date('Y-m-d') ?>">Last 90 days</a>
  <button class="btn btn-ghost" type="button" onclick="window.print()">Print</button>
</form>

<div class="stat-grid">
  <div class="stat-card green"><div class="stat-label">Retention / repeat rate</div>
    <div class="stat-value"><?= $m['retention_rate'] ?>%</div>
    <div class="stat-sub"><?= $m['returning_patients'] ?> of <?= $m['seen_patients'] ?> seen patients returned</div></div>
  <div class="stat-card"><div class="stat-label">Appointments</div>
    <div class="stat-value"><?= $m['total_appointments'] ?></div>
    <div class="stat-sub"><?= $m['completed'] ?> completed (<?= $m['completion_rate'] ?>%)</div></div>
  <div class="stat-card red"><div class="stat-label">Cancellation rate</div>
    <div class="stat-value"><?= $m['cancellation_rate'] ?>%</div>
    <div class="stat-sub"><?= (int)($m['status_counts']['cancelled'] ?? 0) ?> cancelled</div></div>
  <div class="stat-card amber"><div class="stat-label">No-show rate</div>
    <div class="stat-value"><?= $m['no_show_rate'] ?>%</div>
    <div class="stat-sub"><?= (int)($m['status_counts']['no_show'] ?? 0) ?> no-show</div></div>
  <div class="stat-card blue"><div class="stat-label">New patients</div>
    <div class="stat-value"><?= $m['new_patients'] ?></div>
    <div class="stat-sub">Registered in period</div></div>
  <?php if ($m['avg_pain_drop'] !== null): ?>
  <div class="stat-card green"><div class="stat-label">Avg pain drop / session</div>
    <div class="stat-value"><?= $m['avg_pain_drop'] ?></div>
    <div class="stat-sub">Pain before − after, physio sessions</div></div>
  <?php endif; ?>
</div>

<?php if ($showFinance): ?>
<div class="stat-grid">
  <div class="stat-card green"><div class="stat-label">Collected revenue</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($m['collected'])) ?></div>
    <div class="stat-sub">Invoiced <?= e(money($m['invoiced'])) ?> · collection <?= $m['collection_rate'] ?>%</div></div>
  <div class="stat-card blue"><div class="stat-label">Avg revenue / patient</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($m['avg_revenue_per_patient'])) ?></div>
    <div class="stat-sub"><?= $m['paying_patients'] ?> paying patient(s) in period</div></div>
  <div class="stat-card"><div class="stat-label">Advance payments</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($m['advances'])) ?></div>
    <div class="stat-sub">Recorded as advance type</div></div>
  <div class="stat-card amber"><div class="stat-label">Refunds</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($m['refunded'])) ?></div>
    <div class="stat-sub">Money returned in period</div></div>
  <div class="stat-card red"><div class="stat-label">Outstanding (now)</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($m['outstanding'])) ?></div>
    <div class="stat-sub">Unpaid + partially paid invoices</div></div>
</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <h2>Doctor utilization</h2>
    <?php if (!$m['doctors']): ?><p class="muted">No active doctors.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Doctor</th><th>Booked</th><th>Available</th><th>Utilization</th><th>Completed</th></tr></thead>
      <tbody>
      <?php foreach ($m['doctors'] as $d): ?>
        <tr><td><strong><?= e($d['name']) ?></strong></td>
          <td><?= round($d['booked_min'] / 60, 1) ?> h</td>
          <td><?= round($d['available_min'] / 60, 1) ?> h</td>
          <td><strong><?= $d['utilization'] ?>%</strong></td>
          <td><?= $d['completed'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
    <p class="muted small mt">Booked = non-cancelled/no-show/rescheduled appointment minutes.
    Available = working days × daily hours, excluding closed weekdays and closed holidays.</p>
  </div>

  <div class="card">
    <h2>Room utilization</h2>
    <?php if (!$m['rooms']): ?><p class="muted">No rooms configured yet (Settings → Clinic rooms).</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Room</th><th>Booked</th><th>Clinic open</th><th>Utilization</th></tr></thead>
      <tbody>
      <?php foreach ($m['rooms'] as $r): ?>
        <tr><td><strong><?= e($r['name']) ?></strong></td>
          <td><?= round($r['booked_min'] / 60, 1) ?> h</td>
          <td><?= round($r['available_min'] / 60, 1) ?> h</td>
          <td><strong><?= $r['utilization'] ?>%</strong></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
    <p class="muted small mt">Retention = seen patients who had an earlier completed visit or
    2+ completed visits in the period. Cancellation/no-show rates use all appointments in the period.</p>
  </div>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
