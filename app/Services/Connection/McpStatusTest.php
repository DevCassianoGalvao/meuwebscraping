<?php

declare(strict_types=1);

namespace App\Services\Connection;

use App\Repositories\AuditLogRepository;
use App\Services\McpTokens;

/** "Testar" do conector: mostra a última chamada recebida. */
final class McpStatusTest implements ConnectionTest
{
    public function __construct(
        private readonly McpTokens $tokens,
        private readonly AuditLogRepository $audit,
    ) {
    }

    public function test(string $userEmail): TestResult
    {
        if ($this->tokens->active() === null) {
            return TestResult::fail('Gere um token primeiro.');
        }
        $last = $this->audit->latest('mcp', 1)[0] ?? null;
        if ($last === null) {
            return TestResult::fail('Nenhuma chamada recebida ainda. O servidor MCP entra na Fase 3.');
        }

        return TestResult::ok(sprintf(
            'Última chamada recebida: %s, em %s.',
            $last['ferramenta'],
            date('d/m H:i', (int) strtotime($last['created_at'])),
        ));
    }
}
