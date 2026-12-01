<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class SugerirProximosBairros extends Tool
{
    public const NAME = 'sugerir_proximos_bairros';
    public const GROUP = 'campanhas';
    public const WRITES = false;
    public const DESCRIPTION = 'Bairros ainda não varridos de cada campanha e ideias quando acabam.';

    public function run(array $args): array
    {
        $suggestions = array_map(static fn (array $c) => [
            'campanha_id' => $c['id'], 'campanha' => $c['nome'], 'cidade' => $c['cidade'],
            'nao_varridos' => $c['bairros_nao_varridos'],
            'dica' => $c['bairros_nao_varridos'] === [] ? 'Adicione bairros ou duplique a campanha para uma cidade vizinha.' : null,
        ], $this->c->get(LeadView::class)->campaigns());

        return ['Bairros por campanha.', ['sugestoes' => $suggestions]];
    }
}
