<?php
declare(strict_types=1);

final class Domain
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $maxStorageMb,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], (string) $row['domain'], (int) $row['max_storage_mb']);
    }

    public function owns(string $email): bool
    {
        return str_ends_with(strtolower($email), '@' . strtolower($this->name));
    }
}
