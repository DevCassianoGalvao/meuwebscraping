<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\Playbooks;

final class EditarPlaybook extends Tool
{
    public const NAME = 'editar_playbook';
    public const GROUP = 'playbooks';
    public const WRITES = true;
    public const DESCRIPTION = 'Cria (sem id) ou edita um playbook. Ao editar, envie só o que muda. Listas separadas por ; (prefixos e palavras-chave por vírgula).';

    public function properties(): array
    {
        return [
            'id' => self::int('ID do playbook; omita para criar', 0),
            'nome' => self::str('Nome'),
            'cnae_prefixos' => self::str('Prefixos de CNAE, separados por vírgula'),
            'palavras_chave' => self::str('Palavras-chave, separadas por vírgula'),
            'prioridade' => self::int('Peso no score (0 a 20)', 0, 20),
            'oferta_principal' => self::str('Oferta principal'),
            'upsells_json' => self::str('Upsells separados por ;'),
            'dores_json' => self::str('Dores separadas por ;'),
            'objecoes_json' => self::str('Objeções separadas por ;'),
            'tom' => self::str('Instruções de tom'),
            'ativo' => self::bool('Ativo'),
        ];
    }

    public function run(array $args): array
    {
        $service = $this->c->get(Playbooks::class);
        $current = [];
        if (!empty($args['id'])) {
            $found = array_values(array_filter($service->all(), static fn (array $p) => $p['id'] === (int) $args['id']));
            $current = $found[0] ?? $this->notFound('Playbook');
        }
        $id = $service->save($args + $current);

        return ["Playbook {$id} salvo.", ['id' => $id]];
    }
}
