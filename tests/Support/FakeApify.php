<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Apify\ApifyApi;

final class FakeApify implements ApifyApi
{
    public string $status = 'RUNNING';
    public float $usage = 0.0;
    public int $started = 0;
    public ?float $lastMaxCharge = null;
    public ?string $lastWebhook = null;

    /** @var list<int> */
    public array $offsets = [];

    /** @var array<string, list<array<string,mixed>>> itens por Actor; os demais recebem os do construtor */
    public array $byActor = [];

    /** @var list<array{actor:string, input:array<string,mixed>}> */
    public array $runs = [];

    /** @param list<array<string,mixed>> $items */
    public function __construct(private readonly array $items)
    {
    }

    public function startRun(string $actorId, array $input, float $maxChargeUsd, int $timeoutSeconds, ?string $webhookUrl = null): array
    {
        $this->started++;
        $this->lastMaxCharge = $maxChargeUsd;
        $this->lastWebhook = $webhookUrl;

        $this->runs[] = ['actor' => $actorId, 'input' => $input];
        $dataset = isset($this->byActor[$actorId]) ? $actorId : 'ds-1';

        return ['id' => "run-{$this->started}", 'defaultDatasetId' => $dataset, 'status' => 'READY'];
    }

    public function getRun(string $runId): array
    {
        return ['id' => $runId, 'status' => $this->status,
            'usageTotalUsd' => $this->status === 'RUNNING' ? 0 : 0.0121];
    }

    public function datasetItems(string $datasetId, int $offset, int $limit): array
    {
        $this->offsets[] = $offset;

        return array_slice($this->byActor[$datasetId] ?? $this->items, $offset, $limit);
    }

    public function monthlyUsageUsd(): float
    {
        return $this->usage;
    }
}
