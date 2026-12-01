<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class LeadsDoDia extends Tool
{
    public const NAME = 'leads_do_dia';
    public const GROUP = 'leads';
    public const WRITES = false;
    public const DESCRIPTION = 'Fila de hoje, em ordem de prioridade, com nota, sinais e situação de cada lead (sem mensagem, pronto).';

    public function run(array $args): array
    {
        $rows = $this->c->get(LeadView::class)->today();
        $without = count(array_filter($rows, static fn (array $r) => $r['situacao'] === 'sem mensagem'));

        return [count($rows) . " lead(s) na fila de hoje; {$without} sem mensagem.", ['leads' => $rows]];
    }
}
