<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PdoMcpTokenRepository implements McpTokenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function active(): ?array
    {
        $row = $this->pdo->query(
            "SELECT ultimos4, created_at, ultimo_uso_em FROM mcp_tokens WHERE revogado_em IS NULL AND tipo = 'fixo' ORDER BY id DESC LIMIT 1"
        )->fetch();

        return $row === false ? null : $row;
    }

    public function revokeAll(bool $onlyFixed = false): int
    {
        return (int) $this->pdo->exec(
            'UPDATE mcp_tokens SET revogado_em = NOW() WHERE revogado_em IS NULL' . ($onlyFixed ? " AND tipo = 'fixo'" : '')
        );
    }

    public function oauthConnections(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(DISTINCT client_id) FROM mcp_tokens WHERE tipo = 'renovar' AND revogado_em IS NULL AND expira_em > NOW()"
        )->fetchColumn();
    }

    public function insert(string $name, string $hash, string $last4): void
    {
        $this->pdo->prepare('INSERT INTO mcp_tokens (nome, token_hash, ultimos4) VALUES (:nome, :hash, :ultimos4)')
            ->execute(['nome' => $name, 'hash' => $hash, 'ultimos4' => $last4]);
    }
}
