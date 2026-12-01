<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\Jobs\InstagramBatch;
use App\Services\LeadImporter;

/** searches.tipo = maps */
final class MapsKind implements SearchKind
{
    public function __construct(
        private readonly GoogleMapsSearch $maps,
        private readonly LeadSource $source,
        private readonly LeadImporter $importer,
        private readonly InstagramBatch $instagram,
    ) {
    }

    public function actorKey(): string
    {
        return 'google_maps';
    }

    public function input(array $params): array
    {
        return $this->maps->input($params['termos'], $params['local'], (int) $params['limite']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->maps->estimateUsd((int) $params['limite'] * count($params['termos']));
    }

    public function source(): string
    {
        return $this->source->name();
    }

    public function minimize(array $item): array
    {
        return GoogleMapsSearch::minimize($item);
    }

    public function import(array $item, array $search): array
    {
        $lead = $this->source->normalize($item, $search);
        $companyId = $lead === null ? null : $this->importer->import($lead);

        // Quem pediu para sair não fica guardado, nem como dado bruto.
        return ['guardar' => $lead === null || $companyId !== null, 'empresa' => $companyId];
    }

    public function finish(array $search): void
    {
        // Depois que os sites forem lidos, busca o Instagram de quem tem @.
        if (!empty($search['campaign_id'])) {
            $this->instagram->schedule((int) $search['campaign_id']);
        }
    }
}
