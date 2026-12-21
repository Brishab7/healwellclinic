<?php
// Shared helpers used by every module.

define('APP_ROOT', dirname(__DIR__));

/** Relative prefix from the current script back to the app root, e.g. "../../". */
function rel_prefix(): string
{
    static $prefix = null;
    if ($prefix !== null) {
        return $prefix;
    }
    $scriptDir = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? __FILE__));
    $root = realpath(APP_ROOT);
    if ($scriptDir === false || $root === false || strpos($scriptDir, $root) !== 0) {
        return $prefix = '';
    }
    $rel = trim(substr($scriptDir, strlen($root)), DIRECTORY_SEPARATOR);
    $depth = $rel === '' ? 0 : substr_count($rel, DIRECTORY_SEPARATOR) + 1;
    return $prefix = str_repeat('../', $depth);
}

/** Build an app-relative URL that works in a subfolder (XAMPP) and at domain root. */
function url(string $path = ''): string
{
    return rel_prefix() . ltrim($path, '/');
}

function e($value): string
{
    // Non-scalar input (e.g. a crafted array form field) renders empty instead of
    // raising an "Array to string conversion" warning in PHP 8.
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Session expired or invalid form token. Go back, refresh the page and try again.');
    }
}

/** One-time token to make invoice/payment form resubmission harmless (duplicate protection). */
function submit_token_field(): string
{
    return '<input type="hidden" name="submit_token" value="' . e(bin2hex(random_bytes(16))) . '">';
}

function clinic_id(): int
{
    $user = current_user();
    return $user ? (int)$user['clinic_id'] : 1;
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (q_all('SELECT setting_key, setting_value FROM settings WHERE clinic_id = ?', [clinic_id()]) as $row) {
                $cache[$row['setting_key']] = (string)$row['setting_value'];
            }
        } catch (Throwable $ex) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

function money($amount): string
{
    return setting('currency', 'NPR') . ' ' . number_format((float)$amount, 2);
}

function fmt_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : e($date);
}

function fmt_time(?string $time): string
{
    if (!$time) {
        return '—';
    }
    $ts = strtotime($time);
    return $ts ? date('h:i A', $ts) : e($time);
}

function age_from_dob(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (Throwable $ex) {
        return null;
    }
}

function log_activity(string $action, string $module, $recordId = null, string $summary = ''): void
{
    try {
        $user = current_user();
        q(
            'INSERT INTO activity_logs (clinic_id, user_id, username, action, module, record_id, summary, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                clinic_id(),
                $user['id'] ?? null,
                $user['name'] ?? 'system',
                $action,
                $module,
                $recordId !== null ? (string)$recordId : null,
                mb_substr($summary, 0, 500),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );
    } catch (Throwable $ex) {
        // Logging must never break the main action.
    }
}

function status_badge(string $status): string
{
    $map = [
        'booked' => 'info', 'confirmed' => 'info', 'checked_in' => 'warning',
        'in_progress' => 'warning', 'completed' => 'success', 'no_show' => 'danger',
        'cancelled' => 'danger', 'rescheduled' => 'muted', 'pending_approval' => 'warning',
        'unpaid' => 'danger', 'partially_paid' => 'warning', 'paid' => 'success',
        'refunded' => 'muted', 'active' => 'success', 'inactive' => 'muted',
        'paused' => 'warning', 'scheduled' => 'info', 'missed' => 'danger',
        'present' => 'success', 'absent' => 'danger', 'late' => 'warning',
        'half_day' => 'warning', 'leave' => 'info', 'holiday' => 'muted',
        'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger',
        'discharged' => 'info', 'expired' => 'danger', 'low_stock' => 'warning',
        'waiting' => 'warning', 'called' => 'info', 'in_room' => 'info',
        'in_treatment' => 'warning', 'not_arrived' => 'muted', 'left' => 'danger',
        'in_progress_task' => 'warning', 'urgent' => 'danger', 'high' => 'warning',
        'normal' => 'muted', 'low' => 'muted', 'unread' => 'warning', 'read' => 'muted',
    ];
    $class = $map[$status] ?? 'muted';
    $label = $status === 'in_progress_task' ? 'In progress' : ucwords(str_replace('_', ' ', $status));
    return '<span class="badge badge-' . $class . '">' . e($label) . '</span>';
}

function page_params(int $defaultPerPage = 20): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    return [$page, $defaultPerPage, ($page - 1) * $defaultPerPage];
}

function pagination_html(int $total, int $perPage, int $page, array $query = []): string
{
    $pages = max(1, (int)ceil($total / $perPage));
    if ($pages <= 1) {
        return '<div class="pagination"><span class="muted">' . $total . ' record(s)</span></div>';
    }
    $html = '<div class="pagination"><span class="muted">' . $total . ' record(s) · Page ' . $page . ' of ' . $pages . '</span><span class="page-links">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($i > 2 && $i < $pages - 1 && abs($i - $page) > 2) {
            if ($i === 3 || $i === $pages - 2) {
                $html .= '<span class="muted">…</span>';
            }
            continue;
        }
        $q = array_merge($query, ['page' => $i]);
        $html .= '<a class="page-link' . ($i === $page ? ' active' : '') . '" href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $html . '</span></div>';
}

/** The doctors.id linked to the logged-in doctor user, or null. */
function my_doctor_id(): ?int
{
    $user = current_user();
    if (!$user || $user['role'] !== 'doctor') {
        return null;
    }
    $id = q_val('SELECT id FROM doctors WHERE clinic_id = ? AND user_id = ?', [clinic_id(), $user['id']]);
    return $id ? (int)$id : null;
}

/**
 * Server-side record access for a patient.
 * Admin/receptionist: all patients in clinic. Doctor: only patients assigned via appointment or treatment plan.
 */
function patient_or_403(int $patientId): array
{
    $patient = q_one('SELECT * FROM patients WHERE id = ? AND clinic_id = ?', [$patientId, clinic_id()]);
    if (!$patient) {
        http_response_code(404);
        exit('Patient not found.');
    }
    $user = current_user();
    if ($user && $user['role'] === 'doctor') {
        $doctorId = my_doctor_id();
        $assigned = $doctorId && q_val(
            'SELECT (SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND patient_id=? AND doctor_id=?)
                  + (SELECT COUNT(*) FROM treatment_plans WHERE clinic_id=? AND patient_id=? AND doctor_id=?)',
            [clinic_id(), $patientId, $doctorId, clinic_id(), $patientId, $doctorId]
        ) > 0;
        if (!$assigned) {
            http_response_code(403);
            exit('Access denied: this patient is not assigned to you.');
        }
    }
    return $patient;
}

/** Validate + store an uploaded file with a randomized name. Returns [stored_name, mime, size, original]. */
function store_upload(array $file, string $subdir, array $allowedMimes, ?int $maxBytes = null): array
{
    $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
        // Stock XAMPP ships upload_max_filesize=2M; .htaccess/.user.ini raise it, but if the
        // server still rejects the file, say so plainly instead of showing a bare error code.
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'File is larger than this server allows (upload_max_filesize). '
                . 'The clinic limit is 5 MB — check the .htaccess/.user.ini upload settings or php.ini.',
            UPLOAD_ERR_FORM_SIZE => 'File is too large. Maximum allowed is 5 MB.',
            UPLOAD_ERR_PARTIAL => 'Upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded. Choose a file and try again.',
        ];
        throw new RuntimeException($messages[$uploadError] ?? 'Upload failed (error code ' . $uploadError . ').');
    }
    $config = app_config();
    $maxBytes = $maxBytes ?? (int)($config['max_upload_bytes'] ?? 5 * 1024 * 1024);
    if ((int)$file['size'] > $maxBytes) {
        throw new RuntimeException('File is too large. Maximum allowed is ' . round($maxBytes / 1048576, 1) . ' MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime === false) {
        throw new RuntimeException('Could not read the uploaded file. Please try again.');
    }
    if (!isset($allowedMimes[$mime])) {
        throw new RuntimeException('This file type is not allowed (' . e((string)$mime) . ').');
    }
    $ext = $allowedMimes[$mime];
    $dir = APP_ROOT . '/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        throw new RuntimeException('Could not save the uploaded file. Check uploads folder permission.');
    }
    // original_name is VARCHAR(255): truncate very long filenames instead of failing the insert.
    return [$stored, $mime, (int)$file['size'], mb_substr(basename((string)$file['name']), 0, 255)];
}

function image_mimes(): array
{
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
}

function document_mimes(): array
{
    return image_mimes() + ['application/pdf' => 'pdf'];
}

/** Recompute invoice paid_amount + status from its payments (single source of truth). */
function recompute_invoice(int $invoiceId): void
{
    $invoice = q_one('SELECT * FROM invoices WHERE id = ? AND clinic_id = ?', [$invoiceId, clinic_id()]);
    if (!$invoice || in_array($invoice['status'], ['cancelled', 'refunded'], true)) {
        return;
    }
    $paid = (float)q_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE clinic_id = ? AND invoice_id = ?', [clinic_id(), $invoiceId]);
    $total = (float)$invoice['total'];
    // A zero-total invoice (free item / 100% discount) is settled, not "unpaid" forever.
    $status = $total <= 0 ? 'paid' : ($paid <= 0 ? 'unpaid' : ($paid + 0.005 >= $total ? 'paid' : 'partially_paid'));
    q('UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ? AND clinic_id = ?', [$paid, $status, $invoiceId, clinic_id()]);
}

/**
 * Keep a treatment plan's status in sync with its completed-session count.
 * Called after a session is created, edited or moved between plans, so editing the
 * final session to "completed" completes the plan, and un-completing a session on a
 * completed plan reopens it. Returns 'completed'/'active' when the status changed.
 */
function recount_treatment_plan(int $planId): ?string
{
    $plan = q_one('SELECT * FROM treatment_plans WHERE id = ? AND clinic_id = ?', [$planId, clinic_id()]);
    if (!$plan) {
        return null;
    }
    $done = (int)q_val(
        "SELECT COUNT(*) FROM therapy_sessions WHERE clinic_id = ? AND treatment_plan_id = ? AND status = 'completed'",
        [clinic_id(), $planId]
    );
    $newStatus = null;
    if ($done >= (int)$plan['planned_sessions'] && in_array($plan['status'], ['active', 'paused'], true)) {
        $newStatus = 'completed';
    } elseif ($done < (int)$plan['planned_sessions'] && $plan['status'] === 'completed') {
        $newStatus = 'active';
    }
    if ($newStatus !== null) {
        q('UPDATE treatment_plans SET status = ? WHERE id = ? AND clinic_id = ?', [$newStatus, $planId, clinic_id()]);
    }
    return $newStatus;
}

/** Friendly error when a value exceeds its VARCHAR column (strict-mode MySQL would throw). */
function too_long(string $label, string $value, int $max): ?string
{
    return mb_strlen($value) > $max ? $label . ' must be ' . $max . ' characters or less.' : null;
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function valid_time(string $time): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time);
}

/** Payment methods accepted at the counter (Nepal wallets first-class; legacy wallet/qr kept for old rows). */
function payment_methods(): array
{
    return [
        'cash' => 'Cash',
        'esewa' => 'eSewa',
        'khalti' => 'Khalti',
        'fonepay' => 'FonePay',
        'bank' => 'Bank transfer',
        'wallet' => 'Digital wallet (legacy)',
        'qr' => 'QR payment (legacy)',
        'other' => 'Other',
    ];
}

function payment_method_label(?string $method): string
{
    $methods = payment_methods();
    return $methods[$method] ?? ucwords(str_replace('_', ' ', (string)$method));
}

/** Digits-only phone for duplicate matching: +977-98…, 97798… and 98… compare equal. */
function normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) > 10 && substr($digits, 0, 3) === '977') {
        $digits = substr($digits, 3);
    }
    return $digits;
}

/**
 * Schema probes so new code degrades with a clear "run the migration" message
 * instead of a fatal error when deployed before database/migration-*.sql is applied.
 */
function db_table_exists(string $table): bool
{
    static $cache = [];
    if (!array_key_exists($table, $cache)) {
        try {
            $cache[$table] = (int)q_val(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            ) > 0;
        } catch (Throwable $ex) {
            $cache[$table] = false;
        }
    }
    return $cache[$table];
}

function db_column_exists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (!array_key_exists($key, $cache)) {
        try {
            $cache[$key] = (int)q_val(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            ) > 0;
        } catch (Throwable $ex) {
            $cache[$key] = false;
        }
    }
    return $cache[$key];
}

/** Neutralise spreadsheet formula injection (=, +, -, @, tab/CR prefixes) in CSV cells. */
function csv_cell($value)
{
    if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

function csv_row($out, array $row): void
{
    fputcsv($out, array_map('csv_cell', $row));
}

/** Rooms configured in Settings (comma separated), e.g. "Room 1, Room 2, Gym Area". */
function clinic_rooms(): array
{
    // Structured rooms table (Settings -> Departments & rooms) wins when it has
    // active rows; otherwise the historic comma-separated setting is used, so
    // pre-migration installs keep working unchanged.
    if (db_table_exists('clinic_rooms')) {
        try {
            $rows = q_all('SELECT name FROM clinic_rooms WHERE clinic_id = ? AND is_active = 1 ORDER BY name', [clinic_id()]);
            if ($rows) {
                return array_map(function ($r) { return $r['name']; }, $rows);
            }
        } catch (Throwable $ex) {
        }
    }
    $rooms = array_filter(array_map('trim', explode(',', setting('clinic_rooms', ''))), 'strlen');
    return array_values($rooms);
}
