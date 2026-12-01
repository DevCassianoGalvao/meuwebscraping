<?php

declare(strict_types=1);

namespace App\Setup;

use App\Services\Crypto;
use Dotenv\Dotenv;
use PDO;
use PDOException;
use RuntimeException;

/** Cria e confere o .env: só os dados do banco e a APP_KEY. */
final class EnvFile
{
    /** @param array<string,string> $values @return string|null mensagem de erro, ou null se conectou */
    public static function connectionError(array $values): ?string
    {
        // Nada de ";" nos pedaços do DSN: acrescentaria parâmetros à conexão.
        foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE'] as $key) {
            if (!preg_match('/^[\w.:-]+$/', (string) ($values[$key] ?? ''))) {
                return "Valor inválido em {$key}.";
            }
        }
        try {
            new PDO(
                "mysql:host={$values['DB_HOST']};port={$values['DB_PORT']};dbname={$values['DB_DATABASE']};charset=utf8mb4",
                $values['DB_USERNAME'] ?? '',
                $values['DB_PASSWORD'] ?? '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
            );

            return null;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    /** @param array<string,string> $values dados do banco */
    public static function write(string $base, array $values): void
    {
        // Aspas duplas com escape: a senha pode ter qualquer caractere.
        $content = "# Só banco e APP_KEY. As chaves de API ficam em Configurações, cifradas.\n";
        foreach ($values as $name => $value) {
            $content .= $name . '="' . addcslashes($value, "\\\"$") . "\"\n";
        }
        $content .= 'APP_KEY=' . Crypto::generateAppKey() . "\nAPP_ENV=production\n";

        $file = "{$base}/.env";
        $mask = umask(0077);
        $written = file_put_contents($file, $content);
        umask($mask);
        if ($written === false) {
            throw new RuntimeException('Não consegui gravar o arquivo .env. Confira as permissões da pasta do projeto.');
        }
        @chmod($file, 0600);

        $saved = Dotenv::createArrayBacked($base)->load();
        if (($saved['DB_PASSWORD'] ?? null) !== ($values['DB_PASSWORD'] ?? '')) {
            unlink($file);
            throw new RuntimeException('A senha do banco tem caracteres que o .env não reproduziu. Troque por letras e números.');
        }
    }
}
