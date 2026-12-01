<?php

declare(strict_types=1);

namespace App\Sources;

use App\Repositories\CompanyRepository;
use App\Services\Jobs\JobQueue;

/**
 * searches.tipo = anuncios: anúncios ativos na Biblioteca da Meta para os termos da campanha na
 * cidade. Não cria leads: marca os leads da campanha cujo nome bate com a página anunciante
 * (sinal de verba, soma em Capacidade).
 */
final class MetaAdsKind implements SearchKind
{
    public function __construct(
        private readonly OptionalApify $actor,
        private readonly CompanyRepository $companies,
        private readonly JobQueue $queue,
    ) {
    }

    public function actorKey(): string
    {
        return 'anuncios';
    }

    public function input(array $params): array
    {
        return $this->actor->adsInput($params['buscas'], (int) $params['limite']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->actor->usd('anuncios', (int) $params['limite']);
    }

    public function source(): string
    {
        return 'meta_ads';
    }

    public function minimize(array $item): array
    {
        $snapshot = is_array($item['snapshot'] ?? null) ? $item['snapshot'] : [];

        return [
            'pageId' => (string) ($item['pageId'] ?? $item['pageID'] ?? $snapshot['pageId'] ?? ''),
            'pageName' => (string) ($item['pageName'] ?? $snapshot['pageName'] ?? ''),
            'pageProfileUri' => (string) ($snapshot['pageProfileUri'] ?? ''),
            'isActive' => (bool) ($item['isActive'] ?? true),
            'startDateFormatted' => $item['startDateFormatted'] ?? null,
        ];
    }

    public function import(array $item, array $search): array
    {
        if ($item['pageName'] === '' || empty($search['campaign_id'])) {
            return ['guardar' => false, 'empresa' => null];
        }
        $slug = mb_strtolower(trim((string) parse_url($item['pageProfileUri'], PHP_URL_PATH), '/'));
        $ids = $this->companies->matchAdvertiser((int) $search['campaign_id'], $item['pageName'], $slug);
        foreach ($ids as $id) {
            $this->companies->saveSocialProfile($id, 'meta_ads', [
                'handle' => mb_substr($item['pageId'] !== '' ? $item['pageId'] : $item['pageName'], 0, 100), 'seguidores' => null, 'posts' => null,
                'ultimo_post_em' => null, 'bio' => mb_substr($item['pageName'], 0, 2000), 'bio_link' => null, 'categoria' => 'anuncios_ativos', 'fonte' => 'apify',
            ]);
            $this->queue->push('diagnose', ['company_id' => $id], 0, 4);
        }

        return ['guardar' => $ids !== [], 'empresa' => $ids[0] ?? null];
    }

    public function finish(array $search): void
    {
    }
}
