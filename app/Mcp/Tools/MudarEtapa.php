<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\DailyRepository;
use App\Services\LeadActions;

final class MudarEtapa extends Tool
{
    public const NAME = 'mudar_etapa';
    public const GROUP = 'pipeline';
    public const WRITES = true;
    public const DESCRIPTION = 'Muda a etapa do funil de um lead e, se quiser, a data da próxima ação e as anotações.';

    public function properties(): array
    {
        return [
            'id' => self::leadId(),
            'etapa' => self::str('Nova etapa', ['enum' => ['novo', 'abordado', 'respondeu', 'reuniao', 'proposta', 'ganho', 'perdido']]),
            'proxima_acao' => self::str('Data AAAA-MM-DD; vazio para limpar'),
            'anotacoes' => self::str('Substitui as anotações do lead'),
        ];
    }

    public function required(): array
    {
        return ['id', 'etapa'];
    }

    public function run(array $args): array
    {
        $id = (int) $args['id'];
        $daily = $this->c->get(DailyRepository::class);
        $current = $daily->pipeline($id);
        $date = $args['proxima_acao'] ?? substr((string) ($current['proxima_acao_em'] ?? ''), 0, 10);
        $this->c->get(LeadActions::class)->changeStage($id, (string) $args['etapa'], (string) $date, isset($args['anotacoes']) ? (string) $args['anotacoes'] : null);

        return ["Lead {$id} movido para {$args['etapa']}.", ['id' => $id, 'etapa' => $args['etapa']]];
    }
}
