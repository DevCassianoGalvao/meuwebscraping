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
        $last = $this->audit->latest('mcp', 1)[0] ?? null;
        if ($last === null) {
            return !$this->tokens->connected()
                ? TestResult::fail('Nenhuma conexão ainda. Adicione o conector no Claude ou gere um token.')
                : TestResult::ok('Conexão pronta. Nenhuma chamada de escrita recebida ainda.');
        }

        return TestResult::ok(sprintf(
            'Última chamada recebida: %s, em %s.',
            $last['ferramenta'],
            date('d/m H:i', (int) strtotime($last['created_at'])),
        ));
    }
}
