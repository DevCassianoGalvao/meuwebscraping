<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class VerCampanha extends Tool
{
    public const NAME = 'ver_campanha';
    public const GROUP = 'campanhas';
    public const WRITES = false;
    public const DESCRIPTION = 'Detalhes de uma campanha.';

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
        $found = array_values(array_filter($this->c->get(LeadView::class)->campaigns(), static fn (array $c) => $c['id'] === (int) $args['id']));

        return $found === [] ? $this->notFound('Campanha') : ["Campanha {$found[0]['nome']}.", $found[0]];
    }
}
