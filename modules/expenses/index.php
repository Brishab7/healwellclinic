<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('expenses.view');
$cid = clinic_id();
$categories = ['Rent', 'Electricity', 'Water', 'Internet', 'Medical Equipment', 'Equipment Maintenance',
    'Office Supplies', 'Marketing', 'Staff Salary', 'Other'];
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? q_one('SELECT * FROM expenses WHERE id=? AND clinic_id=?', [$editId, $cid]) : null;
if ($editId && !$edit && $_SERVER['REQUEST_METHOD'] === 'GET') {
    flash('error', 'Expense not found.');
    redirect('modules/expenses/');
}
// Include the edited expense's staff member even if since made inactive.
$staffList = q_all(
    "SELECT id, full_name, position, salary, status FROM staff
     WHERE clinic_id=? AND (status='active' OR id=?) ORDER BY full_name",
    [$cid, (int)($edit['staff_id'] ?? 0)]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('expenses.manage')) { http_response_code(403); exit('Access denied.'); }
    $action = input('action');
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $exp = q_one('SELECT * FROM expenses WHERE id=? AND clinic_id=?', [$id, $cid]);
        if ($exp) {
            q('DELETE FROM expenses WHERE id=? AND clinic_id=?', [$id, $cid]);
            log_activity('delete', 'expenses', $id, 'Expense deleted: ' . $exp['description'] . ' ' . money($exp['amount']));
            flash('success', 'Expense deleted.');
        }
        redirect('modules/expenses/');
    }
    $id = (int)($_POST['id'] ?? 0);
    $category = input('category');
    $description = input('description');
    $amount = (float)($_POST['amount'] ?? 0);
    $date = input('expense_date');
    $method = input('method', 'cash');
    $isSalary = $category === 'Staff Salary' || isset($_POST['is_salary']) ? 1 : 0;
    $staffId = (int)($_POST['staff_id'] ?? 0) ?: null;
    if (!in_array($category, $categories, true)) { $errors[] = 'Select a valid category.'; }
    if ($description === '') { $errors[] = 'Description is required.'; }
    if ($amount <= 0) { $errors[] = 'Amount must be more than 0.'; }
    if ($amount > 9999999999.99) { $errors[] = 'Amount is too large.'; }
    if (!valid_date($date)) { $errors[] = 'Enter a valid expense date.'; }
    if (!isset(payment_methods()[$method])) { $errors[] = 'Invalid payment method.'; }
    foreach ([['Description', $description, 255], ['Reference', input('reference'), 120]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($category === 'Staff Salary' && !$staffId) {
        $errors[] = 'Select the staff member this salary is for, so it counts toward their "Paid this month".';
    }
    if ($category !== 'Staff Salary') { $staffId = null; }
    if ($staffId && !q_one('SELECT id FROM staff WHERE id=? AND clinic_id=?', [$staffId, $cid])) {
        $errors[] = 'Selected staff member was not found. Refresh and try again.';
    }
    if ($id && !q_one('SELECT id FROM expenses WHERE id=? AND clinic_id=?', [$id, $cid])) {
        $errors[] = 'Expense record was not found. Refresh and try again.';
    }
    if (!$errors) {
      try {
        $data = [$category, $description, $amount, $date, $method, input('reference') ?: null,
            input('remarks') ?: null, $isSalary, $staffId];
        if ($id) {
            q('UPDATE expenses SET category=?, description=?, amount=?, expense_date=?, method=?, reference=?, remarks=?, is_salary=?, staff_id=? WHERE id=? AND clinic_id=?',
                array_merge($data, [$id, $cid]));
            log_activity('update', 'expenses', $id, 'Expense updated: ' . $description . ' ' . money($amount));
            flash('success', 'Expense updated.');
        } else {
            q('INSERT INTO expenses (clinic_id, category, description, amount, expense_date, method, reference, remarks, is_salary, staff_id, recorded_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge([$cid], $data, [current_user()['id']]));
            $id = (int)db()->lastInsertId();
            log_activity('create', 'expenses', $id, 'Expense recorded: ' . $category . ' — ' . $description . ' ' . money($amount));
            flash('success', 'Expense recorded: ' . money($amount));
        }
        redirect('modules/expenses/?month=' . substr($date, 0, 7));
      } catch (Throwable $ex) {
        $errors[] = 'Could not save expense: ' . $ex->getMessage();
      }
    }
    $edit = array_merge($edit ?? [], $_POST);
    $editId = $id;
}

$monthParam = is_string($_GET['month'] ?? null) ? trim($_GET['month']) : '';
$month = preg_match('/^\d{4}-\d{2}$/', $monthParam) ? $monthParam : date('Y-m');
$monthStart = $month . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));
$catFilter = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
$where = ['e.clinic_id = ?', 'e.expense_date BETWEEN ? AND ?'];
$params = [$cid, $monthStart, $monthEnd];
if (in_array($catFilter, $categories, true)) { $where[] = 'e.category = ?'; $params[] = $catFilter; }
$whereSql = implode(' AND ', $where);
$rows = q_all(
    "SELECT e.*, s.full_name AS staff_name, u.name AS recorder FROM expenses e
     LEFT JOIN staff s ON s.id=e.staff_id LEFT JOIN users u ON u.id=e.recorded_by
     WHERE $whereSql ORDER BY e.expense_date DESC, e.id DESC LIMIT 200",
    $params
);
$monthTotal = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ?', [$cid, $monthStart, $monthEnd]);
$salaryTotal = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE clinic_id=? AND is_salary=1 AND expense_date BETWEEN ? AND ?', [$cid, $monthStart, $monthEnd]);
$byCategory = q_all(
    'SELECT category, COALESCE(SUM(amount),0) total FROM expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC',
    [$cid, $monthStart, $monthEnd]
);
$monthCollected = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id=? AND paid_on BETWEEN ? AND ?', [$cid, $monthStart, $monthEnd]);
$v = function (string $key, string $default = '') use ($edit) { return e(is_scalar($edit[$key] ?? null) ? $edit[$key] : $default); };

$pageTitle = 'Expenses';
$pageSubtitle = 'Clinic operating costs and salary payments · Admin only';
$activeNav = 'expenses';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="stat-grid">
  <div class="stat-card red"><div class="stat-label"><?= e(date('F Y', strtotime($monthStart))) ?> expenses</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($monthTotal)) ?></div>
    <div class="stat-sub">of which salary <?= e(money($salaryTotal)) ?></div></div>
  <div class="stat-card green"><div class="stat-label">Collected same month</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($monthCollected)) ?></div></div>
  <div class="stat-card <?= ($monthCollected - $monthTotal) >= 0 ? 'blue' : 'amber' ?>"><div class="stat-label">Net operating balance</div>
    <div class="stat-value" style="font-size:21px"><?= e(money($monthCollected - $monthTotal)) ?></div>
    <div class="stat-sub">Collected − expenses</div></div>
</div>

<div class="grid-2">
  <div class="card">
    <h2><?= $editId ? 'Edit expense' : 'Record expense' ?></h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
      <div class="form-grid">
        <div class="field"><label>Category *</label>
          <select name="category" required>
            <?php foreach ($categories as $c): ?><option <?= ($edit['category'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>Amount (NPR) *</label><input type="number" name="amount" min="0.01" step="0.01" required value="<?= $v('amount') ?>"></div>
        <div class="field"><label>Date *</label><input type="date" name="expense_date" required value="<?= $v('expense_date', date('Y-m-d')) ?>"></div>
        <div class="field"><label>Method</label>
          <select name="method">
            <?php foreach (payment_methods() as $m => $mLabel): ?>
              <option value="<?= $m ?>" <?= ($edit['method'] ?? '') === $m ? 'selected' : '' ?>><?= e($mLabel) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Staff member (for salary)</label>
          <select name="staff_id"><option value="0">— Not salary / none —</option>
            <?php foreach ($staffList as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= (int)($edit['staff_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                <?= e($s['full_name']) ?> (<?= e($s['position']) ?><?= $s['salary'] ? ' · ' . e(money($s['salary'])) : '' ?>)<?= ($s['status'] ?? 'active') !== 'active' ? ' (inactive)' : '' ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Receipt / reference</label><input name="reference" value="<?= $v('reference') ?>"></div>
      </div>
      <div class="field"><label>Description *</label><input name="description" required value="<?= $v('description') ?>" placeholder="e.g. Clinic rent — Shrawan"></div>
      <div class="field"><label>Remarks</label><input name="remarks" value="<?= $v('remarks') ?>"></div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editId ? 'Save expense' : 'Record expense' ?></button>
        <?php if ($editId): ?><a class="btn btn-ghost" href="<?= e(url('modules/expenses/')) ?>">Cancel edit</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Category summary — <?= e(date('F Y', strtotime($monthStart))) ?></h2>
    <?php if (!$byCategory): ?><p class="muted">No expenses this month.</p>
    <?php else: ?><ul class="list-rows">
      <?php foreach ($byCategory as $c): ?><li><span><?= e($c['category']) ?></span><strong><?= e(money($c['total'])) ?></strong></li><?php endforeach; ?>
    </ul><?php endif; ?>
  </div>
</div>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field"><label>Month</label><input type="month" name="month" value="<?= e($month) ?>"></div>
    <div class="field"><label>Category</label>
      <select name="category"><option value="">All</option>
        <?php foreach ($categories as $c): ?><option <?= $catFilter === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$rows): ?><div class="empty-state"><h2>No expenses</h2><p>Nothing recorded for this month/filter.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Method</th><th>Amount</th><th>Recorded by</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= e(fmt_date($r['expense_date'])) ?></td>
        <td><?= e($r['category']) ?><?= $r['is_salary'] ? ' <span class="badge badge-info">Salary</span>' : '' ?></td>
        <td><?= e($r['description']) ?><?= $r['staff_name'] ? '<br><span class="muted small">' . e($r['staff_name']) . '</span>' : '' ?>
          <?= $r['reference'] ? '<br><span class="muted small">Ref: ' . e($r['reference']) . '</span>' : '' ?></td>
        <td><?= e(payment_method_label($r['method'])) ?></td>
        <td><?= e(money($r['amount'])) ?></td>
        <td><?= e($r['recorder'] ?: '—') ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="?edit=<?= (int)$r['id'] ?>&month=<?= e($month) ?>">Edit</a>
          <form method="post" data-confirm="Delete this expense record?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Delete</button>
          </form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
