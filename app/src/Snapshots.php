<?php
declare(strict_types=1);

/** Daily usage history — this is the evidence for invoicing. */
final class Snapshots
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** Upsert: running twice on the same day just updates that day's row. */
    public function record(DomainUsage $usage, string $date): void
    {
        $this->db->prepare(
            'INSERT INTO usage_snapshots
                (domain_id, snapshot_date, used_bytes, allocated_mb, max_storage_mb, account_count, active_count)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (domain_id, snapshot_date) DO UPDATE SET
                used_bytes = excluded.used_bytes,
                allocated_mb = excluded.allocated_mb,
                max_storage_mb = excluded.max_storage_mb,
                account_count = excluded.account_count,
                active_count = excluded.active_count'
        )->execute([
            $usage->domain->id,
            $date,
            $usage->usedBytes,
            $usage->allocatedMb,
            $usage->maxMb(),
            count($usage->accounts),
            $usage->activeCount,
        ]);
    }

    /** Peak values per month, newest first. */
    public function monthly(int $domainId, int $months = 12): array
    {
        $stmt = $this->db->prepare(
            "SELECT substr(snapshot_date, 1, 7) AS month,
                    MAX(used_bytes)     AS peak_used_bytes,
                    MAX(allocated_mb)   AS peak_allocated_mb,
                    MAX(max_storage_mb) AS max_storage_mb,
                    MAX(account_count)  AS peak_accounts,
                    COUNT(*)            AS days
             FROM usage_snapshots
             WHERE domain_id = ?
             GROUP BY month
             ORDER BY month DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $domainId, PDO::PARAM_INT);
        $stmt->bindValue(2, $months, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Last $days daily rows, oldest first (for the trend chart). */
    public function daily(int $domainId, int $days = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM (
                SELECT * FROM usage_snapshots WHERE domain_id = ? ORDER BY snapshot_date DESC LIMIT ?
             ) ORDER BY snapshot_date'
        );
        $stmt->bindValue(1, $domainId, PDO::PARAM_INT);
        $stmt->bindValue(2, $days, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function all(int $domainId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM usage_snapshots WHERE domain_id = ? ORDER BY snapshot_date');
        $stmt->execute([$domainId]);
        return $stmt->fetchAll();
    }
}
