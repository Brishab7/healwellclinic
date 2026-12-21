<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.view');

$cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$patient = patient_or_403($id);
$tab = input('tab', 'overview');
$tabs = ['overview' => 'Overview', 'timeline' => 'Timeline'];
if (can('patients.clinical')) { $tabs['medical'] = 'Medical History'; }
$tabs['appointments'] = 'Appointments';
if (can('treatments.view')) { $tabs['treatments'] = 'Treatment Plans'; $tabs['sessions'] = 'Therapy Sessions'; }
if (can('documents.view')) { $tabs['documents'] = 'Documents'; }
if (can('billing.view')) { $tabs['billing'] = 'Billing & Payments'; }
if (can('activity.view')) { $tabs['activity'] = 'Activity'; }
if (!isset($tabs[$tab])) { $tab = 'overview'; }

$due = can('billing.view')
    ? (float)q_val("SELECT COALESCE(SUM(total-paid_amount),0) FROM invoices WHERE clinic_id=? AND patient_id=? AND status IN ('unpaid','partially_paid')", [$cid, $id])
    : null;
$age = age_from_dob($patient['dob']);

$pageTitle = $patient['full_name'];
$pageSubtitle = $patient['patient_code'] . ' · Registered ' . fmt_date($patient['registered_on']) . ($patient['is_archived'] ? ' · ARCHIVED' : '');
$activeNav = 'patients';
$pageActions = '<a class="btn btn-ghost" href="' . e(url('modules/appointments/form.php?patient_id=' . $id)) . '">+ Appointment</a>'
    . (can('billing.manage') ? '<a class="btn btn-ghost" href="' . e(url('modules/billing/form.php?patient_id=' . $id)) . '">+ Invoice</a>' : '')
    . (can('treatments.manage') ? '<a class="btn btn-ghost" href="' . e(url('modules/treatments/form.php?patient_id=' . $id)) . '">+ Treatment plan</a>' : '')
    . (can('patients.manage') ? '<a class="btn btn-primary" href="' . e(url('modules/patients/form.php?id=' . $id)) . '">Edit</a>' : '')
    . (can('patients.manage') ? '<a class="btn btn-ghost" target="_blank" href="' . e(url('modules/patients/card.php?id=' . $id)) . '">💳 Membership Card</a>' : '')
    . '<a class="btn btn-ghost" target="_blank" href="' . e(url('modules/patients/print.php?id=' . $id . '&type=consent')) . '">Consent form</a>'
    . (can('patients.clinical') ? '<a class="btn btn-ghost" target="_blank" href="' . e(url('modules/patients/print.php?id=' . $id . '&type=discharge')) . '">Discharge summary</a>' : '')
    . '<button class="btn btn-ghost no-print" type="button" data-print>Print profile</button>';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
  <div class="profile-head">
    <?php if (!empty($patient['photo'])): ?>
      <img class="profile-photo" src="<?= e(url('modules/patients/photo.php?id=' . $id)) ?>" alt="Photo of <?= e($patient['full_name']) ?>">
    <?php else: ?>
      <div class="profile-photo-fallback"><?= e(mb_strtoupper(mb_substr($patient['full_name'], 0, 1))) ?></div>
    <?php endif; ?>
    <div style="flex:1;min-width:240px">
      <h2 style="margin-bottom:2px"><?= e($patient['full_name']) ?></h2>
      <div class="muted"><?= e($patient['patient_code']) ?> · <?= $age !== null ? $age . ' years' : 'Age unknown' ?> · <?= e(ucfirst($patient['gender'] ?? '—')) ?></div>
      <div class="muted"><?= e($patient['phone']) ?><?= $patient['email'] ? ' · ' . e($patient['email']) : '' ?></div>
    </div>
    <?php if ($due !== null): ?>
      <div class="stat-card <?= $due > 0 ? 'red' : 'green' ?>" style="min-width:190px">
        <div class="stat-label">Outstanding balance</div>
        <div class="stat-value" style="font-size:21px"><?= e(money($due)) ?></div>
      </div>
    <?php endif; ?>
  </div>
</div>

<nav class="tabs no-print">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="tab<?= $tab === $key ? ' active' : '' ?>" href="?id=<?= $id ?>&tab=<?= $key ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'): ?>
<div class="card"><h2>Patient details</h2>
  <dl class="dl">
    <div><dt>Full name</dt><dd><?= e($patient['full_name']) ?></dd></div>
    <div><dt>Patient ID</dt><dd><?= e($patient['patient_code']) ?></dd></div>
    <div><dt>Mobile</dt><dd><?= e($patient['phone']) ?></dd></div>
    <div><dt>Alternative phone</dt><dd><?= e($patient['alt_phone'] ?: '—') ?></dd></div>
    <div><dt>Email</dt><dd><?= e($patient['email'] ?: '—') ?></dd></div>
    <div><dt>Date of birth</dt><dd><?= e(fmt_date($patient['dob'])) ?><?= $age !== null ? ' (' . $age . ' yrs)' : '' ?></dd></div>
    <div><dt>Gender</dt><dd><?= e(ucfirst($patient['gender'] ?? '—')) ?></dd></div>
    <div><dt>Blood group</dt><dd><?= e($patient['blood_group'] ?: '—') ?></dd></div>
    <div><dt>Address</dt><dd><?= e($patient['address'] ?: '—') ?></dd></div>
    <div><dt>Emergency contact</dt><dd><?= e($patient['emergency_contact'] ?: '—') ?></dd></div>
    <div><dt>Occupation</dt><dd><?= e($patient['occupation'] ?: '—') ?></dd></div>
    <div><dt>Referral source</dt><dd><?= e($patient['referral_source'] ?: '—') ?></dd></div>
    <div><dt>Remarks</dt><dd><?= e($patient['remarks'] ?: '—') ?></dd></div>
  </dl>
</div>


<?php elseif ($tab === 'timeline'): ?>
<?php
// Unified patient timeline. Clinical events only for clinical roles, money only for billing roles.
$events = [];
$events[] = ['date' => $patient['registered_on'], 'sort' => $patient['registered_on'] . ' 00:00',
    'title' => 'Patient registered', 'body' => $patient['patient_code'], 'link' => null];
foreach (q_all("SELECT a.appointment_date, a.start_time, a.type, a.status, d.full_name AS doctor_name
    FROM appointments a JOIN doctors d ON d.id = a.doctor_id
    WHERE a.clinic_id = ? AND a.patient_id = ? ORDER BY a.appointment_date DESC LIMIT 100", [$cid, $id]) as $r) {
    $events[] = ['date' => $r['appointment_date'], 'sort' => $r['appointment_date'] . ' ' . $r['start_time'],
        'title' => 'Appointment — ' . $r['type'] . ' (' . ucwords(str_replace('_', ' ', $r['status'])) . ')',
        'body' => fmt_time($r['start_time']) . ' with ' . $r['doctor_name'], 'link' => null];
}
if (can('treatments.view')) {
    foreach (q_all("SELECT id, main_complaint, diagnosis, start_date, status FROM treatment_plans
        WHERE clinic_id = ? AND patient_id = ? ORDER BY start_date DESC LIMIT 50", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['start_date'], 'sort' => $r['start_date'] . ' 01:00',
            'title' => 'Treatment plan — ' . $r['main_complaint'] . ' (' . ucfirst($r['status']) . ')',
            'body' => $r['diagnosis'] ?: '', 'link' => 'modules/treatments/view.php?id=' . $r['id']];
    }
    foreach (q_all("SELECT session_date, session_no, therapy_performed, status FROM therapy_sessions
        WHERE clinic_id = ? AND patient_id = ? ORDER BY session_date DESC LIMIT 100", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['session_date'], 'sort' => $r['session_date'] . ' 02:00',
            'title' => 'Therapy session #' . $r['session_no'] . ' (' . ucfirst($r['status']) . ')',
            'body' => $r['therapy_performed'] ?: '', 'link' => null];
    }
}
if (can('physio.view') && db_table_exists('physio_assessments')) {
    foreach (q_all("SELECT id, assessment_date, chief_complaint, pain_scale, status FROM physio_assessments
        WHERE clinic_id = ? AND patient_id = ? ORDER BY assessment_date DESC LIMIT 50", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['assessment_date'], 'sort' => $r['assessment_date'] . ' 03:00',
            'title' => 'Physio assessment — ' . $r['chief_complaint'],
            'body' => ($r['pain_scale'] !== null ? 'Pain ' . $r['pain_scale'] . '/10 · ' : '') . ucfirst($r['status']),
            'link' => 'modules/physio/view.php?id=' . $r['id']];
    }
    foreach (q_all("SELECT session_date, pain_before, pain_after, therapy_performed FROM physio_sessions
        WHERE clinic_id = ? AND patient_id = ? ORDER BY session_date DESC LIMIT 100", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['session_date'], 'sort' => $r['session_date'] . ' 04:00',
            'title' => 'Physio session — pain ' . ($r['pain_before'] ?? '—') . ' → ' . ($r['pain_after'] ?? '—'),
            'body' => $r['therapy_performed'] ?: '', 'link' => null];
    }
}
if (can('documents.view')) {
    foreach (q_all("SELECT id, title, category, created_at FROM documents
        WHERE clinic_id = ? AND patient_id = ? ORDER BY id DESC LIMIT 50", [$cid, $id]) as $r) {
        $events[] = ['date' => substr($r['created_at'], 0, 10), 'sort' => $r['created_at'],
            'title' => 'Document — ' . $r['title'] . ' (' . strtoupper($r['category']) . ')',
            'body' => '', 'link' => 'modules/documents/download.php?id=' . $r['id'] . '&inline=1'];
    }
}
if (can('billing.view')) {
    foreach (q_all("SELECT id, invoice_no, invoice_date, total, status FROM invoices
        WHERE clinic_id = ? AND patient_id = ? ORDER BY invoice_date DESC LIMIT 50", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['invoice_date'], 'sort' => $r['invoice_date'] . ' 05:00',
            'title' => 'Invoice ' . $r['invoice_no'] . ' — ' . money($r['total']) . ' (' . ucwords(str_replace('_', ' ', $r['status'])) . ')',
            'body' => '', 'link' => 'modules/billing/view.php?id=' . $r['id']];
    }
    foreach (q_all("SELECT pay.receipt_no, pay.paid_on, pay.amount, pay.method FROM payments pay
        WHERE pay.clinic_id = ? AND pay.patient_id = ? ORDER BY pay.paid_on DESC LIMIT 50", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['paid_on'], 'sort' => $r['paid_on'] . ' 06:00',
            'title' => 'Payment ' . money($r['amount']) . ' via ' . payment_method_label($r['method']),
            'body' => 'Receipt ' . $r['receipt_no'], 'link' => null];
    }
}
if (db_table_exists('patient_consents')) {
    foreach (q_all("SELECT consent_type, status, consented_on FROM patient_consents
        WHERE clinic_id = ? AND patient_id = ? ORDER BY consented_on DESC LIMIT 20", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['consented_on'], 'sort' => $r['consented_on'] . ' 07:00',
            'title' => 'Consent ' . $r['status'] . ' — ' . ucfirst($r['consent_type']), 'body' => '', 'link' => null];
    }
}
if (can('patients.clinical') && db_table_exists('patient_discharges')) {
    foreach (q_all("SELECT discharge_date, diagnosis, outcome FROM patient_discharges
        WHERE clinic_id = ? AND patient_id = ? ORDER BY discharge_date DESC LIMIT 20", [$cid, $id]) as $r) {
        $events[] = ['date' => $r['discharge_date'], 'sort' => $r['discharge_date'] . ' 08:00',
            'title' => 'Discharged' . ($r['diagnosis'] ? ' — ' . $r['diagnosis'] : ''),
            'body' => $r['outcome'] ?: '', 'link' => null];
    }
}
usort($events, function ($a, $b) { return strcmp($b['sort'], $a['sort']); });
$events = array_slice($events, 0, 200);
?>
<div class="card"><h2>Patient timeline</h2>
  <p class="muted small">Appointments, treatment, physio, documents, billing, consent and discharge in one chronological view
  (clinical/money events follow your role permissions).</p>
  <?php if (!$events): ?><p class="muted">No events yet.</p>
  <?php else: ?>
  <ul class="timeline">
    <?php foreach ($events as $ev): ?>
    <li>
      <div class="tl-date"><?= e(fmt_date($ev['date'])) ?></div>
      <div><?php if ($ev['link']): ?><a href="<?= e(url($ev['link'])) ?>"><strong><?= e($ev['title']) ?></strong></a>
        <?php else: ?><strong><?= e($ev['title']) ?></strong><?php endif; ?></div>
      <?php if ($ev['body']): ?><div class="muted small"><?= e($ev['body']) ?></div><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'medical'): ?>
<div class="card"><h2>Medical history <span class="badge badge-info">Clinical — admin/doctor only</span></h2>
  <dl class="dl">
    <div><dt>Medical history</dt><dd><?= nl2br(e($patient['medical_history'] ?: '—')) ?></dd></div>
    <div><dt>Known allergies</dt><dd><?= nl2br(e($patient['allergies'] ?: '—')) ?></dd></div>
    <div><dt>Relevant conditions</dt><dd><?= nl2br(e($patient['conditions'] ?: '—')) ?></dd></div>
  </dl>
</div>

<?php elseif ($tab === 'appointments'): ?>
<?php $rows = q_all("SELECT a.*, d.full_name AS doctor_name FROM appointments a JOIN doctors d ON d.id=a.doctor_id
  WHERE a.clinic_id=? AND a.patient_id=? ORDER BY a.appointment_date DESC, a.start_time DESC LIMIT 100", [$cid, $id]); ?>
<div class="card"><div class="card-head"><h2>Appointments</h2>
  <a class="btn btn-sm btn-primary" href="<?= e(url('modules/appointments/form.php?patient_id=' . $id)) ?>">+ Book appointment</a></div>
  <?php if (!$rows): ?><p class="muted">No appointments yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Type</th><th>Reason</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td class="nowrap"><?= e(fmt_date($r['appointment_date'])) ?></td>
      <td class="nowrap"><?= e(fmt_time($r['start_time'])) ?> – <?= e(fmt_time($r['end_time'])) ?></td>
      <td><?= e($r['doctor_name']) ?></td><td><?= e($r['type']) ?></td><td><?= e($r['reason'] ?: '—') ?></td>
      <td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($tab === 'treatments'): ?>
<?php $rows = q_all("SELECT t.*, d.full_name AS doctor_name,
    (SELECT COUNT(*) FROM therapy_sessions s WHERE s.treatment_plan_id=t.id AND s.status='completed') AS done
  FROM treatment_plans t JOIN doctors d ON d.id=t.doctor_id
  WHERE t.clinic_id=? AND t.patient_id=? ORDER BY t.id DESC", [$cid, $id]); ?>
<div class="card"><div class="card-head"><h2>Treatment plans</h2>
  <a class="btn btn-sm btn-primary" href="<?= e(url('modules/treatments/form.php?patient_id=' . $id)) ?>">+ New plan</a></div>
  <?php if (!$rows): ?><p class="muted">No treatment plans yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>Complaint / Diagnosis</th><th>Physio</th><th>Sessions</th><th>Progress</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $pct = $r['planned_sessions'] > 0 ? min(100, round($r['done'] / $r['planned_sessions'] * 100)) : 0; ?>
    <tr><td><strong><?= e($r['main_complaint']) ?></strong><br><span class="muted small"><?= e($r['diagnosis'] ?: '—') ?></span></td>
      <td><?= e($r['doctor_name']) ?></td>
      <td class="nowrap"><?= (int)$r['done'] ?> / <?= (int)$r['planned_sessions'] ?> done<br><span class="muted small"><?= max(0, $r['planned_sessions'] - $r['done']) ?> remaining</span></td>
      <td><div class="progress"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div><span class="small muted"><?= $pct ?>%</span></td>
      <td><?= status_badge($r['status']) ?></td>
      <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/treatments/view.php?id=' . $r['id'])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($tab === 'sessions'): ?>
<?php $rows = q_all("SELECT s.*, d.full_name AS doctor_name, t.main_complaint FROM therapy_sessions s
  JOIN doctors d ON d.id=s.doctor_id JOIN treatment_plans t ON t.id=s.treatment_plan_id
  WHERE s.clinic_id=? AND s.patient_id=? ORDER BY s.session_date DESC, s.id DESC LIMIT 100", [$cid, $id]); ?>
<div class="card"><h2>Therapy sessions</h2>
  <?php if (!$rows): ?><p class="muted">No sessions recorded yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>#</th><th>Date</th><th>Plan</th><th>Therapy</th><th>Response</th><th>Next visit</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td><?= (int)$r['session_no'] ?></td><td class="nowrap"><?= e(fmt_date($r['session_date'])) ?></td>
      <td><?= e($r['main_complaint']) ?></td><td><?= e($r['therapy_performed'] ?: '—') ?></td>
      <td><?= e($r['patient_response'] ?: '—') ?></td><td class="nowrap"><?= e(fmt_date($r['next_appointment_date'])) ?></td>
      <td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($tab === 'documents'): ?>
<?php $rows = q_all("SELECT d.*, u.name AS uploader FROM documents d LEFT JOIN users u ON u.id=d.uploaded_by
  WHERE d.clinic_id=? AND d.patient_id=? ORDER BY d.id DESC", [$cid, $id]); ?>
<div class="card"><div class="card-head"><h2>Documents</h2>
  <a class="btn btn-sm btn-primary" href="<?= e(url('modules/documents/?patient_id=' . $id)) ?>">+ Upload document</a></div>
  <?php if (!$rows): ?><p class="muted">No documents uploaded yet (X-ray, MRI, lab reports…).</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>Title</th><th>Category</th><th>Size</th><th>Uploaded</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td><strong><?= e($r['title']) ?></strong><br><span class="muted small"><?= e($r['original_name']) ?></span></td>
      <td><?= e(strtoupper($r['category'])) ?></td>
      <td><?= number_format($r['file_size'] / 1024) ?> KB</td>
      <td class="nowrap"><?= e(fmt_date($r['created_at'])) ?><br><span class="muted small"><?= e($r['uploader'] ?: '—') ?></span></td>
      <td><div class="row-actions">
        <a class="btn btn-sm btn-ghost" target="_blank" href="<?= e(url('modules/documents/download.php?id=' . $r['id'] . '&inline=1')) ?>">Preview</a>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('modules/documents/download.php?id=' . $r['id'])) ?>">Download</a>
      </div></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($tab === 'billing'): ?>
<?php
$invoices = q_all("SELECT * FROM invoices WHERE clinic_id=? AND patient_id=? ORDER BY id DESC", [$cid, $id]);
$payments = q_all("SELECT pay.*, i.invoice_no FROM payments pay JOIN invoices i ON i.id=pay.invoice_id
  WHERE pay.clinic_id=? AND pay.patient_id=? ORDER BY pay.id DESC LIMIT 50", [$cid, $id]);
?>
<div class="card"><div class="card-head"><h2>Invoices</h2>
  <a class="btn btn-sm btn-primary" href="<?= e(url('modules/billing/form.php?patient_id=' . $id)) ?>">+ New invoice</a></div>
  <?php if (!$invoices): ?><p class="muted">No invoices yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>Invoice</th><th>Date</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($invoices as $r): ?><tr>
      <td><a href="<?= e(url('modules/billing/view.php?id=' . $r['id'])) ?>"><?= e($r['invoice_no']) ?></a></td>
      <td class="nowrap"><?= e(fmt_date($r['invoice_date'])) ?></td>
      <td><?= e(money($r['total'])) ?></td><td><?= e(money($r['paid_amount'])) ?></td>
      <td><strong><?= e(money((float)$r['total'] - (float)$r['paid_amount'])) ?></strong></td>
      <td><?= status_badge($r['status']) ?></td>
      <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/billing/print.php?id=' . $r['id'])) ?>" target="_blank">Print</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <h2 class="mt">Payment history</h2>
  <?php if (!$payments): ?><p class="muted">No payments yet.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th>Receipt</th><th>Date</th><th>Invoice</th><th>Method</th><th>Amount</th><th></th></tr></thead><tbody>
    <?php foreach ($payments as $r): ?><tr>
      <td><?= e($r['receipt_no']) ?></td><td class="nowrap"><?= e(fmt_date($r['paid_on'])) ?></td>
      <td><?= e($r['invoice_no']) ?></td><td><?= e(ucfirst($r['method'])) ?></td>
      <td><?= e(money($r['amount'])) ?></td>
      <td><a class="btn btn-sm btn-ghost" href="<?= e(url('modules/payments/receipt.php?id=' . $r['id'])) ?>" target="_blank">Receipt</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($tab === 'activity'): ?>
<?php $rows = q_all("SELECT * FROM activity_logs WHERE clinic_id=? AND module='patients' AND record_id=? ORDER BY id DESC LIMIT 50", [$cid, (string)$id]); ?>
<div class="card"><h2>Activity history</h2>
  <?php if (!$rows): ?><p class="muted">No recorded activity for this patient.</p><?php else: ?>
  <ul class="list-rows"><?php foreach ($rows as $r): ?>
    <li><span><?= e($r['summary']) ?><br><span class="muted small">by <?= e($r['username']) ?></span></span>
    <span class="muted small nowrap"><?= e(date('d M Y h:i A', strtotime($r['created_at']))) ?></span></li>
  <?php endforeach; ?></ul><?php endif; ?>
</div>
<?php endif; ?>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
