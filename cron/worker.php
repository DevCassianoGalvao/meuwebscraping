<?php

declare(strict_types=1);

use App\Core\Lock;
use App\Services\Jobs\Worker;

// Processa a fila de jobs em fatias de até ~45 s. Rode pelo cron a cada 1 a 5 minutos:
//   php /caminho/cron/worker.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var App\Core\Container $container */
$container = require __DIR__ . '/preparar.php';

$lock = Lock::acquire(BASE_PATH . '/storage/locks', 'worker');
if ($lock === null) {
    exit(0); // outra execução ainda está rodando
}

$container->get(App\Services\Settings::class)->set('cron.worker', date('Y-m-d H:i:s'));
$container->get(Worker::class)->run($container->get('config')['worker_limite_segundos']);

$lock->release();
