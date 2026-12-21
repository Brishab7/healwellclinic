<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('inventory.view');

$cid = clinic_id();
$pageTitle = 'Inventory';
$pageSubtitle = 'Medicines, equipment and consumables — stock in/out, expiry and low-stock alerts';
$activeNav = 'inventory';
$pageActions = can('inventory.manage')
    ? '<a class="btn btn-primary" href="' . e(url('modules/inventory/form.php')) . '">+ Add item</a>' : '';

if (!db_table_exists('inventory_items')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Inventory tables are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}
$errors = [];
$categories = ['medicine' => 'Medicine', 'equipment' => 'Equipment', 'consumable' => 'Consumable', 'other' => 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('inventory.manage')) { http_response_code(403); exit('Access denied.'); }
    $action = input('action');

    if ($action === 'supplier') {
        $name = input('supplier_name');
        if ($name === '') { $errors[] = 'Supplier name is required.'; }
        $email = input('supplier_email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Supplier email is invalid.'; }
        foreach ([['Supplier name', $name, 190], ['Contact person', input('supplier_contact'), 190],
                  ['Supplier phone', input('supplier_phone'), 60], ['Supplier address', input('supplier_address'), 255]] as [$label, $val, $max]) {
            if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
        }
        if (!$errors) {
            q('INSERT INTO suppliers (clinic_id, name, contact_person, phone, email, address, pan_vat)
               VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$cid, $name, input('supplier_contact') ?: null, input('supplier_phone') ?: null,
                 $email ?: null, input('supplier_address') ?: null, input('supplier_pan') ?: null]);
            log_activity('create', 'inventory', (int)db()->lastInsertId(), 'Supplier added: ' . $name);
            flash('success', 'Supplier added: ' . $name);
            redirect('modules/inventory/');
        }
    } elseif ($action === 'toggle') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $item = q_one('SELECT * FROM inventory_items WHERE id = ? AND clinic_id = ?', [$itemId, $cid]);
        if ($item) {
            q('UPDATE inventory_items SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?', [$itemId, $cid]);
            log_activity('update', 'inventory', $itemId, 'Item ' . ($item['is_active'] ? 'deactivated' : 'activated') . ': ' . $item['name']);
            flash('success', 'Item ' . ($item['is_active'] ? 'deactivated' : 'activated') . ': ' . $item['name']);
        }
        redirect('modules/inventory/');
    } elseif ($action === 'move') {
        // Stock movement: lock the item row, recompute balance, write the ledger row — atomically.
        $itemId = (int)($_POST['item_id'] ?? 0);
        $type = input('type', 'in');
        $qty = (float)($_POST['quantity'] ?? 0);
        $date = valid_date(input('transaction_date')) ? input('transaction_date') : date('Y-m-d');
        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        if (!in_array($type, ['in', 'out', 'adjustment', 'expired', 'damaged', 'return'], true)) {
            $errors[] = 'Invalid movement type.';
        }
        if ($qty <= 0) { $errors[] = 'Quantity must be more than 0.'; }
        if ($qty > 9999999999) { $errors[] = 'Quantity is too large.'; }
        if (($lenErr = too_long('Reference', input('reference'), 120)) || ($lenErr = too_long('Reason', input('reason'), 255))) {
            $errors[] = $lenErr;
        }
        if ($supplierId > 0 && !q_one('SELECT id FROM suppliers WHERE id = ? AND clinic_id = ?', [$supplierId, $cid])) {
            $errors[] = 'Selected supplier was not found.';
        }
        if (!$errors) {
            try {
                db()->beginTransaction();
                $item = q_one('SELECT * FROM inventory_items WHERE id = ? AND clinic_id = ? FOR UPDATE', [$itemId, $cid]);
                if (!$item) {
                    db()->rollBack();
                    $errors[] = 'Item was not found. Refresh and try again.';
                } else {
                    $current = (float)$item['quantity'];
                    // adjustment = set exact counted quantity; in/return add; out/expired/damaged subtract.
                    $balance = $type === 'adjustment' ? $qty
                        : (in_array($type, ['in', 'return'], true) ? $current + $qty : $current - $qty);
                    if ($balance < 0) {
                        db()->rollBack();
                        $errors[] = 'Not enough stock: ' . $item['name'] . ' has ' . rtrim(rtrim(number_format($current, 2), '0'), '.')
                            . ' ' . $item['unit'] . ' in stock.';
                    } else {
                        $unitCostRaw = $_POST['unit_cost'] ?? '';
                        $unitCost = is_scalar($unitCostRaw) && $unitCostRaw !== '' ? max(0, (float)$unitCostRaw) : null;
                        q('UPDATE inventory_items SET quantity = ? WHERE id = ? AND clinic_id = ?', [$balance, $itemId, $cid]);
                        q('INSERT INTO inventory_transactions (clinic_id, item_id, supplier_id, type, quantity, balance_after,
                           unit_cost, reference, reason, transaction_date, created_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            [$cid, $itemId, $supplierId ?: null, $type, $qty, $balance, $unitCost,
                             input('reference') ?: null, input('reason') ?: null, $date, current_user()['id']]);
                        db()->commit();
                        log_activity('stock_' . $type, 'inventory', $itemId,
                            'Stock ' . $type . ' ' . $qty . ' ' . $item['unit'] . ' — ' . $item['name'] . ' (balance ' . $balance . ')');
                        flash('success', 'Stock updated: ' . $item['name'] . ' balance is now '
                            . rtrim(rtrim(number_format($balance, 2), '0'), '.') . ' ' . $item['unit'] . '.');
                        redirect('modules/inventory/');
                    }
                }
            } catch (Throwable $ex) {
                if (db()->inTransaction()) { db()->rollBack(); }
                $errors[] = 'Could not record stock movement: ' . $ex->getMessage();
            }
        }
    }
}

$q = input('q');
$category = input('category');
$filter = input('filter'); // low | expiring | expired
$where = ['i.clinic_id = ?', 'i.is_active = 1'];
$params = [$cid];
if (isset($categories[$category])) {
    $where[] = 'i.category = ?';
    $params[] = $category;
}
if ($filter === 'low') {
    $where[] = 'i.quantity <= i.reorder_level';
} elseif ($filter === 'expiring') {
    $where[] = 'i.expiry_date IS NOT NULL AND i.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
} elseif ($filter === 'expired') {
    $where[] = 'i.expiry_date IS NOT NULL AND i.expiry_date < CURDATE() AND i.quantity > 0';
}
if ($q !== '') {
    $where[] = '(i.name LIKE ? OR i.sku LIKE ? OR i.batch_no LIKE ? OR i.location LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(25);
$total = (int)q_val("SELECT COUNT(*) FROM inventory_items i WHERE $whereSql", $params);
$items = q_all(
    "SELECT i.*, s.name AS supplier_name FROM inventory_items i
     LEFT JOIN suppliers s ON s.id = i.supplier_id
     WHERE $whereSql ORDER BY i.category, i.name LIMIT $perPage OFFSET $offset",
    $params
);
$lowCount = (int)q_val('SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1 AND quantity <= reorder_level', [$cid]);
$expiringCount = (int)q_val(
    'SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1
       AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)', [$cid]);
$expiredCount = (int)q_val(
    'SELECT COUNT(*) FROM inventory_items WHERE clinic_id = ? AND is_active = 1 AND expiry_date < CURDATE() AND quantity > 0', [$cid]);
$stockValue = (float)q_val('SELECT COALESCE(SUM(quantity * unit_cost),0) FROM inventory_items WHERE clinic_id = ? AND is_active = 1', [$cid]);
$suppliers = q_all('SELECT * FROM suppliers WHERE clinic_id = ? AND is_active = 1 ORDER BY name', [$cid]);
$recentTx = q_all(
    "SELECT t.*, i.name AS item_name, i.unit, u.name AS actor FROM inventory_transactions t
     JOIN inventory_items i ON i.id = t.item_id LEFT JOIN users u ON u.id = t.created_by
     WHERE t.clinic_id = ? ORDER BY t.id DESC LIMIT 15",
    [$cid]
);

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($expiredCount > 0): ?><div class="alert alert-error"><?= $expiredCount ?> item(s) are <strong>expired</strong> and still in stock — remove them with an “Expired” stock-out. <a href="?filter=expired">View</a></div><?php endif; ?>
<?php if ($lowCount > 0): ?><div class="alert alert-warning"><?= $lowCount ?> item(s) at/below reorder level. <a href="?filter=low">View low stock</a></div><?php endif; ?>
<?php if ($expiringCount > 0): ?><div class="alert alert-warning"><?= $expiringCount ?> item(s) expire within 30 days. <a href="?filter=expiring">View expiring</a></div><?php endif; ?>

<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Stock value (at cost)</div><div class="stat-value" style="font-size:20px"><?= e(money($stockValue)) ?></div></div>
  <div class="stat-card <?= $lowCount > 0 ? 'amber' : 'green' ?>"><div class="stat-label">Low stock</div><div class="stat-value"><?= $lowCount ?></div></div>
  <div class="stat-card <?= $expiringCount > 0 ? 'amber' : 'green' ?>"><div class="stat-label">Expiring ≤ 30 days</div><div class="stat-value"><?= $expiringCount ?></div></div>
  <div class="stat-card <?= $expiredCount > 0 ? 'red' : 'green' ?>"><div class="stat-label">Expired in stock</div><div class="stat-value"><?= $expiredCount ?></div></div>
</div>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:200px"><label>Search name / SKU / batch / location</label>
      <input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label>Category</label>
      <select name="category"><option value="">All categories</option>
        <?php foreach ($categories as $k => $label): ?>
          <option value="<?= $k ?>" <?= $category === $k ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?></select></div>
    <div class="field"><label>Alert filter</label>
      <select name="filter"><option value="">All items</option>
        <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low stock</option>
        <option value="expiring" <?= $filter === 'expiring' ? 'selected' : '' ?>>Expiring ≤ 30 days</option>
        <option value="expired" <?= $filter === 'expired' ? 'selected' : '' ?>>Expired</option>
      </select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
    <?php if ($q !== '' || $category !== '' || $filter !== ''): ?><a class="btn btn-ghost" href="<?= e(url('modules/inventory/')) ?>">Clear</a><?php endif; ?>
  </form>

  <?php if (!$items): ?>
    <div class="empty-state"><h2>No inventory items</h2><p>Add medicines, equipment and consumables to track stock, expiry and reorder levels.</p>
    <?php if (can('inventory.manage')): ?><a class="btn btn-primary" href="<?= e(url('modules/inventory/form.php')) ?>">+ Add item</a><?php endif; ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Item</th><th>Category</th><th>Stock</th><th>Reorder at</th><th>Expiry</th><th>Supplier</th><th>Cost / Price</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i):
        $qty = (float)$i['quantity'];
        $isLow = $qty <= (float)$i['reorder_level'];
        $isExpired = $i['expiry_date'] && $i['expiry_date'] < date('Y-m-d') && $qty > 0;
        $isExpiring = $i['expiry_date'] && !$isExpired && $i['expiry_date'] <= date('Y-m-d', strtotime('+30 days'));
    ?>
      <tr>
        <td><strong><?= e($i['name']) ?></strong><br>
          <span class="muted small"><?= e($i['sku'] ?: '—') ?><?= $i['batch_no'] ? ' · Batch ' . e($i['batch_no']) : '' ?><?= $i['location'] ? ' · ' . e($i['location']) : '' ?></span></td>
        <td><?= e($categories[$i['category']] ?? ucfirst($i['category'])) ?></td>
        <td class="nowrap"><strong><?= rtrim(rtrim(number_format($qty, 2), '0'), '.') ?> <?= e($i['unit']) ?></strong>
          <?php if ($isLow): ?><br><span class="badge badge-warning">Low stock</span><?php endif; ?></td>
        <td><?= rtrim(rtrim(number_format((float)$i['reorder_level'], 2), '0'), '.') ?> <?= e($i['unit']) ?></td>
        <td class="nowrap"><?= e(fmt_date($i['expiry_date'])) ?>
          <?php if ($isExpired): ?><br><span class="badge badge-danger">Expired</span>
          <?php elseif ($isExpiring): ?><br><span class="badge badge-warning">Expiring soon</span><?php endif; ?></td>
        <td><?= e($i['supplier_name'] ?: '—') ?></td>
        <td class="nowrap"><?= e(money($i['unit_cost'])) ?> / <?= e(money($i['selling_price'])) ?></td>
        <td><div class="row-actions">
          <?php if (can('inventory.manage')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/inventory/form.php?id=' . $i['id'])) ?>">Edit</a>
          <form method="post" data-confirm="Deactivate this item? Stock history is kept.">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Deactivate</button>
          </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'category' => $category, 'filter' => $filter]) ?>
  <?php endif; ?>
</div>

<?php if (can('inventory.manage')): ?>
<div class="grid-2">
  <div class="card">
    <h2>Stock in / out</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="move">
      <div class="form-grid">
        <div class="field"><label>Item *</label>
          <select name="item_id" required><option value="0">Select item…</option>
            <?php foreach (q_all('SELECT id, name, quantity, unit FROM inventory_items WHERE clinic_id = ? AND is_active = 1 ORDER BY name LIMIT 1000', [$cid]) as $opt): ?>
              <option value="<?= (int)$opt['id'] ?>"><?= e($opt['name']) ?> (<?= rtrim(rtrim(number_format((float)$opt['quantity'], 2), '0'), '.') ?> <?= e($opt['unit']) ?>)</option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Movement *</label>
          <select name="type">
            <option value="in">Stock in (purchase)</option>
            <option value="out">Stock out (used / sold)</option>
            <option value="return">Return to stock</option>
            <option value="expired">Expired (remove)</option>
            <option value="damaged">Damaged (remove)</option>
            <option value="adjustment">Adjustment (set exact counted qty)</option>
          </select>
          <div class="hint">Adjustment sets the balance to the quantity you enter (physical count).</div></div>
        <div class="field"><label>Quantity *</label><input type="number" name="quantity" min="0.01" step="0.01" required></div>
        <div class="field"><label>Date</label><input type="date" name="transaction_date" value="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label>Supplier (for stock in)</label>
          <select name="supplier_id"><option value="0">— None —</option>
            <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Unit cost (NPR, optional)</label><input type="number" name="unit_cost" min="0" step="0.01"></div>
        <div class="field"><label>Reference (bill no.)</label><input name="reference" maxlength="120"></div>
        <div class="field"><label>Reason / note</label><input name="reason" maxlength="255" placeholder="e.g. Used in therapy room"></div>
      </div>
      <button class="btn btn-primary" type="submit">Record movement</button>
    </form>
  </div>

  <div class="card">
    <h2>Add supplier</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?><input type="hidden" name="action" value="supplier">
      <div class="form-grid">
        <div class="field"><label>Supplier name *</label><input name="supplier_name" required></div>
        <div class="field"><label>Contact person</label><input name="supplier_contact"></div>
        <div class="field"><label>Phone</label><input name="supplier_phone"></div>
        <div class="field"><label>Email</label><input type="email" name="supplier_email"></div>
        <div class="field"><label>Address</label><input name="supplier_address"></div>
        <div class="field"><label>PAN / VAT</label><input name="supplier_pan" maxlength="60"></div>
      </div>
      <button class="btn btn-primary" type="submit">Add supplier</button>
    </form>
    <?php if ($suppliers): ?>
    <h2 class="mt">Suppliers</h2>
    <ul class="list-rows">
      <?php foreach ($suppliers as $s): ?>
      <li><span><strong><?= e($s['name']) ?></strong><br><span class="muted small"><?= e($s['contact_person'] ?: '') ?> <?= e($s['phone'] ?: '') ?></span></span>
      <span class="muted small"><?= e($s['pan_vat'] ?: '') ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <h2>Recent stock movements</h2>
  <?php if (!$recentTx): ?><p class="muted">No stock movements yet.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date</th><th>Item</th><th>Type</th><th>Qty</th><th>Balance after</th><th>Reference / Reason</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($recentTx as $t): ?>
      <tr><td class="nowrap"><?= e(fmt_date($t['transaction_date'])) ?></td>
        <td><?= e($t['item_name']) ?></td>
        <td><?= status_badge($t['type'] === 'in' ? 'active' : ($t['type'] === 'out' ? 'info' : $t['type'])) ?> <span class="muted small"><?= e(ucfirst($t['type'])) ?></span></td>
        <td><?= rtrim(rtrim(number_format((float)$t['quantity'], 2), '0'), '.') ?> <?= e($t['unit']) ?></td>
        <td><?= rtrim(rtrim(number_format((float)$t['balance_after'], 2), '0'), '.') ?> <?= e($t['unit']) ?></td>
        <td><?= e($t['reference'] ?: '—') ?><?= $t['reason'] ? '<br><span class="muted small">' . e($t['reason']) . '</span>' : '' ?></td>
        <td><?= e($t['actor'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
