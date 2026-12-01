<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CompanyRepository;
use App\Sources\PageSpeed;

/** enrich.pagespeed: mede o site no celular e pede um novo diagnóstico (sinal site_fraco). */
final class PageSpeedJob implements JobHandler
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly PageSpeed $pageSpeed,
        private readonly JobQueue $queue,
    ) {
    }

    public function handle(Job $job): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $website = (string) ($this->companies->find($id)['website'] ?? '');
        if ($website === '') {
            return;
        }
        $score = $this->pageSpeed->mobileScore($website);
        if ($score === null) {
            return; // sem medida, o diagnóstico segue com o que tem
        }
        $this->companies->addPayload($id, 'pagespeed', ['url' => $website, 'nota' => $score]);
        $this->queue->push('diagnose', ['company_id' => $id], 0, 4);
    }

    public function failed(Job $job, string $error): void
    {
    }
}
