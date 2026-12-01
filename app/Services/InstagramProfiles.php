<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CompanyRepository;
use App\Services\Jobs\JobQueue;
use App\Sources\InstagramProfile;
use App\Support\Link;
use App\Support\Phone;

/** Grava o perfil lido, completa os contatos do lead e pede um novo diagnóstico. */
final class InstagramProfiles
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly JobQueue $queue,
        private readonly Link $links,
    ) {
    }

    public function apply(int $companyId, InstagramProfile $profile, string $origin): void
    {
        $company = $this->companies->find($companyId);
        if ($company === null) {
            return;
        }
        $this->companies->saveSocialProfile($companyId, 'instagram', $profile->row($origin));

        $link = $profile->bioLink();
        $domain = $this->links->ownDomain($link);
        $phone = $profile->phone();
        $email = $profile->email();
        $this->companies->fillEmpty($companyId, [
            'website' => $domain === null ? null : $link,
            'dominio' => $domain,
            'segmento' => $profile->category,
            'email' => $email,
            'email_origem' => $email === null ? null : 'instagram',
            'telefone' => $phone === null ? null : Phone::format($phone),
            'telefone_normalizado' => $phone,
            'telefone_celular' => Phone::isMobile($phone) ? $phone : null,
        ]);
        // Site descoberto agora ainda precisa ser visitado.
        $newSite = empty($company['website']) && $domain !== null;
        $this->queue->push($newSite ? 'enrich.contacts' : 'diagnose', ['company_id' => $companyId], 0, $newSite ? 6 : 4);
    }
}
