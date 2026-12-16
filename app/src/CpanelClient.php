<?php
declare(strict_types=1);

/**
 * Minimal cPanel UAPI client using an API token.
 * Docs: https://api.docs.cpanel.net/ (module "Email").
 *
 * Calls are made with POST so passwords don't end up in URLs / access logs.
 */
final class CpanelClient implements MailProvider
{
    public function __construct(
        private readonly string $host,
        private readonly string $user,
        private readonly string $token,
        private readonly bool $verifyTls = true,
        private readonly int $timeout = 20,
        private readonly string $webmailHost = '',
    ) {
    }

    public function listAccounts(string $domain): array
    {
        $rows = $this->call('Email', 'list_pops_with_disk', ['domain' => $domain]) ?? [];
        $accounts = [];
        foreach ($rows as $row) {
            $email = (string) ($row['email'] ?? $row['login'] ?? '');
            // Skip the main cPanel account and anything not on this domain.
            if (!str_contains($email, '@') || !str_ends_with(strtolower($email), '@' . strtolower($domain))) {
                continue;
            }
            $accounts[] = new MailAccount(
                strtolower($email),
                self::usedBytes($row),
                self::quotaMb($row),
                !empty($row['suspended_login']),
                !empty($row['suspended_incoming']),
                array_key_exists('suspended_outgoing', $row) ? !empty($row['suspended_outgoing']) : null,
            );
        }
        usort($accounts, static fn (MailAccount $a, MailAccount $b) => strcmp($a->email, $b->email));
        return $accounts;
    }

    public function createAccount(string $localPart, string $domain, string $password, int $quotaMb): void
    {
        $this->call('Email', 'add_pop', [
            'email'              => $localPart,
            'domain'             => $domain,
            'password'           => $password,
            'quota'              => $quotaMb,
            'send_welcome_email' => 0,
        ]);
    }

    public function setSuspended(string $email, bool $suspended): void
    {
        if ($suspended) {
            // Deactivate everything; the mailbox and its data are kept (no delete).
            $this->call('Email', 'suspend_login', ['email' => $email]);
            $this->call('Email', 'suspend_incoming', ['email' => $email]);
            $this->call('Email', 'suspend_outgoing', ['email' => $email]);
        } else {
            $this->call('Email', 'unsuspend_outgoing', ['email' => $email]);
            $this->call('Email', 'unsuspend_incoming', ['email' => $email]);
            $this->call('Email', 'unsuspend_login', ['email' => $email]);
        }
    }

    public function changePassword(string $email, string $password): void
    {
        [$local, $domain] = self::split($email);
        $this->call('Email', 'passwd_pop', ['email' => $local, 'domain' => $domain, 'password' => $password]);
    }

    public function changeQuota(string $email, int $quotaMb): void
    {
        [$local, $domain] = self::split($email);
        $this->call('Email', 'edit_pop_quota', ['email' => $local, 'domain' => $domain, 'quota' => $quotaMb]);
    }

    /**
     * Sets the mailbox's default webmail client, so login goes straight into it.
     * cPanel stores this per mail user, so we open a webmail session AS that user
     * (Session::create_webmail_session_for_mail_user) and call NVData::set there.
     */
    public function setDefaultWebmailApp(string $email, string $app): void
    {
        if ($this->webmailHost === '') {
            throw new CpanelException('webmail.host belum ditetapkan dalam config.');
        }
        [$local, $domain] = self::split($email);
        $session = $this->call('Session', 'create_webmail_session_for_mail_user', ['login' => $local, 'domain' => $domain]);
        $token = (string) ($session['token'] ?? '');
        $sessionId = (string) ($session['session'] ?? '');
        if ($token === '' || $sessionId === '') {
            throw new CpanelException('cPanel tidak memulangkan sesi webmail.');
        }
        $base = rtrim($this->webmailHost, '/') . $token;

        // One handle for both requests so the session cookie from /login carries over.
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEFILE     => '', // in-memory cookie jar
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifyTls,
            CURLOPT_SSL_VERIFYHOST => $this->verifyTls ? 2 : 0,
        ]);
        try {
            curl_setopt_array($ch, [
                CURLOPT_URL        => $base . '/login/',
                CURLOPT_POST       => true,
                CURLOPT_POSTFIELDS => http_build_query(['session' => $sessionId]),
            ]);
            if (curl_exec($ch) === false) {
                throw new CpanelException('Tidak dapat log masuk webmail: ' . curl_error($ch));
            }

            curl_setopt_array($ch, [
                CURLOPT_URL        => $base . '/execute/NVData/set',
                CURLOPT_POSTFIELDS => http_build_query(['names' => 'default_webmail_app', 'default_webmail_app' => $app]),
            ]);
            $body = curl_exec($ch);
            $json = is_string($body) ? json_decode($body, true) : null;
            if (!is_array($json) || (int) ($json['status'] ?? 0) !== 1) {
                throw new CpanelException("Gagal tetapkan webmail default ($app).");
            }
        } finally {
            curl_close($ch);
        }
    }

    /** @return mixed the "data" field of the UAPI response */
    private function call(string $module, string $function, array $params = []): mixed
    {
        $url = rtrim($this->host, '/') . "/execute/$module/$function";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($params),
            CURLOPT_HTTPHEADER     => ['Authorization: cpanel ' . $this->user . ':' . $this->token],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifyTls,
            CURLOPT_SSL_VERIFYHOST => $this->verifyTls ? 2 : 0,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);

        if ($body === false) {
            throw new CpanelException('Tidak dapat menghubungi cPanel: ' . $curlError);
        }
        if ($status === 401 || $status === 403) {
            throw new CpanelException('cPanel menolak API token (HTTP ' . $status . '). Semak token dalam config.');
        }
        if ($status !== 200) {
            throw new CpanelException("cPanel memulangkan HTTP $status untuk $module::$function.");
        }

        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            throw new CpanelException("Respons cPanel tidak sah untuk $module::$function.");
        }
        if ((int) ($json['status'] ?? 0) !== 1) {
            $errors = array_filter((array) ($json['errors'] ?? []));
            throw new CpanelException($errors ? implode(' ', $errors) : "$module::$function gagal.");
        }
        return $json['data'] ?? null;
    }

    private static function usedBytes(array $row): int
    {
        if (isset($row['_diskused']) && is_numeric($row['_diskused'])) {
            return (int) $row['_diskused'];
        }
        // Fallback: "diskused" is in MB.
        return is_numeric($row['diskused'] ?? null) ? (int) round((float) $row['diskused'] * 1048576) : 0;
    }

    private static function quotaMb(array $row): ?int
    {
        // _diskquota is bytes; 0 / "unlimited" means no limit.
        if (isset($row['_diskquota']) && is_numeric($row['_diskquota']) && (float) $row['_diskquota'] > 0) {
            return (int) round((float) $row['_diskquota'] / 1048576);
        }
        if (isset($row['diskquota']) && is_numeric($row['diskquota']) && (float) $row['diskquota'] > 0) {
            return (int) round((float) $row['diskquota']);
        }
        return null;
    }

    /** @return array{0:string,1:string} */
    private static function split(string $email): array
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            throw new InvalidArgumentException("Invalid email: $email");
        }
        return $parts;
    }
}
