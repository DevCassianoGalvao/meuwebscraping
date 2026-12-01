<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\Campaigns;

final class PausarCampanha extends Tool
{
    public const NAME = 'pausar_campanha';
    public const GROUP = 'campanhas';
    public const WRITES = true;
    public const DESCRIPTION = 'Desliga uma campanha na rotina diária.';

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
        $this->c->get(Campaigns::class)->setActive((int) $args['id'], false);

        return ['Campanha pausada.', ['id' => (int) $args['id']]];
    }
}
