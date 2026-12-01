<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\CampaignRepository;
use App\Services\CampaignRunner;

final class RodarCampanhaAgora extends Tool
{
    public const NAME = 'rodar_campanha_agora';
    public const GROUP = 'campanhas';
    public const WRITES = true;
    public const DESCRIPTION = 'Enfileira uma coleta da campanha agora (gasta crédito da Apify, respeitando o teto mensal). O cron processa em alguns minutos; para processar na hora, use o botão Rodar agora na tela Campanhas.';

    public function properties(): array
    {
        return [
            'id' => self::int('ID da campanha'),
        ];
    }

    public function required(): array
    {
        return ['id'];
    }

    public function run(array $args): array
    {
        $runner = $this->c->get(CampaignRunner::class);
        $campaign = $this->c->get(CampaignRepository::class)->find((int) $args['id']) ?? $this->notFound('Campanha');
        $plan = $runner->plan($campaign);
        $searches = $runner->run((int) $args['id'], 'mcp');
        $summary = $searches > 0
            ? "{$searches} busca(s) enfileirada(s), custo estimado US$ " . number_format($plan['custo_usd'], 2, ',', '.') . '.'
            : 'Todos os bairros já foram varridos; nada foi enfileirado.';

        return [$summary, ['buscas' => $searches, 'plano' => $plan]];
    }
}
