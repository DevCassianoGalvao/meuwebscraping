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

    /**
     * @param string|list<string> $term um ou mais termos; o limite vale para cada um
     * @return int id da busca
     */
    public function createMaps(
        string|array $term,
        string $city,
        string $uf,
        int $limit,
        ?string $neighborhood = null,
        ?int $campaignId = null,
    ): int {
        $terms = array_values(array_unique(array_filter(array_map('trim', (array) $term))));
        $term = mb_substr(implode(', ', $terms), 0, 190);
        $city = trim($city);
        $uf = mb_strtoupper(trim($uf));
        $neighborhood = trim((string) $neighborhood) ?: null;

        $errors = [];
        if ($terms === [] || count($terms) > 10) {
            $errors['termo'] = 'Informe de 1 a 10 termos de busca.';
        }
        if ($city === '') {
            $errors['cidade'] = 'Informe a cidade.';
        }
        if (!preg_match('/^[A-Z]{2}$/', $uf)) {
            $errors['uf'] = 'UF inválida.';
        }
        if ($limit < 1 || $limit * max(1, count($terms)) > GoogleMapsSearch::MAX_PLACES) {
            $errors['limite'] = 'Use um limite entre 1 e ' . GoogleMapsSearch::MAX_PLACES . '.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->collection->transaction(function () use ($term, $terms, $city, $uf, $limit, $neighborhood, $campaignId): int {
            $id = $this->collection->insertSearch([
                'campaign_id' => $campaignId,
                'tipo' => 'maps',
                'termo' => $term,
                'cidade' => $city,
                'uf' => $uf,
                'bairro' => $neighborhood,
                'params_json' => json_encode([
                    'limite' => $limit,
                    'termos' => $terms,
                    'local' => GoogleMapsSearch::location($city, $uf, $neighborhood),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'custo_estimado_usd' => $this->maps->estimateUsd($limit * count($terms)),
            ]);
            $this->queue->push('apify.start', ['search_id' => $id]);

            return $id;
        });
    }
}
