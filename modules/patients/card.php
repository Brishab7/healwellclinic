<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.manage'); // receptionist + admin issue membership cards
$cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$patient = patient_or_403($id);
$age = age_from_dob($patient['dob']);
$initials = '';
foreach (preg_split('/\s+/', trim($patient['full_name'])) as $w) {
    if ($w !== '') { $initials .= mb_strtoupper(mb_substr($w, 0, 1)); }
    if (mb_strlen($initials) >= 2) { break; }
}
$qrData = "HEALWELL HEALTHCARE PVT LTD\nPatient: {$patient['full_name']}\nPatient ID: {$patient['patient_code']}\nPhone: {$patient['phone']}\n"
    . setting('clinic_address', 'Malepatan-5, Pokhara') . ' · ' . setting('clinic_mobile', '9856082233');
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=4&color=073d27&data=' . rawurlencode($qrData);
$issued = fmt_date($patient['registered_on'] ?: date('Y-m-d'));
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Membership Card · <?= e($patient['full_name']) ?> · HEALWELL</title>
<link rel="icon" href="<?= e(url('assets/images/healwell-logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<style>
@media print{@page{size:85.6mm 54mm;margin:0}body{padding:0!important;background:#fff}.member-card{box-shadow:none}}
</style>
</head>
<body style="padding:26px;background:#e9efec">
<div class="no-print" style="max-width:640px;margin:0 auto 16px">
  <h2 style="margin:0 0 4px">Patient Membership Card</h2>
  <p class="muted" style="margin:0 0 14px"><?= e($patient['full_name']) ?> · prints at card size 85.6 × 54 mm</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('modules/patients/form.php?id=' . $id)) ?>">✎ Edit card details</a>
    <button class="btn btn-ghost" type="button" id="downloadBtn">⬇ Download image</button>
    <a class="btn btn-ghost" href="<?= e(url('modules/patients/view.php?id=' . $id)) ?>">Close</a>
    <button class="btn btn-primary" type="button" onclick="window.print()">🖨 Print Card</button>
  </div>
</div>
<div class="member-card" id="memberCard">
  <div class="mc-head">
    <div><b>HEALWELL</b><small>HEALTHCARE PVT LTD</small></div>
    <div class="mc-med">MEMBERSHIP CARD</div>
  </div>
  <div class="mc-body">
    <div class="mc-photo">
      <?php if (!empty($patient['photo'])): ?>
        <img src="<?= e(url('modules/patients/photo.php?id=' . $id)) ?>" alt="">
      <?php else: ?><?= e($initials) ?><?php endif; ?>
    </div>
    <div>
      <div class="mc-name"><?= e($patient['full_name']) ?></div>
      <div class="mc-id">Patient ID: <?= e($patient['patient_code']) ?></div>
      <div class="mc-grid">
        <div><label>AGE</label><?= $age !== null ? $age . ' years' : '—' ?></div>
        <div><label>GENDER</label><?= e(ucfirst($patient['gender'] ?? '—')) ?></div>
        <div><label>BLOOD GROUP</label><?= e($patient['blood_group'] ?: '—') ?></div>
        <div><label>PHONE</label><?= e($patient['phone']) ?></div>
        <div><label>EMERGENCY</label><?= e($patient['emergency_contact'] ?: 'Not provided') ?></div>
        <div><label>ISSUED</label><?= e($issued) ?></div>
      </div>
    </div>
    <div class="mc-side">
      <div class="mc-chip"></div>
      <img class="mc-qr" crossorigin="anonymous" src="<?= e($qrUrl) ?>" alt="Patient QR">
    </div>
  </div>
  <div class="mc-foot">
    <svg viewBox="0 0 800 90" preserveAspectRatio="none"><path d="M0 58 C220 88 430 8 800 40 L800 90 L0 90Z" fill="#0b5d3b"/><path d="M0 50 C230 80 440 0 800 32" fill="none" stroke="#c9a227" stroke-width="5"/></svg>
    <div class="mc-foot-text">
      <span><?= e(setting('clinic_address', 'Malepatan-5, Pokhara')) ?></span>
      <span><?= e(setting('clinic_mobile', '9856082233')) ?> · <?= e(setting('clinic_email', 'carehealwell@gmail.com')) ?></span>
    </div>
  </div>
</div>
<script>
const P = <?= json_encode([
    'name' => $patient['full_name'], 'code' => $patient['patient_code'],
    'age' => $age, 'gender' => ucfirst($patient['gender'] ?? '—'),
    'blood' => $patient['blood_group'] ?: '—', 'phone' => $patient['phone'],
    'emergency' => $patient['emergency_contact'] ?: 'Not provided',
    'issued' => $issued, 'initials' => $initials,
    'clinicPhone' => setting('clinic_mobile', '9856082233'),
    'clinicEmail' => setting('clinic_email', 'carehealwell@gmail.com'),
    'address' => setting('clinic_address', 'Malepatan-5, Pokhara'),
    'qr' => $qrUrl,
], JSON_UNESCAPED_UNICODE) ?>;
document.getElementById('downloadBtn').onclick = function () {
  const c = document.createElement('canvas'); c.width = 1012; c.height = 638;
  const x = c.getContext('2d');
  const rr = (a,b,w,h,r) => { x.beginPath(); x.roundRect(a,b,w,h,r); };
  x.fillStyle = '#fff'; rr(0,0,1012,638,52); x.fill();
  x.save(); rr(0,0,1012,638,52); x.clip();
  const g = x.createLinearGradient(0,0,1012,0);
  g.addColorStop(0,'#073d27'); g.addColorStop(.6,'#0b5d3b'); g.addColorStop(1,'#12805a');
  x.fillStyle = g; x.fillRect(0,0,1012,118);
  x.fillStyle = '#fff'; x.font = '800 40px Arial'; x.fillText('HEALWELL',48,58);
  x.fillStyle = '#f2d98c'; x.font = '700 20px Arial'; x.fillText('H E A L T H C A R E   P V T   L T D',48,92);
  x.font = '800 24px Arial'; x.textAlign = 'right'; x.fillText('MEMBERSHIP CARD',964,66); x.textAlign = 'left';
  x.fillStyle = '#e7f2ec'; rr(48,150,210,260,22); x.fill();
  x.strokeStyle = '#0b5d3b'; x.lineWidth = 4; rr(48,150,210,260,22); x.stroke();
  x.fillStyle = '#0b5d3b'; x.font = '800 84px Arial'; x.textAlign = 'center';
  x.fillText(P.initials,153,310); x.textAlign = 'left';
  x.fillStyle = '#073d27'; x.font = '800 46px Arial'; x.fillText(P.name,292,198);
  x.fillStyle = '#0b5d3b'; x.font = '800 29px Arial'; x.fillText('Patient ID: ' + P.code,292,242);
  const rows = [['AGE',(P.age ?? '—') + ' years'],['GENDER',P.gender],['BLOOD GROUP',P.blood],
                ['PHONE',P.phone],['EMERGENCY',P.emergency],['ISSUED',P.issued]];
  rows.forEach((r,i) => { const cx = 292 + (i % 3) * 215, cy = 300 + Math.floor(i / 3) * 96;
    x.fillStyle = '#7a8a82'; x.font = '700 19px Arial'; x.fillText(r[0],cx,cy);
    x.fillStyle = '#17352a'; x.font = '700 27px Arial'; x.fillText(String(r[1]),cx,cy + 36); });
  const chip = x.createLinearGradient(830,150,960,240);
  chip.addColorStop(0,'#f2d98c'); chip.addColorStop(1,'#c9a227');
  x.fillStyle = chip; rr(842,150,122,90,18); x.fill();
  x.strokeStyle = '#a8841c'; x.lineWidth = 3; rr(842,150,122,90,18); x.stroke();
  x.beginPath(); x.moveTo(842,195); x.lineTo(964,195); x.moveTo(903,150); x.lineTo(903,240); x.stroke();
  const finish = () => {
    x.fillStyle = '#0b5d3b'; x.beginPath(); x.moveTo(0,560);
    x.bezierCurveTo(280,620,540,500,1012,545); x.lineTo(1012,638); x.lineTo(0,638); x.closePath(); x.fill();
    x.strokeStyle = '#c9a227'; x.lineWidth = 7; x.beginPath(); x.moveTo(0,550);
    x.bezierCurveTo(280,610,540,490,1012,535); x.stroke();
    x.fillStyle = '#fff'; x.font = '700 23px Arial'; x.fillText(P.address,48,612);
    x.textAlign = 'right'; x.fillText(P.clinicPhone + ' · ' + P.clinicEmail,964,612); x.textAlign = 'left';
    x.restore();
    const a = document.createElement('a');
    a.download = 'healwell-membership-card-' + P.code + '.png';
    a.href = c.toDataURL('image/png'); a.click();
  };
  const img = new Image(); img.crossOrigin = 'anonymous';
  img.onload = () => { x.drawImage(img,842,262,122,122); finish(); };
  img.onerror = finish;
  img.src = P.qr;
};
</script>
</body></html>
