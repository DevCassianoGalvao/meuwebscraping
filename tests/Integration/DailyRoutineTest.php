<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Ai\ClaudeClient;
use App\Ai\UsageLedger;
use App\Core\Container;
use App\Repositories\DailyRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\SpendLedger;
use App\Services\CampaignRunner;
use App\Services\Campaigns;
use App\Services\DailyRoutine;
use App\Services\Jobs\Worker;
use App\Services\LeadActions;
use App\Services\Mail\MailTransport;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\StrategyWriter;
use App\Services\ValidationException;
use App\Sources\ContactSource;
use App\Sources\Web\PageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ClaudeFake;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;
use Tests\Support\FakeMail;

/**
 * Um dia inteiro da rotina no MySQL de verdade, com Apify, sites e e-mail de mentira.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem usuários.
 */
final class DailyRoutineTest extends TestCase
{
    private Container $c;
    private PDO $pdo;
    private FakeApify $api;
    private FakeMail $mail;
    private int $campaign;
    private string $monday;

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
            'audit_log', 'ai_usage', 'playbook_examples', 'signals', 'scores', 'pipeline', 'social_profiles', 'companies', 'suppression', 'campaigns'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->api = new FakeApify(json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'), true));
        $this->api->status = 'SUCCEEDED';
        $this->mail = new FakeMail();
        $this->c->set(ApifyApi::class, fn () => $this->api);
        $this->c->set(MailTransport::class, fn () => $this->mail);
        $this->c->set(PageFetcher::class, static fn () => new FakeFetcher());
        $this->c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));
        $this->c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget(
            $c->get(ApifyApi::class), $c->get(SpendLedger::class), $c->get(SettingsCards::class),
        ));

        $this->c->get(SettingsCards::class)->save('email', [
            'host' => 'smtp.exemplo.com', 'usuario' => 'u', 'senha' => 's', 'remetente' => 'eu@exemplo.com',
        ]);
        $this->campaign = $this->c->get(Campaigns::class)->save([
            'nome' => 'Dentistas', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ',
            'nota_minima' => 20, 'leads_por_dia' => 1, 'dias' => [1, 2, 3, 4, 5], 'ativa' => true, 'fontes' => ['maps'],
        ]);
        // A fila usa a data real do banco; a rotina recebe o horário simulado numa segunda-feira.
        $this->monday = (new DateTimeImmutable('next monday'))->format('Y-m-d');
    }

    private function at(string $time, ?string $day = null): array
    {
        return $this->c->get(DailyRoutine::class)->run(new DateTimeImmutable(($day ?? $this->monday) . " {$time}"), 'dono@exemplo.com');
    }

    private function work(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            $this->c->get(Worker::class)->run(45);
        }
    }

    private function scalar(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    /** @return array<string,mixed> andamento final */
    private function forceRun(string $writer): array
    {
        $forced = $this->c->get(\App\Services\ForcedRun::class);
        $forced->start($this->campaign, $writer, true, 10);
        for ($i = 0; $i < 10; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            $report = $forced->step(date('Y-m-d'));
            if ($report['fase'] === 'concluida') {
                return $report;
            }
        }
        self::fail('A rodada forçada não terminou');
    }

    public function test_rodada_forcada_monta_a_fila_na_hora_e_espera_o_claude(): void
    {
        $report = $this->forceRun('mcp');

        self::assertSame([3, 1, 1, 1], [$report['empresas'], $report['entraram'], $report['na_fila'], $report['sem_mensagem']]);
        self::assertSame('pronto', $report['buscas'][0]['status']);
        self::assertSame([], $report['erros']);
        // Rodada menor que a do dia é teste: nada fica marcado como varrido.
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM campaigns WHERE COALESCE(bairros_varridos_json, '[]') = '[]'"));

        // O plano B da rotina não escreve por cima de quem espera o Claude.
        $first = $this->scalar('SELECT company_id FROM daily_queue LIMIT 1');
        $this->at('06:00');
        $this->at('08:35');
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM strategies WHERE company_id = {$first}"));
    }

    public function test_rodada_forcada_com_modelo_e_sem_chave_da_api(): void
    {
        $this->forceRun('template');
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'template'"));
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM outreach'));

        $this->expectException(ValidationException::class);
        $this->c->get(\App\Services\ForcedRun::class)->start($this->campaign, 'api', false);
    }

    public function test_dia_completo_cada_etapa_uma_vez(): void
    {
        self::assertSame([], $this->at('05:59'));
        $this->at('06:00');
        $this->at('06:05');
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM searches'));

        // Coleta ainda em andamento: espera.
        $this->at('08:00');
        self::assertCount(0, $this->mail->sent);

        $this->work();
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM companies'));

        $this->at('07:30');
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM strategies'), 'espera a tarefa agendada do Claude');
        $this->pdo->exec('UPDATE daily_queue SET created_at = NOW() - INTERVAL 25 MINUTE');
        $this->at('08:05');
        $this->at('08:10');
        self::assertCount(1, $this->mail->sent);
        self::assertSame(['dono@exemplo.com', '1 lead pronto para hoje'], [$this->mail->sent[0]['to'], $this->mail->sent[0]['subject']]);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM daily_queue'), 'respeita o limite de leads por dia');
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'template' AND status = 'rascunho'"));
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM outreach'), 'nada é enviado a leads');
        self::assertSame(1, $this->api->started);
    }

    public function test_depois_das_0830_avisa_mesmo_sem_terminar(): void
    {
        $this->at('06:00');
        $this->at('08:30');

        self::assertStringContainsString('ainda não terminou', $this->mail->sent[0]['body']);
    }

    public function test_fim_de_semana_nao_roda(): void
    {
        self::assertSame([], $this->at('09:00', (new DateTimeImmutable('next saturday'))->format('Y-m-d')));
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM searches'));
    }

    public function test_acoes_pendencia_e_supressao(): void
    {
        $this->pdo->exec("UPDATE campaigns SET leads_por_dia = 3");
        $today = date('Y-m-d');
        $this->c->get(CampaignRunner::class)->run($this->campaign);
        $this->work();
        $this->c->get(\App\Services\QueueBuilder::class)->build($this->c->get(\App\Repositories\CampaignRepository::class)->find($this->campaign), $today);

        $daily = $this->c->get(DailyRepository::class);
        $queue = $daily->queue($today);
        self::assertGreaterThanOrEqual(2, count($queue));
        [$a, $b] = [(int) $queue[0]['id'], (int) $queue[1]['id']];
        $this->c->get(StrategyWriter::class)->writeTemplate($a);
        $actions = $this->c->get(LeadActions::class);

        $actions->saveMessages($a, 'Texto meu');
        $actions->openedWhatsApp($a);
        $actions->markSent($a);
        $actions->markSent($a);
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM outreach WHERE canal = 'whatsapp' AND corpo = 'Texto meu'"));
        self::assertSame('abordado', $daily->pipeline($a)['etapa']);
        self::assertNotNull($daily->pipeline($a)['proxima_acao_em']);
        self::assertSame(1, $daily->stats($today)['abordados']);
        self::assertNotContains($a, array_map('intval', array_column($daily->queue($today), 'id')));

        $actions->undo($a);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM outreach'));
        self::assertSame('novo', $daily->pipeline($a)['etapa']);
        self::assertContains($a, array_map('intval', array_column($daily->queue($today), 'id')));

        // No dia seguinte, o que não foi abordado aparece como pendente, no topo.
        $this->pdo->exec("UPDATE daily_queue SET fila_data = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE company_id = {$b}");
        self::assertSame($b, (int) $daily->queue($today)[0]['id']);

        $actions->changeStage($a, 'respondeu', '2027-01-10', 'gostou');
        self::assertSame(1, $daily->stats($today)['respostas']);

        $actions->doNotContact($b);
        self::assertGreaterThan(0, $this->scalar('SELECT COUNT(*) FROM suppression'));
        self::assertNotContains($b, array_map('intval', array_column($daily->queue($today), 'id')));
        $this->expectException(ValidationException::class);
        $actions->openedWhatsApp($b);
    }

    /** Liga a API com respostas de mentira. */
    private function withClaude(Response ...$responses): void
    {
        $this->c->get(SettingsCards::class)->save('ia', ['anthropic_key' => 'sk-ant-teste']);
        $this->c->set(ClaudeClient::class, static fn (Container $c) => new ClaudeClient(
            new Client(['handler' => HandlerStack::create(new MockHandler($responses))]),
            $c->get(SettingsCards::class), $c->get(UsageLedger::class), require BASE_PATH . '/config/models.php',
        ));
    }

    private static function reply(string $whatsapp): Response
    {
        return ClaudeFake::reply(ClaudeFake::strategy(['whatsapp' => $whatsapp, 'fatos_citados' => []]));
    }

    public function test_assinatura_sem_escrita_usa_a_api_no_plano_b(): void
    {
        $this->withClaude(self::reply('Oi! Texto da API. Posso mandar exemplos?'));
        $this->at('06:00');
        $this->work();
        $this->at('07:30');
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy'"), 'às 07:30 a API não é usada');
        $this->pdo->exec('UPDATE daily_queue SET created_at = NOW() - INTERVAL 25 MINUTE');
        $this->at('07:55');
        $this->at('07:56');
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy'"), 'sem job repetido');
        $this->work();
        $this->at('08:00');

        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'api'"));
        self::assertCount(1, $this->mail->sent);
    }

    public function test_rotina_escreve_pela_api_as_0730(): void
    {
        $this->c->get(SettingsCards::class)->save('ia', ['gerador' => 'api']);
        $this->withClaude(self::reply('Oi! Texto da API. Posso mandar exemplos?'));
        $this->at('06:00');
        $this->work();
        $this->at('07:30');
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy' AND status = 'pendente'"));
        $this->work();
        $this->at('08:00');

        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'api' AND modelo = 'claude-haiku-5-5'"));
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM ai_usage WHERE custo_usd > 0'));
        self::assertStringContainsString('1 pela API do Claude', $this->mail->sent[0]['body']);
    }

    public function test_api_fora_do_ar_cai_no_modelo_apos_tres_tentativas(): void
    {
        $this->c->get(SettingsCards::class)->save('ia', ['gerador' => 'api']);
        $this->withClaude(new Response(529), new Response(529), new Response(529));
        $this->at('06:00');
        $this->work();
        $this->at('07:30');
        $this->work();

        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'template'"));
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy' AND status = 'falhou'"));
    }

    public function test_plano_b_e_aviso_das_0830_quando_o_worker_nao_escreve(): void
    {
        $this->withClaude();
        $this->at('06:00');
        $this->work();
        $this->at('07:30');
        $this->at('08:00');
        self::assertCount(0, $this->mail->sent, 'espera a API enquanto há tempo');

        $this->at('08:30');
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM strategies WHERE provider = 'template'"));
        self::assertStringContainsString('1 pelo modelo do playbook', $this->mail->sent[0]['body']);
    }

    public function test_regerar_versoes_dm_e_exemplo(): void
    {
        $this->c->get(CampaignRunner::class)->run($this->campaign);
        $this->work();
        $daily = $this->c->get(DailyRepository::class);
        $id = $this->scalar('SELECT company_id FROM scores ORDER BY total DESC LIMIT 1');
        $this->pdo->exec("INSERT IGNORE INTO playbooks (slug, nome) VALUES ('teste-exemplo', 'Teste')");
        $playbook = $this->scalar("SELECT id FROM playbooks WHERE slug = 'teste-exemplo'");
        $this->pdo->exec("UPDATE scores SET playbook_id = {$playbook} WHERE company_id = {$id}");
        $this->pdo->exec("UPDATE companies SET instagram = 'clinica' WHERE id = {$id}");
        $this->withClaude(
            self::reply('Versão nova. Posso mandar?'),
            ClaudeFake::reply(['dm' => 'Oi! Posso mandar 2 exemplos?']),
        );
        $writer = $this->c->get(StrategyWriter::class);
        $writer->writeTemplate($id);

        $writer->rewrite($id, 'curta');
        self::assertSame([2, 1], array_map('intval', array_column($daily->versions($id), 'versao')));
        self::assertSame('Versão nova. Posso mandar?', $daily->latestStrategy($id)['whatsapp']);

        self::assertSame('Oi! Posso mandar 2 exemplos?', $writer->directMessage($id));
        self::assertSame('Oi! Posso mandar 2 exemplos?', $daily->latestStrategy($id)['dm']);
        $this->c->get(LeadActions::class)->openedDirectMessage($id);
        self::assertSame(1, $daily->directMessagesOpenedToday(date('Y-m-d')));

        $writer->restore($id, 1);
        self::assertSame(3, (int) $daily->latestStrategy($id)['versao']);
        self::assertSame('template', $daily->latestStrategy($id)['provider']);

        $writer->saveAsExample($id);
        $writer->saveAsExample($id);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM playbook_examples'));

        $this->expectException(ValidationException::class);
        $writer->rewrite($id, 'oferta', 'Oferta inventada');
    }

    public function test_varredura_por_bairro_libera_quem_falhou_e_respeita_o_teto(): void
    {
        $service = $this->c->get(Campaigns::class);
        $service->save(['nome' => 'Dentistas', 'termos' => 'dentista, ortodontista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ',
            'bairros' => 'Centro, Olaria, Cônego, Vilage', 'ativa' => true], $this->campaign);
        $runner = $this->c->get(CampaignRunner::class);
        $repository = $this->c->get(\App\Repositories\CampaignRepository::class);

        // 60 lugares por dia = 3 bairros de 20, 10 por termo.
        $plan = $runner->plan($repository->find($this->campaign));
        self::assertSame([['Centro', 'Olaria', 'Cônego'], 10, 60], [$plan['alvos'], $plan['por_termo'], $plan['lugares']]);

        self::assertSame(3, $runner->run($this->campaign));
        try {
            $runner->run($this->campaign);
            self::fail('Não pode rodar duas vezes ao mesmo tempo');
        } catch (ValidationException) {
        }
        $this->pdo->exec("UPDATE searches SET status = IF(bairro = 'Olaria', 'falhou', 'pronto')");
        self::assertSame(['Olaria', 'Vilage'], $runner->plan($repository->find($this->campaign))['alvos']);

        $this->c->get(Settings::class)->set('coleta.teto_usd', '0.01');
        $this->expectException(ValidationException::class);
        $runner->run($this->campaign);
    }
}
