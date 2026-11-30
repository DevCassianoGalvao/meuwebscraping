<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\PageController;
use App\Core\Router;

return static function (Router $r): void {
    $guest = ['middleware' => ['guest']];
    $auth = ['middleware' => ['auth']];

    $r->get('/login', [AuthController::class, 'showLogin'], $guest);
    $r->post('/login', [AuthController::class, 'login'], $guest);
    $r->post('/logout', [AuthController::class, 'logout'], $auth);

    $r->get('/', [PageController::class, 'hoje'], $auth);
    $r->get('/leads', [PageController::class, 'leads'], $auth);
    $r->get('/campanhas', [PageController::class, 'campanhas'], $auth);
    $r->get('/pipeline', [PageController::class, 'pipeline'], $auth);
    $r->get('/configuracoes', [PageController::class, 'configuracoes'], $auth);
};
