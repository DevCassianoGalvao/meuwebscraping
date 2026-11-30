<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{id:int|string, email:string, password_hash:string, nome:?string}|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, email, password_hash, nome FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function emailById(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT email FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $email = $stmt->fetchColumn();

        return $email === false ? null : $email;
    }

    public function firstEmail(): ?string
    {
        $email = $this->pdo->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();

        return $email === false ? null : $email;
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function create(string $email, string $passwordHash, ?string $nome = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO users (email, password_hash, nome) VALUES (:email, :hash, :nome)');
        $stmt->execute(['email' => mb_strtolower(trim($email)), 'hash' => $passwordHash, 'nome' => $nome]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => $passwordHash, 'id' => $id]);
    }

    public function touchLogin(int $id): void
    {
        $this->pdo->prepare('UPDATE users SET ultimo_login_em = NOW() WHERE id = :id')->execute(['id' => $id]);
    }
}
