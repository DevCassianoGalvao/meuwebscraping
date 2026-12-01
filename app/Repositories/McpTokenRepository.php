<?php

declare(strict_types=1);

namespace App\Repositories;

interface McpTokenRepository
{
    /** @return array{ultimos4:string, created_at:string, ultimo_uso_em:?string}|null */
    public function active(): ?array;

    /** @param bool $onlyFixed false revoga também os acessos feitos por login (OAuth) */
    public function revokeAll(bool $onlyFixed = false): int;

    public function insert(string $name, string $hash, string $last4): void;

    /** Conexões feitas por login (OAuth) ainda válidas. */
    public function oauthConnections(): int;
}
