<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.view');
$cid = clinic_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$invoice = q_one(
    "SELECT i.*, p.full_name AS patient_name, p.patient_code, p.phone, p.address
     FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.id=? AND i.clinic_id=?",
    [$id, $cid]
);
if (!$invoice) { http_response_code(404); exit('Invoice not found.'); }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    if ($action === 'pay') {
        if (!can('billing.manage')) { http_response_code(403); exit('Access denied.'); }
        $token = input('submit_token');
        if ($token !== '' && q_one('SELECT id FROM payments WHERE clinic_id=? AND submit_token=?', [$cid, $token])) {
            flash('info', 'This payment was already recorded — duplicate submission ignored.');
            redirect('modules/billing/view.php?id=' . $id);
        }
        $amount = (float)($_POST['amount'] ?? 0);
        $method = input('method', 'cash');
        $payType = in_array(input('payment_type'), ['payment', 'advance'], true) ? input('payment_type') : 'payment';
        $paidOn = valid_date(input('paid_on')) ? input('paid_on') : date('Y-m-d');
        $due = (float)$invoice['total'] - (float)$invoice['paid_amount'];
        if (in_array($invoice['status'], ['cancelled', 'refunded'], true)) { $errors[] = 'Cannot take payment on a ' . $invoice['status'] . ' invoice.'; }
        if ($amount <= 0) { $errors[] = 'Payment amount must be more than 0.'; }
        if ($amount > 9999999999.99) { $errors[] = 'Payment amount is too large.'; }
        if ($amount > $due + 0.005) { $errors[] = 'Amount is more than the due balance (' . money($due) . ').'; }
        if (!isset(payment_methods()[$method])) { $errors[] = 'Invalid payment method.'; }
        if (($lenErr = too_long('Payment reference', input('reference'), 120))) { $errors[] = $lenErr; }
        if (!$errors) {
          try {
            // Lock the invoice row and re-check due/token inside the transaction, so two
            // simultaneous payments cannot both pass the due check and overpay.
            db()->beginTransaction();
            $locked = q_one('SELECT * FROM invoices WHERE id=? AND clinic_id=? FOR UPDATE', [$id, $cid]);
            if (!$locked || in_array($locked['status'], ['cancelled', 'refunded'], true)) {
                db()->rollBack();
                $errors[] = 'This invoice can no longer take payments.';
            } elseif ($token !== '' && q_one('SELECT id FROM payments WHERE clinic_id=? AND submit_token=?', [$cid, $token])) {
                db()->rollBack();
                flash('info', 'This payment was already recorded — duplicate submission ignored.');
                redirect('modules/billing/view.php?id=' . $id);
            } elseif ($amount > (float)$locked['total'] - (float)$locked['paid_amount'] + 0.005) {
                db()->rollBack();
                $errors[] = 'Amount is more than the due balance (' . money((float)$locked['total'] - (float)$locked['paid_amount']) . ').';
            } else {
                q('INSERT INTO payments (clinic_id, invoice_id, patient_id, receipt_no, amount, method, reference, paid_on, notes, submit_token, received_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$cid, $id, $locked['patient_id'], 'TMP-' . bin2hex(random_bytes(6)), $amount, $method,
                     input('reference') ?: null, $paidOn, input('notes') ?: null, $token !== '' ? $token : null, current_user()['id']]);
                $paymentId = (int)db()->lastInsertId();
                $receiptNo = setting('receipt_prefix', 'HW-RCT-') . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
                q('UPDATE payments SET receipt_no=? WHERE id=? AND clinic_id=?', [$receiptNo, $paymentId, $cid]);
                if (db_column_exists('payments', 'payment_type')) {
                    q('UPDATE payments SET payment_type = ? WHERE id = ? AND clinic_id = ?', [$payType, $paymentId, $cid]);
                }
                recompute_invoice($id);
                db()->commit();
                log_activity('payment', 'billing', $id, 'Payment ' . money($amount) . ' (' . $method . ') on ' . $invoice['invoice_no'] . ', receipt ' . $receiptNo);
                flash('success', 'Payment recorded: ' . money($amount) . ' · Receipt ' . $receiptNo);
                redirect('modules/billing/view.php?id=' . $id);
            }
          } catch (Throwable $ex) {
            if (db()->inTransaction()) { db()->rollBack(); }
            if ($ex instanceof PDOException && (string)$ex->getCode() === '23000' && $token !== '') {
                flash('info', 'This payment was already recorded — duplicate submission ignored.');
                redirect('modules/billing/view.php?id=' . $id);
            }
            $errors[] = 'Could not record payment: ' . $ex->getMessage();
          }
        }
    } elseif ($action === 'refund_money') {
        // Real refund: a negative payment row (type=refund), admin only, capped at
        // the amount actually paid. History is preserved; paid/due recompute.
        if (!can('billing.cancel')) { http_response_code(403); exit('Access denied: only admin can refund.'); }
        if (!db_column_exists('payments', 'payment_type')) {
            $errors[] = 'Refund rows need database/migration-2026-12-21-advanced.sql. Import it first (backup before).';
        } else {
            $refundAmount = (float)($_POST['refund_amount'] ?? 0);
            $refundMethod = input('refund_method', 'cash');
            $refundDate = valid_date(input('refund_date')) ? input('refund_date') : date('Y-m-d');
            if ($invoice['status'] === 'cancelled') { $errors[] = 'Cannot refund a cancelled invoice.'; }
            if ($refundAmount <= 0) { $errors[] = 'Refund amount must be more than 0.'; }
            if ($refundAmount > (float)$invoice['paid_amount'] + 0.005) {
                $errors[] = 'Refund cannot exceed the amount paid (' . money($invoice['paid_amount']) . ').';
            }
            if (!isset(payment_methods()[$refundMethod])) { $errors[] = 'Invalid refund method.'; }
            if (input('refund_reason') === '') { $errors[] = 'Refund reason is required.'; }
            if (($lenErr = too_long('Refund reference', input('refund_reference'), 120))) { $errors[] = $lenErr; }
            if (!$errors) {
              try {
                db()->beginTransaction();
                $locked = q_one('SELECT * FROM invoices WHERE id = ? AND clinic_id = ? FOR UPDATE', [$id, $cid]);
                if (!$locked || $refundAmount > (float)$locked['paid_amount'] + 0.005) {
                    db()->rollBack();
                    $errors[] = 'Refund cannot exceed the amount paid.';
                } else {
                    q('INSERT INTO payments (clinic_id, invoice_id, patient_id, receipt_no, amount, method, reference, paid_on, notes, is_reversal, received_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
                        [$cid, $id, $locked['patient_id'], 'TMP-' . bin2hex(random_bytes(6)), -$refundAmount,
                         $refundMethod, input('refund_reference') ?: null, $refundDate,
                         'Refund: ' . input('refund_reason'), current_user()['id']]);
                    $paymentId = (int)db()->lastInsertId();
                    $receiptNo = setting('receipt_prefix', 'HW-RCT-') . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
                    q('UPDATE payments SET receipt_no = ?, payment_type = ? WHERE id = ? AND clinic_id = ?',
                        [$receiptNo, 'refund', $paymentId, $cid]);
                    // recompute_invoice skips refunded invoices, so reopen first when fully refunded.
                    if ($locked['status'] === 'refunded') {
                        q("UPDATE invoices SET status = 'partially_paid' WHERE id = ? AND clinic_id = ?", [$id, $cid]);
                    }
                    recompute_invoice($id);
                    $after = q_one('SELECT paid_amount FROM invoices WHERE id = ? AND clinic_id = ?', [$id, $cid]);
                    if ($after && (float)$after['paid_amount'] <= 0.005) {
                        q("UPDATE invoices SET status = 'refunded', paid_amount = 0 WHERE id = ? AND clinic_id = ?", [$id, $cid]);
                    }
                    db()->commit();
                    log_activity('refund', 'billing', $id, 'Refund ' . money($refundAmount) . ' (' . $refundMethod
                        . ') on ' . $invoice['invoice_no'] . ': ' . input('refund_reason'));
                    flash('success', 'Refund recorded: ' . money($refundAmount) . ' · Receipt ' . $receiptNo);
                    redirect('modules/billing/view.php?id=' . $id);
                }
              } catch (Throwable $ex) {
                if (db()->inTransaction()) { db()->rollBack(); }
                $errors[] = 'Could not record refund: ' . $ex->getMessage();
              }
            }
        }
    } elseif (in_array($action, ['cancel', 'refund'], true)) {
        if (!can('billing.cancel')) { http_response_code(403); exit('Access denied: only admin can cancel/refund invoices.'); }
        $newStatus = $action === 'cancel' ? 'cancelled' : 'refunded';
        q('UPDATE invoices SET status=? WHERE id=? AND clinic_id=?', [$newStatus, $id, $cid]);
        log_activity($action, 'billing', $id, 'Invoice ' . $invoice['invoice_no'] . ' marked ' . $newStatus . ' (history preserved)');
        flash('success', 'Invoice marked ' . $newStatus . '. Payment history is preserved for audit.');
        redirect('modules/billing/view.php?id=' . $id);
    }
    // refresh after failed payment attempt
    $invoice = q_one(
        "SELECT i.*, p.full_name AS patient_name, p.patient_code, p.phone, p.address
         FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.id=? AND i.clinic_id=?",
        [$id, $cid]
    );
}

$items = q_all('SELECT * FROM invoice_items WHERE clinic_id=? AND invoice_id=? ORDER BY id', [$cid, $id]);
$payments = q_all(
    "SELECT pay.*, u.name AS receiver FROM payments pay LEFT JOIN users u ON u.id=pay.received_by
     WHERE pay.clinic_id=? AND pay.invoice_id=? ORDER BY pay.id",
    [$cid, $id]
);
$due = (float)$invoice['total'] - (float)$invoice['paid_amount'];

$pageTitle = 'Invoice ' . $invoice['invoice_no'];
$pageSubtitle = $invoice['patient_name'] . ' (' . $invoice['patient_code'] . ') · ' . fmt_date($invoice['invoice_date']);
$activeNav = 'billing';
$pageActions = '<a class="btn btn-ghost" target="_blank" href="' . e(url('modules/billing/print.php?id=' . $id)) . '">Print invoice</a>'
    . '<a class="btn btn-ghost" href="' . e(url('modules/patients/view.php?id=' . $invoice['patient_id'] . '&tab=billing')) . '">Patient billing</a>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Invoice total</div><div class="stat-value" style="font-size:21px"><?= e(money($invoice['total'])) ?></div>
    <div class="stat-sub"><?= status_badge($invoice['status']) ?></div></div>
  <div class="stat-card green"><div class="stat-label">Paid</div><div class="stat-value" style="font-size:21px"><?= e(money($invoice['paid_amount'])) ?></div></div>
  <div class="stat-card <?= $due > 0 ? 'red' : 'green' ?>"><div class="stat-label">Due</div><div class="stat-value" style="font-size:21px"><?= e(money($due)) ?></div></div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>Items</h2>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Description</th><th>Qty</th><th>Unit price</th><th>Sessions</th><th>Line total</th></tr></thead>
      <tbody>
      <?php foreach ($items as $item): ?>
        <tr><td><?= e($item['description']) ?></td><td><?= rtrim(rtrim(number_format($item['quantity'], 2), '0'), '.') ?></td>
          <td><?= e(money($item['unit_price'])) ?></td><td><?= (int)$item['sessions_included'] ?></td>
          <td><?= e(money($item['line_total'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <div class="invoice-totals mt"><table>
      <tr><td>Subtotal</td><td class="right"><?= e(money($invoice['subtotal'])) ?></td></tr>
      <tr><td>Discount (<?= e($invoice['discount_percent']) ?>%)</td><td class="right">− <?= e(money($invoice['discount_amount'])) ?></td></tr>
      <tr><td><?= e(setting('tax_label', 'Tax') ?: 'Tax') ?> (<?= e($invoice['tax_percent']) ?>%)</td><td class="right">+ <?= e(money($invoice['tax_amount'])) ?></td></tr>
      <tr class="grand"><td>Total</td><td class="right"><?= e(money($invoice['total'])) ?></td></tr>
    </table></div>
    <?php if ($invoice['notes']): ?><p class="muted mt"><?= nl2br(e($invoice['notes'])) ?></p><?php endif; ?>
    <?php if (can('billing.cancel') && !in_array($invoice['status'], ['cancelled', 'refunded'], true)): ?>
    <div class="form-actions mt no-print">
      <form method="post" data-confirm="Cancel this invoice? Payments stay in history for audit.">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel">
        <button class="btn btn-ghost" type="submit">Cancel invoice</button></form>
      <form method="post" data-confirm="Mark this invoice as refunded? Record the actual money return separately in Expenses if needed.">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="refund">
        <button class="btn btn-ghost" type="submit">Mark refunded</button></form>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <?php if (can('billing.manage') && $due > 0 && !in_array($invoice['status'], ['cancelled', 'refunded'], true)): ?>
    <div class="card no-print">
      <h2>Receive payment</h2>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><?= submit_token_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="pay">
        <div class="form-grid">
          <div class="field"><label>Amount (NPR) *</label>
            <input type="number" name="amount" min="0.01" step="0.01" max="<?= e($due) ?>" required value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'pay' ? input('amount') : $due) ?>">
            <div class="hint">Due: <?= e(money($due)) ?>. Partial payment is fine.</div></div>
          <div class="field"><label>Method</label>
            <select name="method">
              <?php foreach (payment_methods() as $k => $label): ?>
                <option value="<?= $k ?>" <?= input('method', setting('default_payment_method', 'cash')) === $k ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Type</label>
            <select name="payment_type">
              <option value="payment">Payment</option>
              <option value="advance">Advance payment</option>
            </select></div>
          <div class="field"><label>Date</label><input type="date" name="paid_on" value="<?= e(valid_date(input('paid_on')) && $_SERVER['REQUEST_METHOD'] === 'POST' ? input('paid_on') : date('Y-m-d')) ?>"></div>
          <div class="field"><label>Reference</label><input name="reference" placeholder="Txn ID / cheque no." maxlength="120" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? input('reference') : '') ?>"></div>
        </div>
        <div class="field"><label>Notes</label><input name="notes" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? input('notes') : '') ?>"></div>
        <button class="btn btn-primary" type="submit">Record payment &amp; generate receipt</button>
      </form>
    </div>
    <?php endif; ?>

    <?php if (can('billing.cancel') && (float)$invoice['paid_amount'] > 0 && $invoice['status'] !== 'cancelled'): ?>
    <div class="card no-print">
      <h2>Record refund (admin)</h2>
      <p class="muted small">Records money actually returned as a negative payment row.
      <?= e(setting('refund_policy')) ?></p>
      <form method="post" data-guard-submit data-confirm="Record this refund? Paid/due amounts will update.">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="refund_money">
        <div class="form-grid">
          <div class="field"><label>Refund amount (NPR) *</label>
            <input type="number" name="refund_amount" min="0.01" step="0.01" max="<?= e($invoice['paid_amount']) ?>" required>
            <div class="hint">Maximum: amount paid <?= e(money($invoice['paid_amount'])) ?>.</div></div>
          <div class="field"><label>Method</label>
            <select name="refund_method">
              <?php foreach (payment_methods() as $k => $label): ?>
                <option value="<?= $k ?>"><?= e($label) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Date</label><input type="date" name="refund_date" value="<?= date('Y-m-d') ?>"></div>
          <div class="field"><label>Reference</label><input name="refund_reference" maxlength="120" placeholder="Txn ID"></div>
        </div>
        <div class="field"><label>Reason *</label><input name="refund_reason" required placeholder="e.g. Unused package sessions returned"></div>
        <button class="btn btn-ghost" type="submit">Record refund</button>
      </form>
    </div>
    <?php endif; ?>

    <div class="card">
      <h2>Payment history</h2>
      <?php if (!$payments): ?><p class="muted">No payments yet.</p><?php else: ?>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th>Amount</th><th>Received by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($payments as $pay): ?>
          <tr><td><?= e($pay['receipt_no']) ?></td><td class="nowrap"><?= e(fmt_date($pay['paid_on'])) ?></td>
            <td><?= e(payment_method_label($pay['method'])) ?>
              <?php if (!empty($pay['payment_type']) && $pay['payment_type'] !== 'payment'): ?>
                <br><span class="badge badge-<?= $pay['payment_type'] === 'refund' ? 'danger' : 'info' ?>"><?= e(payment_types()[$pay['payment_type']] ?? $pay['payment_type']) ?></span>
              <?php endif; ?>
              <?= $pay['reference'] ? '<br><span class="muted small">' . e($pay['reference']) . '</span>' : '' ?>
              <?= !empty($pay['notes']) ? '<br><span class="muted small">' . e($pay['notes']) . '</span>' : '' ?></td>
            <td><?= e(money($pay['amount'])) ?></td><td><?= e($pay['receiver'] ?: '—') ?></td>
            <td><a class="btn btn-sm btn-ghost" target="_blank" href="<?= e(url('modules/payments/receipt.php?id=' . $pay['id'])) ?>">Receipt</a></td></tr>
        <?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </div>
  </div>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
