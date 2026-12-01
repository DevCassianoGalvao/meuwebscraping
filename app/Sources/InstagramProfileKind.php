<?php

declare(strict_types=1);

namespace App\Sources;

use App\Repositories\CompanyRepository;
use App\Services\InstagramProfiles;

/** searches.tipo = instagram_perfil: lê o perfil de leads que já existem. */
final class InstagramProfileKind implements SearchKind
{
    public function __construct(
        private readonly InstagramApify $actor,
        private readonly InstagramProfiles $profiles,
        private readonly CompanyRepository $companies,
    ) {
    }

    public function actorKey(): string
    {
        return 'instagram_perfil';
    }

    public function input(array $params): array
    {
        return $this->actor->profileInput($params['usuarios']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->actor->profilesUsd(count($params['usuarios']));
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
        $ids = $profile === null ? [] : $this->companies->idsByInstagram($profile->handle);
        foreach ($ids as $id) {
            $this->profiles->apply($id, $profile, 'apify');
        }

        return ['guardar' => $ids !== [], 'empresa' => $ids[0] ?? null];
    }

    public function finish(array $search): void
    {
        // Perfil que não veio (apagado, renomeado) fica marcado, para não pagar de novo.
        $params = json_decode((string) $search['params_json'], true) ?: [];
        foreach ($params['usuarios'] ?? [] as $handle) {
            foreach ($this->companies->idsByInstagram($handle) as $id) {
                $this->companies->markProfileMissing($id, $handle, 'apify_vazio');
            }
        }
    }
}
