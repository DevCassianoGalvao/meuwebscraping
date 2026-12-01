<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CompanyRepository;
use App\Services\InstagramProfiles;
use App\Sources\MetaInstagram;

/** enrich.instagram: lê um perfil pela API da Meta. Sem resposta, marca para a reserva da Apify. */
final class EnrichInstagramJob implements JobHandler
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly MetaInstagram $meta,
        private readonly InstagramProfiles $profiles,
    ) {
    }

    public function handle(Job $job): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $handle = (string) ($this->companies->find($id)['instagram'] ?? '');
        if ($handle === '') {
            return;
        }
        $profile = $this->meta->fetch($handle);
        if ($profile === null) {
            $this->companies->markProfileMissing($id, $handle, 'meta_falhou');

            return;
        }
        $this->profiles->apply($id, $profile, 'meta');
    }

    public function failed(Job $job, string $error): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $handle = (string) ($this->companies->find($id)['instagram'] ?? '');
        if ($handle !== '') {
            $this->companies->markProfileMissing($id, $handle, 'meta_falhou');
        }
    }
}
