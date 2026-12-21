<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('users.manage');
$cid = clinic_id();
$me = current_user();
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? q_one('SELECT id, name, email, role, phone, is_active FROM users WHERE id=? AND clinic_id=?', [$editId, $cid]) : null;
if ($editId && !$edit && $_SERVER['REQUEST_METHOD'] === 'GET') {
    flash('error', 'User not found.');
    redirect('modules/users/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$me['id']) {
            flash('error', 'You cannot deactivate your own account.');
        } else {
            $target = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$id, $cid]);
            if ($target) {
                if ($target['role'] === 'admin' && $target['is_active']
                    && (int)q_val("SELECT COUNT(*) FROM users WHERE clinic_id=? AND role='admin' AND is_active=1", [$cid]) <= 1) {
                    flash('error', 'Cannot deactivate the last active admin.');
                } else {
                    q('UPDATE users SET is_active = 1 - is_active WHERE id=? AND clinic_id=?', [$id, $cid]);
                    log_activity('update', 'users', $id, 'User ' . $target['email'] . ' ' . ($target['is_active'] ? 'deactivated' : 'activated'));
                    flash('success', 'User ' . ($target['is_active'] ? 'deactivated' : 'activated') . '.');
                }
            }
        }
        redirect('modules/users/');
    }
    if ($action === 'reset_pin') {
        // Admin recovery for a forgotten PIN: clears it (never reveals it);
        // the user sets a new one at next password login / in My profile.
        $id = (int)($_POST['id'] ?? 0);
        $target = q_one('SELECT * FROM users WHERE id=? AND clinic_id=?', [$id, $cid]);
        if (!$target) {
            flash('error', 'User not found.');
        } elseif (!pin_columns_exist()) {
            flash('error', 'PIN features are not enabled yet. Apply database/migration-2026-12-21-pin.sql first.');
        } else {
            clear_user_pin($id, $cid, 'pin_reset');
            flash('success', 'PIN cleared for ' . $target['name'] . '. They will be prompted to set a new PIN at their next password login.');
        }
        redirect('modules/users/');
    }
    $id = (int)($_POST['id'] ?? 0);
    $name = input('name');
    $email = input('email');
    $role = input('role');
    $password = (string)($_POST['password'] ?? '');
    if ($name === '') { $errors[] = 'Name is required.'; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email.'; }
    if (!in_array($role, user_roles(), true)) { $errors[] = 'Invalid role.'; }
    if (!$id && strlen($password) < 8) { $errors[] = 'Password for a new user must be at least 8 characters.'; }
    if ($id && $password !== '' && strlen($password) < 8) { $errors[] = 'New password must be at least 8 characters (or leave blank to keep current).'; }
    $dupe = q_one('SELECT id FROM users WHERE clinic_id=? AND email=? AND id<>?', [$cid, $email, $id]);
    if ($dupe) { $errors[] = 'Another user already uses this email.'; }
    if ($id === (int)$me['id'] && $role !== 'admin') { $errors[] = 'You cannot remove your own admin role.'; }
    foreach ([['Name', $name, 190], ['Email', $email, 190], ['Phone', input('phone'), 60]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($id && !q_one('SELECT id FROM users WHERE id=? AND clinic_id=?', [$id, $cid])) {
        $errors[] = 'User was not found. Refresh and try again.';
    }

    if (!$errors) {
      try {
        if ($id) {
            if ($password !== '') {
                q('UPDATE users SET name=?, email=?, role=?, phone=?, password_hash=? WHERE id=? AND clinic_id=?',
                    [$name, $email, $role, input('phone') ?: null, password_hash($password, PASSWORD_DEFAULT), $id, $cid]);
                // A password reset is account recovery: also clear any PIN so
                // a possibly-shared PIN cannot keep signing in afterwards.
                if (pin_columns_exist()) {
                    q('UPDATE users SET pin_hash=NULL, pin_attempts=0, pin_locked_until=NULL WHERE id=? AND clinic_id=?', [$id, $cid]);
                }
                log_activity('update', 'users', $id, 'User updated + password reset (PIN cleared): ' . $email . ' (' . $role . ')');
            } else {
                q('UPDATE users SET name=?, email=?, role=?, phone=? WHERE id=? AND clinic_id=?',
                    [$name, $email, $role, input('phone') ?: null, $id, $cid]);
                log_activity('update', 'users', $id, 'User updated: ' . $email . ' (' . $role . ')');
            }
            flash('success', 'User updated: ' . $name);
        } else {
            q('INSERT INTO users (clinic_id, name, email, password_hash, role, phone) VALUES (?, ?, ?, ?, ?, ?)',
                [$cid, $name, $email, password_hash($password, PASSWORD_DEFAULT), $role, input('phone') ?: null]);
            $id = (int)db()->lastInsertId();
            log_activity('create', 'users', $id, 'User created: ' . $email . ' (' . $role . ')');
            flash('success', 'User created: ' . $name . ' (' . role_label($role) . '). Share the password securely and ask them to change it.');
        }
        redirect('modules/users/');
      } catch (Throwable $ex) {
        $errors[] = 'Could not save user: ' . $ex->getMessage();
      }
    }
    $edit = array_merge($edit ?? [], $_POST);
    $editId = $id;
}

$pinReady = pin_columns_exist();
$users = q_all('SELECT id, name, email, role, phone, is_active, last_login_at, created_at'
    . ($pinReady ? ', pin_hash, pin_locked_until' : '')
    . ' FROM users WHERE clinic_id=? ORDER BY role, name', [$cid]);
$v = function (string $key, string $default = '') use ($edit) { return e(is_scalar($edit[$key] ?? null) ? $edit[$key] : $default); };
$roleHelp = [
    'admin' => 'Full access: settings, reports, expenses, users, backup.',
    'doctor' => 'Own appointments/patients, physio assessments, treatment plans, sessions, documents. No financial reports.',
    'receptionist' => 'Patients, appointments, invoices, payments, attendance marking. No clinical notes, settings or financial reports.',
    'accountant' => 'Billing, payments, expenses, staff salary view, financial reports + CSV. No clinical notes, no invoice cancel/refund.',
    'staff' => 'Dashboard, appointments/queue view, attendance/leave, Equipment & Supplies stock, tasks. No clinical or financial data.',
];

$pageTitle = 'Users & Roles';
$pageSubtitle = 'Login accounts with server-side role permissions · Admin only';
$activeNav = 'users';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="grid-2">
  <div class="card">
    <h2><?= $editId ? 'Edit user' : 'Create user' ?></h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
      <div class="field"><label>Name *</label><input name="name" required value="<?= $v('name') ?>"></div>
      <div class="field"><label>Email (login) *</label><input type="email" name="email" required value="<?= $v('email') ?>"></div>
      <div class="field"><label>Phone</label><input name="phone" value="<?= $v('phone') ?>"></div>
      <div class="field"><label>Role *</label>
        <select name="role">
          <?php foreach ($roleHelp as $role => $help): ?>
            <option value="<?= $role ?>" <?= ($edit['role'] ?? 'receptionist') === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?> — <?= e($help) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="hint">For a doctor login, afterwards link it in Doctors → Edit → Linked login user.</div></div>
      <div class="field"><label><?= $editId ? 'New password (blank = keep current)' : 'Password (min 8 characters) *' ?></label>
        <input type="password" name="password" <?= $editId ? '' : 'required' ?> minlength="8" autocomplete="new-password"></div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editId ? 'Save user' : 'Create user' ?></button>
        <?php if ($editId): ?><a class="btn btn-ghost" href="<?= e(url('modules/users/')) ?>">Cancel edit</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Permission summary</h2>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Area</th><?php foreach (user_roles() as $r): ?><th><?= e(role_label($r)) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php
      // Rendered from the same matrix the server enforces (includes/permissions.php).
      $matrixRows = [
          ['Patients (basic)', 'patients.view'],
          ['Register / edit patients', 'patients.manage'],
          ['Clinical notes / medical history', 'patients.clinical'],
          ['Appointments (book/edit)', 'appointments.manage'],
          ['Physio assessment', 'physio.manage'],
          ['Treatment plans & sessions', 'treatments.manage'],
          ['Invoices & payments', 'billing.manage'],
          ['Cancel / refund invoice', 'billing.cancel'],
          ['Medical documents (upload)', 'documents.manage'],
          ['Equipment & Supplies stock', 'inventory.manage'],
          ['Patient queue (manage)', 'queue.manage'],
          ['Exercise library (manage)', 'exercises.manage'],
          ['Insights / BI', 'bi.view'],
          ['Tasks (create/assign)', 'tasks.manage'],
          ['Attendance (mark)', 'attendance.manage'],
          ['Leave approval', 'attendance.approve'],
          ['Expenses', 'expenses.manage'],
          ['Staff & salary view', 'staff.view'],
          ['Financial reports + CSV', 'reports.financial'],
          ['Settings, users, backup', 'settings.manage'],
      ];
      $matrix = permission_matrix();
      foreach ($matrixRows as [$label, $perm]): ?>
        <tr><td><?= e($label) ?></td>
          <?php foreach (user_roles() as $r): ?>
            <td><?= in_array($r, $matrix[$perm] ?? [], true) ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-muted">No</span>' ?></td>
          <?php endforeach; ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <p class="muted small">Doctors additionally see only patients/appointments assigned to them. All checks run on the server for every action.</p>
  </div>
</div>

<div class="card">
  <div class="table-wrap"><table class="data">
    <thead><tr><th>User</th><th>Role</th><th>Phone</th><th>Last login</th><th>PIN</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr><td><strong><?= e($u['name']) ?></strong><?= (int)$u['id'] === (int)$me['id'] ? ' <span class="badge badge-info">You</span>' : '' ?><br>
          <span class="muted small"><?= e($u['email']) ?></span></td>
        <td><?= e(role_label($u['role'])) ?></td>
        <td><?= e($u['phone'] ?: '—') ?></td>
        <td class="nowrap"><?= $u['last_login_at'] ? e(date('d M Y h:i A', strtotime($u['last_login_at']))) : 'Never' ?></td>
        <td><?php if (!$pinReady): ?><span class="badge badge-muted">Not enabled</span>
            <?php elseif (!empty($u['pin_hash'])): ?><span class="badge badge-success">PIN set</span><?php
                if (!empty($u['pin_locked_until']) && strtotime($u['pin_locked_until']) > time()): ?>
                <span class="badge badge-warning">Locked</span><?php endif; ?>
            <?php else: ?><span class="badge badge-muted">No PIN</span><?php endif; ?></td>
        <td><?= status_badge($u['is_active'] ? 'active' : 'inactive') ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="?edit=<?= (int)$u['id'] ?>">Edit</a>
          <?php if ($pinReady && !empty($u['pin_hash'])): ?>
          <form method="post" data-confirm="Clear this user's PIN? They will set a new one at their next password login.">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset_pin"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Reset PIN</button>
          </form>
          <?php endif; ?>
          <?php if ((int)$u['id'] !== (int)$me['id']): ?>
          <form method="post" data-confirm="<?= $u['is_active'] ? 'Deactivate this login? They will not be able to sign in.' : 'Activate this login?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
          </form>
          <?php endif; ?>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
