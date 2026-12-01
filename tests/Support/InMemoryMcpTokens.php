<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\McpTokenRepository;

final class InMemoryMcpTokens implements McpTokenRepository
{
    /** @var list<array{nome:string, hash:string, ultimos4:string, revogado:bool}> */
    public array $rows = [];

    public function active(): ?array
    {
        foreach (array_reverse($this->rows) as $row) {
            if (!$row['revogado']) {
                return ['ultimos4' => $row['ultimos4'], 'created_at' => '2026-11-30 07:00:00', 'ultimo_uso_em' => null];
            }
        }

        return null;
    }

    public function revokeAll(bool $onlyFixed = false): int
    {
        $count = 0;
        foreach ($this->rows as &$row) {
            if (!$row['revogado']) {
                $row['revogado'] = true;
                $count++;
            }
        }

        return $count;
    }

    public int $oauth = 0;

    public function oauthConnections(): int
    {
        return $this->oauth;
    }

    public function insert(string $name, string $hash, string $last4): void
    {
        $this->rows[] = ['nome' => $name, 'hash' => $hash, 'ultimos4' => $last4, 'revogado' => false];
    }
}
