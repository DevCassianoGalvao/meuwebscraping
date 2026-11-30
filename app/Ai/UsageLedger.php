<?php

declare(strict_types=1);

namespace App\Ai;

interface UsageLedger
{
    public function spentThisMonthUsd(): float;

    /** @param array{entrada:int, saida:int, cache_escrita:int, cache_leitura:int} $tokens */
    public function record(?int $companyId, string $use, string $model, array $tokens, float $costUsd): void;
}
