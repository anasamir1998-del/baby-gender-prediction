<?php
/**
 * Environment configuration template.
 * Copy this file to `env.php` on the server and fill in real production values.
 * NEVER commit `env.php` to Git.
 */

return [
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'your_database_name',
    'DB_USER' => 'your_database_user',
    'DB_PASS' => 'your_strong_database_password',

    // Tap Payments Secret Key
    'TAP_SECRET_KEY' => '',

    // Application timezone (e.g., Asia/Riyadh, Africa/Cairo)
    'APP_TIMEZONE' => 'Asia/Riyadh',

    // Optional CORS allowed origin (e.g., https://yourdomain.com). Leave empty for same-origin only.
    'ALLOWED_ORIGIN' => '',

    // Secret token required to run public/api/migrate.php over HTTP
    'SETUP_TOKEN' => '',

    // Optional initial admin account seeded by migrate.php
    'ADMIN_EMAIL' => '',
    'ADMIN_PASSWORD' => '',
];
