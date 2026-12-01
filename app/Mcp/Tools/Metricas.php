<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\ReportRepository;

final class Metricas extends Tool
{
    public const NAME = 'metricas';
    public const GROUP = 'analise';
    public const WRITES = false;
    public const DESCRIPTION = 'Abordados, respostas, reuniões e ganhos no período, por nicho, playbook, sinal, canal ou cidade.';

    public function properties(): array
    {
        return [
            'por' => self::str('Recorte', ['enum' => ['nicho', 'playbook', 'sinal', 'canal', 'cidade']]),
            'dias' => self::int('Período em dias', 1, 3650),
        ];
    }

    public function run(array $args): array
    {
        $by = (string) ($args['por'] ?? 'nicho');
        $days = (int) ($args['dias'] ?? 30);
        $rows = $this->c->get(ReportRepository::class)->metrics($by, $days);

        return [$rows === [] ? 'Nenhum contato no período.' : "Resultados por {$by} nos últimos {$days} dias.", ['por' => $by, 'dias' => $days, 'resultados' => $rows]];
    }
}
