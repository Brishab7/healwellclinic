<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('staff.view');
$cid = clinic_id();
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? q_one('SELECT * FROM staff WHERE id=? AND clinic_id=?', [$editId, $cid]) : null;
if ($editId && !$edit && $_SERVER['REQUEST_METHOD'] === 'GET') {
    flash('error', 'Staff record not found.');
    redirect('modules/staff/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('staff.manage')) { http_response_code(403); exit('Access denied.'); }
    $id = (int)($_POST['id'] ?? 0);
    $name = input('full_name');
    $position = input('position');
    if ($name === '') { $errors[] = 'Staff name is required.'; }
    if ($position === '') { $errors[] = 'Position is required.'; }
    $email = input('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email or leave blank.'; }
    $joining = input('joining_date');
    if ($joining !== '' && !valid_date($joining)) { $errors[] = 'Joining date is invalid.'; }
    $salaryRaw = $_POST['salary'] ?? '';
    $salary = $salaryRaw === '' || !is_scalar($salaryRaw) ? null : (float)$salaryRaw;
    if ($salary !== null && $salary < 0) { $errors[] = 'Salary cannot be negative.'; }
    if ($salary !== null && $salary > 9999999999.99) { $errors[] = 'Salary is too large.'; }
    $status = input('status', 'active');
    if (!in_array($status, ['active', 'inactive'], true)) { $errors[] = 'Invalid status.'; }
    foreach ([['Staff name', $name, 190], ['Position', $position, 120], ['Department', input('department'), 120],
              ['Phone', input('phone'), 60], ['Email', $email, 190]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($id && !q_one('SELECT id FROM staff WHERE id=? AND clinic_id=?', [$id, $cid])) {
        $errors[] = 'Staff record was not found. Refresh and try again.';
    }
    if (!$errors) {
      try {
        $data = [$name, $position, input('department') ?: null, input('phone') ?: null, $email ?: null,
            $joining ?: null, $salary, $status];
        if ($id) {
            q('UPDATE staff SET full_name=?, position=?, department=?, phone=?, email=?, joining_date=?, salary=?, status=? WHERE id=? AND clinic_id=?',
                array_merge($data, [$id, $cid]));
            log_activity('update', 'staff', $id, 'Staff updated: ' . $name);
            flash('success', 'Staff updated: ' . $name);
        } else {
            q('INSERT INTO staff (clinic_id, full_name, position, department, phone, email, joining_date, salary, status)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge([$cid], $data));
            $id = (int)db()->lastInsertId();
            log_activity('create', 'staff', $id, 'Staff added: ' . $name . ' (' . $position . ')');
            flash('success', 'Staff added: ' . $name);
        }
        redirect('modules/staff/');
      } catch (Throwable $ex) {
        $errors[] = 'Could not save staff record: ' . $ex->getMessage();
      }
    }
    $edit = array_merge($edit ?? [], $_POST);
    $editId = $id;
}

$staff = q_all(
    "SELECT s.*,
       (SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE e.staff_id=s.id AND e.is_salary=1
          AND e.expense_date BETWEEN DATE_FORMAT(CURDATE(),'%Y-%m-01') AND LAST_DAY(CURDATE())) AS salary_paid_month
     FROM staff s WHERE s.clinic_id=? ORDER BY s.status='active' DESC, s.full_name",
    [$cid]
);
$v = function (string $key, string $default = '') use ($edit) { return e(is_scalar($edit[$key] ?? null) ? $edit[$key] : $default); };

$pageTitle = 'Staff';
$pageSubtitle = 'Employee records and salary — visible to admin only. Pay salary from Expenses → Staff Salary.';
$activeNav = 'staff';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="card">
  <h2><?= $editId ? 'Edit staff member' : 'Add staff member' ?></h2>
  <form method="post" data-guard-submit>
    <?= csrf_field() ?>
    <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field"><label>Full name *</label><input name="full_name" required value="<?= $v('full_name') ?>"></div>
      <div class="field"><label>Position *</label><input name="position" required value="<?= $v('position') ?>" placeholder="Receptionist, Assistant, Cleaner…"></div>
      <div class="field"><label>Department</label><input name="department" value="<?= $v('department') ?>"></div>
      <div class="field"><label>Phone</label><input name="phone" value="<?= $v('phone') ?>"></div>
      <div class="field"><label>Email</label><input type="email" name="email" value="<?= $v('email') ?>"></div>
      <div class="field"><label>Joining date</label><input type="date" name="joining_date" value="<?= $v('joining_date') ?>"></div>
      <div class="field"><label>Monthly salary (NPR)</label><input type="number" name="salary" min="0" step="0.01" value="<?= $v('salary') ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <option value="active" <?= ($edit['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="inactive" <?= ($edit['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select></div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editId ? 'Save staff' : 'Add staff' ?></button>
      <?php if ($editId): ?><a class="btn btn-ghost" href="<?= e(url('modules/staff/')) ?>">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="card">
  <?php if (!$staff): ?><div class="empty-state"><h2>No staff records</h2><p>Add receptionist, assistants and other employees.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Name</th><th>Position</th><th>Contact</th><th>Joined</th><th>Salary</th><th>Paid this month</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr><td><strong><?= e($s['full_name']) ?></strong><br><span class="muted small">STF-<?= str_pad((string)$s['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
        <td><?= e($s['position']) ?><?= $s['department'] ? '<br><span class="muted small">' . e($s['department']) . '</span>' : '' ?></td>
        <td><?= e($s['phone'] ?: '—') ?><br><span class="muted small"><?= e($s['email'] ?: '') ?></span></td>
        <td class="nowrap"><?= e(fmt_date($s['joining_date'])) ?></td>
        <td><?= $s['salary'] !== null ? e(money($s['salary'])) : '—' ?></td>
        <td><?= e(money($s['salary_paid_month'])) ?></td>
        <td><?= status_badge($s['status']) ?></td>
        <td><a class="btn btn-sm btn-ghost" href="?edit=<?= (int)$s['id'] ?>">Edit</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
