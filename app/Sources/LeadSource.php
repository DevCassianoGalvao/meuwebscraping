<?php

declare(strict_types=1);

namespace App\Sources;

/** Uma fonte de leads: transforma o item bruto nos campos da tabela companies. */
interface LeadSource
{
    /** Nome gravado em raw_payloads.fonte e companies.fonte. */
    public function name(): string;

    /**
     * @param array<string,mixed> $item item bruto
     * @param array<string,mixed> $search linha da tabela searches
     * @return array<string,mixed>|null colunas de companies, ou null para descartar o item
     */
    public function normalize(array $item, array $search): ?array;
}
