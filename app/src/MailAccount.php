<?php
declare(strict_types=1);

final class MailAccount
{
    public function __construct(
        public readonly string $email,
        public readonly int $usedBytes,
        public readonly ?int $quotaMb,          // null = unlimited
        public readonly bool $loginSuspended,
        public readonly bool $incomingSuspended,
        public readonly ?bool $outgoingSuspended = null, // null = backend did not report it
    ) {
    }

    public function isActive(): bool
    {
        return !$this->loginSuspended && !$this->incomingSuspended && $this->outgoingSuspended !== true;
    }

    /** Login, incoming and outgoing all suspended (outgoing counts as suspended when unknown). */
    public function isFullySuspended(): bool
    {
        return $this->loginSuspended && $this->incomingSuspended && $this->outgoingSuspended !== false;
    }

    /** Some but not all suspended — e.g. someone changed it directly in cPanel, or an older deactivation. */
    public function isPartiallySuspended(): bool
    {
        return !$this->isActive() && !$this->isFullySuspended();
    }

    public function usedMb(): float
    {
        return $this->usedBytes / 1048576;
    }
}
