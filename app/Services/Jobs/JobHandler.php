<?php

declare(strict_types=1);

namespace App\Services\Jobs;

/**
 * Cada execução precisa ser curta (poucos segundos) e segura de repetir.
 * Trabalho grande vira vários jobs.
 */
interface JobHandler
{
    /** Lance PermanentFailure quando repetir não adianta; outras exceções são repetidas. */
    public function handle(Job $job): void;

    /** Chamado uma vez quando o job falha de vez. */
    public function failed(Job $job, string $error): void;
}
