<?php
declare(strict_types=1);

final class Audit
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** NEVER pass passwords in $detail. */
    public function log(int $domainId, string $actor, string $action, string $target, ?string $detail = null): void
    {
        $this->db->prepare(
            'INSERT INTO audit_log (domain_id, actor, action, target, detail, ip) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$domainId, $actor, $action, $target, $detail, client_ip()]);
    }

    public function recent(int $domainId, int $limit = 15): array
    {
        $stmt = $this->db->prepare('SELECT * FROM audit_log WHERE domain_id = ? ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, $domainId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Action counts per local day for the last $days days (oldest first), zero-filled.
     * @return array<string, int> 'Y-m-d' => count
     */
    public function dailyCounts(int $domainId, int $days = 14): array
    {
        $tz = new DateTimeZone(date_default_timezone_get());
        $today = new DateTimeImmutable('today', $tz);
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $out[$today->modify("-$i days")->format('Y-m-d')] = 0;
        }
        $since = $today->modify('-' . ($days - 1) . ' days')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $stmt = $this->db->prepare('SELECT created_at FROM audit_log WHERE domain_id = ? AND created_at >= ?');
        $stmt->execute([$domainId, $since]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $utc) {
            $day = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
            if (isset($out[$day])) {
                $out[$day]++;
            }
        }
        return $out;
    }

    /** @return array<string, int> action => count, last $days days */
    public function actionCounts(int $domainId, int $days = 30): array
    {
        $stmt = $this->db->prepare(
            "SELECT action, COUNT(*) AS n FROM audit_log
             WHERE domain_id = ? AND created_at >= datetime('now', ?)
             GROUP BY action ORDER BY n DESC"
        );
        $stmt->execute([$domainId, "-$days days"]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
