<?php

declare(strict_types=1);

namespace App\Services\Connection;

final class TestResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $message,
    ) {
    }

    public static function ok(string $message): self
    {
        return new self(true, $message);
    }

    public static function fail(string $message): self
    {
        return new self(false, $message);
    }
}
