<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('services.view');
$cid = clinic_id();
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? q_one('SELECT * FROM services WHERE id=? AND clinic_id=?', [$editId, $cid]) : null;
if ($editId && !$edit && $_SERVER['REQUEST_METHOD'] === 'GET') {
    flash('error', 'Service not found.');
    redirect('modules/services/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('services.manage')) { http_response_code(403); exit('Access denied: only admin can change services/prices.'); }
    $action = input('action');
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $svc = q_one('SELECT * FROM services WHERE id=? AND clinic_id=?', [$id, $cid]);
        if ($svc) {
            q('UPDATE services SET is_active = 1 - is_active WHERE id=? AND clinic_id=?', [$id, $cid]);
            log_activity('update', 'services', $id, 'Service ' . $svc['name'] . ' ' . ($svc['is_active'] ? 'deactivated' : 'activated'));
            flash('success', 'Service ' . ($svc['is_active'] ? 'deactivated' : 'activated') . '.');
        }
        redirect('modules/services/');
    }
    $id = (int)($_POST['id'] ?? 0);
    $name = input('name');
    $price = (float)($_POST['price'] ?? 0);
    $duration = (int)($_POST['default_duration_min'] ?? 30);
    $sessions = (int)($_POST['sessions_included'] ?? 1);
    if ($name === '') { $errors[] = 'Service name is required.'; }
    if ($price < 0) { $errors[] = 'Price cannot be negative.'; }
    if ($price > 9999999999.99) { $errors[] = 'Price is too large.'; }
    if ($duration < 1 || $duration > 600) { $errors[] = 'Duration must be 1–600 minutes.'; }
    if ($sessions < 1 || $sessions > 500) { $errors[] = 'Sessions included must be 1–500.'; }
    foreach ([['Service name', $name, 190], ['Category', input('category'), 120]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }
    if ($id && !q_one('SELECT id FROM services WHERE id=? AND clinic_id=?', [$id, $cid])) {
        $errors[] = 'Service was not found. Refresh and try again.';
    }
    if (!$errors) {
      try {
        $data = [$name, input('category') ?: null, input('description') ?: null, $price, $duration, $sessions, isset($_POST['is_active']) ? 1 : 0];
        if ($id) {
            q('UPDATE services SET name=?, category=?, description=?, price=?, default_duration_min=?, sessions_included=?, is_active=? WHERE id=? AND clinic_id=?',
                array_merge($data, [$id, $cid]));
            log_activity('update', 'services', $id, 'Service updated: ' . $name . ' @ ' . money($price));
            flash('success', 'Service updated. Old invoices keep their historical prices.');
        } else {
            q('INSERT INTO services (clinic_id, name, category, description, price, default_duration_min, sessions_included, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge([$cid], $data));
            $id = (int)db()->lastInsertId();
            log_activity('create', 'services', $id, 'Service created: ' . $name . ' @ ' . money($price));
            flash('success', 'Service added: ' . $name);
        }
        redirect('modules/services/');
      } catch (Throwable $ex) {
        $errors[] = 'Could not save service: ' . $ex->getMessage();
      }
    }
    $edit = array_merge($edit ?? [], $_POST);
    $edit['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $editId = $id;
}

$services = q_all('SELECT * FROM services WHERE clinic_id=? ORDER BY is_active DESC, category, name', [$cid]);
$v = function (string $key, string $default = '') use ($edit) { return e(is_scalar($edit[$key] ?? null) ? $edit[$key] : $default); };

$pageTitle = 'Services & Prices';
$pageSubtitle = can('services.manage')
    ? 'Admin sets prices here. Treatment prices start at NPR 0 until you configure them — nothing is invented.'
    : 'Current clinic services and prices (admin can change them)';
$activeNav = 'services';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if (can('services.manage')): ?>
<div class="card">
  <h2><?= $editId ? 'Edit service' : 'Add service / package' ?></h2>
  <form method="post" data-guard-submit>
    <?= csrf_field() ?>
    <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field"><label>Name *</label><input name="name" required value="<?= $v('name') ?>" placeholder="e.g. 10-Session Physiotherapy Package"></div>
      <div class="field"><label>Category</label><input name="category" value="<?= $v('category') ?>" placeholder="Consultation / Physiotherapy / Package"></div>
      <div class="field"><label>Price (NPR) *</label><input type="number" name="price" min="0" step="0.01" required value="<?= $v('price', '0') ?>"></div>
      <div class="field"><label>Default duration (min)</label><input type="number" name="default_duration_min" min="1" max="600" value="<?= $v('default_duration_min', '30') ?>"></div>
      <div class="field"><label>Sessions included</label><input type="number" name="sessions_included" min="1" max="500" value="<?= $v('sessions_included', '1') ?>">
        <div class="hint">Use 10 for a 10-session package. Sessions are tracked on the treatment plan, not re-billed.</div></div>
      <div class="field"><label>Description</label><input name="description" value="<?= $v('description') ?>"></div>
    </div>
    <label class="checkline mb"><input type="checkbox" name="is_active" value="1" <?= ($edit === null || !empty($edit['is_active'])) ? 'checked' : '' ?>> Active</label>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editId ? 'Save service' : 'Add service' ?></button>
      <?php if ($editId): ?><a class="btn btn-ghost" href="<?= e(url('modules/services/')) ?>">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <?php if (!$services): ?><div class="empty-state"><h2>No services</h2><p>Add consultation, treatments and packages.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Service</th><th>Category</th><th>Price</th><th>Duration</th><th>Sessions</th><th>Status</th><?php if (can('services.manage')): ?><th>Actions</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($services as $s): ?>
      <tr>
        <td><strong><?= e($s['name']) ?></strong><?php if ($s['description']): ?><br><span class="muted small"><?= e($s['description']) ?></span><?php endif; ?></td>
        <td><?= e($s['category'] ?: '—') ?></td>
        <td><?= (float)$s['price'] > 0 ? e(money($s['price'])) : '<span class="badge badge-warning">Price not set</span>' ?></td>
        <td><?= (int)$s['default_duration_min'] ?> min</td>
        <td><?= (int)$s['sessions_included'] ?></td>
        <td><?= status_badge($s['is_active'] ? 'active' : 'inactive') ?></td>
        <?php if (can('services.manage')): ?>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" href="?edit=<?= (int)$s['id'] ?>">Edit</a>
          <form method="post" data-confirm="<?= $s['is_active'] ? 'Deactivate this service? Old invoices are not affected.' : 'Activate this service?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $s['is_active'] ? 'Deactivate' : 'Activate' ?></button>
          </form>
        </div></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
