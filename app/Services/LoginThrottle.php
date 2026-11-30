<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LoginAttemptRepository;
use DateTimeImmutable;

/** Limita tentativas de login por IP: N falhas na janela bloqueiam até a janela passar. */
final class LoginThrottle
{
    public function __construct(
        private readonly LoginAttemptRepository $attempts,
        private readonly int $maxFailures = 5,
        private readonly int $windowMinutes = 15,
    ) {
    }

    public function tooManyAttempts(string $ip): bool
    {
        return $this->attempts->countFailuresSince($ip, $this->windowStart()) >= $this->maxFailures;
    }

    public function record(string $ip, string $email, bool $success): void
    {
        $this->attempts->record($ip, $email, $success);
    }

    public function windowMinutes(): int
    {
        return $this->windowMinutes;
    }

    private function windowStart(): DateTimeImmutable
    {
        return new DateTimeImmutable("-{$this->windowMinutes} minutes");
    }
}
