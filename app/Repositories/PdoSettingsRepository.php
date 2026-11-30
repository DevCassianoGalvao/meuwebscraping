<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PdoSettingsRepository implements SettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(): array
    {
        $rows = [];
        foreach ($this->pdo->query('SELECT chave, valor, criptografado FROM settings') as $row) {
            $rows[$row['chave']] = [
                'valor' => $row['valor'],
                'criptografado' => (bool) $row['criptografado'],
            ];
        }

        return $rows;
    }

    public function put(string $key, ?string $value, bool $encrypted): void
    {
        // VALUES() em vez do alias de linha: funciona também em MariaDB, comum em hospedagem.
        $stmt = $this->pdo->prepare(
            'INSERT INTO settings (chave, valor, criptografado) VALUES (:chave, :valor, :criptografado)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), criptografado = VALUES(criptografado)'
        );
        $stmt->execute([
            'chave' => $key,
            'valor' => $value,
            'criptografado' => $encrypted ? 1 : 0,
        ]);
    }

    public function delete(string $key): void
    {
        $this->pdo->prepare('DELETE FROM settings WHERE chave = :chave')->execute(['chave' => $key]);
    }
}
