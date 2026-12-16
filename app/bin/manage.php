<?php
declare(strict_types=1);

/**
 * Admin CLI — run from cPanel Terminal / SSH. Not reachable from the web.
 *
 *   php manage.php init
 *   php manage.php domain:add    <domain> <max_mb>
 *   php manage.php domain:set-max <domain> <max_mb>
 *   php manage.php domain:list
 *   php manage.php hr:add        <email> <domain> "<name>"
 *   php manage.php hr:reset-password <email>
 *   php manage.php hr:disable    <email>
 *   php manage.php hr:enable     <email>
 *   php manage.php hr:list
 *   php manage.php demo:seed     <domain>      (fake driver only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

$args = array_slice($argv, 1);
$cmd = array_shift($args) ?? 'help';

function out(string $msg): void
{
    fwrite(STDOUT, $msg . PHP_EOL);
}

function fail(string $msg): never
{
    fwrite(STDERR, "Error: $msg" . PHP_EOL);
    exit(1);
}

function arg(array $args, int $i, string $name): string
{
    if (!isset($args[$i]) || trim($args[$i]) === '') {
        fail("Missing argument <$name>. Run without arguments for help.");
    }
    return trim($args[$i]);
}

function positive_int(string $value, string $name): int
{
    if (!ctype_digit($value) || (int) $value <= 0) {
        fail("<$name> must be a positive whole number (MB).");
    }
    return (int) $value;
}

function require_domain(string $name): Domain
{
    return app_domains()->findByName($name) ?? fail("Domain '$name' not found. Add it with domain:add.");
}

function set_hr_active(string $email, bool $active): void
{
    $stmt = app_db()->prepare('UPDATE hr_users SET is_active = ? WHERE email = ?');
    $stmt->execute([$active ? 1 : 0, strtolower($email)]);
    $stmt->rowCount() || fail("HR user '$email' not found.");
    out(($active ? 'Enabled ' : 'Disabled ') . $email);
}

Db::migrate(app_db()); // idempotent, keeps schema up to date

switch ($cmd) {
    case 'init':
        out('Database ready at ' . app_config()['db_path']);
        break;

    case 'domain:add':
        $name = strtolower(arg($args, 0, 'domain'));
        $max = positive_int(arg($args, 1, 'max_mb'), 'max_mb');
        app_domains()->findByName($name) && fail("Domain '$name' already exists.");
        app_domains()->add($name, $max);
        out("Added $name with max storage " . fmt_mb($max));
        break;

    case 'domain:set-max':
        $domain = require_domain(arg($args, 0, 'domain'));
        $max = positive_int(arg($args, 1, 'max_mb'), 'max_mb');
        app_domains()->setMax($domain, $max);
        app_audit()->log($domain->id, 'admin-cli', 'set_max', $domain->name, "{$domain->maxStorageMb}MB -> {$max}MB");
        out("{$domain->name}: " . fmt_mb($domain->maxStorageMb) . ' -> ' . fmt_mb($max));
        break;

    case 'domain:list':
        foreach (app_domains()->all() as $d) {
            out(sprintf('%-30s max %s', $d->name, fmt_mb($d->maxStorageMb)));
        }
        break;

    case 'hr:add':
        $email = strtolower(arg($args, 0, 'email'));
        $domain = require_domain(arg($args, 1, 'domain'));
        $name = arg($args, 2, 'name');
        filter_var($email, FILTER_VALIDATE_EMAIL) || fail('Invalid email.');
        $password = generate_password();
        try {
            app_auth()->createUser($email, $name, $password, $domain);
        } catch (PDOException) {
            fail("HR user '$email' already exists.");
        }
        out("Created HR user $email for {$domain->name}");
        out("Password: $password");
        out('Send it securely and ask them to keep it safe.');
        break;

    case 'hr:reset-password':
        $email = strtolower(arg($args, 0, 'email'));
        $stmt = app_db()->prepare('SELECT id FROM hr_users WHERE email = ?');
        $stmt->execute([$email]);
        $id = $stmt->fetchColumn() ?: fail("HR user '$email' not found.");
        $password = generate_password();
        app_auth()->setPassword((int) $id, $password);
        out("New password for $email: $password");
        break;

    case 'hr:disable':
        set_hr_active(arg($args, 0, 'email'), false);
        break;

    case 'hr:enable':
        set_hr_active(arg($args, 0, 'email'), true);
        break;

    case 'hr:list':
        $rows = app_db()->query(
            'SELECT u.email, u.name, u.is_active, u.last_login_at, d.domain
             FROM hr_users u JOIN domains d ON d.id = u.domain_id ORDER BY d.domain, u.email'
        )->fetchAll();
        foreach ($rows as $r) {
            out(sprintf('%-32s %-24s %-22s %s  last login: %s',
                $r['email'], $r['domain'], $r['name'], $r['is_active'] ? 'active  ' : 'DISABLED', fmt_time($r['last_login_at'])));
        }
        break;

    case 'demo:seed':
        $mail = app_mail();
        $mail instanceof FakeMailProvider || fail("demo:seed only works with mail_driver = 'fake'.");
        $domain = require_domain(arg($args, 0, 'domain'));
        $people = ['ali.ahmad' => 1024, 'siti.nur' => 2048, 'admin' => 4096, 'finance' => 2048, 'intern01' => 512];
        foreach ($people as $local => $quota) {
            $email = "$local@{$domain->name}";
            try {
                $mail->createAccount($local, $domain->name, generate_password(), $quota);
            } catch (CpanelException) {
                // already seeded
            }
            $mail->setUsage($email, random_int(5, (int) ($quota * 0.9)) * 1048576);
        }
        $mail->setSuspended("intern01@{$domain->name}", true);
        // Fake 3 months of history so the monthly table has something to show.
        // Usage grows towards today's value so the trend chart has a shape.
        $usage = app_emails()->overview($domain);
        for ($d = 90; $d >= 0; $d -= 1) {
            $factor = min(1.0, 0.55 + 0.45 * (90 - $d) / 90 + random_int(-3, 3) / 100);
            $scaled = array_map(static fn (MailAccount $a) => new MailAccount(
                $a->email, (int) ($a->usedBytes * $factor), $a->quotaMb,
                $a->loginSuspended, $a->incomingSuspended, $a->outgoingSuspended,
            ), $usage->accounts);
            app_snapshots()->record(new DomainUsage($domain, $scaled), date('Y-m-d', strtotime("-$d days")));
        }
        out('Seeded demo mailboxes and snapshots for ' . $domain->name);
        break;

    default:
        out(<<<TXT
        Usage: php manage.php <command> [args]

          init                               Create/upgrade the database
          domain:add <domain> <max_mb>       Register a client domain
          domain:set-max <domain> <max_mb>   Change a domain's storage limit
          domain:list
          hr:add <email> <domain> "<name>"   Create an HR login (password is generated)
          hr:reset-password <email>
          hr:disable <email> | hr:enable <email>
          hr:list
          demo:seed <domain>                 Demo data (mail_driver = fake only)
        TXT);
}
