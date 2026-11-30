<?php

declare(strict_types=1);

namespace App\Ai;

/** Os únicos fatos que uma mensagem pode citar. Fraquezas de reputação ficam de fora. */
final class Facts
{
    private const NEVER_TELL = ['reputacao_baixa'];

    /**
     * @param array<string,mixed> $company
     * @param list<array{codigo:string, evidencia:string}> $signals
     * @return list<string>
     */
    public static function available(array $company, array $signals): array
    {
        $facts = [];
        $rating = (float) ($company['nota'] ?? 0);
        $reviews = (int) ($company['avaliacoes'] ?? 0);
        if ($rating >= 4.3 && $reviews >= 15) {
            $facts[] = 'nota ' . number_format($rating, 1, ',', '') . " com {$reviews} avaliações";
        }
        foreach ($signals as $signal) {
            if (!in_array($signal['codigo'], self::NEVER_TELL, true)) {
                $facts[] = (string) $signal['evidencia'];
            }
        }

        return $facts;
    }
}
