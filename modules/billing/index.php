<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.view');
$cid = clinic_id();
$statusFilter = input('status');
$q = input('q');
$from = valid_date(input('from')) ? input('from') : '';
$to = valid_date(input('to')) ? input('to') : '';

$where = ['i.clinic_id = ?'];
$params = [$cid];
if (in_array($statusFilter, ['unpaid', 'partially_paid', 'paid', 'refunded', 'cancelled'], true)) {
    $where[] = 'i.status = ?'; $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(p.full_name LIKE ? OR p.phone LIKE ? OR i.invoice_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($from) { $where[] = 'i.invoice_date >= ?'; $params[] = $from; }
if ($to) { $where[] = 'i.invoice_date <= ?'; $params[] = $to; }
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(20);
$total = (int)q_val("SELECT COUNT(*) FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE $whereSql", $params);
$invoices = q_all(
    "SELECT i.*, p.full_name AS patient_name, p.patient_code FROM invoices i JOIN patients p ON p.id=i.patient_id
     WHERE $whereSql ORDER BY i.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$todayCollection = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on=CURDATE()', [$cid]);
$outstanding = (float)q_val("SELECT COALESCE(SUM(total-paid_amount),0) FROM invoices WHERE clinic_id=? AND status IN ('unpaid','partially_paid')", [$cid]);

$pageTitle = 'Billing & Payments';
$pageSubtitle = 'Invoices, partial payments, packages and receipts';
$activeNav = 'billing';
$pageActions = '<a class="btn btn-ghost" href="' . e(url('modules/payments/')) . '">Payment history</a>'
    . '<a class="btn btn-primary" href="' . e(url('modules/billing/form.php')) . '">+ New invoice</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <div class="stat-card green"><div class="stat-label">Collected today</div><div class="stat-value" style="font-size:21px"><?= e(money($todayCollection)) ?></div></div>
  <div class="stat-card red"><div class="stat-label">Total outstanding</div><div class="stat-value" style="font-size:21px"><?= e(money($outstanding)) ?></div></div>
</div>
<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:200px"><label>Search patient / invoice no.</label><input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label>Status</label>
      <select name="status"><option value="">All</option>
        <?php foreach (['unpaid', 'partially_paid', 'paid', 'refunded', 'cancelled'] as $s): ?>
          <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
        <?php endforeach; ?></select></div>
    <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$invoices): ?>
    <div class="empty-state"><h2>No invoices</h2><p>Create an invoice for consultation, sessions or a package.</p>
    <a class="btn btn-primary" href="<?= e(url('modules/billing/form.php')) ?>">+ New invoice</a></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Invoice</th><th>Patient</th><th>Date</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($invoices as $i): ?>
      <tr>
        <td><a href="<?= e(url('modules/billing/view.php?id=' . $i['id'])) ?>"><strong><?= e($i['invoice_no']) ?></strong></a></td>
        <td><?= e($i['patient_name']) ?><br><span class="muted small"><?= e($i['patient_code']) ?></span></td>
        <td class="nowrap"><?= e(fmt_date($i['invoice_date'])) ?></td>
        <td><?= e(money($i['total'])) ?></td>
        <td><?= e(money($i['paid_amount'])) ?></td>
        <td><strong><?= e(money((float)$i['total'] - (float)$i['paid_amount'])) ?></strong></td>
        <td><?= status_badge($i['status']) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/billing/view.php?id=' . $i['id'])) ?>">Open</a>
          <a class="btn btn-sm btn-ghost" target="_blank" href="<?= e(url('modules/billing/print.php?id=' . $i['id'])) ?>">Print</a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'status' => $statusFilter, 'from' => $from, 'to' => $to]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
