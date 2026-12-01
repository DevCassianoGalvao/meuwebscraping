<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\EmailQueue;

final class AprovarEmails extends Tool
{
    public const NAME = 'aprovar_emails';
    public const GROUP = 'aprovar_emails';
    public const WRITES = true;
    public const DESCRIPTION = 'Aprova e coloca e-mails na fila de envio. Só use quando o Cassiano pedir explicitamente quais aprovar.';

    public function properties(): array
    {
        return [
            'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50, 'description' => 'IDs dos leads'],
        ];
    }

    public function required(): array
    {
        return ['ids'];
    }

    public function run(array $args): array
    {
        $result = $this->c->get(EmailQueue::class)->approve(array_map('intval', $args['ids']), 'mcp');

        return [count($result['aprovados']) . ' aprovado(s), ' . count($result['recusados']) . ' recusado(s).', $result];
    }
}
