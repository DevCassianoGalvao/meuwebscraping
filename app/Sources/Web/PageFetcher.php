<?php

declare(strict_types=1);

namespace App\Sources\Web;

interface PageFetcher
{
    /** @return Page|null null quando não deu para baixar (rede, TLS, endereço bloqueado) */
    public function get(string $url, float $timeoutSeconds): ?Page;
}
