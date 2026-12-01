<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;
use App\Repositories\ReportRepository;

final class BuscarLeads extends Tool
{
    public const NAME = 'buscar_leads';
    public const GROUP = 'leads';
    public const WRITES = false;
    public const DESCRIPTION = 'Busca leads com filtros. Devolve até 50 por página, os de maior nota primeiro.';

    public function properties(): array
    {
        return [
            'texto' => self::str('Parte do nome, e-mail, telefone ou @'),
            'cidade' => self::str('Cidade'),
            'bairro' => self::str('Bairro'),
            'nicho' => self::str('Categoria do Google Maps'),
            'faixa' => self::str('Faixa do score', ['enum' => ['A', 'B', 'C']]),
            'sinal' => self::str('Código do sinal, ex.: sem_site, site_fraco'),
            'etapa' => self::str('Etapa do funil', ['enum' => ['novo', 'abordado', 'respondeu', 'reuniao', 'proposta', 'ganho', 'perdido']]),
            'dias' => self::int('Só os encontrados nos últimos N dias', 1, 3650),
            'pagina' => self::int('Página', 1),
        ];
    }

    public function run(array $args): array
    {
        $page = (int) ($args['pagina'] ?? 1);
        $result = $this->c->get(ReportRepository::class)->leads($args, $page, 50);
        $leads = array_map(LeadView::summary(...), $result['itens']);

        return ["{$result['total']} lead(s) encontrados; página {$page}.", ['total' => $result['total'], 'pagina' => $page, 'leads' => $leads]];
    }
}
