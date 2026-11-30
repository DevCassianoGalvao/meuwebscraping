<?php

declare(strict_types=1);

namespace App\Repositories;

interface AuditLogRepository
{
    /** @param array<mixed> $params */
    public function add(string $origin, string $tool, array $params, string $result): void;

    /** @return list<array{ferramenta:string, resultado:?string, created_at:string}> */
    public function latest(string $origin, int $limit): array;
}
