<?php
declare(strict_types=1);

/**
 * Business rules for HR actions. Every method is scoped to ONE domain:
 * the domain always comes from the logged-in HR user, never from form input.
 */
final class EmailService
{
    private const LOCAL_PART_PATTERN = '/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/';

    public function __construct(
        private readonly MailProvider $mail,
        private readonly Audit $audit,
        private readonly string $lockDir,
        private readonly int $minPasswordLength = 12,
        private readonly int $minQuotaMb = 50,
        private readonly string $defaultWebmailApp = '',
    ) {
    }

    /**
     * Point a new mailbox's webmail at the configured client (roundcube).
     * Separate from create() so a failure here never undoes a created mailbox.
     */
    public function applyDefaultWebmail(Domain $domain, string $actor, string $email): void
    {
        if ($this->defaultWebmailApp === '') {
            return;
        }
        $account = $this->requireAccount($this->overview($domain), $email);
        $this->mail->setDefaultWebmailApp($account->email, $this->defaultWebmailApp);
        $this->audit->log($domain->id, $actor, 'set_webmail', $account->email, $this->defaultWebmailApp);
    }

    public function overview(Domain $domain): DomainUsage
    {
        return new DomainUsage($domain, $this->mail->listAccounts($domain->name));
    }

    /** @return string the created email address */
    public function create(Domain $domain, string $actor, string $localPart, string $password, int $quotaMb): string
    {
        $localPart = strtolower(trim($localPart));
        $this->assertValidLocalPart($localPart);
        $this->assertValidQuota($quotaMb);
        $this->assertStrongPassword($password);
        $email = "$localPart@{$domain->name}";

        return $this->withDomainLock($domain, function () use ($domain, $actor, $localPart, $password, $quotaMb, $email) {
            $usage = $this->overview($domain);
            if ($usage->find($email)) {
                throw new ValidationException("Email $email sudah wujud.");
            }
            if ($quotaMb > $usage->unallocatedMb()) {
                throw new ValidationException(sprintf(
                    'Storage domain tidak cukup. Baki boleh diperuntukkan: %s, diminta: %s.',
                    fmt_mb(max(0, $usage->unallocatedMb())),
                    fmt_mb($quotaMb),
                ));
            }
            $this->mail->createAccount($localPart, $domain->name, $password, $quotaMb);
            $this->audit->log($domain->id, $actor, 'create', $email, "quota={$quotaMb}MB");
            return $email;
        });
    }

    public function setActive(Domain $domain, string $actor, string $email, bool $active): void
    {
        $this->withDomainLock($domain, function () use ($domain, $actor, $email, $active) {
            $account = $this->requireAccount($this->overview($domain), $email);
            $this->mail->setSuspended($account->email, !$active);
            $this->audit->log(
                $domain->id, $actor, $active ? 'activate' : 'deactivate', $account->email,
                $active ? null : 'login+incoming+outgoing',
            );
        });
    }

    public function resetPassword(Domain $domain, string $actor, string $email, string $password): void
    {
        $this->assertStrongPassword($password);
        $account = $this->requireAccount($this->overview($domain), $email);
        $this->mail->changePassword($account->email, $password);
        $this->audit->log($domain->id, $actor, 'reset_password', $account->email);
    }

    public function changeQuota(Domain $domain, string $actor, string $email, int $quotaMb): void
    {
        $this->assertValidQuota($quotaMb);

        $this->withDomainLock($domain, function () use ($domain, $actor, $email, $quotaMb) {
            $usage = $this->overview($domain);
            $account = $this->requireAccount($usage, $email);

            $minNeeded = (int) ceil($account->usedMb());
            if ($quotaMb < $minNeeded) {
                throw new ValidationException(sprintf(
                    'Quota tidak boleh kurang daripada storage yang sedang digunakan (%s).',
                    fmt_mb($account->usedMb()),
                ));
            }

            $current = $account->quotaMb ?? 0; // unlimited accounts are not in allocatedMb
            $newAllocated = $usage->allocatedMb - $current + $quotaMb;
            if ($newAllocated > $usage->maxMb()) {
                throw new ValidationException(sprintf(
                    'Storage domain tidak cukup. Maksimum quota untuk akaun ini: %s.',
                    fmt_mb($usage->maxMb() - ($usage->allocatedMb - $current)),
                ));
            }

            $this->mail->changeQuota($account->email, $quotaMb);
            $before = $account->quotaMb === null ? 'unlimited' : $account->quotaMb . 'MB';
            $this->audit->log($domain->id, $actor, 'change_quota', $account->email, "$before -> {$quotaMb}MB");
        });
    }

    /** Ensures the email exists AND belongs to this domain (prevents cross-domain tampering). */
    private function requireAccount(DomainUsage $usage, string $email): MailAccount
    {
        $email = strtolower(trim($email));
        if (!$usage->domain->owns($email)) {
            throw new ValidationException('Email bukan milik domain anda.');
        }
        $account = $usage->find($email);
        if ($account === null) {
            throw new ValidationException("Email $email tidak dijumpai.");
        }
        return $account;
    }

    private function assertValidLocalPart(string $localPart): void
    {
        if (!preg_match(self::LOCAL_PART_PATTERN, $localPart) || str_contains($localPart, '..')) {
            throw new ValidationException(
                'Nama email tidak sah. Guna huruf kecil, nombor, titik, sengkang atau underscore sahaja.'
            );
        }
    }

    private function assertValidQuota(int $quotaMb): void
    {
        if ($quotaMb < $this->minQuotaMb) {
            throw new ValidationException("Quota minimum ialah {$this->minQuotaMb} MB.");
        }
    }

    private function assertStrongPassword(string $password): void
    {
        // Letters + digits + (uppercase OR symbol): a configured format with a symbol passes.
        if (
            strlen($password) < $this->minPasswordLength
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/\d/', $password)
            || !preg_match('/[A-Z]|[^A-Za-z0-9]/', $password)
        ) {
            throw new ValidationException(
                "Kata laluan mesti sekurang-kurangnya {$this->minPasswordLength} aksara dengan huruf kecil, nombor, dan huruf besar atau simbol."
            );
        }
    }

    /**
     * Serialise quota-changing operations per domain, so two HR users
     * clicking at the same time can't both pass the quota check.
     */
    private function withDomainLock(Domain $domain, callable $fn): mixed
    {
        if (!is_dir($this->lockDir) && !mkdir($this->lockDir, 0700, true) && !is_dir($this->lockDir)) {
            throw new RuntimeException('Cannot create lock dir');
        }
        $fh = fopen($this->lockDir . '/domain-' . $domain->id . '.lock', 'c');
        if ($fh === false || !flock($fh, LOCK_EX)) {
            throw new RuntimeException('Cannot acquire domain lock');
        }
        try {
            return $fn();
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
