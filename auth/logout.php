<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/dashboard/');
}
verify_csrf();
logout_user();
session_start();
flash('success', 'You have been logged out.');
redirect('auth/login.php');
