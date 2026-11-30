<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\McpTokenRepository;

/** Um token ativo por vez. O banco guarda só o SHA-256; o valor aparece uma única vez. */
final class McpTokens
{
    public function __construct(
        private readonly McpTokenRepository $tokens,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** @return array{ultimos4:string, created_at:string, ultimo_uso_em:?string}|null */
    public function active(): ?array
    {
        return $this->tokens->active();
    }

    public function generate(): string
    {
        $token = 'mws_' . bin2hex(random_bytes(24));
        $this->tokens->revokeAll();
        $this->tokens->insert('Conector Claude', hash('sha256', $token), substr($token, -4));
        $this->audit->add('painel', 'mcp.gerar_token', [], 'ok');

        return $token;
    }

    public function revoke(): void
    {
        if ($this->tokens->revokeAll() > 0) {
            $this->audit->add('painel', 'mcp.revogar_token', [], 'ok');
        }
    }
}
