<?php
declare(strict_types=1);

/** Snapshot of one domain's mailboxes + the storage maths derived from them. */
final class DomainUsage
{
    public readonly int $usedBytes;
    public readonly int $allocatedMb;
    public readonly int $unlimitedCount;
    public readonly int $activeCount;

    /** @param MailAccount[] $accounts */
    public function __construct(
        public readonly Domain $domain,
        public readonly array $accounts,
    ) {
        $used = 0;
        $allocated = 0;
        $unlimited = 0;
        $active = 0;
        foreach ($accounts as $a) {
            $used += $a->usedBytes;
            if ($a->quotaMb === null) {
                $unlimited++;
            } else {
                $allocated += $a->quotaMb;
            }
            if ($a->isActive()) {
                $active++;
            }
        }
        $this->usedBytes = $used;
        $this->allocatedMb = $allocated;
        $this->unlimitedCount = $unlimited;
        $this->activeCount = $active;
    }

    public function maxMb(): int
    {
        return $this->domain->maxStorageMb;
    }

    public function usedMb(): float
    {
        return $this->usedBytes / 1048576;
    }

    /** How much quota can still be handed out without exceeding the domain max. */
    public function unallocatedMb(): int
    {
        return $this->maxMb() - $this->allocatedMb;
    }

    public function find(string $email): ?MailAccount
    {
        foreach ($this->accounts as $a) {
            if (strcasecmp($a->email, $email) === 0) {
                return $a;
            }
        }
        return null;
    }
}
