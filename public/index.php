<?php
declare(strict_types=1);

/**
 * Front controller. This is the ONLY PHP file inside public_html.
 * Everything else (code, config with the API token, SQLite DB) lives outside it.
 *
 * Default layout on cPanel:
 *   /home/USER/email-portal/app/        <- code + config.php
 *   /home/USER/email-portal/storage/    <- sqlite + locks
 *   /home/USER/public_html/portal/      <- contents of this public/ folder
 * Adjust $appDir below if your layout differs.
 */
$appDir = getenv('EMAIL_PORTAL_APP') ?: dirname(__DIR__, 2) . '/email-portal/app';
if (!is_file($appDir . '/bootstrap.php')) {
    $appDir = dirname(__DIR__) . '/app'; // local dev layout (repo root)
}
require $appDir . '/bootstrap.php';

ini_set('display_errors', '0');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'");

$cfg = app_config();
session_name($cfg['session_name']);
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$route = (string) ($_GET['r'] ?? 'dashboard');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$auth = app_auth();

try {
    if ($method === 'POST') {
        Csrf::verify($_POST['_csrf'] ?? null);
    }

    // ---- Public routes -------------------------------------------------
    if ($route === 'login') {
        if ($auth->user()) {
            redirect('dashboard');
        }
        if ($method === 'POST') {
            try {
                if ($auth->attempt((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''))) {
                    redirect('dashboard');
                }
                flash('error', 'Email atau kata laluan salah.');
            } catch (ValidationException $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('login');
        }
        render('login', ['title' => 'Log masuk']);
        exit;
    }

    // ---- Everything below requires login --------------------------------
    $user = $auth->user();
    if ($user === null) {
        redirect('login');
    }
    $domain = new Domain((int) $user['domain_id'], $user['domain'], (int) $user['max_storage_mb']);
    $actor = $user['email'];
    $emails = app_emails();

    // Runs a POST action; user-facing errors become flash messages.
    $action = static function (callable $fn): never {
        try {
            $fn();
        } catch (ValidationException | CpanelException $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('dashboard');
    };

    switch ("$method $route") {
        case 'GET dashboard':
            $usage = null;
            $loadError = null;
            try {
                $usage = $emails->overview($domain);
            } catch (CpanelException $ex) {
                $loadError = $ex->getMessage();
            }
            render('dashboard', [
                'title'     => 'Dashboard',
                'user'      => $user,
                'domain'    => $domain,
                'usage'     => $usage,
                'loadError' => $loadError,
                'monthly'   => app_snapshots()->monthly($domain->id),
                'daily'     => app_snapshots()->daily($domain->id, 30),
                'audit'     => app_audit()->recent($domain->id),
                'activity'  => app_audit()->dailyCounts($domain->id, 14),
                'actions'   => app_audit()->actionCounts($domain->id, 30),
                'webmailUrl' => (string) ($cfg['webmail']['host'] ?? ''),
                'passwordFormat' => (string) ($cfg['password_format'] ?? ''),
                'defaultQuota' => (int) $cfg['default_quota_mb'],
                'minQuota'  => (int) $cfg['min_quota_mb'],
            ]);
            break;

        case 'POST create':
            $action(function () use ($emails, $domain, $actor) {
                $typed = (string) ($_POST['password'] ?? '');
                $password = $typed !== '' ? $typed : app_new_mail_password();
                $email = $emails->create($domain, $actor, (string) ($_POST['local_part'] ?? ''), $password, (int) ($_POST['quota_mb'] ?? 0));
                // Only reveal the password if WE generated it; shown once, then gone.
                flash('success', "Email $email berjaya dicipta.", $typed === '' ? $password : null);
                try {
                    $emails->applyDefaultWebmail($domain, $actor, $email);
                } catch (CpanelException $ex) {
                    error_log('[email-portal] default webmail: ' . $ex->getMessage());
                    flash('warn', "Email dicipta, tetapi Roundcube tidak dapat dijadikan default: {$ex->getMessage()}");
                }
            });

        case 'POST toggle':
            $action(function () use ($emails, $domain, $actor) {
                $active = ($_POST['active'] ?? '') === '1';
                $email = (string) ($_POST['email'] ?? '');
                $emails->setActive($domain, $actor, $email, $active);
                flash('success', $active
                    ? "$email telah diaktifkan semula."
                    : "$email telah dinyahaktifkan sepenuhnya (log masuk, terima & hantar email). Data mailbox masih disimpan.");
            });

        case 'POST password':
            $action(function () use ($emails, $domain, $actor) {
                $typed = (string) ($_POST['password'] ?? '');
                $password = $typed !== '' ? $typed : app_new_mail_password();
                $email = (string) ($_POST['email'] ?? '');
                $emails->resetPassword($domain, $actor, $email, $password);
                flash('success', "Kata laluan $email telah ditukar.", $typed === '' ? $password : null);
            });

        case 'POST quota':
            $action(function () use ($emails, $domain, $actor) {
                $email = (string) ($_POST['email'] ?? '');
                $emails->changeQuota($domain, $actor, $email, (int) ($_POST['quota_mb'] ?? 0));
                flash('success', "Quota $email telah dikemaskini.");
            });

        case 'GET export':
            $filename = sprintf('storage-%s-%s.csv', $domain->name, date('Ymd'));
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['tarikh', 'digunakan_mb', 'diperuntukkan_mb', 'had_domain_mb', 'jumlah_akaun', 'akaun_aktif']);
            foreach (app_snapshots()->all($domain->id) as $row) {
                fputcsv($out, [
                    $row['snapshot_date'],
                    round($row['used_bytes'] / 1048576, 1),
                    $row['allocated_mb'],
                    $row['max_storage_mb'],
                    $row['account_count'],
                    $row['active_count'],
                ]);
            }
            fclose($out);
            break;

        case 'POST logout':
            $auth->logout();
            flash('success', 'Anda telah log keluar.');
            redirect('login');

        default:
            http_response_code(404);
            echo 'Not found';
    }
} catch (CsrfException) {
    flash('error', 'Sesi tamat tempoh. Sila cuba semula.');
    redirect($auth->user() ? 'dashboard' : 'login');
} catch (Throwable $ex) {
    error_log('[email-portal] ' . $ex);
    http_response_code(500);
    echo 'Ralat sistem. Sila hubungi admin.';
}
