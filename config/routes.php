<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CampaignController;
use App\Controllers\OAuthController;
use App\Controllers\OnboardingController;
use App\Controllers\LeadsController;
use App\Controllers\PipelineController;
use App\Controllers\SettingsController;
use App\Controllers\TodayController;
use App\Core\Router;

return static function (Router $r): void {
    $guest = ['middleware' => ['guest']];
    $auth = ['middleware' => ['auth']];

    $r->get('/login', [AuthController::class, 'showLogin'], $guest);
    $r->post('/login', [AuthController::class, 'login'], $guest);
    $r->post('/logout', [AuthController::class, 'logout'], $auth);

    // Conector MCP: descoberta e OAuth (chamados pelo Claude, sem sessão nem CSRF).
    $open = ['csrf' => false];
    foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'] as $path) {
        $r->get($path, [OAuthController::class, 'resourceMetadata']);
        $r->add('OPTIONS', $path, [OAuthController::class, 'preflight']);
    }
    foreach (['/.well-known/oauth-authorization-server', '/.well-known/openid-configuration'] as $path) {
        $r->get($path, [OAuthController::class, 'serverMetadata']);
        $r->add('OPTIONS', $path, [OAuthController::class, 'preflight']);
    }
    $r->get('/oauth/jwks', [OAuthController::class, 'jwks']);
    $r->post('/oauth/register', [OAuthController::class, 'register'], $open);
    $r->add('OPTIONS', '/oauth/register', [OAuthController::class, 'preflight']);
    $r->post('/oauth/token', [OAuthController::class, 'token'], $open);
    $r->add('OPTIONS', '/oauth/token', [OAuthController::class, 'preflight']);
    $r->get('/oauth/authorize', [OAuthController::class, 'authorize']);
    $r->post('/oauth/authorize', [OAuthController::class, 'decide'], $auth);

    $r->get('/', [TodayController::class, 'index'], $auth);
    $r->get('/hoje/estado', [TodayController::class, 'refresh'], $auth);
    $r->post('/hoje/fila', [TodayController::class, 'queueBatch'], $auth);
    $r->post('/hoje/trazer', [TodayController::class, 'queueRestore'], $auth);
    // Leads: as rotas fixas vêm antes de /leads/{id}.
    $r->get('/leads', [LeadsController::class, 'index'], $auth);
    $r->get('/leads/lista', [LeadsController::class, 'search'], $auth);
    $r->get('/leads/exportar', [LeadsController::class, 'export'], $auth);
    $r->post('/leads/lote', [LeadsController::class, 'batch'], $auth);
    $r->get('/leads/{id}', [TodayController::class, 'lead'], $auth);
    $r->post('/leads/{id}/email/gmail', [TodayController::class, 'emailGmail'], $auth);
    $r->post('/leads/{id}/email/enviei', [TodayController::class, 'emailSent'], $auth);
    $r->post('/leads/{id}/email/aprovar', [TodayController::class, 'emailApprove'], $auth);
    $r->post('/leads/{id}/email/cancelar', [TodayController::class, 'emailCancel'], $auth);
    $r->post('/leads/{id}/followup', [TodayController::class, 'followUp'], $auth);
    $r->post('/leads/{id}/followup/pular', [TodayController::class, 'skipFollowUp'], $auth);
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
    $r->get('/campanhas', [CampaignController::class, 'index'], $auth);
    $r->get('/campanhas/estado', [CampaignController::class, 'refresh'], $auth);
    $r->post('/campanhas', [CampaignController::class, 'save'], $auth);
    $r->post('/campanhas/{id}/status', [CampaignController::class, 'status'], $auth);
    $r->post('/campanhas/{id}/rodar', [CampaignController::class, 'run'], $auth);
    $r->post('/campanhas/rodada/passo', [CampaignController::class, 'step'], $auth);
    $r->post('/campanhas/rodada/fechar', [CampaignController::class, 'closeRun'], $auth);
    $r->post('/campanhas/{id}/duplicar', [CampaignController::class, 'duplicate'], $auth);
    $r->post('/campanhas/{id}/recomecar', [CampaignController::class, 'reset'], $auth);
    $r->get('/pipeline', [PipelineController::class, 'index'], $auth);
    $r->get('/pipeline/estado', [PipelineController::class, 'refresh'], $auth);
    $r->post('/pipeline/mover', [PipelineController::class, 'move'], $auth);
    $r->post('/pipeline/emails/aprovar', [PipelineController::class, 'approveEmails'], $auth);
    $r->get('/configuracoes', [SettingsController::class, 'index'], $auth);
    $r->post('/configuracoes/cartoes/{cartao}', [SettingsController::class, 'save'], $auth);
    $r->post('/configuracoes/cartoes/{cartao}/testar', [SettingsController::class, 'test'], $auth);
    $r->post('/configuracoes/cartoes/{cartao}/remover', [SettingsController::class, 'removeSecret'], $auth);
    $r->post('/configuracoes/score', [SettingsController::class, 'saveScore'], $auth);
    $r->get('/configuracoes/sistema', [SettingsController::class, 'system'], $auth);
    $r->post('/configuracoes/jobs/limpar', [SettingsController::class, 'clearFailedJobs'], $auth);
    $r->post('/configuracoes/jobs/{id}/repetir', [SettingsController::class, 'retryJob'], $auth);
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
