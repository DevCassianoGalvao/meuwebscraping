<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CampaignController;
use App\Controllers\OnboardingController;
use App\Controllers\PageController;
use App\Controllers\SettingsController;
use App\Controllers\TodayController;
use App\Core\Router;

return static function (Router $r): void {
    $guest = ['middleware' => ['guest']];
    $auth = ['middleware' => ['auth']];

    $r->get('/login', [AuthController::class, 'showLogin'], $guest);
    $r->post('/login', [AuthController::class, 'login'], $guest);
    $r->post('/logout', [AuthController::class, 'logout'], $auth);

    $r->get('/', [TodayController::class, 'index'], $auth);
    $r->get('/hoje/estado', [TodayController::class, 'refresh'], $auth);
    $r->get('/leads/{id}', [TodayController::class, 'lead'], $auth);
    $r->post('/leads/{id}/mensagens', [TodayController::class, 'messages'], $auth);
    $r->post('/leads/{id}/whatsapp', [TodayController::class, 'openWhatsApp'], $auth);
    $r->post('/leads/{id}/enviei', [TodayController::class, 'sent'], $auth);
    $r->post('/leads/{id}/descartar', [TodayController::class, 'discard'], $auth);
    $r->post('/leads/{id}/desfazer', [TodayController::class, 'undo'], $auth);
    $r->post('/leads/{id}/etapa', [TodayController::class, 'stage'], $auth);
    $r->post('/leads/{id}/nao-contatar', [TodayController::class, 'doNotContact'], $auth);
    $r->post('/leads/{id}/dm', [TodayController::class, 'directMessage'], $auth);
    $r->post('/leads/{id}/dm-aberta', [TodayController::class, 'openedDirectMessage'], $auth);
    $r->post('/leads/{id}/regerar', [TodayController::class, 'rewrite'], $auth);
    $r->post('/leads/{id}/versao', [TodayController::class, 'restoreVersion'], $auth);
    $r->post('/leads/{id}/exemplo', [TodayController::class, 'saveExample'], $auth);
    $r->get('/leads', [PageController::class, 'leads'], $auth);
    $r->get('/campanhas', [CampaignController::class, 'index'], $auth);
    $r->get('/campanhas/estado', [CampaignController::class, 'refresh'], $auth);
    $r->post('/campanhas', [CampaignController::class, 'save'], $auth);
    $r->post('/campanhas/{id}/status', [CampaignController::class, 'status'], $auth);
    $r->post('/campanhas/{id}/rodar', [CampaignController::class, 'run'], $auth);
    $r->post('/campanhas/{id}/duplicar', [CampaignController::class, 'duplicate'], $auth);
    $r->post('/campanhas/{id}/recomecar', [CampaignController::class, 'reset'], $auth);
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
