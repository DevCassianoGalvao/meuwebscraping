<?php

declare(strict_types=1);

// Incluído pelos dois crons: deixa a instalação em dia (como o site também faz) e Devolve o contêiner, ou encerra se não houver
// instalação.
use App\Setup\Dependencies;
use App\Setup\Updater;

$base = dirname(__DIR__);
require $base . '/app/Setup/Dependencies.php';
require $base . '/app/Setup/Updater.php';

if (!Dependencies::ready($base) || !is_file($base . '/.env')) {
    exit(0); // ainda não instalado
}
Updater::dependencies($base);

/** @var App\Core\Container $container */
$container = require $base . '/app/bootstrap.php';

foreach (Updater::database($base, static fn () => $container->get(PDO::class)) as $name) {
    echo date('H:i') . "  migration aplicada: {$name}\n";
}

return $container;
