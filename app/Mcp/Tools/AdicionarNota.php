<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\LeadActions;

final class AdicionarNota extends Tool
{
    public const NAME = 'adicionar_nota';
    public const GROUP = 'pipeline';
    public const WRITES = true;
    public const DESCRIPTION = 'Acrescenta uma anotação ao lead, sem apagar as anteriores.';

    public function properties(): array
    {
        return [
            'id' => self::leadId(),
            'texto' => self::str('Anotação'),
        ];
    }

    public function required(): array
    {
        return ['id', 'texto'];
    }

    public function run(array $args): array
    {
        $this->c->get(LeadActions::class)->addNote((int) $args['id'], (string) $args['texto']);

        return ['Anotação acrescentada.', ['id' => (int) $args['id']]];
    }
}
