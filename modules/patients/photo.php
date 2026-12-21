<?php
// Authenticated patient-photo delivery (uploads folder itself is web-denied).
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('patients.view');
$patient = patient_or_403((int)($_GET['id'] ?? 0));
if (empty($patient['photo'])) {
    http_response_code(404);
    exit('No photo.');
}
$file = APP_ROOT . '/uploads/patients/' . basename($patient['photo']);
if (!is_file($file)) {
    http_response_code(404);
    exit('Photo file missing.');
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=3600');
readfile($file);
