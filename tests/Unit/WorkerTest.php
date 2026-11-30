<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Jobs\Job;
use App\Services\Jobs\JobHandler;
use App\Services\Jobs\PermanentFailure;
use App\Services\Jobs\Worker;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\InMemoryJobQueue;

final class WorkerTest extends TestCase
{
    private InMemoryJobQueue $queue;

    /** @var list<string> */
    private array $failures = [];

    private float $now = 0;

    protected function setUp(): void
    {
        $this->queue = new InMemoryJobQueue();
    }

    private function worker(callable $handle): Worker
    {
        $handler = new class ($handle, $this->failures) implements JobHandler {
            /** @param list<string> $failures */
            public function __construct(private $handle, private array &$failures)
            {
            }

            public function handle(Job $job): void
            {
                ($this->handle)($job);
            }

            public function failed(Job $job, string $error): void
            {
                $this->failures[] = $error;
            }
        };

        return new Worker($this->queue, ['teste' => static fn () => $handler], fn () => $this->now, static function (): void {
        });
    }

    public function test_executa_e_conclui(): void
    {
        $this->queue->push('teste', ['n' => 1]);
        $this->queue->push('teste', ['n' => 2]);
        $seen = [];

        $done = $this->worker(function (Job $job) use (&$seen): void {
            $seen[] = $job->payload['n'];
        })->run(45);

        self::assertSame(2, $done);
        self::assertSame([1, 2], $seen);
        self::assertSame(['concluido', 'concluido'], $this->queue->statuses());
    }

    public function test_falha_tres_vezes_com_espera_crescente_e_vai_para_erro(): void
    {
        $this->queue->push('teste');
        $worker = $this->worker(static function (): void {
            throw new RuntimeException('instável');
        });

        foreach ([60, 120] as $delay) {
            $worker->run(45);
            self::assertSame('pendente', $this->queue->rows[1]['status']);
            self::assertSame($delay, $this->queue->rows[1]['atraso']);
            $this->queue->rows[1]['atraso'] = 0; // simula a passagem do tempo
        }
        $worker->run(45);

        self::assertSame('falhou', $this->queue->rows[1]['status']);
        self::assertSame(3, $this->queue->rows[1]['tentativas']);
        self::assertSame(['instável'], $this->failures);
    }

    public function test_falha_permanente_nao_repete(): void
    {
        $this->queue->push('teste');
        $this->worker(static function (): void {
            throw new PermanentFailure('token inválido');
        })->run(45);

        self::assertSame('falhou', $this->queue->rows[1]['status']);
        self::assertSame(1, $this->queue->rows[1]['tentativas']);
        self::assertSame(['token inválido'], $this->failures);
    }

    public function test_para_de_pegar_jobs_perto_do_limite_de_tempo(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->queue->push('teste');
        }

        // Cada job "leva" 12 s numa fatia de 45 s: só começa com pelo menos 15 s sobrando.
        $done = $this->worker(function (): void {
            $this->now += 12;
        })->run(45);

        self::assertSame(3, $done);
        self::assertSame(['concluido', 'concluido', 'concluido', 'pendente', 'pendente'], $this->queue->statuses());
    }

    public function test_tipo_desconhecido_falha(): void
    {
        $this->queue->push('nao.existe');
        $this->worker(static function (): void {
        })->run(45);

        self::assertSame('falhou', $this->queue->rows[1]['status']);
    }
}
