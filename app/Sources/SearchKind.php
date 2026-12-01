<?php

declare(strict_types=1);

namespace App\Sources;

/** Um tipo de busca na Apify (searches.tipo): o que mandar ao Actor e o que fazer com o resultado. */
interface SearchKind
{
    /** Chave do Actor em config/apify.php. */
    public function actorKey(): string;

    /**
     * @param array<string,mixed> $params searches.params_json
     * @return array<string,mixed> input do Actor
     */
    public function input(array $params): array;

    /** @param array<string,mixed> $params */
    public function estimateUsd(array $params): float;

    /** Nome gravado em raw_payloads.fonte. */
    public function source(): string;

    /**
     * Remove do item bruto o que não deve ser guardado.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function minimize(array $item): array;

    /**
     * @param array<string,mixed> $item já minimizado
     * @param array<string,mixed> $search linha de searches
     * @return array{guardar:bool, empresa:?int} se o dado bruto deve ser guardado, e de qual empresa
     */
    public function import(array $item, array $search): array;

    /**
     * Chamado uma vez, depois da última página.
     *
     * @param array<string,mixed> $search
     */
    public function finish(array $search): void;
}
