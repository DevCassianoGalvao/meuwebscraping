<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\LeadActions;

final class DescartarLead extends Tool
{
    public const NAME = 'descartar_lead';
    public const GROUP = 'pipeline';
    public const WRITES = true;
    public const DESCRIPTION = 'Tira um lead da fila do dia. Não apaga nada e pode ser desfeito no painel.';

    public function properties(): array
    {
        return [
            'id' => self::leadId(),
        ];
    }

    public function required(): array
    {
        return ['id'];
    }

    public function run(array $args): array
    {
        $this->c->get(LeadActions::class)->discard((int) $args['id']);

        return ['Lead retirado da fila.', ['id' => (int) $args['id']]];
    }
}
