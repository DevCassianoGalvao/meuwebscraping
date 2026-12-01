<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ReportRepository;
use App\Services\ScoreSettings;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;
use App\Services\Connection\ConnectionTest;
use App\Services\McpTokens;
use App\Services\Playbooks;
use App\Services\SettingsCards;
use App\Services\Suppression;
use App\Services\ValidationException;
use Closure;
use RuntimeException;

/** Tela Configurações. As ações respondem JSON com a situação atualizada. */
final class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $suppression = $this->container->get(Suppression::class);

        return $this->view('configuracoes', [
            'titulo' => 'Configurações',
            'ativo' => 'configuracoes',
            'scripts' => ['configuracoes.js'],
            'estado' => [
                'cartoes' => $this->cards()->state(),
                'mcp' => $this->mcpState($request),
                'playbooks' => $this->container->get(Playbooks::class)->all(),
                'supressao' => ['total' => $suppression->count(), 'itens' => $suppression->search()],
                'score' => $this->container->get(ScoreSettings::class)->state(),
                'sistema' => $this->systemState(),
            ],
        ]);
    }

    /** @param array<string,string> $params */
    public function save(Request $request, array $params): Response
    {
        $card = $this->cardId($params);
        if ($card === null) {
            return $this->notFound();
        }

        return $this->guard(function () use ($request, $card): array {
            $this->cards()->save($card, (array) $request->input('campos', []));

            return ['cartoes' => $this->cards()->state()];
        });
    }

    /** @param array<string,string> $params */
    public function test(Request $request, array $params): Response
    {
        $card = $this->cardId($params);
        if ($card === null) {
            return $this->notFound();
        }
        // O teste pode esperar um serviço externo: libera a sessão para as outras abas.
        $userEmail = (string) $this->container->get(UserRepository::class)->emailById((int) Auth::id());
        session_write_close();

        return $this->guard(function () use ($card, $userEmail): array {
            /** @var ConnectionTest $test */
            $test = $this->container->get("teste.{$card}");
            $result = $test->test($userEmail);
            $this->cards()->recordTest($card, $result);

            return [
                'resultado' => ['ok' => $result->ok, 'texto' => $result->message],
                'cartoes' => $this->cards()->state(),
            ];
        });
    }

    public function generateToken(Request $request): Response
    {
        $token = $this->container->get(McpTokens::class)->generate();

        return Response::json(['token' => $token, 'mcp' => $this->mcpState($request), 'cartoes' => $this->cards()->state()]);
    }

    public function revokeToken(Request $request): Response
    {
        $this->container->get(McpTokens::class)->revoke();

        return Response::json(['mcp' => $this->mcpState($request), 'cartoes' => $this->cards()->state()]);
    }

    public function savePlaybook(Request $request): Response
    {
        return $this->guard(function () use ($request): array {
            $playbooks = $this->container->get(Playbooks::class);
            $playbooks->save($request->all());

            return ['playbooks' => $playbooks->all()];
        });
    }

    public function searchSuppression(Request $request): Response
    {
        $term = $request->query('q', '');

        return Response::json(['itens' => $this->container->get(Suppression::class)->search(is_string($term) ? $term : '')]);
    }

    public function addSuppression(Request $request): Response
    {
        return $this->guard(function () use ($request): array {
            $suppression = $this->container->get(Suppression::class);
            $added = $suppression->add((string) $request->input('valor', ''), (string) $request->input('motivo', ''));

            return [
                'mensagem' => $added ? 'Adicionado à supressão.' : 'Esse valor já estava na lista.',
                'supressao' => ['total' => $suppression->count(), 'itens' => $suppression->search()],
            ];
        });
    }

    public function importSuppression(Request $request): Response
    {
        return $this->guard(function () use ($request): array {
            $suppression = $this->container->get(Suppression::class);
            $r = $suppression->import((string) $request->input('conteudo', ''));

            return [
                'mensagem' => "{$r['novos']} novos, {$r['repetidos']} repetidos, {$r['invalidos']} inválidos.",
                'supressao' => ['total' => $suppression->count(), 'itens' => $suppression->search()],
            ];
        });
    }

    /** @param array<string,string> $params */
    public function removeSecret(Request $request, array $params): Response
    {
        $card = $this->cardId($params);
        if ($card === null) {
            return $this->notFound();
        }

        return $this->guard(function () use ($request, $card): array {
            $this->cards()->removeSecret($card, (string) $request->input('campo', ''));

            return ['cartoes' => $this->cards()->state()];
        });
    }

    public function saveScore(Request $request): Response
    {
        return $this->guard(function () use ($request): array {
            $score = $this->container->get(ScoreSettings::class);
            $queued = $score->save((array) $request->input('pesos', []), (array) $request->input('limiares', []));

            return ['score' => $score->state(), 'recalculando' => $queued];
        });
    }

    public function system(Request $request): Response
    {
        return Response::json($this->systemState());
    }

    /** @param array<string,string> $params */
    public function retryJob(Request $request, array $params): Response
    {
        $this->container->get(ReportRepository::class)->retryJob((int) $params['id']);
        $this->container->get(\App\Repositories\AuditLogRepository::class)->add('painel', 'jobs.repetir', ['id' => (int) $params['id']], 'ok');

        return Response::json($this->systemState());
    }

    public function clearFailedJobs(Request $request): Response
    {
        $this->container->get(ReportRepository::class)->clearFailedJobs();

        return Response::json($this->systemState());
    }

    /** @return array<string,mixed> */
    private function systemState(): array
    {
        $reports = $this->container->get(ReportRepository::class);
        $settings = $this->container->get(\App\Services\Settings::class);
        $names = ['apify.start' => 'Início da busca na Apify', 'apify.poll' => 'Consulta da busca', 'apify.import' => 'Importação',
            'enrich.contacts' => 'Contatos do site', 'enrich.instagram' => 'Perfil do Instagram (Meta)', 'enrich.pagespeed' => 'PageSpeed',
            'instagram.batch' => 'Lote de perfis do Instagram', 'diagnose' => 'Diagnóstico e score', 'ai.strategy' => 'Mensagem pela API'];

        return $reports->health() + [
            'cron_worker' => $settings->get('cron.worker'),
            'cron_schedule' => $settings->get('cron.schedule'),
            'erros' => array_map(static fn (array $j) => [
                'id' => (int) $j['id'], 'tipo' => $names[$j['tipo']] ?? $j['tipo'], 'tentativas' => (int) $j['tentativas'],
                'erro' => mb_substr((string) $j['ultimo_erro'], 0, 400), 'quando' => $j['updated_at'],
            ], $reports->failedJobs(50)),
        ];
    }

    /** @param Closure(): array<string,mixed> $action */
    private function guard(Closure $action): Response
    {
        try {
            return Response::json($action());
        } catch (ValidationException $e) {
            return Response::json(['erro' => 'Confira os campos marcados.', 'campos' => $e->errors], 422);
        } catch (RuntimeException $e) {
            error_log((string) $e);

            return Response::json(['erro' => 'Não foi possível concluir. O detalhe ficou em storage/logs.'], 500);
        }
    }

    /** @return array<string,mixed> */
    private function mcpState(Request $request): array
    {
        $scheme = $request->isHttps() ? 'https' : 'http';

        return [
            'url' => $scheme . '://' . $request->host() . $request->basePath . '/mcp',
            'token' => $this->container->get(McpTokens::class)->active(),
            'conexoes' => $this->container->get(McpTokens::class)->oauthConnections(),
            'tarefa' => (string) file_get_contents(BASE_PATH . '/config/tarefa_agendada.txt'),
            'chamadas' => $this->container->get(AuditLogRepository::class)->latest('mcp', 5),
        ];
    }

    /** @param array<string,string> $params */
    private function cardId(array $params): ?string
    {
        $card = $params['cartao'] ?? '';

        return in_array($card, ['ia', 'coleta', 'instagram', 'email', 'perfil', 'mcp'], true) ? $card : null;
    }

    private function notFound(): Response
    {
        return Response::json(['erro' => 'Cartão desconhecido.'], 404);
    }

    private function cards(): SettingsCards
    {
        return $this->container->get(SettingsCards::class);
    }
}
