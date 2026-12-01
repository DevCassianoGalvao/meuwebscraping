<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CampaignRepository;
use App\Repositories\CompanyRepository;
use App\Services\CampaignRunner;
use App\Services\Searches;
use App\Services\SettingsCards;
use App\Sources\MetaInstagram;

/**
 * instagram.batch: junta os leads da campanha com @ ainda sem perfil lido. Com a Meta configurada,
 * consulta um a um (grátis); o que ela não entrega vai em lote para a Apify.
 */
final class InstagramBatch implements JobHandler
{
    public const TYPE = 'instagram.batch';
    private const WAIT_SECONDS = 20;
    /** Teto de reagendamentos, para uma fila travada não girar para sempre. */
    private const MAX_ROUNDS = 60;

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly CompanyRepository $companies,
        private readonly Searches $searches,
        private readonly MetaInstagram $meta,
        private readonly SettingsCards $cards,
        private readonly JobQueue $queue,
    ) {
    }

    /** Agenda uma passada para a campanha, se ela pede o Instagram e ainda não há uma na fila. */
    public function schedule(int $campaignId): void
    {
        $campaign = $this->campaigns->find($campaignId);
        if ($campaign === null || !in_array('instagram', CampaignRunner::sources($campaign), true)
            || $this->campaigns->hasPendingBatch($campaignId)) {
            return;
        }
        $this->queue->push(self::TYPE, ['campaign_id' => $campaignId, 'rodada' => 1], self::WAIT_SECONDS, 8);
    }

    public function handle(Job $job): void
    {
        $campaignId = (int) ($job->payload['campaign_id'] ?? 0);
        $round = (int) ($job->payload['rodada'] ?? 1);
        // Espera os sites serem lidos: é neles que aparece a maior parte dos @.
        if ($this->campaigns->openJobs(['enrich.contacts', 'enrich.instagram']) > 0) {
            $this->again($campaignId, $round);

            return;
        }
        $room = (int) $this->cards->value('coleta', 'perfis_instagram_dia') - $this->companies->profilesReadToday();
        if ($room <= 0) {
            return;
        }

        if ($this->meta->configured()) {
            $untried = $this->companies->withoutProfile($campaignId, $room);
            if ($untried !== []) {
                foreach ($untried as $company) {
                    $this->queue->push('enrich.instagram', ['company_id' => $company['id']], 0, 5);
                }
                $this->again($campaignId, $round);

                return;
            }
            $pending = $this->companies->refusedByMeta($campaignId, $room);
        } else {
            $pending = $this->companies->withoutProfile($campaignId, $room);
        }

        if ($pending !== []) {
            $this->searches->createInstagramProfiles(array_column($pending, 'instagram'), $campaignId);
        }
    }

    public function failed(Job $job, string $error): void
    {
    }

    private function again(int $campaignId, int $round): void
    {
        if ($round < self::MAX_ROUNDS) {
            $this->queue->push(self::TYPE, ['campaign_id' => $campaignId, 'rodada' => $round + 1], self::WAIT_SECONDS, 8);
        }
    }
}
