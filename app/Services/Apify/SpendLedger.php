<?php

declare(strict_types=1);

namespace App\Services\Apify;

/** O que o próprio sistema sabe do gasto: custo gravado e runs ainda em andamento. */
interface SpendLedger
{
    /** Custo real já registrado nos runs do mês corrente. */
    public function spentThisMonthUsd(): float;

    /** Estimativa dos runs iniciados e ainda não concluídos. */
    public function committedUsd(): float;
}
