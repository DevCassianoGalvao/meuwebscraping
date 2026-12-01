<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\ReportRepository;
use App\Services\SettingsCards;

final class StatusDoSistema extends Tool
{
    public const NAME = 'status_do_sistema';
    public const GROUP = 'analise';
    public const WRITES = false;
    public const DESCRIPTION = 'Jobs com erro, últimas buscas, validade do token da Meta e se o cron está processando.';

    public function run(array $args): array
    {
        $health = $this->c->get(ReportRepository::class)->health();
        $health['aviso_token_meta'] = $this->c->get(SettingsCards::class)->metaExpiryWarning();

        return ["{$health['jobs_pendentes']} job(s) na fila, {$health['jobs_com_erro']} com erro nos últimos 7 dias.", $health];
    }
}
