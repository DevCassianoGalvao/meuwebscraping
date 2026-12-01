<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CompanyRepository;
use App\Services\Diagnosis;
use App\Services\PlaybookMatcher;
use App\Services\Scoring;
use DateTimeImmutable;

/** diagnose: gera sinais, escolhe o playbook e calcula o score. Pode rodar de novo a qualquer hora. */
final class DiagnoseJob implements JobHandler
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly Diagnosis $diagnosis,
        private readonly Scoring $scoring,
    ) {
    }

    public function handle(Job $job): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $company = $this->companies->find($id);
        if ($company === null) {
            return;
        }
        $social = $this->companies->socialProfiles($id);
        $site = $this->companies->latestPayload($id, 'site');
        $speed = $this->companies->latestPayload($id, 'pagespeed');
        if ($site !== null && isset($speed['nota'])) {
            $site['pagespeed_mobile'] = (int) $speed['nota'];
        }
        $signals = $this->diagnosis->run(
            $company,
            $site,
            $social,
            $this->companies->mapsUnits($id),
            new DateTimeImmutable(),
        );
        $playbooks = $this->companies->activePlaybooks();
        $playbook = PlaybookMatcher::match($company, $playbooks, (string) ($social['instagram']['bio'] ?? ''));
        $playbook ??= array_column($playbooks, null, 'id')[$this->companies->campaignPlaybook($id) ?? 0] ?? null;
        // Empresa recém-aberta troca de playbook, qualquer que seja o nicho.
        if (in_array('empresa_nova', array_column($signals, 'codigo'), true)) {
            $new = array_column($playbooks, null, 'slug')['empresa-recem-aberta'] ?? null;
            $playbook = $new ?? $playbook;
        }
        $this->companies->saveDiagnosis(
            $id,
            $signals,
            $this->scoring->score($company, $signals, $playbook, $social),
            $playbook === null ? null : (int) $playbook['id'],
        );
    }

    public function failed(Job $job, string $error): void
    {
    }
}
