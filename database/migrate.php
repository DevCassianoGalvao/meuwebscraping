<?php

declare(strict_types=1);

// Aplica as migrations pendentes.
//   php database/migrate.php
use App\Core\Database;
use App\Core\Env;
use App\Setup\Migrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
Env::load(dirname(__DIR__));

$applied = Migrator::run(Database::connect(), __DIR__ . '/migrations');
foreach ($applied as $name) {
    echo "ok  {$name}\n";
}
echo $applied !== [] ? count($applied) . " migration(s) aplicada(s).\n" : "Nada a migrar.\n";
