<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CollectionRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyException;

/**
 * apify.poll: consulta a situação de um run. Roda a cada minuto (plano B) e também na hora
 * quando o webhook avisa. Quando o run termina, libera a importação uma única vez.
 */
final class ApifyPollJob implements JobHandler
{
    public const TERMINAL = ['SUCCEEDED', 'FAILED', 'TIMED-OUT', 'ABORTED'];

    /** @param array<string,mixed> $config config/apify.php */
    public function __construct(
        private readonly CollectionRepository $collection,
        private readonly ApifyApi $api,
        private readonly JobQueue $queue,
        private readonly array $config,
    ) {
    }

    public function handle(Job $job): void
    {
        $runId = (int) ($job->payload['apify_run_id'] ?? 0);
        $run = $this->collection->run($runId);
        if ($run === null) {
            return;
        }
        $searchId = (int) $run['search_id'];
        if (($this->collection->search($searchId)['status'] ?? null) !== 'coletando') {
            return; // já terminou por outro caminho
        }

        try {
            $remote = $this->api->getRun($run['run_id']);
        } catch (ApifyException $e) {
            throw $e->retryable ? $e : new PermanentFailure($e->getMessage(), 0, $e);
        }
        $status = (string) ($remote['status'] ?? '');
        $terminal = in_array($status, self::TERMINAL, true);

        $this->collection->transaction(function () use ($job, $runId, $searchId, $run, $remote, $status, $terminal): void {
            $this->collection->updateRun(
                $runId,
                $status,
                $remote['defaultDatasetId'] ?? null,
                (float) ($remote['usageTotalUsd'] ?? 0),
                $terminal,
            );

            if ($terminal) {
                // Mesmo um run que falhou pode ter itens já cobrados: importa o que houver.
                if ($this->collection->moveSearch($searchId, 'coletando', 'importando')) {
                    $this->queue->push('apify.import', ['apify_run_id' => $runId, 'offset' => 0], 0, 3);
                }

                return;
            }
            // O aviso do webhook não cria uma segunda corrente de consultas.
            if (!empty($job->payload['webhook'])) {
                return;
            }
            if ((int) $run['idade_segundos'] > $this->config['desistir_do_run_apos_segundos']) {
                $this->collection->moveSearch($searchId, 'coletando', 'falhou');

                return;
            }
            $this->queue->push('apify.poll', ['apify_run_id' => $runId], $this->config['consultar_run_a_cada_segundos']);
        });
    }

    public function failed(Job $job, string $error): void
    {
        if (!empty($job->payload['webhook'])) {
            return; // o polling periódico continua
        }
        $run = $this->collection->run((int) ($job->payload['apify_run_id'] ?? 0));
        if ($run !== null) {
            $this->collection->moveSearch((int) $run['search_id'], 'coletando', 'falhou');
        }
    }
}
