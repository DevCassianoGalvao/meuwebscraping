<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Ai\UsageLedger;
use PDO;

final class PdoUsageLedger implements UsageLedger
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function spentThisMonthUsd(): float
    {
        return (float) $this->pdo->query(
            "SELECT COALESCE(SUM(custo_usd), 0) FROM ai_usage WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
        )->fetchColumn();
    }

    public function record(?int $companyId, string $use, string $model, array $tokens, float $costUsd): void
    {
        $this->pdo->prepare(
            'INSERT INTO ai_usage (company_id, uso, modelo, tokens_entrada, tokens_saida, tokens_cache_escrita, tokens_cache_leitura, custo_usd)
             VALUES (:empresa, :uso, :modelo, :entrada, :saida, :cache_escrita, :cache_leitura, :custo)'
        )->execute($tokens + ['empresa' => $companyId, 'uso' => $use, 'modelo' => $model, 'custo' => $costUsd]);
    }
}
