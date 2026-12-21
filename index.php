<?php
require_once __DIR__ . '/includes/bootstrap.php';
redirect(current_user() ? 'modules/dashboard/' : 'auth/login.php');
