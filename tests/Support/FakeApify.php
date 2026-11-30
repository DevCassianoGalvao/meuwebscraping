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

    /** @param list<array<string,mixed>> $items */
    public function __construct(private readonly array $items)
    {
    }

    public function startRun(string $actorId, array $input, float $maxChargeUsd, int $timeoutSeconds, ?string $webhookUrl = null): array
    {
        $this->started++;
        $this->lastMaxCharge = $maxChargeUsd;
        $this->lastWebhook = $webhookUrl;

        return ['id' => "run-{$this->started}", 'defaultDatasetId' => 'ds-1', 'status' => 'READY'];
    }

    public function getRun(string $runId): array
    {
        return ['id' => $runId, 'status' => $this->status, 'defaultDatasetId' => 'ds-1',
            'usageTotalUsd' => $this->status === 'RUNNING' ? 0 : 0.0121];
    }

    public function datasetItems(string $datasetId, int $offset, int $limit): array
    {
        $this->offsets[] = $offset;

        return array_slice($this->items, $offset, $limit);
    }

    public function monthlyUsageUsd(): float
    {
        return $this->usage;
    }
}
