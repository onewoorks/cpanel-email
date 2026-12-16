<?php
declare(strict_types=1);

/**
 * Abstraction over the mail backend. CpanelClient talks to real cPanel;
 * FakeMailProvider is for local demo and tests.
 */
interface MailProvider
{
    /** @return MailAccount[] */
    public function listAccounts(string $domain): array;

    public function createAccount(string $localPart, string $domain, string $password, int $quotaMb): void;

    /** Suspend/unsuspend login, incoming AND outgoing mail. Never deletes the mailbox. */
    public function setSuspended(string $email, bool $suspended): void;

    public function changePassword(string $email, string $password): void;

    public function changeQuota(string $email, int $quotaMb): void;

    /** Make webmail open this client (e.g. 'roundcube') directly after login. */
    public function setDefaultWebmailApp(string $email, string $app): void;
}
