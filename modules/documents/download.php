<?php
// Authenticated document delivery. Files live in uploads/documents (web-denied via .htaccess)
// with randomized names; this script is the only way to read them.
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('documents.view');
$cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$doc = q_one('SELECT * FROM documents WHERE id=? AND clinic_id=?', [$id, $cid]);
if (!$doc) { http_response_code(404); exit('Document not found.'); }
patient_or_403((int)$doc['patient_id']); // doctor: assigned patients only
$file = APP_ROOT . '/uploads/documents/' . basename($doc['stored_name']);
if (!is_file($file)) { http_response_code(404); exit('File missing on server.'); }
$inline = isset($_GET['inline']);
log_activity('download', 'documents', $id, 'Document ' . ($inline ? 'previewed' : 'downloaded') . ': ' . $doc['title']);
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
    . '; filename="' . str_replace('"', '', $doc['original_name']) . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($file);
