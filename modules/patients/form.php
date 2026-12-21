<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.manage');

$cid = clinic_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$patient = $id ? patient_or_403($id) : null;
$errors = [];
$duplicateWarning = null;
$duplicateMatches = [];
$values = $patient ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, $_POST);
    $fullName = input('full_name');
    $phone = input('phone');
    $dob = input('dob');
    $gender = input('gender');
    if ($fullName === '') { $errors[] = 'Full name is required.'; }
    if ($phone === '') { $errors[] = 'Mobile number is required.'; }
    if ($dob !== '' && (!valid_date($dob) || $dob > date('Y-m-d'))) { $errors[] = 'Date of birth must be a valid past date.'; }
    if ($gender !== '' && !in_array($gender, ['male', 'female', 'other'], true)) { $errors[] = 'Invalid gender.'; }
    $email = input('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email or leave it blank.'; }
    foreach ([['Full name', $fullName, 190], ['Mobile number', $phone, 40], ['Alternative phone', input('alt_phone'), 40],
              ['Email', $email, 190], ['Address', input('address'), 255], ['Emergency contact', input('emergency_contact'), 190],
              ['Occupation', input('occupation'), 120], ['Referral source', input('referral_source'), 120]] as [$label, $val, $max]) {
        if (($lenErr = too_long($label, $val, $max))) { $errors[] = $lenErr; }
    }

    // Duplicate detection (warning, not a hard block — family members share phones):
    //  1) same phone after normalising +977/977 prefixes, checked against phone AND alt phone
    //  2) same full name + same date of birth
    //  3) same full name + same phone last-7-digits (typo-tolerant)
    if (!$errors && empty($_POST['confirm_duplicate'])) {
        $normPhone = normalize_phone($phone);
        $last7 = substr($normPhone, -7);
        $candidates = q_all(
            'SELECT id, full_name, patient_code, phone, alt_phone, dob FROM patients
             WHERE clinic_id = ? AND id <> ?
               AND (phone LIKE ? OR alt_phone LIKE ? OR LOWER(full_name) = LOWER(?)
                    OR (? <> '' AND dob = ?))
             ORDER BY id DESC LIMIT 50',
            [$cid, $id, '%' . $last7, '%' . $last7, $fullName, $dob, $dob ?: null]
        );
        foreach ($candidates as $cand) {
            $reasons = [];
            if ($normPhone !== '' && (normalize_phone((string)$cand['phone']) === $normPhone
                || normalize_phone((string)($cand['alt_phone'] ?? '')) === $normPhone)) {
                $reasons[] = 'same phone number';
            }
            if ($dob !== '' && $cand['dob'] === $dob
                && mb_strtolower(trim($cand['full_name'])) === mb_strtolower($fullName)) {
                $reasons[] = 'same name + date of birth';
            }
            if ($last7 !== '' && substr(normalize_phone((string)$cand['phone']), -7) === $last7
                && mb_strtolower(trim($cand['full_name'])) === mb_strtolower($fullName)
                && !in_array('same phone number', $reasons, true)) {
                $reasons[] = 'same name + similar phone';
            }
            if ($reasons) {
                $cand['reasons'] = implode(', ', $reasons);
                $duplicateMatches[] = $cand;
            }
        }
        if ($duplicateMatches) {
            $duplicateWarning = $duplicateMatches[0];
            $errors[] = 'Possible duplicate patient found (' . count($duplicateMatches) . ' match(es) listed below). '
                . 'Open the existing record instead, or tick "register anyway" if this is a different person (e.g. family member sharing a phone).';
        }
    }

    if (!$errors) {
        $newPhoto = null;
        try {
            $photoName = $patient['photo'] ?? null;
            if (!empty($_FILES['photo']['name'])) {
                [$newPhoto] = store_upload($_FILES['photo'], 'patients', image_mimes());
                $photoName = $newPhoto;
            }
            $clinical = can('patients.clinical');
            $data = [
                $fullName, $gender ?: null, $dob ?: null, $phone, input('alt_phone') ?: null, $email ?: null,
                input('address') ?: null, input('emergency_contact') ?: null, input('blood_group') ?: null,
                input('occupation') ?: null, $photoName,
                $clinical ? (input('medical_history') ?: null) : ($patient['medical_history'] ?? null),
                $clinical ? (input('allergies') ?: null) : ($patient['allergies'] ?? null),
                $clinical ? (input('conditions') ?: null) : ($patient['conditions'] ?? null),
                input('referral_source') ?: null, input('remarks') ?: null,
            ];
            if ($id) {
                q('UPDATE patients SET full_name=?, gender=?, dob=?, phone=?, alt_phone=?, email=?, address=?,
                   emergency_contact=?, blood_group=?, occupation=?, photo=?, medical_history=?, allergies=?,
                   conditions=?, referral_source=?, remarks=? WHERE id=? AND clinic_id=?',
                    array_merge($data, [$id, $cid]));
                log_activity('update', 'patients', $id, 'Updated patient ' . $fullName);
                flash('success', 'Patient updated: ' . $fullName);
            } else {
                q('INSERT INTO patients (clinic_id, patient_code, full_name, gender, dob, phone, alt_phone, email, address,
                   emergency_contact, blood_group, occupation, photo, medical_history, allergies, conditions,
                   referral_source, remarks, registered_on, created_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?)',
                    array_merge([$cid, 'TMP-' . bin2hex(random_bytes(6))], $data, [current_user()['id']]));
                $id = (int)db()->lastInsertId();
                $code = setting('patient_prefix', 'HW-P-') . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
                q('UPDATE patients SET patient_code=? WHERE id=? AND clinic_id=?', [$code, $id, $cid]);
                log_activity('create', 'patients', $id, 'Registered patient ' . $fullName . ' (' . $code . ')');
                flash('success', 'Patient registered: ' . $fullName . ' (' . $code . ')');
            }
            // Only now that the DB points at the new photo is it safe to remove the old one.
            if ($newPhoto && !empty($patient['photo']) && $patient['photo'] !== $newPhoto) {
                @unlink(APP_ROOT . '/uploads/patients/' . basename($patient['photo']));
            }
            redirect('modules/patients/view.php?id=' . $id);
        } catch (Throwable $ex) {
            if ($newPhoto) {
                @unlink(APP_ROOT . '/uploads/patients/' . basename($newPhoto));
            }
            $errors[] = $ex->getMessage();
        }
    }
}

$v = function (string $key) use ($values) { return e(is_scalar($values[$key] ?? '') ? $values[$key] : ''); };
$pageTitle = $id ? 'Edit patient' : 'Register patient';
$pageSubtitle = $id ? ($patient['patient_code'] . ' · ' . $patient['full_name']) : 'New patient registration';
$activeNav = 'patients';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($duplicateMatches): ?>
  <div class="alert alert-warning"><strong>Possible duplicate(s) — check before registering:</strong>
    <ul style="margin:8px 0 0;padding-left:18px">
    <?php foreach ($duplicateMatches as $m): ?>
      <li><a href="<?= e(url('modules/patients/view.php?id=' . $m['id'])) ?>"><?= e($m['full_name']) ?> (<?= e($m['patient_code']) ?>)</a>
        · <?= e($m['phone']) ?><?= $m['dob'] ? ' · DOB ' . e(fmt_date($m['dob'])) : '' ?>
        — <em><?= e($m['reasons']) ?></em></li>
    <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" data-guard-submit>
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card">
    <fieldset><legend>Personal details</legend>
      <div class="form-grid">
        <div class="field"><label>Full name *</label><input name="full_name" required value="<?= $v('full_name') ?>"></div>
        <div class="field"><label>Mobile number *</label><input name="phone" required value="<?= $v('phone') ?>" placeholder="98XXXXXXXX"></div>
        <div class="field"><label>Alternative phone</label><input name="alt_phone" value="<?= $v('alt_phone') ?>"></div>
        <div class="field"><label>Gender</label>
          <select name="gender">
            <option value="">Select…</option>
            <?php foreach (['male', 'female', 'other'] as $g): ?>
              <option value="<?= $g ?>" <?= ($values['gender'] ?? '') === $g ? 'selected' : '' ?>><?= ucfirst($g) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>Date of birth</label>
          <input type="date" name="dob" value="<?= $v('dob') ?>" max="<?= date('Y-m-d') ?>" data-age-target="#ageOut">
          <div class="hint">Age: <span id="ageOut"><?= ($a = age_from_dob(is_scalar($values['dob'] ?? null) ? (string)$values['dob'] : null)) !== null ? $a . ' years' : '—' ?></span></div></div>
        <div class="field"><label>Email</label><input type="email" name="email" value="<?= $v('email') ?>"></div>
        <div class="field"><label>Address</label><input name="address" value="<?= $v('address') ?>"></div>
        <div class="field"><label>Emergency contact</label><input name="emergency_contact" value="<?= $v('emergency_contact') ?>" placeholder="Name + phone"></div>
        <div class="field"><label>Blood group</label>
          <select name="blood_group"><option value="">Unknown</option>
            <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
              <option <?= ($values['blood_group'] ?? '') === $bg ? 'selected' : '' ?>><?= $bg ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label>Occupation</label><input name="occupation" value="<?= $v('occupation') ?>"></div>
        <div class="field"><label>Referral source</label><input name="referral_source" value="<?= $v('referral_source') ?>" placeholder="Walk-in, Facebook, doctor referral…"></div>
        <div class="field"><label>Patient photo</label>
          <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="compress-image">
          <div class="hint">Compressed toward ~300 KB in your browser before upload.</div></div>
      </div>
    </fieldset>
    <?php if (can('patients.clinical')): ?>
    <fieldset><legend>Medical information (clinical — hidden from receptionist)</legend>
      <div class="form-grid">
        <div class="field"><label>Medical history</label><textarea name="medical_history" rows="3"><?= $v('medical_history') ?></textarea></div>
        <div class="field"><label>Known allergies</label><textarea name="allergies" rows="3"><?= $v('allergies') ?></textarea></div>
        <div class="field"><label>Relevant conditions</label><textarea name="conditions" rows="3"><?= $v('conditions') ?></textarea></div>
      </div>
    </fieldset>
    <?php endif; ?>
    <div class="field"><label>Remarks (administrative)</label><textarea name="remarks" rows="2"><?= $v('remarks') ?></textarea></div>
    <?php if ($duplicateMatches): ?>
      <label class="checkline mb"><input type="checkbox" name="confirm_duplicate" value="1"> This is a different person — <?= $id ? 'save anyway' : 'register anyway' ?></label>
    <?php endif; ?>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $id ? 'Save changes' : 'Register patient' ?></button>
      <a class="btn btn-ghost" href="<?= e(url($id ? 'modules/patients/view.php?id=' . $id : 'modules/patients/')) ?>">Cancel</a>
    </div>
  </div>
</form>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
