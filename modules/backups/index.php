<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('backup.manage');
$cid = clinic_id();

// Authenticated SQL export download (structure + data). Never written to a public folder.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'download') {
    verify_csrf();
    $tables = q_all('SHOW TABLES');
    $sql = "-- HEALWELL Clinic Management backup\n-- Generated " . date('Y-m-d H:i:s')
        . " by " . current_user()['name'] . "\n-- Restore: import this file into an empty MySQL database (phpMyAdmin > Import),\n"
        . "-- then point config/config.php at that database. Test restores before you need them.\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($tables as $row) {
        $table = array_values($row)[0];
        $create = q_one('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`');
        if (!$create) { continue; }
        $createSql = $create['Create Table'] ?? (array_values($create)[1] ?? '');
        $sql .= "DROP TABLE IF EXISTS `$table`;\n" . $createSql . ";\n\n";
        $rows = q_all('SELECT * FROM `' . str_replace('`', '', $table) . '`');
        foreach ($rows as $r) {
            $cols = array_map(function ($c) { return '`' . $c . '`'; }, array_keys($r));
            $vals = array_map(function ($v) {
                return $v === null ? 'NULL' : db()->quote((string)$v);
            }, array_values($r));
            $sql .= "INSERT INTO `$table` (" . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
        }
        $sql .= "\n";
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    $fileName = 'healwell-backup-' . date('Ymd-His') . '.sql';
    // Append this backup's own history row to the dump, so a restore contains it too.
    // Iterate twice so the recorded file_size equals the final byte length.
    $historySql = '';
    for ($i = 0; $i < 3; $i++) {
        $historySql = 'INSERT INTO `backups` (`clinic_id`,`file_name`,`file_size`,`created_by`,`created_at`) VALUES ('
            . $cid . ',' . db()->quote($fileName) . ',' . (strlen($sql) + strlen($historySql)) . ','
            . (int)current_user()['id'] . ',' . db()->quote(date('Y-m-d H:i:s')) . ");\n";
    }
    $sql .= $historySql;
    q('INSERT INTO backups (clinic_id, file_name, file_size, created_by) VALUES (?, ?, ?, ?)',
        [$cid, $fileName, strlen($sql), current_user()['id']]);
    log_activity('backup', 'backups', null, 'Database backup downloaded: ' . $fileName . ' (' . number_format(strlen($sql) / 1024) . ' KB)');
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen($sql));
    header('Cache-Control: private, no-store');
    echo $sql;
    exit;
}

$history = q_all(
    "SELECT b.*, u.name AS creator FROM backups b LEFT JOIN users u ON u.id=b.created_by
     WHERE b.clinic_id=? ORDER BY b.id DESC LIMIT 30",
    [$cid]
);
$dbName = app_config()['db_name'] ?? '';
$sizeRow = q_one(
    'SELECT COALESCE(SUM(data_length + index_length),0) AS bytes, COUNT(*) AS tables_count
     FROM information_schema.TABLES WHERE table_schema = ?',
    [$dbName]
);

$pageTitle = 'Backup & Recovery';
$pageSubtitle = 'Download a full database backup · Admin only · Store it somewhere safe, outside this server';
$activeNav = 'backup';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Database</div><div class="stat-value" style="font-size:19px"><?= e($dbName) ?></div>
    <div class="stat-sub"><?= (int)($sizeRow['tables_count'] ?? 0) ?> tables</div></div>
  <div class="stat-card blue"><div class="stat-label">Database size</div>
    <div class="stat-value" style="font-size:19px"><?= number_format(((int)($sizeRow['bytes'] ?? 0)) / 1048576, 2) ?> MB</div>
    <div class="stat-sub">Documents/photos are files — back up the uploads folder separately</div></div>
  <div class="stat-card green"><div class="stat-label">Last backup</div>
    <div class="stat-value" style="font-size:19px"><?= $history ? e(date('d M Y', strtotime($history[0]['created_at']))) : 'Never' ?></div>
    <div class="stat-sub"><?= $history ? e($history[0]['file_name']) : 'Take your first backup now' ?></div></div>
</div>

<div class="card">
  <h2>Download database backup (.sql)</h2>
  <p>The backup contains <strong>all patient, appointment, treatment and financial records</strong>. Treat the file as confidential:
     keep it on an encrypted drive or private cloud folder, never email it unprotected, and test restoring it
     (phpMyAdmin → create empty database → Import) so you know it works before an emergency.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="download">
    <button class="btn btn-primary" type="submit">Download backup now</button>
  </form>
  <div class="alert alert-warning mt">
    <strong>Free hosting warning:</strong> InfinityFree can suspend accounts and does not guarantee backups or cron jobs.
    Use it for demo/fictional data only. Real patient data needs paid hosting with HTTPS, automated backups and a restore plan —
    and download a manual backup here at least weekly until then.
  </div>
  <h3>Restore procedure</h3>
  <ol>
    <li>Create a new empty MySQL database (XAMPP phpMyAdmin or hosting control panel).</li>
    <li>Import the downloaded <code>.sql</code> file into it.</li>
    <li>Copy the whole software folder, restore the <code>uploads/</code> folder from your file backup.</li>
    <li>Update <code>config/config.php</code> with the new database name/user/password.</li>
    <li>Log in and verify patient counts, today's appointments and outstanding balance.</li>
  </ol>
</div>

<div class="card">
  <h2>Backup history</h2>
  <?php if (!$history): ?><p class="muted">No backups downloaded yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>File</th><th>Size</th><th>Downloaded by</th><th>Date/time</th></tr></thead>
    <tbody>
    <?php foreach ($history as $b): ?>
      <tr><td><?= e($b['file_name']) ?></td><td><?= number_format($b['file_size'] / 1024) ?> KB</td>
        <td><?= e($b['creator'] ?: '—') ?></td>
        <td class="nowrap"><?= e(date('d M Y h:i A', strtotime($b['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
