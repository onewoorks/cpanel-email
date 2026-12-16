<?php
declare(strict_types=1);

/**
 * In-memory / JSON-file mail backend for demos and tests.
 * Set 'mail_driver' => 'fake' in config.php. NEVER use in production.
 */
final class FakeMailProvider implements MailProvider
{
    /** @var array<string, array{used:int, quota:?int, login:bool, incoming:bool, outgoing?:bool, webmail?:string}> */
    private array $accounts = [];

    public function __construct(private readonly ?string $file = null)
    {
        if ($file !== null && is_file($file)) {
            $this->accounts = json_decode((string) file_get_contents($file), true) ?: [];
        }
    }

    public function listAccounts(string $domain): array
    {
        $out = [];
        foreach ($this->accounts as $email => $a) {
            if (str_ends_with($email, '@' . strtolower($domain))) {
                $out[] = new MailAccount($email, $a['used'], $a['quota'], $a['login'], $a['incoming'], $a['outgoing'] ?? false);
            }
        }
        usort($out, static fn (MailAccount $a, MailAccount $b) => strcmp($a->email, $b->email));
        return $out;
    }

    public function createAccount(string $localPart, string $domain, string $password, int $quotaMb): void
    {
        $email = strtolower("$localPart@$domain");
        if (isset($this->accounts[$email])) {
            throw new CpanelException("The account $email already exists.");
        }
        $this->accounts[$email] = ['used' => 0, 'quota' => $quotaMb, 'login' => false, 'incoming' => false, 'outgoing' => false];
        $this->save();
    }

    public function setSuspended(string $email, bool $suspended): void
    {
        $this->mustExist($email);
        $this->accounts[$email]['login'] = $suspended;
        $this->accounts[$email]['incoming'] = $suspended;
        $this->accounts[$email]['outgoing'] = $suspended;
        $this->save();
    }

    public function changePassword(string $email, string $password): void
    {
        $this->mustExist($email);
    }

    public function changeQuota(string $email, int $quotaMb): void
    {
        $this->mustExist($email);
        $this->accounts[$email]['quota'] = $quotaMb;
        $this->save();
    }

    public function setDefaultWebmailApp(string $email, string $app): void
    {
        $this->mustExist($email);
        $this->accounts[$email]['webmail'] = $app;
        $this->save();
    }

    public function webmailApp(string $email): ?string
    {
        return $this->accounts[$email]['webmail'] ?? null;
    }

    /** Demo helper: pretend a mailbox has received mail. */
    public function setUsage(string $email, int $usedBytes): void
    {
        $this->mustExist($email);
        $this->accounts[$email]['used'] = $usedBytes;
        $this->save();
    }

    private function mustExist(string $email): void
    {
        if (!isset($this->accounts[$email])) {
            throw new CpanelException("The account $email does not exist.");
        }
    }

    private function save(): void
    {
        if ($this->file !== null) {
            file_put_contents($this->file, json_encode($this->accounts, JSON_PRETTY_PRINT), LOCK_EX);
        }
    }
}
