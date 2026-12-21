<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.view');
$cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$invoice = q_one(
    "SELECT i.*, p.full_name AS patient_name, p.patient_code, p.phone, p.address
     FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.id=? AND i.clinic_id=?",
    [$id, $cid]
);
if (!$invoice) { http_response_code(404); exit('Invoice not found.'); }
$items = q_all('SELECT * FROM invoice_items WHERE clinic_id=? AND invoice_id=? ORDER BY id', [$cid, $id]);
$due = (float)$invoice['total'] - (float)$invoice['paid_amount'];
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice <?= e($invoice['invoice_no']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body style="padding:26px">
<div class="no-print" style="max-width:820px;margin:0 auto 16px;display:flex;gap:10px">
  <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save PDF</button>
  <a class="btn btn-ghost" href="<?= e(url('modules/billing/view.php?id=' . $id)) ?>">Back to invoice</a>
</div>
<div class="invoice-sheet">
  <div class="invoice-head">
    <div style="display:flex;gap:14px;align-items:center">
      <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="HealWell logo" width="52" height="52">
      <div>
        <h2><?= e(setting('clinic_name', 'HealWell Physiotherapy & Sports Rehabilitation')) ?></h2>
        <div><?= e(setting('clinic_address')) ?></div>
        <div>Tel: <?= e(setting('clinic_phone')) ?> · Mobile/WhatsApp: <?= e(setting('clinic_mobile')) ?></div>
        <div><?= e(setting('clinic_email')) ?><?= setting('clinic_website') ? ' · ' . e(setting('clinic_website')) : '' ?></div>
      </div>
    </div>
    <div style="text-align:right">
      <h2>INVOICE</h2>
      <div><strong><?= e($invoice['invoice_no']) ?></strong></div>
      <div><?= e(fmt_date($invoice['invoice_date'])) ?></div>
      <div><?= status_badge($invoice['status']) ?></div>
    </div>
  </div>
  <p><strong>Billed to:</strong> <?= e($invoice['patient_name']) ?> (<?= e($invoice['patient_code']) ?>)<br>
     <?= e($invoice['phone']) ?><?= $invoice['address'] ? ' · ' . e($invoice['address']) : '' ?></p>
  <table class="data">
    <thead><tr><th>#</th><th>Description</th><th>Qty</th><th>Unit price</th><th>Amount</th></tr></thead>
    <tbody>
    <?php foreach ($items as $n => $item): ?>
      <tr><td><?= $n + 1 ?></td>
        <td><?= e($item['description']) ?><?= (int)$item['sessions_included'] > 1 ? ' <span class="muted">(' . (int)$item['sessions_included'] . ' sessions)</span>' : '' ?></td>
        <td><?= rtrim(rtrim(number_format($item['quantity'], 2), '0'), '.') ?></td>
        <td><?= e(money($item['unit_price'])) ?></td>
        <td><?= e(money($item['line_total'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="invoice-totals mt"><table>
    <tr><td>Subtotal</td><td class="right"><?= e(money($invoice['subtotal'])) ?></td></tr>
    <?php if ((float)$invoice['discount_amount'] > 0): ?><tr><td>Discount (<?= e($invoice['discount_percent']) ?>%)</td><td class="right">− <?= e(money($invoice['discount_amount'])) ?></td></tr><?php endif; ?>
    <?php if ((float)$invoice['tax_amount'] > 0): ?><tr><td>Tax (<?= e($invoice['tax_percent']) ?>%)</td><td class="right">+ <?= e(money($invoice['tax_amount'])) ?></td></tr><?php endif; ?>
    <tr class="grand"><td>Total</td><td class="right"><?= e(money($invoice['total'])) ?></td></tr>
    <tr><td>Paid</td><td class="right"><?= e(money($invoice['paid_amount'])) ?></td></tr>
    <tr><td><strong>Balance due</strong></td><td class="right"><strong><?= e(money($due)) ?></strong></td></tr>
  </table></div>
  <?php if ($invoice['notes']): ?><p class="mt"><?= nl2br(e($invoice['notes'])) ?></p><?php endif; ?>
  <p class="mt muted"><?= e(setting('invoice_footer')) ?></p>
  <div class="signature">
    <div>Patient signature</div>
    <div>Authorized signature (HealWell)</div>
  </div>
</div>
</body></html>
