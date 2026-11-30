<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CollectionRepository;
use App\Services\Jobs\JobQueue;
use App\Sources\GoogleMapsSearch;

/** Cria uma busca e enfileira o trabalho. Nada aqui espera a Apify. */
final class Searches
{
    public function __construct(
        private readonly CollectionRepository $collection,
        private readonly JobQueue $queue,
        private readonly GoogleMapsSearch $maps,
    ) {
    }

    /** @return int id da busca */
    public function createMaps(
        string $term,
        string $city,
        string $uf,
        int $limit,
        ?string $neighborhood = null,
        ?int $campaignId = null,
    ): int {
        $term = trim($term);
        $city = trim($city);
        $uf = mb_strtoupper(trim($uf));
        $neighborhood = trim((string) $neighborhood) ?: null;

        $errors = [];
        if ($term === '' || mb_strlen($term) > 190) {
            $errors['termo'] = 'Informe o termo de busca.';
        }
        if ($city === '') {
            $errors['cidade'] = 'Informe a cidade.';
        }
        if (!preg_match('/^[A-Z]{2}$/', $uf)) {
            $errors['uf'] = 'UF inválida.';
        }
        if ($limit < 1 || $limit > GoogleMapsSearch::MAX_PLACES) {
            $errors['limite'] = 'Use um limite entre 1 e ' . GoogleMapsSearch::MAX_PLACES . '.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->collection->transaction(function () use ($term, $city, $uf, $limit, $neighborhood, $campaignId): int {
            $id = $this->collection->insertSearch([
                'campaign_id' => $campaignId,
                'tipo' => 'maps',
                'termo' => $term,
                'cidade' => $city,
                'uf' => $uf,
                'bairro' => $neighborhood,
                'params_json' => json_encode([
                    'limite' => $limit,
                    'local' => GoogleMapsSearch::location($city, $uf, $neighborhood),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'custo_estimado_usd' => $this->maps->estimateUsd($limit),
            ]);
            $this->queue->push('apify.start', ['search_id' => $id]);

            return $id;
        });
    }
}
