<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\DailyRepository;
use App\Services\Playbooks;

final class VerPlaybook extends Tool
{
    public const NAME = 'ver_playbook';
    public const GROUP = 'playbooks';
    public const WRITES = false;
    public const DESCRIPTION = 'Um playbook completo, com dores, objeções, tom e exemplos aprovados.';

    public function properties(): array
    {
        return [
            'id' => self::int('ID do playbook'),
        ];
    }

    public function required(): array
    {
        return ['id'];
    }

    public function run(array $args): array
    {
        $found = array_values(array_filter($this->c->get(Playbooks::class)->all(), static fn (array $p) => $p['id'] === (int) $args['id']));
        if ($found === []) {
            $this->notFound('Playbook');
        }
        $found[0]['exemplos'] = $this->c->get(DailyRepository::class)->examples((int) $args['id']);

        return ["Playbook {$found[0]['nome']}.", $found[0]];
    }
}
