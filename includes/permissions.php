<?php
// Central role-based access control. Every module checks permissions on the SERVER;
// hiding a button in the UI is never treated as security.

function permission_matrix(): array
{
    return [
        // permission              admin  doctor  receptionist
        'dashboard.view'        => ['admin', 'doctor', 'receptionist'],
        'patients.view'         => ['admin', 'doctor', 'receptionist'],
        'patients.manage'       => ['admin', 'receptionist'],
        'patients.clinical'     => ['admin', 'doctor'],              // medical history / clinical notes
        'appointments.view'     => ['admin', 'doctor', 'receptionist'],
        'appointments.manage'   => ['admin', 'doctor', 'receptionist'],
        'doctors.view'          => ['admin', 'doctor', 'receptionist'],
        'doctors.manage'        => ['admin'],
        'treatments.view'       => ['admin', 'doctor'],
        'treatments.manage'     => ['admin', 'doctor'],
        'services.view'         => ['admin', 'doctor', 'receptionist'],
        'services.manage'       => ['admin'],
        'billing.view'          => ['admin', 'receptionist'],
        'billing.manage'        => ['admin', 'receptionist'],
        'billing.cancel'        => ['admin'],
        'documents.view'        => ['admin', 'doctor'],
        'documents.manage'      => ['admin', 'doctor'],
        'expenses.view'         => ['admin'],
        'expenses.manage'       => ['admin'],
        'staff.view'            => ['admin'],
        'staff.manage'          => ['admin'],
        'reports.financial'     => ['admin'],
        'reports.operational'   => ['admin', 'doctor'],
        'settings.manage'       => ['admin'],
        'users.manage'          => ['admin'],
        'backup.manage'         => ['admin'],
        'activity.view'         => ['admin'],
        'notifications.view'    => ['admin', 'doctor', 'receptionist'],
        'finance.summary'       => ['admin'],                          // revenue / outstanding totals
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
            . '<p>Your role (' . e(current_user()['role']) . ') does not have permission for this area. '
            . 'Ask the clinic admin if you need access.</p>'
            . '<p><a class="btn btn-primary" href="' . e(url('modules/dashboard/')) . '">Back to dashboard</a></p></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
}
