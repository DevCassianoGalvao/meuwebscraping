<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class FollowUpsDoDia extends Tool
{
    public const NAME = 'follow_ups_do_dia';
    public const GROUP = 'pipeline';
    public const WRITES = false;
    public const DESCRIPTION = 'Quem precisa de retorno hoje (ou está atrasado) e em qual canal.';

    public function run(array $args): array
    {
        $rows = $this->c->get(LeadView::class)->followUps();

        return [count($rows) . ' follow-up(s) para hoje.', ['follow_ups' => $rows]];
    }
}
