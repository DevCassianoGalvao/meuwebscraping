<?php

declare(strict_types=1);

// Incluído pelos dois crons: depois de um "Update from Remote", extrai dependências novas e aplica
// as migrations pendentes, sem precisar de Terminal. Devolve o contêiner, ou encerra se não houver
// instalação.
use App\Core\Lock;
use App\Setup\Dependencies;
use App\Setup\Migrator;

$base = dirname(__DIR__);
require $base . '/app/Setup/Dependencies.php';

if (!Dependencies::ready($base) || !is_file($base . '/.env')) {
    exit(0); // ainda não instalado
}
Dependencies::refresh($base);

/** @var App\Core\Container $container */
$container = require $base . '/app/bootstrap.php';

$migrating = Lock::acquire($base . '/storage/locks', 'migrate');
if ($migrating === null) {
    exit(0); // o outro cron está atualizando o banco
}
foreach (Migrator::run($container->get(PDO::class), $base . '/database/migrations') as $name) {
    echo date('H:i') . "  migration aplicada: {$name}\n";
}
$migrating->release();

return $container;
