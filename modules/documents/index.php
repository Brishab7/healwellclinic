<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('documents.view');
$cid = clinic_id();
$user = current_user();
$categories = ['xray' => 'X-Ray', 'mri' => 'MRI', 'ct' => 'CT Scan', 'report' => 'Report',
    'prescription' => 'Prescription', 'referral' => 'Referral', 'photo' => 'Patient Photo', 'other' => 'Other'];
$errors = [];
$filterPatient = (int)($_GET['patient_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!can('documents.manage')) { http_response_code(403); exit('Access denied.'); }
    $action = input('action');
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $doc = q_one('SELECT * FROM documents WHERE id=? AND clinic_id=?', [$id, $cid]);
        if ($doc) {
            if ($user['role'] === 'doctor') { patient_or_403((int)$doc['patient_id']); }
            q('DELETE FROM documents WHERE id=? AND clinic_id=?', [$id, $cid]);
            @unlink(APP_ROOT . '/uploads/documents/' . basename($doc['stored_name']));
            log_activity('delete', 'documents', $id, 'Document deleted: ' . $doc['title']);
            flash('success', 'Document deleted.');
        }
        $returnPatient = (int)($_POST['return_patient'] ?? $filterPatient);
        redirect('modules/documents/' . ($returnPatient ? '?patient_id=' . $returnPatient : ''));
    }
    // Upload
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $category = input('category', 'other');
    $title = input('title');
    if ($patientId <= 0) { $errors[] = 'Select the patient.'; }
    if (!isset($categories[$category])) { $errors[] = 'Invalid category.'; }
    if ($title === '') { $errors[] = 'Document title is required.'; }
    if (($lenErr = too_long('Document title', $title, 190))) { $errors[] = $lenErr; }
    if (empty($_FILES['document']['name'])) { $errors[] = 'Choose a file to upload (JPG, PNG, WebP or PDF).'; }
    if (!$errors) {
        $stored = null;
        try {
            patient_or_403($patientId); // doctor: assigned patients only
            [$stored, $mime, $size, $original] = store_upload($_FILES['document'], 'documents', document_mimes());
            q('INSERT INTO documents (clinic_id, patient_id, category, title, description, stored_name, original_name, mime_type, file_size, uploaded_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $patientId, $category, $title, input('description') ?: null, $stored, $original, $mime, $size, $user['id']]);
            $docId = (int)db()->lastInsertId();
            log_activity('upload', 'documents', $docId, 'Document uploaded: ' . $title . ' (' . $categories[$category] . ', ' . number_format($size / 1024) . ' KB)');
            flash('success', 'Document uploaded: ' . $title);
            redirect('modules/documents/?patient_id=' . $patientId);
        } catch (Throwable $ex) {
            if ($stored) { // do not leave an orphan file when the insert fails
                @unlink(APP_ROOT . '/uploads/documents/' . basename($stored));
            }
            $errors[] = $ex->getMessage();
        }
    }
    $filterPatient = $patientId ?: $filterPatient;
}

$patients = $user['role'] === 'doctor'
    ? q_all(
        "SELECT DISTINCT p.id, p.full_name, p.patient_code, p.is_archived FROM patients p
         WHERE p.clinic_id=? AND (p.is_archived=0 OR p.id=?) AND (
           EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=p.id AND a.doctor_id=?)
           OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=p.id AND t.doctor_id=?))
         ORDER BY p.full_name LIMIT 1000",
        [$cid, $filterPatient, my_doctor_id() ?? 0, my_doctor_id() ?? 0]
    )
    : q_all(
        'SELECT id, full_name, patient_code, is_archived FROM patients
         WHERE clinic_id=? AND (is_archived=0 OR id=?) ORDER BY full_name LIMIT 1000',
        [$cid, $filterPatient]
    );
$where = ['d.clinic_id = ?'];
$params = [$cid];
if ($user['role'] === 'doctor') {
    $where[] = '(EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id=d.patient_id AND a.doctor_id=?) OR EXISTS (SELECT 1 FROM treatment_plans t WHERE t.patient_id=d.patient_id AND t.doctor_id=?))';
    $params[] = my_doctor_id() ?? 0;
    $params[] = my_doctor_id() ?? 0;
}
if ($filterPatient > 0) { $where[] = 'd.patient_id = ?'; $params[] = $filterPatient; }
$catFilter = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
if (isset($categories[$catFilter])) { $where[] = 'd.category = ?'; $params[] = $catFilter; }
$whereSql = implode(' AND ', $where);
[$page, $perPage, $offset] = page_params(25);
$total = (int)q_val("SELECT COUNT(*) FROM documents d WHERE $whereSql", $params);
$docs = q_all(
    "SELECT d.*, p.full_name AS patient_name, p.patient_code, u.name AS uploader
     FROM documents d JOIN patients p ON p.id=d.patient_id LEFT JOIN users u ON u.id=d.uploaded_by
     WHERE $whereSql ORDER BY d.id DESC LIMIT $perPage OFFSET $offset",
    $params
);
$totalSize = (int)q_val('SELECT COALESCE(SUM(file_size),0) FROM documents WHERE clinic_id=?', [$cid]);

$pageTitle = 'Medical Documents';
$pageSubtitle = 'X-ray, MRI, CT and other reports — stored privately, downloaded only after login · Total stored: '
    . number_format($totalSize / 1048576, 2) . ' MB';
$activeNav = 'documents';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="card">
  <h2>Upload document</h2>
  <form method="post" enctype="multipart/form-data" data-guard-submit>
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label>Patient *</label>
        <select name="patient_id" required><option value="0">Select patient…</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $filterPatient === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)</option>
          <?php endforeach; ?></select></div>
      <div class="field"><label>Category *</label>
        <select name="category">
          <?php foreach ($categories as $k => $label): ?><option value="<?= $k ?>" <?= input('category') === $k && $_SERVER['REQUEST_METHOD'] === 'POST' ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Title *</label><input name="title" required placeholder="e.g. Lumbar spine X-ray AP/Lat" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? input('title') : '') ?>"></div>
      <div class="field"><label>File (JPG/PNG/WebP/PDF, max 5 MB) *</label>
        <input type="file" name="document" required accept="image/jpeg,image/png,image/webp,application/pdf" class="compress-image">
        <div class="hint">Photos are compressed toward ~300 KB in your browser. PDFs are never compressed, so report quality stays readable.</div></div>
      <div class="field"><label>Description</label><input name="description" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? input('description') : '') ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Upload securely</button>
  </form>
</div>

<div class="card">
  <form method="get" class="toolbar">
    <div class="field"><label>Patient</label>
      <select name="patient_id"><option value="0">All patients</option>
        <?php foreach ($patients as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $filterPatient === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?></option>
        <?php endforeach; ?></select></div>
    <div class="field"><label>Category</label>
      <select name="category"><option value="">All</option>
        <?php foreach ($categories as $k => $label): ?><option value="<?= $k ?>" <?= $catFilter === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-primary" type="submit">Filter</button>
  </form>
  <?php if (!$docs): ?><div class="empty-state"><h2>No documents</h2><p>Upload the first X-ray or report above.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data">
    <thead><tr><th>Title</th><th>Patient</th><th>Category</th><th>Size</th><th>Uploaded</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d): ?>
      <tr>
        <td><strong><?= e($d['title']) ?></strong><br><span class="muted small"><?= e($d['original_name']) ?></span>
          <?php if ($d['description']): ?><br><span class="muted small"><?= e($d['description']) ?></span><?php endif; ?></td>
        <td><a href="<?= e(url('modules/patients/view.php?id=' . $d['patient_id'] . '&tab=documents')) ?>"><?= e($d['patient_name']) ?></a><br>
          <span class="muted small"><?= e($d['patient_code']) ?></span></td>
        <td><?= e($categories[$d['category']] ?? $d['category']) ?></td>
        <td><?= number_format($d['file_size'] / 1024) ?> KB</td>
        <td class="nowrap"><?= e(fmt_date($d['created_at'])) ?><br><span class="muted small"><?= e($d['uploader'] ?: '—') ?></span></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-ghost" target="_blank" href="<?= e(url('modules/documents/download.php?id=' . $d['id'] . '&inline=1')) ?>">Preview</a>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/documents/download.php?id=' . $d['id'])) ?>">Download</a>
          <form method="post" data-confirm="Delete this document permanently?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
            <input type="hidden" name="return_patient" value="<?= (int)$filterPatient ?>">
            <button class="btn btn-sm btn-ghost" type="submit">Delete</button>
          </form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_html($total, $perPage, $page, ['patient_id' => $filterPatient, 'category' => $catFilter]) ?>
  <?php endif; ?>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
