<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.view');
$cid = clinic_id();
$from = valid_date(input('from')) ? input('from') : date('Y-m-01');
$to = valid_date(input('to')) ? input('to') : date('Y-m-d');
$method = input('method');
$where = ['pay.clinic_id = ?', 'pay.paid_on BETWEEN ? AND ?'];
$params = [$cid, $from, $to];
if (in_array($method, ['cash', 'bank', 'wallet', 'qr', 'other'], true)) {
    $where[] = 'pay.method = ?'; $params[] = $method;
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(25);
$total = (int)q_val("SELECT COUNT(*) FROM payments pay WHERE $whereSql", $params);
$sum = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM payments pay WHERE $whereSql", $params);
$rows = q_all(
    "SELECT pay.*, p.full_name AS patient_name, i.invoice_no, u.name AS receiver
     FROM payments pay JOIN patients p ON p.id=pay.patient_id JOIN invoices i ON i.id=pay.invoice_id
     LEFT JOIN users u ON u.id=pay.received_by
     WHERE $whereSql ORDER BY pay.paid_on DESC, pay.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$byMethod = q_all(
    "SELECT method, COALESCE(SUM(amount),0) total, COUNT(*) c FROM payments
     WHERE clinic_id=? AND paid_on BETWEEN ? AND ? GROUP BY method ORDER BY total DESC",
    [$cid, $from, $to]
);

$pageTitle = 'Payment History';
$pageSubtitle = 'Collected ' . money($sum) . ' between ' . fmt_date($from) . ' and ' . fmt_date($to);
$activeNav = 'billing';
$pageActions = '<a class="btn btn-primary" href="' . e(url('modules/billing/form.php')) . '">+ New invoice</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <?php foreach ($byMethod as $m): ?>
  <div class="stat-card"><div class="stat-label"><?= e(ucfirst($m['method'])) ?> · <?= (int)$m['c'] ?> payment(s)</div>
    <div class="stat-value" style="font-size:20px"><?= e(money($m['total'])) ?></div></div>
  <?php endforeach; ?>
  <?php if (!$byMethod): ?><div class="stat-card"><div class="stat-label">Collected</div><div class="stat-value" style="font-size:20px"><?= e(money(0)) ?></div></div><?php endif; ?>
</div>
<div class="card">
  <form method="get" class="toolbar">
    <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div class="field"><label>Method</label>
      <select name="method"><option value="">All methods</option>
        <?php foreach (['cash', 'bank', 'wallet', 'qr', 'other'] as $m): ?>
          <option value="<?= $m ?>" <?= $method === $m ? 'selected' : '' ?>><?= ucfirst($m) ?></option>
        <?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$rows): ?><div class="empty-state"><h2>No payments in this period</h2></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Receipt</th><th>Date</th><th>Patient</th><th>Invoice</th><th>Method</th><th>Amount</th><th>Received by</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['receipt_no']) ?></td><td class="nowrap"><?= e(fmt_date($r['paid_on'])) ?></td>
        <td><?= e($r['patient_name']) ?></td>
        <td><a href="<?= e(url('modules/billing/view.php?id=' . $r['invoice_id'])) ?>"><?= e($r['invoice_no']) ?></a></td>
        <td><?= e(ucfirst($r['method'])) ?><?= $r['reference'] ? '<br><span class="muted small">' . e($r['reference']) . '</span>' : '' ?></td>
        <td><?= e(money($r['amount'])) ?></td><td><?= e($r['receiver'] ?: '—') ?></td>
        <td><a class="btn btn-sm btn-ghost" target="_blank" href="<?= e(url('modules/payments/receipt.php?id=' . $r['id'])) ?>">Receipt</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['from' => $from, 'to' => $to, 'method' => $method]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
