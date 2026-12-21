<?php
// Advanced clinic operations helpers (2026-12-21): departments/rooms/holidays,
// login history, persistent notifications, communication log, queue vocabulary.
// Every helper degrades quietly when its table is not installed yet (code may be
// deployed before database/migration-2026-12-21-advanced.sql is imported), so
// existing flows never fatal on a pre-migration database.

function body_regions(): array
{
    return ['Neck', 'Shoulder', 'Elbow', 'Wrist / Hand', 'Upper back', 'Lower back',
        'Hip / Pelvis', 'Knee', 'Ankle / Foot', 'Chest / Ribs', 'Head / TMJ',
        'Neurological', 'Post-surgical', 'Sports injury', 'General / Other'];
}

function queue_statuses(): array
{
    return [
        'not_arrived' => 'Not arrived',
        'waiting' => 'Waiting',
        'called' => 'Called',
        'in_room' => 'In room',
        'in_treatment' => 'In treatment',
        'completed' => 'Completed',
        'left' => 'Left without treatment',
        'no_show' => 'No-show',
    ];
}

function payment_types(): array
{
    return [
        'payment' => 'Payment',
        'advance' => 'Advance payment',
        'refund' => 'Refund',
        'adjustment' => 'Adjustment',
    ];
}

function clinic_departments(): array
{
    if (!db_table_exists('clinic_departments')) {
        return [];
    }
    try {
        return q_all('SELECT * FROM clinic_departments WHERE clinic_id = ? AND is_active = 1 ORDER BY name', [clinic_id()]);
    } catch (Throwable $ex) {
        return [];
    }
}

/** Holiday row for a date (closed or special-hours note), or null. */
function clinic_holiday_on(string $date): ?array
{
    if (!db_table_exists('clinic_holidays') || !valid_date($date)) {
        return null;
    }
    try {
        return q_one('SELECT * FROM clinic_holidays WHERE clinic_id = ? AND holiday_date = ?', [clinic_id(), $date]);
    } catch (Throwable $ex) {
        return null;
    }
}

/**
 * Append a login-history row. Never throws: auth must work even before the
 * advanced migration is applied. Passwords are never recorded.
 */
function record_login_history(string $event, string $email, ?int $userId = null, ?int $clinicId = null): void
{
    try {
        if (!db_table_exists('login_history')) {
            return;
        }
        q('INSERT INTO login_history (clinic_id, user_id, email, event, ip_address, user_agent)
           VALUES (?, ?, ?, ?, ?, ?)',
            [$clinicId ?: clinic_id(), $userId, mb_substr($email, 0, 190), $event,
             $_SERVER['REMOTE_ADDR'] ?? null,
             mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null]);
    } catch (Throwable $ex) {
        // History must never break login/logout.
    }
}

/** Create a persistent in-app notification for one user (read/unread tracked). */
function notify_user(int $userId, string $title, string $body = '', string $link = '', string $type = 'info'): void
{
    try {
        if (!db_table_exists('user_notifications') || $userId <= 0) {
            return;
        }
        q('INSERT INTO user_notifications (clinic_id, user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?, ?)',
            [clinic_id(), $userId, $type, mb_substr($title, 0, 190), mb_substr($body, 0, 500) ?: null,
             mb_substr($link, 0, 255) ?: null]);
    } catch (Throwable $ex) {
    }
}

/** Notify every active user of a role (role must be one of the five). */
function notify_role(string $role, string $title, string $body = '', string $link = '', string $type = 'info'): void
{
    if (!in_array($role, user_roles(), true) || !db_table_exists('user_notifications')) {
        return;
    }
    try {
        foreach (q_all('SELECT id FROM users WHERE clinic_id = ? AND role = ? AND is_active = 1', [clinic_id(), $role]) as $u) {
            notify_user((int)$u['id'], $title, $body, $link, $type);
        }
    } catch (Throwable $ex) {
    }
}

function unread_notifications_count(): int
{
    $user = current_user();
    if (!$user || !db_table_exists('user_notifications')) {
        return 0;
    }
    try {
        return (int)q_val('SELECT COUNT(*) FROM user_notifications WHERE clinic_id = ? AND user_id = ? AND is_read = 0',
            [clinic_id(), $user['id']]);
    } catch (Throwable $ex) {
        return 0;
    }
}

/**
 * Log a patient communication. This records that contact happened / is planned;
 * it never claims an SMS/WhatsApp was delivered (no provider is integrated).
 */
function log_communication(?int $patientId, string $channel, string $direction, string $subject, string $message, string $status = 'logged'): void
{
    try {
        if (!db_table_exists('communication_logs')) {
            return;
        }
        $user = current_user();
        q('INSERT INTO communication_logs (clinic_id, patient_id, channel, direction, subject, message, status, created_by)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [clinic_id(), $patientId, $channel, $direction, mb_substr($subject, 0, 190),
             $message !== '' ? $message : null, $status, $user['id'] ?? null]);
    } catch (Throwable $ex) {
    }
}

/** Active announcements visible to the current role (audience null = everyone). */
function active_announcements(int $limit = 5): array
{
    $user = current_user();
    if (!$user || !db_table_exists('announcements')) {
        return [];
    }
    try {
        return q_all(
            'SELECT a.*, u.name AS author FROM announcements a LEFT JOIN users u ON u.id = a.created_by
             WHERE a.clinic_id = ? AND a.is_active = 1
               AND (a.audience_role IS NULL OR a.audience_role = ?)
               AND (a.starts_on IS NULL OR a.starts_on <= CURDATE())
               AND (a.ends_on IS NULL OR a.ends_on >= CURDATE())
             ORDER BY a.is_pinned DESC, a.id DESC LIMIT ' . max(1, $limit),
            [clinic_id(), $user['role']]
        );
    } catch (Throwable $ex) {
        return [];
    }
}

/** Open tasks assigned to me or to my role (for dashboard / notifications). */
function my_open_tasks_count(): int
{
    $user = current_user();
    if (!$user || !db_table_exists('staff_tasks')) {
        return 0;
    }
    try {
        return (int)q_val(
            "SELECT COUNT(*) FROM staff_tasks WHERE clinic_id = ? AND status IN ('pending','in_progress')
             AND (assigned_to = ? OR (assigned_to IS NULL AND assigned_role = ?))",
            [clinic_id(), $user['id'], $user['role']]
        );
    } catch (Throwable $ex) {
        return 0;
    }
}
