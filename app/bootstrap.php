<?php
declare(strict_types=1);

/**
 * Wires everything together. Both the web front controller and CLI scripts
 * require this file. Services are created lazily and reused per request.
 */

const APP_DIR = __DIR__;

spl_autoload_register(static function (string $class): void {
    $file = APP_DIR . '/src/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_DIR . '/src/helpers.php';

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = APP_DIR . '/config.php';
        if (!is_file($file)) {
            throw new RuntimeException('Missing app/config.php — copy config.example.php and fill it in.');
        }
        $config = require $file;
        date_default_timezone_set($config['timezone'] ?? 'UTC');
    }
    return $config;
}

function app_db(): PDO
{
    static $pdo = null;
    return $pdo ??= Db::connect(app_config()['db_path']);
}

function app_mail(): MailProvider
{
    static $mail = null;
    if ($mail === null) {
        $cfg = app_config();
        $mail = match ($cfg['mail_driver']) {
            'cpanel' => new CpanelClient(
                $cfg['cpanel']['host'],
                $cfg['cpanel']['user'],
                $cfg['cpanel']['token'],
                (bool) ($cfg['cpanel']['verify_tls'] ?? true),
                (int) ($cfg['cpanel']['timeout'] ?? 20),
                (string) ($cfg['webmail']['host'] ?? ''),
            ),
            'fake' => new FakeMailProvider($cfg['fake_file']),
            default => throw new RuntimeException('Unknown mail_driver: ' . $cfg['mail_driver']),
        };
    }
    return $mail;
}

function app_audit(): Audit
{
    static $audit = null;
    return $audit ??= new Audit(app_db());
}

function app_domains(): Domains
{
    static $domains = null;
    return $domains ??= new Domains(app_db());
}

function app_snapshots(): Snapshots
{
    static $snapshots = null;
    return $snapshots ??= new Snapshots(app_db());
}

function app_auth(): Auth
{
    static $auth = null;
    $cfg = app_config();
    return $auth ??= new Auth(
        app_db(),
        (int) $cfg['login_max_attempts'],
        (int) $cfg['login_window_minutes'],
        (int) $cfg['session_idle_minutes'],
    );
}

function app_emails(): EmailService
{
    static $svc = null;
    $cfg = app_config();
    return $svc ??= new EmailService(
        app_mail(),
        app_audit(),
        $cfg['lock_dir'],
        (int) $cfg['min_password_length'],
        (int) $cfg['min_quota_mb'],
        (string) ($cfg['webmail']['default_app'] ?? ''),
    );
}

/**
 * New-mailbox password. The pattern lives ONLY in config.php ('password_format');
 * if it is empty, fall back to a fully random password.
 */
function app_new_mail_password(): string
{
    $cfg = app_config();
    $format = (string) ($cfg['password_format'] ?? '');
    if ($format === '') {
        return generate_password();
    }
    return generate_formatted_password($format, (string) ($cfg['password_symbols'] ?? '!@#$%&*?'));
}
