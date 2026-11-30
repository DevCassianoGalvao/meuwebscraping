<?php

declare(strict_types=1);

use App\Core\Lock;
use App\Repositories\UserRepository;
use App\Services\DailyRoutine;

// Rotina dos dias úteis. Rode pelo cron a cada 5 minutos (cada etapa acontece uma vez por dia):
//   php /caminho/cron/schedule.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';

$lock = Lock::acquire(BASE_PATH . '/storage/locks', 'schedule');
if ($lock === null) {
    exit(0);
}

$email = $container->get(UserRepository::class)->firstEmail();
if ($email !== null) {
    foreach ($container->get(DailyRoutine::class)->run(new DateTimeImmutable(), $email) as $line) {
        echo date('H:i') . "  {$line}\n";
    }
}

$lock->release();
