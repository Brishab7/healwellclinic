<?php
// Central role-based access control. Every module checks permissions on the SERVER;
// hiding a button in the UI is never treated as security.
//
// Roles (2026-12-21 advanced): admin, doctor, receptionist, accountant, staff.
// Exactly five roles exist.
// Design notes:
//  - Clinical data (medical history, physio assessment, treatment plans) stays with
//    admin + doctor only. Receptionist/accountant/staff never get patients.clinical.
//  - Money: accountant can bill/collect and run financial reports/expenses, but only
//    admin can cancel/refund an invoice, manage users/settings, or take a backup.
//  - Equipment & Supplies stock is owned by admin + staff (view and manage).
//  - BI: admin + accountant see finance metrics; doctor sees own operational
//    metrics only (enforced again inside modules/bi and includes/bi.php).
//  - Attendance marking: admin + receptionist; leave approval: admin only.

function user_roles(): array
{
    return ['admin', 'doctor', 'receptionist', 'accountant', 'staff'];
}

function role_label(string $role): string
{
    $labels = [
        'admin' => 'Admin',
        'doctor' => 'Doctor / Physiotherapist',
        'receptionist' => 'Receptionist',
        'accountant' => 'Accountant',
        'staff' => 'Staff',
    ];
    return $labels[$role] ?? ucfirst($role);
}

function permission_matrix(): array
{
    $all = user_roles();
    return [
        // permission              roles allowed
        'dashboard.view'        => $all,
        'patients.view'         => $all, // basic identity/contact only; clinical is separate
        'patients.manage'       => ['admin', 'receptionist'],
        'patients.clinical'     => ['admin', 'doctor'],              // medical history / clinical notes
        'appointments.view'     => ['admin', 'doctor', 'receptionist', 'staff'],
        'appointments.manage'   => ['admin', 'doctor', 'receptionist'],
        'queue.view'            => ['admin', 'doctor', 'receptionist', 'staff'],
        'queue.manage'          => ['admin', 'doctor', 'receptionist'], // doctor: own queue only
        'doctors.view'          => $all,
        'doctors.manage'        => ['admin'],
        'treatments.view'       => ['admin', 'doctor'],
        'treatments.manage'     => ['admin', 'doctor'],
        'physio.view'           => ['admin', 'doctor'],
        'physio.manage'         => ['admin', 'doctor'],
        'exercises.view'        => ['admin', 'doctor', 'receptionist', 'staff'],
        'exercises.manage'      => ['admin', 'doctor'],
        'services.view'         => $all,
        'services.manage'       => ['admin'],
        'billing.view'          => ['admin', 'receptionist', 'accountant'],
        'billing.manage'        => ['admin', 'receptionist', 'accountant'],
        'billing.cancel'        => ['admin'],
        'documents.view'        => ['admin', 'doctor'],
        'documents.manage'      => ['admin', 'doctor'],
        'expenses.view'         => ['admin', 'accountant'],
        'expenses.manage'       => ['admin', 'accountant'],
        'staff.view'            => ['admin', 'accountant'],           // includes salary figures
        'staff.manage'          => ['admin'],
        'attendance.view'       => $all,
        'attendance.manage'     => ['admin', 'receptionist'],        // mark daily attendance, file leave
        'attendance.approve'    => ['admin'],                        // approve/reject leave
        'inventory.view'        => ['admin', 'staff'],               // Equipment & Supplies
        'inventory.manage'      => ['admin', 'staff'],
        'reports.financial'     => ['admin', 'accountant'],
        'reports.operational'   => ['admin', 'doctor'],
        'bi.view'               => ['admin', 'accountant', 'doctor'], // doctor: own, no finance
        'communications.view'   => ['admin', 'doctor', 'receptionist', 'accountant'],
        'communications.manage' => ['admin', 'doctor', 'receptionist'],
        'tasks.view'            => $all,
        'tasks.manage'          => ['admin', 'receptionist'],         // create/assign; assignee updates own
        'announcements.view'    => $all,
        'announcements.manage'  => ['admin'],
        'portal.view'           => ['admin', 'doctor', 'receptionist'],
        'portal.manage'         => ['admin', 'receptionist'],
        'settings.manage'       => ['admin'],
        'users.manage'          => ['admin'],
        'backup.manage'         => ['admin'],
        'activity.view'         => ['admin'],
        'notifications.view'    => $all,
        'finance.summary'       => ['admin', 'accountant'],           // revenue / outstanding totals
    ];
}

function can(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $roles = permission_matrix()[$permission] ?? [];
    return in_array($user['role'], $roles, true);
}

function require_perm(string $permission): void
{
    require_login();
    if (!can($permission)) {
        http_response_code(403);
        $pageTitle = 'Access denied';
        $activeNav = '';
        include __DIR__ . '/header.php';
        echo '<div class="card empty-state"><h2>403 — Access denied</h2>'
            . '<p>Your role (' . e(role_label((string)current_user()['role'])) . ') does not have permission for this area. '
            . 'Ask the clinic admin if you need access.</p>'
            . '<p><a class="btn btn-primary" href="' . e(url('modules/dashboard/')) . '">Back to dashboard</a></p></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
}
