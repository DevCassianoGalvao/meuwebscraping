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
$container = require __DIR__ . '/preparar.php';

$lock = Lock::acquire(BASE_PATH . '/storage/locks', 'schedule');
if ($lock === null) {
    exit(0);
}

$container->get(App\Services\Settings::class)->set('cron.schedule', date('Y-m-d H:i:s'));

// LGPD: limpeza diária de dados antigos.
$cleaned = $container->get(App\Services\Retention::class)->daily(date('Y-m-d'));
if ($cleaned !== null) {
    echo date('H:i') . "  {$cleaned}\n";
}

// E-mails aprovados (modo SMTP): no máximo um por execução, dentro da janela.
$sent = $container->get(App\Services\EmailDispatcher::class)->tick(new DateTimeImmutable());
if ($sent !== null) {
    echo date('H:i') . "  {$sent}
";
}

$email = $container->get(UserRepository::class)->firstEmail();
if ($email !== null) {
    foreach ($container->get(DailyRoutine::class)->run(new DateTimeImmutable(), $email) as $line) {
        echo date('H:i') . "  {$line}\n";
    }
}

$lock->release();
