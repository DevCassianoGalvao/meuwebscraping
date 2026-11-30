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
        $signals = $this->diagnosis->run(
            $company,
            $this->companies->latestPayload($id, 'site'),
            $social,
            $this->companies->mapsUnits($id),
            new DateTimeImmutable(),
        );
        $playbook = PlaybookMatcher::match($company, $this->companies->activePlaybooks(), (string) ($social['instagram']['bio'] ?? ''));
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
