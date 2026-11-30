<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Ai\AiException;
use App\Services\StrategyWriter;

/** ai.strategy: escreve as mensagens de um lead pela API. Se não der, usa o modelo do playbook. */
final class StrategyJob implements JobHandler
{
    /** Cabe na fatia mínima que o worker garante a cada job. */
    private const TIMEOUT = 13.0;

    public function __construct(private readonly StrategyWriter $writer)
    {
    }

    public function handle(Job $job): void
    {
        try {
            $this->writer->writeWithApi((int) ($job->payload['company_id'] ?? 0), self::TIMEOUT);
        } catch (AiException $e) {
            throw $e->retryable ? $e : new PermanentFailure($e->getMessage(), 0, $e);
        }
    }

    public function failed(Job $job, string $error): void
    {
        $this->writer->writeTemplate((int) ($job->payload['company_id'] ?? 0));
    }
}
