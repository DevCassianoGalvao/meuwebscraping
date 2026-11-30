<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CollectionRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyException;
use App\Services\LeadImporter;
use App\Sources\GoogleMapsSearch;
use App\Sources\LeadSource;

/**
 * apify.import: converte uma página do dataset em empresas (sem duplicar), guarda o dado bruto
 * em raw_payloads e enfileira a próxima.
 */
final class ApifyImportJob implements JobHandler
{
    /** @param array<string,mixed> $config config/apify.php */
    public function __construct(
        private readonly CollectionRepository $collection,
        private readonly ApifyApi $api,
        private readonly JobQueue $queue,
        private readonly array $config,
        private readonly LeadSource $source,
        private readonly LeadImporter $importer,
    ) {
    }

    public function handle(Job $job): void
    {
        $runId = (int) ($job->payload['apify_run_id'] ?? 0);
        $offset = (int) ($job->payload['offset'] ?? 0);
        $run = $this->collection->run($runId);
        if ($run === null || (int) $run['itens'] !== $offset) {
            return; // página já gravada
        }
        $searchId = (int) $run['search_id'];
        $pageSize = $this->config['itens_por_pagina'];

        try {
            $items = $run['dataset_id'] ? $this->api->datasetItems($run['dataset_id'], $offset, $pageSize) : [];
            $last = count($items) < $pageSize;
            // Relê o custo no fim: a Apify consolida os eventos com algum atraso.
            $remote = $last ? $this->api->getRun($run['run_id']) : null;
        } catch (ApifyException $e) {
            throw $e->retryable ? $e : new PermanentFailure($e->getMessage(), 0, $e);
        }

        $this->collection->transaction(function () use ($runId, $offset, $items, $last, $remote, $run, $searchId, $pageSize): void {
            if (!$this->collection->advanceRunItems($runId, $offset, count($items))) {
                return;
            }
            $search = $this->collection->search($searchId) ?? [];
            foreach ($items as $item) {
                $item = GoogleMapsSearch::minimize($item);
                $lead = $this->source->normalize($item, $search);
                $companyId = $lead === null ? null : $this->importer->import($lead);
                // Quem pediu para sair não fica guardado, nem como dado bruto.
                if ($lead === null || $companyId !== null) {
                    $this->collection->insertRawPayload($runId, $companyId, $this->source->name(), $item);
                }
            }

            if (!$last) {
                $this->queue->push('apify.import', ['apify_run_id' => $runId, 'offset' => $offset + $pageSize], 0, 3);

                return;
            }
            $cost = max((float) $run['custo_usd'], (float) ($remote['usageTotalUsd'] ?? 0));
            $this->collection->updateRun($runId, $run['status'], null, $cost, true);
            $this->collection->finishSearch(
                $searchId,
                $run['status'] === 'SUCCEEDED' ? 'pronto' : 'falhou',
                $offset + count($items),
                $cost,
            );
        });
    }

    public function failed(Job $job, string $error): void
    {
        $run = $this->collection->run((int) ($job->payload['apify_run_id'] ?? 0));
        if ($run !== null) {
            $this->collection->moveSearch((int) $run['search_id'], 'importando', 'falhou');
        }
    }
}
