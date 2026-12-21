<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('activity.view');
$cid = clinic_id();
$moduleFilter = input('module');
$q = input('q');
$where = ['clinic_id = ?'];
$params = [$cid];
if ($moduleFilter !== '') { $where[] = 'module = ?'; $params[] = $moduleFilter; }
if ($q !== '') {
    $where[] = '(summary LIKE ? OR username LIKE ? OR action LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(30);
$total = (int)q_val("SELECT COUNT(*) FROM activity_logs WHERE $whereSql", $params);
$rows = q_all("SELECT * FROM activity_logs WHERE $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset", $params);
$modules = q_all('SELECT DISTINCT module FROM activity_logs WHERE clinic_id=? ORDER BY module', [$cid]);
$loginHistory = db_table_exists('login_history')
    ? q_all('SELECT * FROM login_history WHERE clinic_id = ? ORDER BY id DESC LIMIT 30', [$cid])
    : [];

$pageTitle = 'Activity Log';
$pageSubtitle = 'Audit trail: logins, record changes, payments and backups · Admin only · Cannot be edited';
$activeNav = 'activity';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <form method="get" class="toolbar">
    <div class="field" style="flex:1;min-width:200px"><label>Search summary / user / action</label>
      <input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label>Module</label>
      <select name="module"><option value="">All modules</option>
        <?php foreach ($modules as $m): ?>
          <option value="<?= e($m['module']) ?>" <?= $moduleFilter === $m['module'] ? 'selected' : '' ?>><?= e(ucfirst($m['module'])) ?></option>
        <?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$rows): ?><div class="empty-state"><h2>No activity</h2><p>Nothing matches this filter.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date/time</th><th>User</th><th>Action</th><th>Module</th><th>Summary</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= e(date('d M Y h:i A', strtotime($r['created_at']))) ?></td>
        <td><?= e($r['username'] ?: 'system') ?></td>
        <td><span class="badge badge-muted"><?= e($r['action']) ?></span></td>
        <td><?= e(ucfirst($r['module'])) ?><?= $r['record_id'] ? ' #' . e($r['record_id']) : '' ?></td>
        <td><?= e($r['summary']) ?></td>
        <td class="muted small"><?= e($r['ip_address'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['q' => $q, 'module' => $moduleFilter]) ?>
  <?php endif; ?>
</div>
<?php if ($loginHistory): ?>
<div class="card">
  <h2>Recent login history</h2>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Date/time</th><th>Email</th><th>Event</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($loginHistory as $lh): ?>
      <tr><td class="nowrap"><?= e(date('d M Y h:i A', strtotime($lh['created_at']))) ?></td>
        <td><?= e($lh['email']) ?></td>
        <td><span class="badge badge-<?= $lh['event'] === 'success' ? 'success' : ($lh['event'] === 'failed' || $lh['event'] === 'blocked' ? 'danger' : 'muted') ?>"><?= e(ucfirst($lh['event'])) ?></span></td>
        <td class="muted small"><?= e($lh['ip_address'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <p class="muted small mt">Successful, failed, blocked and logout events. Passwords are never recorded.</p>
</div>
<?php endif; ?>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
