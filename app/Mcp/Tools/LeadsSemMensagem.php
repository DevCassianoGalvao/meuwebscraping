<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;

final class LeadsSemMensagem extends Tool
{
    public const NAME = 'leads_sem_mensagem';
    public const GROUP = 'mensagens';
    public const WRITES = false;
    public const DESCRIPTION = 'Pacote para escrever: leads da fila de hoje sem mensagem, com fatos permitidos, playbook, exemplos aprovados, o perfil de quem assina e as regras.';

    public function properties(): array
    {
        return [
            'limite' => self::int('Quantos leads trazer', 1, 50),
            'incluir_modelo' => self::bool('Incluir também os que só têm o texto automático do modelo, para reescrever'),
        ];
    }

    public function run(array $args): array
    {
        $package = $this->c->get(LeadView::class)->toWrite((int) ($args['limite'] ?? 10), (bool) ($args['incluir_modelo'] ?? false));
        $count = count($package['leads']);

        return [$count === 0 ? 'Nenhum lead esperando mensagem.' : "{$count} lead(s) para escrever. Salve um por vez com salvar_mensagens.", $package];
    }
}
