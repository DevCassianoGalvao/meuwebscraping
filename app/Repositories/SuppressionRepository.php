<?php

declare(strict_types=1);

namespace App\Repositories;

interface SuppressionRepository
{
    /** @return bool false quando o valor já estava na lista */
    public function add(string $type, string $value, ?string $reason): bool;

    /** @return list<array{tipo:string, valor:string, motivo:?string, created_at:string}> */
    public function search(string $term, int $limit): array;

    public function count(): int;
}
