<?php

declare(strict_types=1);

use App\Core\Lock;

// Rotina diária: campanha da manhã, plano B das 07:55, follow-ups e janela de e-mail.
// Implementada no prompt 6 do plano. Rode pelo cron:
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

$lock->release();
