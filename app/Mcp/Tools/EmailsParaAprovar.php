<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\EmailQueue;

final class EmailsParaAprovar extends Tool
{
    public const NAME = 'emails_para_aprovar';
    public const GROUP = 'leads';
    public const WRITES = false;
    public const DESCRIPTION = 'E-mails escritos que esperam a aprovação do Cassiano.';

    public function run(array $args): array
    {
        $rows = $this->c->get(EmailQueue::class)->waiting();

        return [count($rows) . ' e-mail(s) esperando aprovação.', ['emails' => $rows]];
    }
}
