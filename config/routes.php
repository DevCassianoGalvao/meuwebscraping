<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\OnboardingController;
use App\Controllers\PageController;
use App\Controllers\SettingsController;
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
    $r->get('/configuracoes', [SettingsController::class, 'index'], $auth);
    $r->post('/configuracoes/cartoes/{cartao}', [SettingsController::class, 'save'], $auth);
    $r->post('/configuracoes/cartoes/{cartao}/testar', [SettingsController::class, 'test'], $auth);
    $r->post('/configuracoes/mcp/token', [SettingsController::class, 'generateToken'], $auth);
    $r->post('/configuracoes/mcp/revogar', [SettingsController::class, 'revokeToken'], $auth);
    $r->post('/configuracoes/playbooks', [SettingsController::class, 'savePlaybook'], $auth);
    $r->get('/configuracoes/supressao', [SettingsController::class, 'searchSuppression'], $auth);
    $r->post('/configuracoes/supressao', [SettingsController::class, 'addSuppression'], $auth);
    $r->post('/configuracoes/supressao/importar', [SettingsController::class, 'importSuppression'], $auth);

    $r->get('/primeiro-acesso', [OnboardingController::class, 'index'], $auth);
    $r->post('/primeiro-acesso/campanha', [OnboardingController::class, 'createCampaign'], $auth);
    $r->post('/primeiro-acesso/concluir', [OnboardingController::class, 'finish'], $auth);
};
