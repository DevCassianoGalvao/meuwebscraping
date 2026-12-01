<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CollectionRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\ApifyException;
use App\Services\Apify\BudgetExceeded;
use App\Services\ApifyWebhook;
use App\Services\Settings;
use App\Sources\SearchKind;
use Throwable;

/** apify.start: confere o teto de gasto e dispara o run de uma busca. */
final class ApifyStartJob implements JobHandler
{
    /**
     * @param array<string,mixed> $config config/apify.php
     * @param array<string, SearchKind> $kinds por searches.tipo
     */
    public function __construct(
        private readonly CollectionRepository $collection,
        private readonly ApifyApi $api,
        private readonly ApifyBudget $budget,
        private readonly array $kinds,
        private readonly ApifyWebhook $webhook,
        private readonly JobQueue $queue,
        private readonly Settings $settings,
        private readonly array $config,
    ) {
    }

    public function handle(Job $job): void
    {
        $searchId = (int) ($job->payload['search_id'] ?? 0);
        $search = $this->collection->search($searchId);
        if ($search === null || $search['status'] !== 'pendente' || $this->collection->searchHasRun($searchId)) {
            return;
        }
        $kind = $this->kinds[$search['tipo']]
            ?? throw new PermanentFailure("Tipo de busca desconhecido: {$search['tipo']}");
        $params = json_decode((string) $search['params_json'], true);
        $params['termos'] ??= [$search['termo']];
        $estimate = $kind->estimateUsd($params);

        try {
            $remaining = $this->budget->assertFits($estimate);
            // Freio de segurança na própria Apify, com folga sobre a estimativa.
            $maxCharge = max(
                $this->config['google_maps']['teto_minimo_por_run_usd'],
                round(min($estimate * 1.5, $remaining), 2),
            );
            $key = $kind->actorKey();
            $actor = (string) $this->settings->get("actors.{$key}", $this->config['actors'][$key]);
            $run = $this->api->startRun(
                $actor,
                $kind->input($params),
                $maxCharge,
                $this->config['run_timeout_segundos'],
                $this->webhook->url(),
            );
        } catch (BudgetExceeded $e) {
            $this->collection->moveSearch($searchId, 'pendente', 'bloqueada');
            throw new PermanentFailure($e->getMessage(), 0, $e);
        } catch (ApifyException $e) {
            throw $e->retryable ? $e : new PermanentFailure($e->getMessage(), 0, $e);
        }

        try {
            $this->record($searchId, $actor, $run);
        } catch (Throwable $e) {
            // O run já existe na Apify: repetir o job pagaria por outro.
            throw new PermanentFailure("Run {$run['id']} iniciado, mas não registrado: {$e->getMessage()}", 0, $e);
        }
    }

    /** @param array<string,mixed> $run */
    private function record(int $searchId, string $actor, array $run): void
    {
        $this->collection->transaction(function () use ($searchId, $actor, $run): void {
            $runId = $this->collection->insertRun($searchId, $actor, $run['id'], $run['defaultDatasetId'] ?? null, $run['status']);
            $this->collection->moveSearch($searchId, 'pendente', 'coletando');
            $this->queue->push('apify.poll', ['apify_run_id' => $runId], $this->config['consultar_run_a_cada_segundos']);
        });
    }

    public function failed(Job $job, string $error): void
    {
        $this->collection->moveSearch((int) ($job->payload['search_id'] ?? 0), 'pendente', 'falhou');
    }
}
