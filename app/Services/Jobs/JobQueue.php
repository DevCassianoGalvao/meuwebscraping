<?php

declare(strict_types=1);

namespace App\Services\Jobs;

interface JobQueue
{
    /**
     * @param array<string,mixed> $payload
     * @param int $priority menor sai primeiro
     */
    public function push(string $type, array $payload = [], int $delaySeconds = 0, int $priority = 5, int $maxAttempts = 3): int;

    /** Pega e trava o próximo job vencido, já contando a tentativa. */
    public function claim(string $worker): ?Job;

    public function complete(int $id): void;

    public function retry(int $id, string $error, int $delaySeconds): void;

    public function fail(int $id, string $error): void;

    /**
     * Devolve à fila jobs travados por uma execução que morreu; os sem tentativas restantes falham.
     *
     * @return list<Job> os que falharam de vez
     */
    public function releaseStale(int $minutes): array;
}
