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
$logo = url('assets/images/healwell-logo.svg');
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice <?= e($invoice['invoice_no']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e($logo) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<style>@media print{@page{size:A4;margin:0}body{padding:0!important}.hw-letterhead{box-shadow:none}}</style>
</head>
<body style="padding:26px;background:#e9efec">
<div class="no-print" style="max-width:820px;margin:0 auto 16px;display:flex;gap:10px">
  <button class="btn btn-primary" type="button" onclick="window.print()">🖨 Print bill / Save PDF</button>
  <a class="btn btn-ghost" href="<?= e(url('modules/billing/view.php?id=' . $id)) ?>">Back to invoice</a>
</div>
<div class="hw-letterhead">
  <img class="hw-watermark" src="<?= e($logo) ?>" alt="">
  <div class="hw-lh-head">
    <img class="hw-lh-logo" src="<?= e($logo) ?>" alt="HealWell logo">
    <div class="hw-lh-divider"></div>
    <div class="hw-lh-title"><h1>HEALWELL</h1><p>HEALTHCARE PVT LTD</p></div>
    <div class="hw-lh-contact">
      <div><b>⌖</b><?= e(setting('clinic_address', 'Malepatan-5, Pokhara')) ?></div>
      <div><b>☎</b><?= e(setting('clinic_mobile', '9856082233')) ?></div>
      <div><b>✉</b><?= e(setting('clinic_email', 'carehealwell@gmail.com')) ?></div>
    </div>
  </div>
  <div class="hw-lh-pan">Pan No.:- <?= e(setting('clinic_pan', '')) ?></div>
  <div class="hw-lh-rule"></div>
  <div class="hw-lh-meta">
    <div>Ref No.: <span><?= e($invoice['invoice_no']) ?></span></div>
    <div>Date: <span><?= e(fmt_date($invoice['invoice_date'])) ?></span></div>
  </div>
  <div class="hw-lh-body">
    <h2>INVOICE / BILL</h2>
    <p><strong>Patient:</strong> <?= e($invoice['patient_name']) ?> &nbsp;·&nbsp;
       <strong>Patient ID:</strong> <?= e($invoice['patient_code']) ?> &nbsp;·&nbsp;
       <strong>Phone:</strong> <?= e($invoice['phone']) ?><?= $invoice['address'] ? ' &nbsp;·&nbsp; ' . e($invoice['address']) : '' ?></p>
    <table class="hw-bill-table">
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
    <div class="hw-bill-totals">
      <div><span>Subtotal</span><b><?= e(money($invoice['subtotal'])) ?></b></div>
      <?php if ((float)$invoice['discount_amount'] > 0): ?><div><span>Discount (<?= e($invoice['discount_percent']) ?>%)</span><b>− <?= e(money($invoice['discount_amount'])) ?></b></div><?php endif; ?>
      <?php if ((float)$invoice['tax_amount'] > 0): ?><div><span><?= e(setting('tax_label', 'Tax') ?: 'Tax') ?> (<?= e($invoice['tax_percent']) ?>%)</span><b>+ <?= e(money($invoice['tax_amount'])) ?></b></div><?php endif; ?>
      <div class="grand"><span>Total</span><span><?= e(money($invoice['total'])) ?></span></div>
      <div><span>Paid</span><b><?= e(money($invoice['paid_amount'])) ?></b></div>
      <div><span>Balance due</span><b><?= e(money($due)) ?></b></div>
    </div>
    <?php if ($invoice['notes']): ?><p style="margin-top:22px"><?= nl2br(e($invoice['notes'])) ?></p><?php endif; ?>
    <p style="margin-top:22px"><?= e(setting('invoice_footer', 'Thank you for choosing HealWell. Please bring this bill on your next visit.')) ?></p>
    <div class="hw-sign">
      <div>Patient signature</div>
      <div>Authorized signature (HealWell)</div>
    </div>
  </div>
  <div class="hw-wave"><svg viewBox="0 0 800 74" preserveAspectRatio="none"><path d="M0 52 C220 78 430 6 800 34 L800 74 L0 74Z" fill="#0b5d3b"/><path d="M0 46 C230 72 440 0 800 27" fill="none" stroke="#12805a" stroke-width="4"/></svg></div>
</div>
</body></html>
