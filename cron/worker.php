<?php

declare(strict_types=1);

use App\Core\Lock;

// Processa a fila de jobs em fatias de até ~45 s. Rode pelo cron a cada 1 a 5 minutos:
//   php /caminho/cron/worker.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';

$lock = Lock::acquire(BASE_PATH . '/storage/locks', 'worker');
if ($lock === null) {
    exit(0); // outra execução ainda está rodando
}

$deadline = microtime(true) + $container->get('config')['worker_limite_segundos'];

// Fase 0: a fila ainda não tem handlers. Eles entram no prompt 4 (Apify e fila).
// Laço futuro: enquanto microtime(true) < $deadline, pega o próximo job e processa.
unset($deadline);

$lock->release();
