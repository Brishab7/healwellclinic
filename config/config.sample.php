<?php
// Copy to config.php (setup.php creates it automatically) and fill in your database details.
// NEVER commit config.php or share it: it contains your database password.
return [
    'db_host' => 'localhost',
    'db_name' => 'healwell_clinic',
    'db_user' => 'root',
    'db_pass' => '',
    'db_charset' => 'utf8mb4',
    'timezone' => 'Asia/Kathmandu',
    'max_upload_bytes' => 5 * 1024 * 1024, // 5 MB per document/photo
];
