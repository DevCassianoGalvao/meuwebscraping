<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CampaignRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM campaigns')->fetchColumn();
    }

    /** @param array<string,mixed> $data colunas já validadas */
    public function insert(array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO campaigns (nome, termos_json, cidade, uf, bairros_json, bairros_varridos_json)
             VALUES (:nome, :termos_json, :cidade, :uf, :bairros_json, :bairros_varridos_json)'
        )->execute($data);

        return (int) $this->pdo->lastInsertId();
    }
}
