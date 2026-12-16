<?php
/**
 * Copy this file to config.php and fill in the values.
 * config.php holds your cPanel API token — keep it OUTSIDE public_html
 * and never commit it to git.
 */
return [
    'app_name' => 'Portal Email',
    'timezone' => 'Asia/Kuala_Lumpur',

    // 'cpanel' = real cPanel UAPI, 'fake' = local JSON file (for demo/dev only)
    'mail_driver' => 'cpanel',

    'cpanel' => [
        // Use the server hostname that has a valid SSL cert, port 2083.
        'host'       => 'https://server.example.com:2083',
        'user'       => 'cpanelusername',
        'token'      => 'PASTE_YOUR_API_TOKEN_HERE',
        'verify_tls' => true,   // keep true in production
        'timeout'    => 20,
    ],

    // Webmail: new mailboxes open straight into this client after login.
    // host = webmail URL (port 2096, or the webmail.DOMAIN proxy). Set default_app to '' to skip.
    'webmail' => [
        'host'        => 'https://server.example.com:2096',
        'default_app' => 'roundcube',
    ],

    'db_path'   => __DIR__ . '/../storage/portal.sqlite',
    'lock_dir'  => __DIR__ . '/../storage/locks',
    'fake_file' => __DIR__ . '/../storage/fake_mail.json',

    'session_name'         => 'emailportal',
    'session_idle_minutes' => 30,
    'login_max_attempts'   => 5,
    'login_window_minutes' => 15,

    'min_password_length' => 12,
    // Default password for new mailboxes / reset when HR leaves the field empty.
    // Tokens: {year} {symbol} {digits:N}. Set your real pattern in config.php ONLY —
    // never put it in this example file. Empty = fully random password.
    'password_format'     => '',
    'password_symbols'    => '!@#$%&*?',
    'min_quota_mb'        => 50,
    'default_quota_mb'    => 1024,
];
