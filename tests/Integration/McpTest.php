<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Mcp\McpEndpoint;
use App\Mcp\McpRepository;
use App\Mcp\OAuth;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\SpendLedger;
use App\Services\Campaigns;
use App\Services\CampaignRunner;
use App\Services\Jobs\Worker;
use App\Services\McpTokens;
use App\Services\QueueBuilder;
use App\Services\SettingsCards;
use App\Sources\ContactSource;
use App\Sources\Web\PageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use GuzzleHttp\Psr7\ServerRequest;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;

/** O conector inteiro, por HTTP simulado, com o MySQL de verdade. APAGA dados (ver MWS_INTEGRACAO). */
final class McpTest extends TestCase
{
    private const BASE = 'https://exemplo.com/scrap';

    private Container $c;
    private PDO $pdo;
    private string $token;
    private int $campaign;
    private int $lead;

    protected function setUp(): void
    {
        if (getenv('MWS_INTEGRACAO') !== '1') {
            self::markTestSkipped('Defina MWS_INTEGRACAO=1 num ambiente descartável.');
        }
        $this->c = require dirname(__DIR__, 2) . '/app/bootstrap.php';
        $this->pdo = $this->c->get(PDO::class);
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            self::markTestSkipped('Este banco tem usuário: não vou apagar dados reais.');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['daily_queue', 'strategies', 'outreach', 'lead_events', 'jobs', 'raw_payloads', 'apify_runs', 'searches', 'settings',
            'audit_log', 'signals', 'scores', 'pipeline', 'social_profiles', 'companies', 'suppression', 'campaigns', 'playbook_examples',
            'mcp_tokens', 'mcp_calls', 'oauth_clients', 'oauth_codes'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $api = new FakeApify(json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'), true));
        $api->status = 'SUCCEEDED';
        $this->c->set(ApifyApi::class, static fn () => $api);
        $this->c->set(PageFetcher::class, static fn () => new FakeFetcher());
        $this->c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));
        $this->c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget($c->get(ApifyApi::class), $c->get(SpendLedger::class), $c->get(SettingsCards::class)));

        $this->campaign = $this->c->get(Campaigns::class)->save(['nome' => 'Dentistas', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo',
            'uf' => 'RJ', 'nota_minima' => 20, 'ativa' => true, 'fontes' => ['maps']]);
        $this->c->get(CampaignRunner::class)->run($this->campaign);
        for ($i = 0; $i < 8; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            $this->c->get(Worker::class)->run(45);
        }
        $this->c->get(QueueBuilder::class)->build($this->c->get(\App\Repositories\CampaignRepository::class)->find($this->campaign), date('Y-m-d'));
        $this->lead = (int) $this->pdo->query("SELECT id FROM companies WHERE place_id = 'ChIJsimulado0001'")->fetchColumn();
        $this->token = $this->c->get(McpTokens::class)->generate();
    }

    /** @return array{0:int, 1:?array<mixed>, 2:array<string,string[]>} */
    private function rpc(string $method, ?array $params = null, ?string $token = null): array
    {
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params === null ? [] : ['params' => $params]);
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'];
        $token ??= $this->token;
        if ($token !== '') {
            $headers['Authorization'] = "Bearer {$token}";
        }
        $response = $this->c->get(McpEndpoint::class)->handle(
            new ServerRequest('POST', self::BASE . '/mcp', $headers, json_encode($message)),
            self::BASE,
        );

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true), $response->getHeaders()];
    }

    /** @return array{erro:bool, texto:string, dados:array<mixed>} */
    private function call(string $tool, array $arguments = []): array
    {
        [$status, $body] = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments ?: new \stdClass()]);
        self::assertSame(200, $status);
        self::assertArrayHasKey('result', $body, $tool . ': ' . json_encode($body));

        return [
            'erro' => (bool) $body['result']['isError'],
            'texto' => $body['result']['content'][0]['text'],
            'dados' => $body['result']['structuredContent'] ?? [],
        ];
    }

    private function ok(string $tool, array $arguments = []): array
    {
        $result = $this->call($tool, $arguments);
        self::assertFalse($result['erro'], "{$tool}: {$result['texto']}");

        return $result['dados'];
    }

    public function test_sem_token_ou_com_token_errado_responde_401_com_o_endereco_da_descoberta(): void
    {
        foreach (['', 'errado'] as $token) {
            [$status, , $headers] = $this->rpc('tools/list', null, $token);
            self::assertSame(401, $status);
            self::assertStringContainsString('resource_metadata="' . self::BASE . '/.well-known/oauth-protected-resource"', $headers['WWW-Authenticate'][0]);
        }
        $this->c->get(McpTokens::class)->revoke();
        self::assertSame(401, $this->rpc('tools/list')[0]);
    }

    public function test_inicializa_lista_todas_as_ferramentas_e_respeita_os_grupos(): void
    {
        [$status, $body] = $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]);
        self::assertSame(200, $status);
        self::assertSame('Meu Web Scraping', $body['result']['serverInfo']['name']);

        $tools = array_column($this->rpc('tools/list')[1]['result']['tools'], null, 'name');
        self::assertCount(27, $tools, '28 menos aprovar_emails, desligado por padrão');
        self::assertArrayNotHasKey('aprovar_emails', $tools);
        self::assertTrue($tools['leads_do_dia']['annotations']['readOnlyHint']);
        self::assertFalse($tools['salvar_mensagens']['annotations']['readOnlyHint']);
        foreach (array_keys($tools) as $name) {
            self::assertDoesNotMatchRegularExpression('/enviar|apagar|excluir|chave/', $name);
        }

        $this->c->get(SettingsCards::class)->save('mcp', ['grupo_campanhas' => '0', 'aprovar_emails' => '1']);
        $names = array_column($this->rpc('tools/list')[1]['result']['tools'], 'name');
        self::assertNotContains('criar_campanha', $names);
        self::assertContains('aprovar_emails', $names);
    }

    public function test_todas_as_leituras_funcionam(): void
    {
        $playbook = (int) $this->pdo->query('SELECT MIN(id) FROM playbooks')->fetchColumn();
        if ($playbook === 0) {
            $this->pdo->exec("INSERT INTO playbooks (slug, nome) VALUES ('t', 'Teste')");
            $playbook = (int) $this->pdo->lastInsertId();
        }
        foreach ([
            ['leads_do_dia', []], ['buscar_leads', []],
            ['buscar_leads', ['texto' => 'Fict', 'cidade' => 'Nova', 'faixa' => 'A', 'sinal' => 'sem_site', 'etapa' => 'novo', 'dias' => 5]],
            ['ver_lead', ['id' => $this->lead]], ['leads_sem_mensagem', ['limite' => 5]], ['follow_ups_do_dia', []],
            ['listar_campanhas', []], ['ver_campanha', ['id' => $this->campaign]], ['sugerir_proximos_bairros', []],
            ['listar_playbooks', []], ['ver_playbook', ['id' => $playbook]],
            ['metricas', []], ['metricas', ['por' => 'sinal']], ['metricas', ['por' => 'playbook']], ['metricas', ['por' => 'canal']], ['metricas', ['por' => 'cidade', 'dias' => 7]],
            ['gastos_do_mes', []], ['status_do_sistema', []], ['emails_para_aprovar', []],
        ] as [$tool, $arguments]) {
            $this->ok($tool, $arguments);
        }
        self::assertTrue($this->call('ver_lead', ['id' => 999999])['erro']);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM audit_log WHERE origem = 'mcp'")->fetchColumn(), 'leitura não vai para o log');
    }

    public function test_escrever_mensagens_pela_assinatura(): void
    {
        $package = $this->ok('leads_sem_mensagem', ['limite' => 30]);
        self::assertStringContainsString('no máximo dois fatos', $package['regras']);
        $lead = array_column($package['leads'], null, 'id')[$this->lead];
        self::assertNotEmpty($lead['fatos_disponiveis']);
        $total = count($package['leads']);

        $message = ['id' => $this->lead, 'whatsapp' => 'Oi! Sou o Cassiano Galvão. Posso te mandar 2 exemplos?', 'email_assunto' => 'Uma ideia',
            'email_corpo' => 'Oi! Sou o Cassiano Galvão. Posso mandar 2 exemplos?', 'fatos_citados' => ['fato inventado'],
            'oferta_principal' => 'Site', 'angulo' => 'a', 'resumo_para_voce' => 'r', 'confianca' => 0.9];
        $refused = $this->call('salvar_mensagens', $message);
        self::assertTrue($refused['erro']);
        self::assertStringContainsString('não está nas evidências', $refused['texto']);
        $reasons = $this->c->get(\App\Repositories\DailyRepository::class)->claudeRefusals([$this->lead]);
        self::assertStringContainsString('não está nas evidências', $reasons[$this->lead], 'a recusa aparece no cartão do lead');

        $saved = $this->ok('salvar_mensagens', ['fatos_citados' => [$lead['fatos_disponiveis'][0]]] + $message);
        self::assertSame(0.9, $saved['confianca']);
        $row = $this->pdo->query("SELECT provider, status, email_corpo FROM strategies WHERE company_id = {$this->lead}")->fetch();
        self::assertSame(['mcp', 'rascunho'], [$row['provider'], $row['status']]);
        self::assertStringContainsString('não envio mais', $row['email_corpo'], 'linha de saída garantida');
        self::assertCount($total - 1, $this->ok('leads_sem_mensagem')['leads']);

        // Texto automático do modelo continua no pacote, para o Claude reescrever (a não ser que peça para tirar).
        $other = (int) $this->pdo->query("SELECT company_id FROM daily_queue WHERE company_id <> {$this->lead} LIMIT 1")->fetchColumn();
        $this->c->get(\App\Services\StrategyWriter::class)->writeTemplate($other);
        self::assertContains($other, array_column($this->ok('leads_sem_mensagem')['leads'], 'id'));
        self::assertNotContains($other, array_column($this->ok('leads_sem_mensagem', ['incluir_modelo' => false])['leads'], 'id'));
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM outreach')->fetchColumn(), 'nada é enviado');
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM audit_log WHERE origem = 'mcp' AND ferramenta = 'salvar_mensagens'")->fetchColumn());

        self::assertTrue($this->call('salvar_dm', ['id' => $this->lead, 'texto' => 'Oi'])['erro'], 'sem Instagram');
        $this->pdo->exec("UPDATE companies SET instagram = 'x', email = 'oi@c.exemplo.com' WHERE id = {$this->lead}");
        $this->ok('salvar_dm', ['id' => $this->lead, 'texto' => 'Oi! Posso mandar 2 exemplos?']);
        self::assertTrue($this->call('salvar_dm', ['id' => $this->lead, 'texto' => 'veja https://x.com'])['erro']);

        self::assertSame($this->lead, (int) $this->ok('emails_para_aprovar')['emails'][0]['id']);
        $this->c->get(SettingsCards::class)->save('mcp', ['aprovar_emails' => '1']);
        self::assertSame([$this->lead], $this->ok('aprovar_emails', ['ids' => [$this->lead]])['aprovados']);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM outreach WHERE status = 'fila'")->fetchColumn());
        self::assertSame([], $this->ok('aprovar_emails', ['ids' => [$this->lead]])['aprovados'], 'não duplica');
    }

    public function test_todas_as_escritas_funcionam(): void
    {
        $this->ok('adicionar_nota', ['id' => $this->lead, 'texto' => 'primeira']);
        $this->ok('adicionar_nota', ['id' => $this->lead, 'texto' => 'segunda']);
        $this->ok('mudar_etapa', ['id' => $this->lead, 'etapa' => 'reuniao', 'proxima_acao' => '2020-01-01']);
        $full = $this->ok('ver_lead', ['id' => $this->lead]);
        self::assertStringContainsString('primeira', $full['funil']['anotacoes']);
        self::assertStringContainsString('segunda', $full['funil']['anotacoes']);
        self::assertSame($this->lead, $this->ok('follow_ups_do_dia')['follow_ups'][0]['id']);

        $other = (int) $this->pdo->query("SELECT id FROM companies WHERE id <> {$this->lead} LIMIT 1")->fetchColumn();
        $this->ok('descartar_lead', ['id' => $other]);
        $this->ok('nao_contatar', ['id' => $other]);
        self::assertGreaterThan(0, (int) $this->pdo->query('SELECT COUNT(*) FROM suppression')->fetchColumn());

        $id = $this->ok('criar_campanha', ['nome' => 'Advogados', 'termos' => ['advogado'], 'cidade' => 'Petrópolis', 'uf' => 'RJ', 'dias' => [2], 'sem_site' => true])['id'];
        $this->ok('editar_campanha', ['id' => $id, 'bairros' => ['Centro', 'Quitandinha'], 'leads_por_dia' => 12]);
        $campaign = $this->ok('ver_campanha', ['id' => $id]);
        self::assertSame(['Advogados', 'pausada', 12, '2'], [$campaign['nome'], $campaign['situacao'], $campaign['leads_por_dia'], $campaign['dias_semana']]);
        self::assertTrue($campaign['filtros']['sem_site']);
        self::assertSame(['Centro', 'Quitandinha'], $campaign['bairros']);
        $this->ok('ativar_campanha', ['id' => $id]);
        self::assertGreaterThan(0, $this->ok('rodar_campanha_agora', ['id' => $id])['buscas']);
        $this->ok('pausar_campanha', ['id' => $id]);

        $playbook = $this->ok('editar_playbook', ['nome' => 'Pet', 'oferta_principal' => 'Catálogo', 'dores_json' => 'a; b'])['id'];
        $this->ok('editar_playbook', ['id' => $playbook, 'prioridade' => 5]);
        $saved = $this->ok('ver_playbook', ['id' => $playbook]);
        self::assertSame(['Pet', 5, 'a; b'], [$saved['nome'], $saved['prioridade'], $saved['dores_json']]);
        $this->ok('adicionar_exemplo', ['playbook_id' => $playbook, 'texto' => 'Exemplo bom']);
        self::assertTrue($this->call('adicionar_exemplo', ['playbook_id' => 999999, 'texto' => 'x'])['erro']);
        self::assertGreaterThan(10, (int) $this->pdo->query("SELECT COUNT(*) FROM audit_log WHERE origem = 'mcp'")->fetchColumn());
    }

    public function test_limite_de_60_chamadas_por_minuto(): void
    {
        $this->pdo->exec('INSERT INTO mcp_calls (ferramenta) VALUES ' . implode(',', array_fill(0, 60, "('x')")));

        $result = $this->call('gastos_do_mes');
        self::assertTrue($result['erro']);
        self::assertStringContainsString('Limite de 60', $result['texto']);
    }

    public function test_oauth_completo_com_pkce(): void
    {
        $oauth = $this->c->get(OAuth::class);
        self::assertSame(400, $oauth->register(['redirect_uris' => ['https://malicioso.com/cb']])[0]);
        self::assertSame(400, $oauth->register(['redirect_uris' => ['https://claude.ai.malicioso.com/cb']])[0]);
        [$status, $client] = $oauth->register(['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']]);
        self::assertSame(201, $status);

        $verifier = str_repeat('v', 64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = ['client_id' => $client['client_id'], 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'abc'];
        self::assertIsString($oauth->checkAuthorization(['redirect_uri' => 'https://claude.ai/outro'] + $query));
        self::assertIsString($oauth->checkAuthorization(['code_challenge_method' => 'plain'] + $query));
        $check = $oauth->checkAuthorization($query);
        self::assertIsArray($check);

        self::assertStringContainsString('error=access_denied', $oauth->approve($check, self::BASE, false));
        $exchange = static function () use ($oauth, $check, $client): array {
            parse_str((string) parse_url($oauth->approve($check, self::BASE, true), PHP_URL_QUERY), $back);
            self::assertSame('abc', $back['state']);

            return ['grant_type' => 'authorization_code', 'code' => $back['code'], 'client_id' => $client['client_id'], 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback'];
        };
        self::assertSame(400, $oauth->token($exchange() + ['code_verifier' => 'errado'])[0]);
        $params = $exchange() + ['code_verifier' => $verifier];
        [$status, $tokens] = $oauth->token($params);
        self::assertSame(200, $status);
        self::assertSame(400, $oauth->token($params)[0], 'código de uso único');

        self::assertSame(200, $this->rpc('tools/list', null, $tokens['access_token'])[0]);
        self::assertSame(401, $this->rpc('tools/list', null, $tokens['refresh_token'])[0], 'token de renovação não acessa');

        [$status, $renewed] = $oauth->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $client['client_id']]);
        self::assertSame(200, $status);
        self::assertSame(400, $oauth->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])[0]);
        self::assertSame(1, $this->c->get(McpRepository::class)->oauthConnections());

        // Gerar token fixo novo não derruba o login; revogar derruba tudo.
        $this->c->get(McpTokens::class)->generate();
        self::assertSame(200, $this->rpc('tools/list', null, $renewed['access_token'])[0]);
        $this->c->get(McpTokens::class)->revoke();
        self::assertSame(401, $this->rpc('tools/list', null, $renewed['access_token'])[0]);
    }

    public function test_modo_assinatura_deixa_para_o_claude_e_o_plano_b_cobre(): void
    {
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM strategies')->fetchColumn(), 'a fila é montada sem mensagem');
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy'")->fetchColumn());
    }
}
