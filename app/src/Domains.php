<?php
declare(strict_types=1);

final class Domains
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function find(int $id): ?Domain
    {
        $stmt = $this->db->prepare('SELECT * FROM domains WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? Domain::fromRow($row) : null;
    }

    public function findByName(string $name): ?Domain
    {
        $stmt = $this->db->prepare('SELECT * FROM domains WHERE domain = ?');
        $stmt->execute([strtolower(trim($name))]);
        $row = $stmt->fetch();
        return $row ? Domain::fromRow($row) : null;
    }

    /** @return Domain[] */
    public function all(): array
    {
        return array_map(
            [Domain::class, 'fromRow'],
            $this->db->query('SELECT * FROM domains ORDER BY domain')->fetchAll(),
        );
    }

    public function add(string $name, int $maxStorageMb): Domain
    {
        $this->db->prepare('INSERT INTO domains (domain, max_storage_mb) VALUES (?, ?)')
            ->execute([strtolower(trim($name)), $maxStorageMb]);
        return $this->find((int) $this->db->lastInsertId());
    }

    public function setMax(Domain $domain, int $maxStorageMb): void
    {
        $this->db->prepare('UPDATE domains SET max_storage_mb = ? WHERE id = ?')
            ->execute([$maxStorageMb, $domain->id]);
    }
}
