<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class ListarCampanhas extends Tool
{
    public const NAME = 'listar_campanhas';
    public const GROUP = 'campanhas';
    public const WRITES = false;
    public const DESCRIPTION = 'Campanhas com alvo, situação, bairros varridos, rendimento e custo estimado da próxima rodada.';

    public function run(array $args): array
    {
        $campaigns = $this->c->get(LeadView::class)->campaigns();

        return [count($campaigns) . ' campanha(s).', ['campanhas' => $campaigns]];
    }
}
