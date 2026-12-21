<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('inventory.manage');

$cid = clinic_id();
if (!db_table_exists('inventory_items')) {
    http_response_code(503);
    exit('Equipment & Supplies tables are not installed yet. Import database/migration-2026-12-21.sql first (backup before).');
}
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$item = $id ? q_one('SELECT * FROM inventory_items WHERE id = ? AND clinic_id = ?', [$id, $cid]) : null;
if ($id && !$item) { http_response_code(404); exit('Item not found.'); }
$suppliers = q_all('SELECT id, name FROM suppliers WHERE clinic_id = ? AND is_active = 1 ORDER BY name', [$cid]);
$categories = ['equipment' => 'Equipment', 'supplies' => 'Supplies'];
$errors = [];
$values = $item ?? ['category' => 'equipment', 'unit' => 'pcs', 'quantity' => 0, 'reorder_level' => 0,
    'unit_cost' => 0, 'selling_price' => 0, 'is_active' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $name = input('name');
    $category = input('category', 'equipment');
    $sku = input('sku');
    $expiry = input('expiry_date');
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $num = function (string $key) {
        $raw = $_POST[$key] ?? '';
        return is_scalar($raw) && $raw !== '' ? (float)$raw : 0.0;
    };
    $quantity = $num('quantity');
    $reorder = $num('reorder_level');
    $unitCost = $num('unit_cost');
    $selling = $num('selling_price');

    if ($name === '') { $errors[] = 'Item name is required.'; }
    if (!isset($categories[$category])) { $errors[] = 'Invalid category.'; }
    if ($expiry !== '' && !valid_date($expiry)) { $errors[] = 'Expiry date is invalid.'; }
    foreach ([['Quantity', $quantity], ['Reorder level', $reorder], ['Unit cost', $unitCost], ['Selling price', $selling]] as [$label, $val]) {
        if ($val < 0) { $errors[] = $label . ' cannot be negative.'; }
        if ($val > 9999999999.99) { $errors[] = $label . ' is too large.'; }
    }
    foreach ([['Item name', $name, 190], ['SKU', $sku, 80], ['Unit', input('unit'), 40],
              ['Batch no.', input('batch_no'), 80], ['Location', input('location'), 120]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($supplierId > 0 && !q_one('SELECT id FROM suppliers WHERE id = ? AND clinic_id = ?', [$supplierId, $cid])) {
        $errors[] = 'Selected supplier was not found.';
    }
    if ($sku !== '' && q_one('SELECT id FROM inventory_items WHERE clinic_id = ? AND sku = ? AND id <> ?', [$cid, $sku, $id])) {
        $errors[] = 'Another item already uses SKU "' . $sku . '".';
    }

    if (!$errors) {
        $data = [$supplierId ?: null, $name, $sku ?: null, $category, input('unit') ?: 'pcs',
            $reorder, $unitCost, $selling, input('batch_no') ?: null, $expiry ?: null,
            input('location') ?: null, input('notes') ?: null, !empty($_POST['is_active']) ? 1 : 0];
        try {
            db()->beginTransaction();
            if ($id) {
                // Quantity is NOT edited here: it only changes through stock movements,
                // so the ledger always explains the balance. Use Adjustment for counts.
                q('UPDATE inventory_items SET supplier_id = ?, name = ?, sku = ?, category = ?, unit = ?,
                   reorder_level = ?, unit_cost = ?, selling_price = ?, batch_no = ?, expiry_date = ?,
                   location = ?, notes = ?, is_active = ? WHERE id = ? AND clinic_id = ?',
                    array_merge($data, [$id, $cid]));
                log_activity('update', 'inventory', $id, 'Equipment/supplies item updated: ' . $name);
                flash('success', 'Item updated: ' . $name . '. (Change quantity via Stock in/out.)');
            } else {
                q('INSERT INTO inventory_items (clinic_id, supplier_id, name, sku, category, unit, quantity,
                   reorder_level, unit_cost, selling_price, batch_no, expiry_date, location, notes, is_active)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    array_merge([$cid, $data[0], $data[1], $data[2], $data[3], $data[4], $quantity],
                        array_slice($data, 5)));
                $id = (int)db()->lastInsertId();
                if ($quantity > 0) {
                    q('INSERT INTO inventory_transactions (clinic_id, item_id, supplier_id, type, quantity, balance_after,
                       unit_cost, reason, transaction_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?)',
                        [$cid, $id, $supplierId ?: null, 'in', $quantity, $quantity, $unitCost,
                         'Opening stock', current_user()['id']]);
                }
                log_activity('create', 'inventory', $id, 'Equipment/supplies item added: ' . $name . ' (opening ' . $quantity . ')');
                flash('success', 'Item added: ' . $name);
            }
            db()->commit();
            redirect('modules/inventory/');
        } catch (Throwable $ex) {
            if (db()->inTransaction()) { db()->rollBack(); }
            $errors[] = 'Could not save item: ' . $ex->getMessage();
        }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit equipment / supplies item' : 'Add equipment / supplies item';
$pageSubtitle = 'Equipment and supplies with expiry + reorder alerts';
$activeNav = 'inventory';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <div class="form-grid">
      <div class="field"><label>Item name *</label><input name="name" required value="<?= $v('name') ?>" placeholder="e.g. Paracetamol 500mg / IFT machine gel"></div>
      <div class="field"><label>Category</label>
        <select name="category">
          <?php foreach ($categories as $k => $label): ?>
            <option value="<?= $k ?>" <?= ($values['category'] ?? '') === $k ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>SKU / barcode</label><input name="sku" value="<?= $v('sku') ?>"></div>
      <div class="field"><label>Unit</label><input name="unit" value="<?= $v('unit') ?>" placeholder="pcs, strips, bottles, rolls…"></div>
      <?php if (!$id): ?>
      <div class="field"><label>Opening quantity</label><input type="number" name="quantity" min="0" step="0.01" value="<?= $v('quantity') ?>">
        <div class="hint">Recorded as an opening stock-in in the ledger.</div></div>
      <?php else: ?>
      <div class="field"><label>Current quantity</label><input value="<?= $v('quantity') ?> <?= $v('unit') ?>" disabled>
        <div class="hint">Change via Stock in/out on the Equipment & Supplies page (keeps the ledger honest).</div></div>
      <?php endif; ?>
      <div class="field"><label>Reorder level (low-stock alert at/below)</label>
        <input type="number" name="reorder_level" min="0" step="0.01" value="<?= $v('reorder_level') ?>"></div>
      <div class="field"><label>Unit cost (NPR)</label><input type="number" name="unit_cost" min="0" step="0.01" value="<?= $v('unit_cost') ?>"></div>
      <div class="field"><label>Selling price (NPR)</label><input type="number" name="selling_price" min="0" step="0.01" value="<?= $v('selling_price') ?>"></div>
      <div class="field"><label>Batch no.</label><input name="batch_no" value="<?= $v('batch_no') ?>"></div>
      <div class="field"><label>Expiry date</label><input type="date" name="expiry_date" value="<?= $v('expiry_date') ?>">
        <div class="hint">Alerts at 30 days before and after expiry.</div></div>
      <div class="field"><label>Supplier</label>
        <select name="supplier_id"><option value="0">— None —</option>
          <?php foreach ($suppliers as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)($values['supplier_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?></select>
        <div class="hint">Add suppliers from the Equipment & Supplies page.</div></div>
      <div class="field"><label>Storage location</label><input name="location" value="<?= $v('location') ?>" placeholder="e.g. Store shelf A2 / Gym Area"></div>
    </div>
    <div class="field"><label>Notes</label><textarea name="notes" rows="2"><?= $v('notes') ?></textarea></div>
    <label class="checkline mb"><input type="checkbox" name="is_active" value="1" <?= !empty($values['is_active']) ? 'checked' : '' ?>> Active item</label>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save item' : 'Add item' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('modules/inventory/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
