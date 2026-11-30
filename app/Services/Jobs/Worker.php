<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use Closure;
use Throwable;

/** Processa a fila em fatias curtas, com tentativas e espera crescente. */
final class Worker
{
    /** Não começa um job novo com menos que isto de tempo restante. */
    public const MIN_SECONDS_PER_JOB = 15;
    private const STALE_MINUTES = 10;

    private readonly Closure $clock;
    private readonly Closure $log;

    /**
     * @param array<string, Closure():JobHandler> $handlers tipo => fábrica do handler
     * @param (Closure():float)|null $clock
     * @param (Closure(string):void)|null $log
     */
    public function __construct(
        private readonly JobQueue $queue,
        private readonly array $handlers,
        ?Closure $clock = null,
        ?Closure $log = null,
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
        $this->log = $log ?? static function (string $message): void {
            error_log($message);
        };
    }

    /** @return int quantos jobs foram executados (com sucesso ou não) */
    public function run(int $limitSeconds, string $name = 'worker'): int
    {
        $deadline = ($this->clock)() + $limitSeconds;

        foreach ($this->queue->releaseStale(self::STALE_MINUTES) as $job) {
            $this->notifyFailure($job, 'A execução foi interrompida antes de terminar.');
        }

        $done = 0;
        while ($deadline - ($this->clock)() >= self::MIN_SECONDS_PER_JOB) {
            $job = $this->queue->claim($name);
            if ($job === null) {
                break;
            }
            $this->process($job);
            $done++;
        }

        return $done;
    }

    private function process(Job $job): void
    {
        $factory = $this->handlers[$job->type] ?? null;
        if ($factory === null) {
            $this->queue->fail($job->id, "Tipo de job desconhecido: {$job->type}");

            return;
        }

        try {
            $factory()->handle($job);
            $this->queue->complete($job->id);
        } catch (Throwable $e) {
            $error = $e->getMessage();
            ($this->log)("Job {$job->id} ({$job->type}), tentativa {$job->attempt}: {$error}");

            if ($e instanceof PermanentFailure || $job->attempt >= $job->maxAttempts) {
                $this->queue->fail($job->id, $error);
                $this->notifyFailure($job, $error);

                return;
            }
            // 1 min, 2 min, 4 min...
            $this->queue->retry($job->id, $error, 60 * 2 ** ($job->attempt - 1));
        }
    }

    private function notifyFailure(Job $job, string $error): void
    {
        $factory = $this->handlers[$job->type] ?? null;
        if ($factory === null) {
            return;
        }
        try {
            $factory()->failed($job, $error);
        } catch (Throwable $e) {
            ($this->log)("Falha ao registrar o erro do job {$job->id}: {$e->getMessage()}");
        }
    }
}
