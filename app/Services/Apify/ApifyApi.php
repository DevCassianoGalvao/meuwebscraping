<?php

declare(strict_types=1);

namespace App\Services\Apify;

interface ApifyApi
{
    /**
     * Inicia um run (sempre assíncrono).
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed> o objeto "run" da Apify
     * @throws ApifyException
     */
    public function startRun(string $actorId, array $input, float $maxChargeUsd, int $timeoutSeconds, ?string $webhookUrl = null): array;

    /**
     * @return array<string,mixed> o objeto "run": status, defaultDatasetId, usageTotalUsd...
     * @throws ApifyException
     */
    public function getRun(string $runId): array;

    /**
     * @return list<array<string,mixed>>
     * @throws ApifyException
     */
    public function datasetItems(string $datasetId, int $offset, int $limit): array;

    /**
     * Gasto do ciclo atual da conta, em US$.
     *
     * @throws ApifyException
     */
    public function monthlyUsageUsd(): float;
}
