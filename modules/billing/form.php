<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('billing.manage');
$cid = clinic_id();
$selectedPatient = (int)($_GET['patient_id'] ?? $_POST['patient_id'] ?? 0);
// Include a preselected patient even if archived (e.g. "+ Invoice" from their profile).
$patients = q_all(
    'SELECT id, full_name, patient_code, phone, is_archived FROM patients
     WHERE clinic_id=? AND (is_archived=0 OR id=?) ORDER BY full_name LIMIT 1000',
    [$cid, $selectedPatient]
);
$services = q_all('SELECT * FROM services WHERE clinic_id=? AND is_active=1 ORDER BY category, name', [$cid]);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // Duplicate-submit protection: same form token can only create one invoice.
    $token = input('submit_token');
    if ($token !== '') {
        $existing = q_one('SELECT id, invoice_no FROM invoices WHERE clinic_id=? AND submit_token=?', [$cid, $token]);
        if ($existing) {
            flash('info', 'This invoice was already created (' . $existing['invoice_no'] . ') — duplicate submission ignored.');
            redirect('modules/billing/view.php?id=' . $existing['id']);
        }
    }
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $invoiceDate = valid_date(input('invoice_date')) ? input('invoice_date') : date('Y-m-d');
    $discountPct = max(0, min(100, (float)($_POST['discount_percent'] ?? 0)));
    $taxPct = max(0, min(100, (float)($_POST['tax_percent'] ?? 0)));
    $descriptions = is_array($_POST['description'] ?? null) ? $_POST['description'] : [];
    $serviceIds = is_array($_POST['service_id'] ?? null) ? $_POST['service_id'] : [];
    $quantities = is_array($_POST['quantity'] ?? null) ? $_POST['quantity'] : [];
    $prices = is_array($_POST['unit_price'] ?? null) ? $_POST['unit_price'] : [];
    $sessionsArr = is_array($_POST['sessions_included'] ?? null) ? $_POST['sessions_included'] : [];

    if ($patientId <= 0 || !q_one('SELECT id FROM patients WHERE id=? AND clinic_id=?', [$patientId, $cid])) {
        $errors[] = 'Select a valid patient.';
    }
    $items = [];
    $subtotal = 0.0;
    foreach ($descriptions as $idx => $desc) {
        $desc = trim((string)$desc);
        $qty = (float)($quantities[$idx] ?? 0);
        $price = (float)($prices[$idx] ?? 0);
        if ($desc === '' && $qty <= 0 && $price <= 0) { continue; }
        if ($desc === '') { $errors[] = 'Every invoice item needs a description.'; break; }
        if (($lenErr = too_long('Item description', $desc, 255))) { $errors[] = $lenErr; break; }
        if ($qty <= 0) { $errors[] = 'Quantity must be more than 0 for "' . $desc . '".'; break; }
        if ($price < 0) { $errors[] = 'Price cannot be negative for "' . $desc . '".'; break; }
        $line = round($qty * $price, 2);
        $subtotal += $line;
        $items[] = [
            'service_id' => (int)($serviceIds[$idx] ?? 0) ?: null,
            'description' => $desc,
            'quantity' => $qty,
            'unit_price' => $price,
            'line_total' => $line,
            'sessions_included' => max(1, (int)($sessionsArr[$idx] ?? 1)),
        ];
    }
    if (!$items && !$errors) { $errors[] = 'Add at least one invoice item.'; }
    $discountAmount = round($subtotal * $discountPct / 100, 2);
    $taxAmount = round(($subtotal - $discountAmount) * $taxPct / 100, 2);
    $total = round($subtotal - $discountAmount + $taxAmount, 2);

    $initialPayment = max(0, (float)($_POST['initial_payment'] ?? 0));
    $payMethod = input('payment_method', 'cash');
    if (!in_array($payMethod, ['cash', 'bank', 'wallet', 'qr', 'other'], true)) { $payMethod = 'cash'; }
    if ($initialPayment > $total) { $errors[] = 'Initial payment cannot be more than the invoice total (' . money($total) . ').'; }
    if (($lenErr = too_long('Payment reference', input('payment_reference'), 120))) { $errors[] = $lenErr; }
    // A stale/crafted service id must not break the invoice_items foreign key.
    $validServiceIds = array_map('intval', array_column($services, 'id'));
    foreach ($items as $item) {
        if ($item['service_id'] && !in_array($item['service_id'], $validServiceIds, true)) {
            $errors[] = 'One selected service no longer exists. Refresh and try again.';
            break;
        }
    }

    if (!$errors) {
        try {
            db()->beginTransaction();
            q('INSERT INTO invoices (clinic_id, patient_id, invoice_no, invoice_date, subtotal, discount_percent,
               discount_amount, tax_percent, tax_amount, total, paid_amount, status, notes, submit_token, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)',
                [$cid, $patientId, 'TMP-' . bin2hex(random_bytes(6)), $invoiceDate, $subtotal, $discountPct,
                 $discountAmount, $taxPct, $taxAmount, $total, 'unpaid', input('notes') ?: null,
                 $token !== '' ? $token : null, current_user()['id']]);
            $invoiceId = (int)db()->lastInsertId();
            $invoiceNo = setting('invoice_prefix', 'HW-INV-') . str_pad((string)$invoiceId, 6, '0', STR_PAD_LEFT);
            q('UPDATE invoices SET invoice_no=? WHERE id=? AND clinic_id=?', [$invoiceNo, $invoiceId, $cid]);
            foreach ($items as $item) {
                // Historical price snapshot: later service price changes never alter this invoice.
                q('INSERT INTO invoice_items (clinic_id, invoice_id, service_id, description, quantity, unit_price, line_total, sessions_included)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$cid, $invoiceId, $item['service_id'], $item['description'], $item['quantity'],
                     $item['unit_price'], $item['line_total'], $item['sessions_included']]);
            }
            $receiptNo = null;
            if ($initialPayment > 0) {
                q('INSERT INTO payments (clinic_id, invoice_id, patient_id, receipt_no, amount, method, reference, paid_on, notes, received_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$cid, $invoiceId, $patientId, 'TMP-' . bin2hex(random_bytes(6)), $initialPayment, $payMethod,
                     input('payment_reference') ?: null, $invoiceDate, 'Initial payment with invoice', current_user()['id']]);
                $paymentId = (int)db()->lastInsertId();
                $receiptNo = setting('receipt_prefix', 'HW-RCT-') . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
                q('UPDATE payments SET receipt_no=? WHERE id=? AND clinic_id=?', [$receiptNo, $paymentId, $cid]);
            }
            db()->commit();
            recompute_invoice($invoiceId);
            log_activity('create', 'billing', $invoiceId, 'Invoice ' . $invoiceNo . ' created, total ' . money($total)
                . ($initialPayment > 0 ? ', initial payment ' . money($initialPayment) . ' (' . $receiptNo . ')' : ''));
            flash('success', 'Invoice ' . $invoiceNo . ' created. Total ' . money($total)
                . ($initialPayment > 0 ? ', paid ' . money($initialPayment) . ', due ' . money($total - $initialPayment) : '') . '.');
            redirect('modules/billing/view.php?id=' . $invoiceId);
        } catch (Throwable $ex) {
            if (db()->inTransaction()) { db()->rollBack(); }
            $errors[] = 'Could not create invoice: ' . $ex->getMessage();
        }
    }
}

$pageTitle = 'New invoice';
$pageSubtitle = 'Consultation, therapy sessions or packages — partial payment supported';
$activeNav = 'billing';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?><?= submit_token_field() ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Patient *</label>
        <select name="patient_id" required><option value="0">Select patient…</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $selectedPatient === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?> · <?= e($p['phone']) ?>)<?= !empty($p['is_archived']) ? ' (archived)' : '' ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Invoice date</label><input type="date" name="invoice_date" value="<?= e($_POST['invoice_date'] ?? date('Y-m-d')) ?>"></div>
      <div class="field"><label>Discount %</label><input type="number" id="discountPercent" name="discount_percent" min="0" max="100" step="0.01" value="<?= e($_POST['discount_percent'] ?? 0) ?>"></div>
      <div class="field"><label>Tax %</label><input type="number" id="taxPercent" name="tax_percent" min="0" max="100" step="0.01" value="<?= e($_POST['tax_percent'] ?? setting('tax_percent', '0')) ?>"></div>
    </div>

    <h2 class="mt">Items</h2>
    <div class="table-wrap"><table class="data">
      <thead><tr><th style="min-width:200px">Service</th><th style="min-width:200px">Description *</th><th>Qty</th><th>Unit price (NPR)</th><th>Sessions incl.</th><th>Line total</th><th></th></tr></thead>
      <tbody id="invoiceItems">
        <tr>
          <td><select class="item-service" name="service_id[]">
            <option value="0">— Custom item —</option>
            <?php foreach ($services as $s): ?>
              <option value="<?= (int)$s['id'] ?>" data-price="<?= e($s['price']) ?>" data-name="<?= e($s['name']) ?>" data-sessions="<?= (int)$s['sessions_included'] ?>">
                <?= e($s['name']) ?> (<?= e(money($s['price'])) ?>)</option>
            <?php endforeach; ?></select></td>
          <td><input class="item-desc" name="description[]" required placeholder="e.g. 10-Session Package"></td>
          <td><input class="item-qty" type="number" name="quantity[]" min="0.01" step="0.01" value="1" style="width:80px"></td>
          <td><input class="item-price" type="number" name="unit_price[]" min="0" step="0.01" value="0" style="width:120px"></td>
          <td><input class="item-sessions" type="number" name="sessions_included[]" min="1" value="1" style="width:80px"></td>
          <td class="item-line nowrap">0.00</td>
          <td><button type="button" class="btn btn-sm btn-ghost remove-row">Remove</button></td>
        </tr>
      </tbody>
    </table></div>
    <p><button type="button" class="btn btn-ghost" id="addItemRow">+ Add item</button></p>

    <div class="invoice-totals">
      <table>
        <tr><td>Subtotal</td><td class="right">NPR <span id="sumSubtotal">0.00</span></td></tr>
        <tr><td>Discount</td><td class="right">− NPR <span id="sumDiscount">0.00</span></td></tr>
        <tr><td>Tax</td><td class="right">+ NPR <span id="sumTax">0.00</span></td></tr>
        <tr class="grand"><td>Total</td><td class="right">NPR <span id="sumTotal">0.00</span></td></tr>
      </table>
    </div>

    <fieldset class="mt"><legend>Initial payment (optional — advance / partial)</legend>
      <div class="form-grid">
        <div class="field"><label>Amount received now (NPR)</label>
          <input type="number" name="initial_payment" min="0" step="0.01" value="<?= e($_POST['initial_payment'] ?? 0) ?>">
          <div class="hint">Example: package NPR 5,000, paid now 2,000 → due 3,000 tracked automatically.</div></div>
        <div class="field"><label>Method</label>
          <select name="payment_method">
            <?php foreach (['cash' => 'Cash', 'bank' => 'Bank transfer', 'wallet' => 'Digital wallet', 'qr' => 'QR payment', 'other' => 'Other'] as $k => $label): ?>
              <option value="<?= $k ?>"><?= $label ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Reference (txn id etc.)</label><input name="payment_reference" value="<?= e($_POST['payment_reference'] ?? '') ?>"></div>
      </div>
    </fieldset>
    <div class="field"><label>Invoice notes</label><textarea name="notes" rows="2"><?= e($_POST['notes'] ?? '') ?></textarea></div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Create invoice</button>
      <a class="btn btn-ghost" href="<?= e(url('modules/billing/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
