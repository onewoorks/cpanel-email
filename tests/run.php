<?php
declare(strict_types=1);

/**
 * Dependency-free test runner: php tests/run.php
 * Uses an in-memory SQLite DB and FakeMailProvider — never touches cPanel.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  ✓ $name\n";
    } catch (Throwable $ex) {
        $failed++;
        echo "  ✗ $name\n      " . get_class($ex) . ': ' . $ex->getMessage() . "\n";
    }
}

function assert_true(bool $cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assert_throws(string $class, callable $fn, ?string $contains = null): void
{
    try {
        $fn();
    } catch (Throwable $ex) {
        assert_true($ex instanceof $class, "expected $class, got " . get_class($ex) . ': ' . $ex->getMessage());
        if ($contains !== null) {
            assert_true(str_contains($ex->getMessage(), $contains), "message '{$ex->getMessage()}' lacks '$contains'");
        }
        return;
    }
    throw new RuntimeException("expected $class, nothing thrown");
}

/** Fresh world per test. */
function world(int $maxMb = 3000): array
{
    $db = Db::connect(':memory:');
    Db::migrate($db);
    $domain = (new Domains($db))->add('client.com', $maxMb);
    $mail = new FakeMailProvider();
    $svc = new EmailService($mail, new Audit($db), sys_get_temp_dir() . '/email-portal-test-locks');
    return [$svc, $domain, $mail, $db];
}

const PW = 'Str0ngPassword!';

echo "EmailService\n";

test('create within quota succeeds and is audited', function () {
    [$svc, $domain, , $db] = world();
    $email = $svc->create($domain, 'hr@client.com', 'Ali.Ahmad', PW, 1000);
    assert_true($email === 'ali.ahmad@client.com', $email);
    $usage = $svc->overview($domain);
    assert_true($usage->allocatedMb === 1000);
    assert_true((int) $db->query('SELECT COUNT(*) FROM audit_log')->fetchColumn() === 1);
});

test('create over domain max is rejected', function () {
    [$svc, $domain] = world(3000);
    $svc->create($domain, 'hr', 'a', PW, 2000);
    assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', 'b', PW, 1500), 'tidak cukup');
    $svc->create($domain, 'hr', 'c', PW, 1000); // exactly fills the domain
    assert_true($svc->overview($domain)->unallocatedMb() === 0);
});

test('duplicate email is rejected', function () {
    [$svc, $domain] = world();
    $svc->create($domain, 'hr', 'a', PW, 100);
    assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', 'A', PW, 100), 'sudah wujud');
});

test('invalid local part is rejected', function () {
    [$svc, $domain] = world();
    foreach (['', '.ali', 'ali.', 'a..b', 'ali@evil.com', 'ali ahmad', 'a/b'] as $bad) {
        assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', $bad, PW, 100));
    }
});

test('weak password and tiny quota are rejected', function () {
    [$svc, $domain] = world();
    assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', 'a', 'short1A', 100), 'Kata laluan');
    assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', 'a', 'alllowercase123', 100));
    assert_throws(ValidationException::class, fn () => $svc->create($domain, 'hr', 'a', PW, 10), 'minimum');
});

test('generated passwords always pass the strength rule', function () {
    [$svc, $domain] = world(100000);
    for ($i = 0; $i < 50; $i++) {
        $svc->create($domain, 'hr', "u$i", generate_password(), 50);
    }
    assert_true(count($svc->overview($domain)->accounts) === 50);
});

test('deactivate suspends login, incoming and outgoing; activate restores all', function () {
    [$svc, $domain] = world();
    $svc->create($domain, 'hr', 'a', PW, 100);
    $svc->setActive($domain, 'hr', 'a@client.com', false);
    $a = $svc->overview($domain)->find('a@client.com');
    assert_true($a->loginSuspended && $a->incomingSuspended && $a->outgoingSuspended === true);
    assert_true(!$a->isActive() && $a->isFullySuspended() && !$a->isPartiallySuspended());
    assert_true(count($svc->overview($domain)->accounts) === 1, 'mailbox must not be deleted');
    $svc->setActive($domain, 'hr', 'A@Client.com', true);
    assert_true($svc->overview($domain)->find('a@client.com')->isActive());
});

test('partial suspension is detected (e.g. old login+incoming only)', function () {
    $old = new MailAccount('a@x.com', 0, 100, true, true, false);
    assert_true(!$old->isActive() && $old->isPartiallySuspended());
    $unknown = new MailAccount('b@x.com', 0, 100, true, true, null); // cPanel did not report outgoing
    assert_true($unknown->isFullySuspended());
    assert_true((new MailAccount('c@x.com', 0, 100, false, false, true))->isPartiallySuspended());
});

test('password pattern expands tokens and passes strength rule', function () {
    [$svc, $domain] = world(100000);
    $format = 'test@{year}{symbol}{digits:5}{symbol}'; // dummy pattern; the real one is in config.php only
    for ($i = 0; $i < 30; $i++) {
        $pw = generate_formatted_password($format, '!@#$%&*?');
        assert_true((bool) preg_match('/^test@' . date('Y') . '[!@#$%&*?]\d{5}[!@#$%&*?]$/', $pw), $pw);
        $svc->create($domain, 'hr', "p$i", $pw, 50);
    }
});

test('default webmail is set to roundcube and audited', function () {
    $db = Db::connect(':memory:');
    Db::migrate($db);
    $domain = (new Domains($db))->add('client.com', 3000);
    $mail = new FakeMailProvider();
    $svc = new EmailService($mail, new Audit($db), sys_get_temp_dir() . '/email-portal-test-locks', 12, 50, 'roundcube');
    $email = $svc->create($domain, 'hr', 'a', PW, 100);
    $svc->applyDefaultWebmail($domain, 'hr', $email);
    assert_true($mail->webmailApp('a@client.com') === 'roundcube');
    assert_true((int) $db->query("SELECT COUNT(*) FROM audit_log WHERE action = 'set_webmail'")->fetchColumn() === 1);
});

test('cannot touch an email from another domain', function () {
    [$svc, $domain, $mail] = world();
    $mail->createAccount('boss', 'other.com', PW, 100);
    assert_throws(ValidationException::class, fn () => $svc->setActive($domain, 'hr', 'boss@other.com', false), 'bukan milik');
    assert_throws(ValidationException::class, fn () => $svc->resetPassword($domain, 'hr', 'boss@other.com', PW));
    assert_throws(ValidationException::class, fn () => $svc->changeQuota($domain, 'hr', 'boss@other.com', 100));
});

test('change quota respects domain max and current usage', function () {
    [$svc, $domain, $mail] = world(3000);
    $svc->create($domain, 'hr', 'a', PW, 1000);
    $svc->create($domain, 'hr', 'b', PW, 1000);
    $svc->changeQuota($domain, 'hr', 'a@client.com', 2000); // 2000 + 1000 = 3000 OK
    assert_throws(ValidationException::class, fn () => $svc->changeQuota($domain, 'hr', 'a@client.com', 2001), 'Maksimum');

    $mail->setUsage('b@client.com', 600 * 1048576);
    assert_throws(ValidationException::class, fn () => $svc->changeQuota($domain, 'hr', 'b@client.com', 500), 'sedang digunakan');
    $svc->changeQuota($domain, 'hr', 'b@client.com', 600);
    assert_true($svc->overview($domain)->allocatedMb === 2600);
});

test('unlimited accounts are counted separately', function () {
    $domain = new Domain(1, 'x.com', 1000);
    $usage = new DomainUsage($domain, [
        new MailAccount('a@x.com', 100, 500, false, false),
        new MailAccount('b@x.com', 200, null, false, false),
        new MailAccount('c@x.com', 0, 100, true, true),
    ]);
    assert_true($usage->allocatedMb === 600 && $usage->unlimitedCount === 1);
    assert_true($usage->activeCount === 2 && $usage->usedBytes === 300 && $usage->unallocatedMb() === 400);
});

echo "Auth\n";

test('login works, wrong password fails, then rate limit kicks in', function () {
    [, $domain, , $db] = world();
    $auth = new Auth($db, 3, 15, 30);
    $auth->createUser('HR@client.com', 'HR', PW, $domain);
    $_SESSION = [];
    assert_true(@$auth->attempt('hr@client.com', PW) === true, 'valid login'); // @: no session in CLI
    assert_true($auth->user()['domain'] === 'client.com');
    $auth->logout();
    for ($i = 0; $i < 3; $i++) {
        assert_true(@$auth->attempt('hr@client.com', 'wrong') === false);
    }
    assert_throws(ValidationException::class, fn () => @$auth->attempt('hr@client.com', PW), 'Terlalu banyak');
});

test('unknown user fails without error', function () {
    [, , , $db] = world();
    assert_true((new Auth($db))->attempt('nobody@x.com', PW) === false);
});

echo "Snapshots\n";

test('snapshot upserts per day and monthly picks the peak', function () {
    [$svc, $domain, $mail, $db] = world();
    $snaps = new Snapshots($db);
    $svc->create($domain, 'hr', 'a', PW, 1000);
    $mail->setUsage('a@client.com', 100 * 1048576);
    $snaps->record($svc->overview($domain), '2026-11-01');
    $mail->setUsage('a@client.com', 300 * 1048576);
    $snaps->record($svc->overview($domain), '2026-11-02');
    $snaps->record($svc->overview($domain), '2026-11-02'); // same day again
    $mail->setUsage('a@client.com', 200 * 1048576);
    $snaps->record($svc->overview($domain), '2026-12-01');

    assert_true(count($snaps->all($domain->id)) === 3);
    $monthly = $snaps->monthly($domain->id);
    assert_true($monthly[0]['month'] === '2026-12' && $monthly[1]['month'] === '2026-11');
    assert_true((int) $monthly[1]['peak_used_bytes'] === 300 * 1048576);
});

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
