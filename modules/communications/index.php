<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('communications.view');

$cid = clinic_id();
$user = current_user();
$errors = [];
$pageTitle = 'Communication Log';
$pageSubtitle = 'Record of patient calls/messages/visits · Logging only — no SMS/WhatsApp is sent by this system';
$activeNav = 'communications';

if (!db_table_exists('communication_logs')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Communication log table is not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21-advanced.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}

$channels = ['phone' => 'Phone call', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp',
    'email' => 'Email', 'in_person' => 'In person', 'other' => 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('communications.manage')) { http_response_code(403); exit('Access denied.'); }
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $channel = input('channel', 'phone');
    $direction = input('direction', 'outgoing');
    $subject = input('subject');
    if (!isset($channels[$channel])) { $errors[] = 'Invalid channel.'; }
    if (!in_array($direction, ['outgoing', 'incoming', 'internal'], true)) { $errors[] = 'Invalid direction.'; }
    if ($subject === '') { $errors[] = 'Subject is required.'; }
    if (($lenErr = too_long('Subject', $subject, 190))) { $errors[] = $lenErr; }
    if ($patientId > 0) {
        if ($user['role'] === 'doctor') {
            patient_or_403($patientId); // doctor: assigned patients only
        } elseif (!q_one('SELECT id FROM patients WHERE id = ? AND clinic_id = ?', [$patientId, $cid])) {
            $errors[] = 'Selected patient was not found.';
        }
    }
    if (!$errors) {
        q('INSERT INTO communication_logs (clinic_id, patient_id, channel, direction, subject, message, status, created_by)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$cid, $patientId ?: null, $channel, $direction, $subject,
             input('message') ?: null, 'logged', $user['id']]);
        log_activity('create', 'communications', (int)db()->lastInsertId(),
            'Communication logged (' . $channels[$channel] . '): ' . $subject);
        flash('success', 'Communication logged. (Record only — nothing was sent by the system.)');
        redirect('modules/communications/' . ($patientId ? '?patient_id=' . $patientId : ''));
    }
}

$filterPatient = (int)($_GET['patient_id'] ?? 0);
$q = input('q');
$where = ['c.clinic_id = ?'];
$params = [$cid];
if ($user['role'] === 'doctor') {
    $where[] = '(c.patient_id IS NULL OR EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = c.patient_id AND a.doctor_id = ?)
                 OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id = c.patient_id AND t.doctor_id = ?))';
    $params[] = my_doctor_id() ?? 0;
    $params[] = my_doctor_id() ?? 0;
}
if ($filterPatient > 0) {
    $where[] = 'c.patient_id = ?';
    $params[] = $filterPatient;
}
if ($q !== '') {
    $where[] = '(c.subject LIKE ? OR c.message LIKE ? OR p.full_name LIKE ? OR p.phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(25);
$total = (int)q_val("SELECT COUNT(*) FROM communication_logs c LEFT JOIN patients p ON p.id = c.patient_id WHERE $whereSql", $params);
$rows = q_all(
    "SELECT c.*, p.full_name AS patient_name, p.patient_code, u.name AS author
     FROM communication_logs c
     LEFT JOIN patients p ON p.id = c.patient_id
     LEFT JOIN users u ON u.id = c.created_by
     WHERE $whereSql ORDER BY c.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$patients = $user['role'] === 'doctor'
    ? q_all("SELECT DISTINCT p.id, p.full_name, p.patient_code FROM patients p
             WHERE p.clinic_id = ? AND p.is_archived = 0 AND (
               EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = p.id AND a.doctor_id = ?)
               OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id = p.id AND t.doctor_id = ?))
             ORDER BY p.full_name LIMIT 1000", [$cid, my_doctor_id() ?? 0, my_doctor_id() ?? 0])
    : q_all('SELECT id, full_name, patient_code FROM patients WHERE clinic_id = ? AND is_archived = 0 ORDER BY full_name LIMIT 1000', [$cid]);

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-2">
  <div class="card">
    <h2>Log</h2>
    <form method="get" class="toolbar">
      <div class="field" style="flex:1;min-width:180px"><label>Search</label>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Subject, patient, phone…"></div>
      <button class="btn btn-primary" type="submit">Search</button>
      <?php if ($q !== '' || $filterPatient): ?><a class="btn btn-ghost" href="<?= e(url('modules/communications/')) ?>">Clear</a><?php endif; ?>
    </form>
    <?php if (!$rows): ?>
      <div class="empty-state"><h2>No communications logged</h2>
        <p>Log reminder calls, follow-up messages and patient replies here so the whole team can see them.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>When</th><th>Patient</th><th>Channel</th><th>Subject / message</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap"><?= e(date('d M Y h:i A', strtotime($r['created_at']))) ?></td>
          <td><?php if ($r['patient_id']): ?>
                <a href="<?= e(url('modules/patients/view.php?id=' . $r['patient_id'])) ?>"><?= e($r['patient_name']) ?></a><br>
                <span class="muted small"><?= e($r['patient_code']) ?></span>
              <?php else: ?><span class="muted">General</span><?php endif; ?></td>
          <td><?= e($channels[$r['channel']] ?? $r['channel']) ?><br>
            <span class="muted small"><?= e(ucfirst($r['direction'])) ?></span></td>
          <td><strong><?= e($r['subject']) ?></strong>
            <?php if ($r['message']): ?><br><span class="muted small"><?= nl2br(e($r['message'])) ?></span><?php endif; ?></td>
          <td><?= e($r['author'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?= pagination_html($total, $perPage, $page, ['q' => $q, 'patient_id' => $filterPatient]) ?>
    <?php endif; ?>
  </div>

  <?php if (can('communications.manage')): ?>
  <div class="card">
    <h2>Log a communication</h2>
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <div class="field"><label>Patient (optional)</label>
        <select name="patient_id"><option value="0">— General / no patient —</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $filterPatient === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)</option>
          <?php endforeach; ?></select></div>
      <div class="form-grid">
        <div class="field"><label>Channel</label>
          <select name="channel">
            <?php foreach ($channels as $k => $label): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>Direction</label>
          <select name="direction">
            <option value="outgoing">Outgoing (we contacted them)</option>
            <option value="incoming">Incoming (they contacted us)</option>
            <option value="internal">Internal note</option>
          </select></div>
      </div>
      <div class="field"><label>Subject *</label><input name="subject" required maxlength="190"
        placeholder="e.g. Appointment reminder for tomorrow 10 AM"></div>
      <div class="field"><label>Details</label><textarea name="message" rows="4"
        placeholder="What was said / agreed. Do not paste passwords or full clinical notes."></textarea></div>
      <button class="btn btn-primary" type="submit">Save log entry</button>
      <p class="muted small mt">This is a record only. Sending SMS/WhatsApp needs an official
      provider account and patient consent — it is not faked here.</p>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
