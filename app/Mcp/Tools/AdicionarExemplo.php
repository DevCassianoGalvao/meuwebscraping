<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Repositories\DailyRepository;
use App\Repositories\PlaybookRepository;
use App\Services\ValidationException;

final class AdicionarExemplo extends Tool
{
    public const NAME = 'adicionar_exemplo';
    public const GROUP = 'mensagens';
    public const WRITES = true;
    public const DESCRIPTION = 'Salva uma mensagem que o Cassiano gostou como exemplo de um playbook, usado nas próximas escritas.';

    public function properties(): array
    {
        return [
            'playbook_id' => self::int('ID do playbook'),
            'texto' => self::str('Mensagem de exemplo'),
        ];
    }

    public function required(): array
    {
        return ['playbook_id', 'texto'];
    }

    public function run(array $args): array
    {
        $playbooks = $this->c->get(PlaybookRepository::class);
        if (!$playbooks->exists((int) $args['playbook_id'])) {
            $this->notFound('Playbook');
        }
        $text = trim((string) $args['texto']);
        if ($text === '' || mb_strlen($text) > 2000) {
            throw new ValidationException(['texto' => 'O exemplo precisa ter de 1 a 2.000 caracteres.']);
        }
        $this->c->get(DailyRepository::class)->addExample((int) $args['playbook_id'], $text);

        return ['Exemplo salvo.', ['playbook_id' => (int) $args['playbook_id']]];
    }
}
