<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\LeadActions;

final class NaoContatar extends Tool
{
    public const NAME = 'nao_contatar';
    public const GROUP = 'pipeline';
    public const WRITES = true;
    public const DESCRIPTION = 'Coloca e-mail, telefone e domínio do lead na lista de supressão para sempre. Use só quando o Cassiano pedir ou a pessoa pedir para não ser contatada.';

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
        $this->c->get(LeadActions::class)->doNotContact((int) $args['id']);

        return ['Incluído na lista de supressão.', ['id' => (int) $args['id']]];
    }
}
