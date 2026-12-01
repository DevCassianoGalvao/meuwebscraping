<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\StrategyWriter;

final class SalvarDm extends Tool
{
    public const NAME = 'salvar_dm';
    public const GROUP = 'mensagens';
    public const WRITES = true;
    public const DESCRIPTION = 'Grava uma DM de Instagram que o Cassiano pediu nesta conversa (até 400 caracteres, sem link). Nunca gere DM por conta própria.';

    public function properties(): array
    {
        return [
            'id' => self::leadId(),
            'texto' => self::str('Texto da DM'),
        ];
    }

    public function required(): array
    {
        return ['id', 'texto'];
    }

    public function run(array $args): array
    {
        $this->c->get(StrategyWriter::class)->saveDirectMessage((int) $args['id'], (string) $args['texto']);

        return ['DM salva. O envio é feito à mão, pelo botão Abrir DM no painel.', ['id' => (int) $args['id']]];
    }
}
