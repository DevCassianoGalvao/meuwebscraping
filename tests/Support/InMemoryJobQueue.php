<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Jobs\Job;
use App\Services\Jobs\JobQueue;

final class InMemoryJobQueue implements JobQueue
{
    /** @var array<int, array<string,mixed>> */
    public array $rows = [];

    public function push(string $type, array $payload = [], int $delaySeconds = 0, int $priority = 5, int $maxAttempts = 3): int
    {
        $id = count($this->rows) + 1;
        $this->rows[$id] = ['tipo' => $type, 'payload' => $payload, 'status' => 'pendente', 'atraso' => $delaySeconds,
            'tentativas' => 0, 'maximo' => $maxAttempts];

        return $id;
    }

    public function claim(string $worker): ?Job
    {
        foreach ($this->rows as $id => &$row) {
            if ($row['status'] === 'pendente' && $row['atraso'] === 0) {
                $row['status'] = 'executando';
                $row['tentativas']++;

                return new Job($id, $row['tipo'], $row['payload'], $row['tentativas'], $row['maximo']);
            }
        }

        return null;
    }

    public function complete(int $id): void
    {
        $this->rows[$id]['status'] = 'concluido';
    }

    public function retry(int $id, string $error, int $delaySeconds): void
    {
        $this->rows[$id]['status'] = 'pendente';
        $this->rows[$id]['atraso'] = $delaySeconds;
    }

    public function fail(int $id, string $error): void
    {
        $this->rows[$id]['status'] = 'falhou';
    }

    public function releaseStale(int $minutes): array
    {
        return [];
    }

    /** @return list<string> */
    public function statuses(): array
    {
        return array_values(array_column($this->rows, 'status'));
    }
}
