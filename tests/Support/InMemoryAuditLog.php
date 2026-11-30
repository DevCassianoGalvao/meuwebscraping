<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\AuditLogRepository;

final class InMemoryAuditLog implements AuditLogRepository
{
    /** @var list<array{origem:string, ferramenta:string, parametros:array<mixed>, resultado:string, created_at:string}> */
    public array $entries = [];

    public function add(string $origin, string $tool, array $params, string $result): void
    {
        $this->entries[] = ['origem' => $origin, 'ferramenta' => $tool, 'parametros' => $params,
            'resultado' => $result, 'created_at' => '2026-11-30 07:41:00'];
    }

    public function latest(string $origin, int $limit): array
    {
        $found = array_filter($this->entries, static fn (array $e) => $e['origem'] === $origin);

        return array_slice(array_reverse(array_values($found)), 0, $limit);
    }
}
