<?php

declare(strict_types=1);

namespace App\Services\Apify;

use App\Services\SettingsCards;

/** Teto mensal: nenhum run começa se o gasto, somado à estimativa, passar do limite. */
final class ApifyBudget
{
    public function __construct(
        private readonly ApifyApi $api,
        private readonly SpendLedger $ledger,
        private readonly SettingsCards $cards,
    ) {
    }

    /**
     * Garante que cabe e devolve quanto sobra antes deste run.
     * Sem conseguir consultar a conta, a ApifyException sobe: nada é iniciado às cegas.
     *
     * @throws BudgetExceeded|ApifyException
     */
    public function assertFits(float $estimateUsd): float
    {
        $cap = (float) $this->cards->value('coleta', 'teto_usd');
        // A conta enxerga gastos feitos fora do sistema; o registro local cobre o atraso dela.
        $spent = max($this->api->monthlyUsageUsd(), $this->ledger->spentThisMonthUsd())
            + $this->ledger->committedUsd();
        $remaining = $cap - $spent;

        if ($estimateUsd > $remaining + 0.00001) {
            $money = static fn (float $v) => 'US$ ' . number_format($v, 2, ',', '.');
            throw new BudgetExceeded(sprintf(
                'Teto da Apify: gasto e reservado %s de %s; esta busca custaria cerca de %s.',
                $money($spent),
                $money($cap),
                $money($estimateUsd),
            ));
        }

        return $remaining;
    }
}
