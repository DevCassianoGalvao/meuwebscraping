<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CollectionRepository;
use App\Services\Jobs\JobQueue;
use App\Sources\GoogleMapsSearch;
use App\Sources\InstagramApify;

/** Cria uma busca e enfileira o trabalho. Nada aqui espera a Apify. */
final class Searches
{
    public function __construct(
        private readonly CollectionRepository $collection,
        private readonly JobQueue $queue,
        private readonly GoogleMapsSearch $maps,
        private readonly InstagramApify $instagram,
    ) {
    }

    /**
     * Procura perfis no Instagram: um "termo cidade" por termo.
     *
     * @param list<string> $terms
     * @param list<string> $places se não vazio, só ficam perfis que citam um destes lugares
     */
    public function createInstagram(array $terms, string $city, string $uf, int $limitPerTerm, array $places, int $campaignId): int
    {
        $queries = array_values(array_map(static fn (string $t) => trim("{$t} {$city}"), $terms));

        return $this->create('instagram', mb_substr(implode(', ', $queries), 0, 190), $campaignId, [
            'buscas' => $queries, 'limite' => $limitPerTerm, 'lugares' => $places,
        ], $this->instagram->searchUsd($limitPerTerm * count($queries)), $city, $uf);
    }

    /** @param list<string> $usernames perfis a ler */
    public function createInstagramProfiles(array $usernames, int $campaignId): int
    {
        return $this->create('instagram_perfil', count($usernames) . ' perfil(is)', $campaignId, [
            'usuarios' => array_values($usernames),
        ], $this->instagram->profilesUsd(count($usernames)));
    }

    /**
     * Busca de uma fonte opcional (tiktok, anuncios, cnpj).
     *
     * @param array<string,mixed> $params
     */
    public function createKind(string $type, string $term, int $campaignId, array $params, float $estimate, ?string $city = null, ?string $uf = null): int
    {
        return $this->create($type, mb_substr($term, 0, 190), $campaignId, $params, $estimate, $city, $uf);
    }

    /** @param array<string,mixed> $params */
    private function create(string $type, string $term, int $campaignId, array $params, float $estimate, ?string $city = null, ?string $uf = null): int
    {
        return $this->collection->transaction(function () use ($type, $term, $campaignId, $params, $estimate, $city, $uf): int {
            $id = $this->collection->insertSearch([
                'campaign_id' => $campaignId,
                'tipo' => $type,
                'termo' => $term,
                'cidade' => $city,
                'uf' => $uf,
                'bairro' => null,
                'params_json' => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'custo_estimado_usd' => $estimate,
            ]);
            $this->queue->push('apify.start', ['search_id' => $id]);

            return $id;
        });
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
