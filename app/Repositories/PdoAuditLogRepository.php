<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PdoAuditLogRepository implements AuditLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(string $origin, string $tool, array $params, string $result): void
    {
        $this->pdo->prepare(
            'INSERT INTO audit_log (origem, ferramenta, parametros_json, resultado) VALUES (:origem, :ferramenta, :parametros, :resultado)'
        )->execute([
            'origem' => $origin,
            'ferramenta' => $tool,
            'parametros' => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'resultado' => $result,
        ]);
    }

    public function latest(string $origin, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ferramenta, resultado, created_at FROM audit_log WHERE origem = :origem ORDER BY id DESC LIMIT :limite'
        );
        $stmt->bindValue('origem', $origin);
        $stmt->bindValue('limite', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
