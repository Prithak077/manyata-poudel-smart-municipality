<?php
/**
 * Smart Municipality - configuration
 *
 * For XAMPP the defaults below work as they are: MySQL on localhost:3306,
 * user "root" with no password. Change them here if your setup differs.
 * (Each value can also be set with an environment variable, which is how
 * the hosted copy is configured.)
 */

// ---- Database ---------------------------------------------------------
define('DB_HOST', getenv('SM_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('SM_DB_PORT') ?: '3306');
define('DB_NAME', getenv('SM_DB_NAME') ?: 'smart_municipality');
define('DB_USER', getenv('SM_DB_USER') ?: 'root');
define('DB_PASS', getenv('SM_DB_PASS') !== false ? getenv('SM_DB_PASS') : '');

// ---- Municipality details (shown on pages and certificates) ------------
define('APP_NAME', 'Smart Municipality');
define('MUNICIPALITY_NAME', 'Smart Municipality');
define('MUNICIPALITY_OFFICE', 'Office of the Municipal Executive');
define('MUNICIPALITY_ADDRESS', 'Kathmandu, Bagmati Province, Nepal');
define('MUNICIPALITY_PHONE', '01-4000000');
define('MUNICIPALITY_EMAIL', 'info@smartmunicipality.gov.np');
define('TOTAL_WARDS', 32);

// ---- Uploads ----------------------------------------------------------
define('UPLOAD_DIR', __DIR__ . '/../uploads');
define('UPLOAD_MAX_BYTES', 2 * 1024 * 1024); // 2 MB per file
define('UPLOAD_ALLOWED', [                  // extension => MIME type
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
]);

// ---- Security ---------------------------------------------------------
define('SESSION_IDLE_SECONDS', 30 * 60); // log out after 30 minutes idle
define('LOGIN_MAX_ATTEMPTS', 5);         // failed logins allowed ...
define('LOGIN_LOCK_MINUTES', 15);        // ... within this many minutes

// Show PHP errors while developing; set to false on a live server
define('APP_DEBUG', getenv('SM_DEBUG') !== false ? getenv('SM_DEBUG') === '1' : true);

date_default_timezone_set('Asia/Kathmandu');
