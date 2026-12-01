<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ai\UsageLedger;
use App\Mcp\Tool;
use App\Services\Apify\SpendLedger;
use App\Services\SettingsCards;

final class GastosDoMes extends Tool
{
    public const NAME = 'gastos_do_mes';
    public const GROUP = 'analise';
    public const WRITES = false;
    public const DESCRIPTION = 'Gasto do mês com Apify e com a API da Anthropic, e o teto de cada um.';

    public function run(array $args): array
    {
        $cards = $this->c->get(SettingsCards::class);
        $data = [
            'apify' => ['gasto_usd' => round($this->c->get(SpendLedger::class)->spentThisMonthUsd(), 4), 'teto_usd' => (float) $cards->value('coleta', 'teto_usd')],
            'anthropic' => ['gasto_usd' => round($this->c->get(UsageLedger::class)->spentThisMonthUsd(), 4), 'teto_usd' => (float) $cards->value('ia', 'limite_usd')],
        ];

        return ["Apify US$ {$data['apify']['gasto_usd']} de {$data['apify']['teto_usd']}; API US$ {$data['anthropic']['gasto_usd']} de {$data['anthropic']['teto_usd']}.", $data];
    }
}
