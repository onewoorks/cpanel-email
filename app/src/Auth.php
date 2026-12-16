<?php
declare(strict_types=1);

/** Session-based login for HR users, with simple brute-force protection. */
final class Auth
{
    private ?array $cachedUser = null;

    public function __construct(
        private readonly PDO $db,
        private readonly int $maxAttempts = 5,
        private readonly int $windowMinutes = 15,
        private readonly int $idleMinutes = 30,
    ) {
    }

    public function attempt(string $email, string $password): bool
    {
        $email = strtolower(trim($email));
        $ip = client_ip();

        if ($this->isRateLimited($email, $ip)) {
            throw new ValidationException("Terlalu banyak cubaan log masuk. Cuba lagi selepas {$this->windowMinutes} minit.");
        }

        $stmt = $this->db->prepare('SELECT id, password_hash FROM hr_users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch() ?: null;

        // Always run password_verify so response time doesn't reveal whether the email exists.
        $hash = $row['password_hash'] ?? password_hash('timing-dummy', PASSWORD_DEFAULT);
        if (!password_verify($password, $hash) || $row === null) {
            $this->recordFailure($email, $ip);
            return false;
        }

        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $this->setPassword((int) $row['id'], $password);
        }
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $ip]);
        $this->db->prepare("UPDATE hr_users SET last_login_at = datetime('now') WHERE id = ?")->execute([$row['id']]);

        session_regenerate_id(true); // prevent session fixation
        $_SESSION['uid'] = (int) $row['id'];
        $_SESSION['last_seen'] = time();
        $this->cachedUser = null;
        return true;
    }

    /** @return array|null HR user joined with its domain, or null if not logged in */
    public function user(): ?array
    {
        if ($this->cachedUser !== null) {
            return $this->cachedUser;
        }
        $uid = $_SESSION['uid'] ?? null;
        if ($uid === null) {
            return null;
        }
        if (time() - (int) ($_SESSION['last_seen'] ?? 0) > $this->idleMinutes * 60) {
            $this->logout();
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT u.id, u.email, u.name, u.domain_id, d.domain, d.max_storage_mb
             FROM hr_users u JOIN domains d ON d.id = u.domain_id
             WHERE u.id = ? AND u.is_active = 1'
        );
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        if (!$user) {
            $this->logout();
            return null;
        }

        $_SESSION['last_seen'] = time();
        return $this->cachedUser = $user;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->cachedUser = null;
    }

    public function createUser(string $email, string $name, string $password, Domain $domain): int
    {
        $this->db->prepare('INSERT INTO hr_users (email, name, password_hash, domain_id) VALUES (?, ?, ?, ?)')
            ->execute([strtolower(trim($email)), $name, password_hash($password, PASSWORD_DEFAULT), $domain->id]);
        return (int) $this->db->lastInsertId();
    }

    public function setPassword(int $userId, string $password): void
    {
        $this->db->prepare('UPDATE hr_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
    }

    private function isRateLimited(string $email, string $ip): bool
    {
        $stmt = $this->db->prepare(
            "SELECT
                SUM(CASE WHEN email = :email AND ip = :ip THEN 1 ELSE 0 END) AS pair,
                COUNT(*) AS per_ip
             FROM login_attempts
             WHERE ip = :ip AND attempted_at > datetime('now', :window)"
        );
        $stmt->execute([':email' => $email, ':ip' => $ip, ':window' => "-{$this->windowMinutes} minutes"]);
        $row = $stmt->fetch();
        return (int) $row['pair'] >= $this->maxAttempts
            || (int) $row['per_ip'] >= $this->maxAttempts * 4; // one IP spraying many emails
    }

    private function recordFailure(string $email, string $ip): void
    {
        $this->db->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
        $this->db->exec("DELETE FROM login_attempts WHERE attempted_at < datetime('now', '-1 day')");
    }
}
