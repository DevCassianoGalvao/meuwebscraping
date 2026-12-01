<?php

declare(strict_types=1);

namespace App\Setup;

use PDO;

/** Aplica, em ordem, os arquivos .sql de database/migrations que ainda não rodaram. */
final class Migrator
{
    /** @return list<string> nomes das migrations aplicadas agora */
    public static function run(PDO $pdo, string $dir): array
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                migracao VARCHAR(190) NOT NULL PRIMARY KEY,
                executada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $done = $pdo->query('SELECT migracao FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob("{$dir}/*.sql") ?: [];
        sort($files);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            // Tira comentários de linha e separa por ';' no fim da linha.
            $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
            foreach (preg_split('/;\s*$/m', $sql) ?: [] as $statement) {
                if (trim($statement) !== '') {
                    $pdo->exec($statement);
                }
            }
            $pdo->prepare('INSERT INTO migrations (migracao) VALUES (:m)')->execute(['m' => $name]);
            $applied[] = $name;
        }

        return $applied;
    }
}
