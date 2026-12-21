<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.view');
$cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$pay = q_one(
    "SELECT pay.*, p.full_name AS patient_name, p.patient_code, i.invoice_no, i.total, i.paid_amount,
            u.name AS receiver
     FROM payments pay JOIN patients p ON p.id=pay.patient_id JOIN invoices i ON i.id=pay.invoice_id
     LEFT JOIN users u ON u.id=pay.received_by
     WHERE pay.id=? AND pay.clinic_id=?",
    [$id, $cid]
);
if (!$pay) { http_response_code(404); exit('Receipt not found.'); }
// Paid/due as of THIS receipt, so reprinting an old receipt after later payments
// still shows the balance that was true when it was issued.
$paidAsOfReceipt = (float)q_val(
    'SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND invoice_id=? AND id<=?',
    [$cid, $pay['invoice_id'], $id]
);
$dueAfter = (float)$pay['total'] - $paidAsOfReceipt;
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receipt <?= e($pay['receipt_no']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body style="padding:26px">
<div class="no-print" style="max-width:620px;margin:0 auto 16px;display:flex;gap:10px">
  <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save PDF</button>
  <a class="btn btn-ghost" href="<?= e(url('modules/billing/view.php?id=' . $pay['invoice_id'])) ?>">Back to invoice</a>
</div>
<div class="invoice-sheet" style="max-width:620px">
  <div class="invoice-head">
    <div style="display:flex;gap:12px;align-items:center">
      <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="HealWell logo" width="46" height="46">
      <div>
        <h2><?= e(setting('clinic_name', 'HealWell Physiotherapy')) ?></h2>
        <div><?= e(setting('clinic_address')) ?></div>
        <div><?= e(setting('clinic_phone')) ?> · <?= e(setting('clinic_mobile')) ?></div>
      </div>
    </div>
    <div style="text-align:right"><h2>RECEIPT</h2><div><strong><?= e($pay['receipt_no']) ?></strong></div>
      <div><?= e(fmt_date($pay['paid_on'])) ?></div></div>
  </div>
  <dl class="dl">
    <div><dt>Received from</dt><dd><?= e($pay['patient_name']) ?> (<?= e($pay['patient_code']) ?>)</dd></div>
    <div><dt>Against invoice</dt><dd><?= e($pay['invoice_no']) ?></dd></div>
    <div><dt>Payment method</dt><dd><?= e(payment_method_label($pay['method'])) ?><?= $pay['reference'] ? ' · Ref: ' . e($pay['reference']) : '' ?></dd></div>
    <div><dt>Received by</dt><dd><?= e($pay['receiver'] ?: '—') ?></dd></div>
  </dl>
  <div class="invoice-totals mt"><table>
    <tr class="grand"><td>Amount received</td><td class="right"><?= e(money($pay['amount'])) ?></td></tr>
    <tr><td>Invoice total</td><td class="right"><?= e(money($pay['total'])) ?></td></tr>
    <tr><td>Total paid so far</td><td class="right"><?= e(money($paidAsOfReceipt)) ?></td></tr>
    <tr><td><strong>Balance due</strong></td><td class="right"><strong><?= e(money($dueAfter)) ?></strong></td></tr>
  </table></div>
  <?php if ($pay['notes']): ?><p class="mt"><?= nl2br(e($pay['notes'])) ?></p><?php endif; ?>
  <p class="mt muted">Thank you. Please keep this receipt for your records.</p>
  <div class="signature"><div>Authorized signature (HealWell)</div></div>
</div>
</body></html>
