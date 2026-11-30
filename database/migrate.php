<?php

declare(strict_types=1);

// Aplica, em ordem, os arquivos .sql de database/migrations que ainda não rodaram.
//   php database/migrate.php
use App\Core\Database;
use App\Core\Env;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
Env::load(dirname(__DIR__));

$pdo = Database::connect();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        migracao VARCHAR(190) NOT NULL PRIMARY KEY,
        executada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$done = $pdo->query('SELECT migracao FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files);

$applied = 0;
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
    echo "ok  {$name}\n";
    $applied++;
}

echo $applied > 0 ? "{$applied} migration(s) aplicada(s).\n" : "Nada a migrar.\n";
