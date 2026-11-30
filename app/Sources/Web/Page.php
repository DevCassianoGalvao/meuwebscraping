<?php

declare(strict_types=1);

namespace App\Sources\Web;

final class Page
{
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        public readonly string $body,
    ) {
    }
}
