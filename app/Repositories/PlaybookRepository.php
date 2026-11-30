<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PlaybookRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM playbooks ORDER BY prioridade DESC, nome')->fetchAll();
    }

    public function exists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM playbooks WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function slugExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM playbooks WHERE slug = :slug');
        $stmt->execute(['slug' => $slug]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data colunas já validadas */
    public function insert(string $slug, array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO playbooks (slug, nome, cnae_prefixos, palavras_chave, prioridade, oferta_principal,
                                    upsells_json, dores_json, objecoes_json, tom, ativo)
             VALUES (:slug, :nome, :cnae_prefixos, :palavras_chave, :prioridade, :oferta_principal,
                     :upsells_json, :dores_json, :objecoes_json, :tom, :ativo)'
        )->execute(['slug' => $slug] + $data);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data colunas já validadas */
    public function update(int $id, array $data): void
    {
        $this->pdo->prepare(
            'UPDATE playbooks SET nome = :nome, cnae_prefixos = :cnae_prefixos, palavras_chave = :palavras_chave,
                    prioridade = :prioridade, oferta_principal = :oferta_principal, upsells_json = :upsells_json,
                    dores_json = :dores_json, objecoes_json = :objecoes_json, tom = :tom, ativo = :ativo
             WHERE id = :id'
        )->execute(['id' => $id] + $data);
    }
}
