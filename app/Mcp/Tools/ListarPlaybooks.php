<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\Playbooks;

final class ListarPlaybooks extends Tool
{
    public const NAME = 'listar_playbooks';
    public const GROUP = 'playbooks';
    public const WRITES = false;
    public const DESCRIPTION = 'Playbooks por tipo de empresa.';

    public function run(array $args): array
    {
        $all = $this->c->get(Playbooks::class)->all();
        $list = array_map(static fn (array $p) => array_intersect_key($p, array_flip(['id', 'nome', 'oferta_principal', 'prioridade', 'ativo'])), $all);

        return [count($list) . ' playbook(s).', ['playbooks' => $list]];
    }
}
