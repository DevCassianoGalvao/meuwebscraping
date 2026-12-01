<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class VerLead extends Tool
{
    public const NAME = 'ver_lead';
    public const GROUP = 'leads';
    public const WRITES = false;
    public const DESCRIPTION = 'Ficha completa de um lead: dados, sinais com evidência, score, playbook, mensagens e histórico.';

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
        $lead = $this->c->get(LeadView::class)->full((int) $args['id']) ?? $this->notFound('Lead');

        return ["Ficha de {$lead['nome']}.", $lead];
    }
}
