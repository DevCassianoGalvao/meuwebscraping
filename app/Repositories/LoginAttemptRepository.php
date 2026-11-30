<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeInterface;
use PDO;

final class LoginAttemptRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function countFailuresSince(string $ip, DateTimeInterface $since): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = :ip AND sucesso = 0 AND created_at >= :desde'
        );
        $stmt->execute(['ip' => $ip, 'desde' => $since->format('Y-m-d H:i:s')]);

        return (int) $stmt->fetchColumn();
    }

    public function record(string $ip, string $email, bool $success): void
    {
        $this->pdo->prepare('INSERT INTO login_attempts (ip, email, sucesso) VALUES (:ip, :email, :sucesso)')
            ->execute(['ip' => $ip, 'email' => mb_substr($email, 0, 190), 'sucesso' => $success ? 1 : 0]);
    }
}
