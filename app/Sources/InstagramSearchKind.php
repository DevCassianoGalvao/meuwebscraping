<?php

declare(strict_types=1);

namespace App\Sources;

use App\Repositories\CompanyRepository;
use App\Services\LeadImporter;
use App\Support\Link;
use App\Support\Phone;

/** searches.tipo = instagram: procura perfis pelo termo + cidade e transforma em leads. */
final class InstagramSearchKind implements SearchKind
{
    public function __construct(
        private readonly InstagramApify $actor,
        private readonly LeadImporter $importer,
        private readonly CompanyRepository $companies,
        private readonly Link $links,
    ) {
    }

    public function actorKey(): string
    {
        return 'instagram_busca';
    }

    public function input(array $params): array
    {
        return $this->actor->searchInput($params['buscas'], (int) $params['limite']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->actor->searchUsd((int) $params['limite'] * count($params['buscas']));
    }

    public function source(): string
    {
        return 'instagram';
    }

    public function minimize(array $item): array
    {
        return InstagramApify::minimize($item);
    }

    public function import(array $item, array $search): array
    {
        $profile = InstagramProfile::fromApify($item);
        $params = json_decode((string) ($search['params_json'] ?? ''), true) ?: [];
        // Conta fechada não serve para prospecção; fora da cidade, só se a campanha permitir.
        if ($profile === null || $profile->private
            || (!empty($params['lugares']) && !$profile->mentions($params['lugares']))) {
            return ['guardar' => false, 'empresa' => null];
        }

        $companyId = $this->importer->import($this->lead($profile, $search));
        if ($companyId === null) {
            return ['guardar' => false, 'empresa' => null];
        }
        $this->companies->saveSocialProfile($companyId, 'instagram', $profile->row('apify'));

        return ['guardar' => true, 'empresa' => $companyId];
    }

    public function finish(array $search): void
    {
    }

    /**
     * @param array<string,mixed> $search
     * @return array<string,mixed> colunas de companies
     */
    private function lead(InstagramProfile $profile, array $search): array
    {
        $link = $profile->bioLink();
        $domain = $this->links->ownDomain($link);
        $phone = $profile->phone();

        return [
            'nome' => mb_substr($profile->name !== '' ? $profile->name : $profile->handle, 0, 255),
            'instagram' => $profile->handle,
            'segmento' => $profile->category,
            'cidade' => $search['cidade'] ?? null,
            'uf' => $search['uf'] ?? null,
            // Só um site da empresa vira "website"; agregadores continuam no perfil.
            'website' => $domain === null ? null : $link,
            'dominio' => $domain,
            'email' => $profile->email(),
            'email_origem' => $profile->email() === null ? null : 'instagram',
            'telefone' => $phone === null ? null : Phone::format($phone),
            'telefone_normalizado' => $phone,
            'telefone_celular' => Phone::isMobile($phone) ? $phone : null,
            'fonte' => $this->source(),
        ];
    }
}
