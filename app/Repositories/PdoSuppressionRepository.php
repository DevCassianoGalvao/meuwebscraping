<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** A lista de supressão nunca é apagada: não existe método de exclusão, de propósito. */
final class PdoSuppressionRepository implements SuppressionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(string $type, string $value, ?string $reason): bool
    {
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO suppression (tipo, valor, motivo) VALUES (:tipo, :valor, :motivo)');
        $stmt->execute(['tipo' => $type, 'valor' => $value, 'motivo' => $reason]);

        return $stmt->rowCount() === 1;
    }

    public function search(string $term, int $limit): array
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';
        $stmt = $this->pdo->prepare(
            'SELECT tipo, valor, motivo, created_at FROM suppression
             WHERE valor LIKE :valor OR motivo LIKE :motivo ORDER BY id DESC LIMIT :limite'
        );
        $stmt->bindValue('valor', $like);
        $stmt->bindValue('motivo', $like);
        $stmt->bindValue('limite', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM suppression')->fetchColumn();
    }
}
