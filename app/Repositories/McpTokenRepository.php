<?php

declare(strict_types=1);

namespace App\Repositories;

interface McpTokenRepository
{
    /** @return array{ultimos4:string, created_at:string, ultimo_uso_em:?string}|null */
    public function active(): ?array;

    public function revokeAll(): int;

    public function insert(string $name, string $hash, string $last4): void;
}
