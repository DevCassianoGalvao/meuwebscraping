<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Repositories\CampaignRepository;
use App\Repositories\DailyRepository;
use App\Repositories\ReportRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\SpendLedger;
use App\Services\CampaignRunner;
use App\Services\Campaigns;
use App\Services\EmailDispatcher;
use App\Services\EmailQueue;
use App\Services\FollowUps;
use App\Services\Jobs\Worker;
use App\Services\LeadActions;
use App\Services\Mail\MailTransport;
use App\Services\QueueBuilder;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\StrategyWriter;
use App\Services\ValidationException;
use App\Sources\ContactSource;
use App\Sources\Web\PageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;
use Tests\Support\FakeMail;

/**
 * E-mail (Gmail e SMTP), follow-ups, Leads e Pipeline no MySQL de verdade.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem usuários.
 */
final class EmailFlowTest extends TestCase
{
    private Container $c;
    private PDO $pdo;
    private FakeMail $mail;
    /** @var list<int> */
    private array $leads;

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
            'audit_log', 'ai_usage', 'signals', 'scores', 'pipeline', 'social_profiles', 'companies', 'suppression', 'campaigns'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $api = new FakeApify(json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'), true));
        $api->status = 'SUCCEEDED';
        $this->mail = new FakeMail();
        $this->c->set(ApifyApi::class, static fn () => $api);
        $this->c->set(MailTransport::class, fn () => $this->mail);
        $this->c->set(PageFetcher::class, static fn () => new FakeFetcher());
        $this->c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));
        $this->c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget($c->get(ApifyApi::class), $c->get(SpendLedger::class), $c->get(SettingsCards::class)));

        $campaign = $this->c->get(Campaigns::class)->save(['nome' => 'Dentistas', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo',
            'uf' => 'RJ', 'nota_minima' => 0, 'ativa' => true, 'fontes' => ['maps']]);
        $this->c->get(CampaignRunner::class)->run($campaign);
        for ($i = 0; $i < 8; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            $this->c->get(Worker::class)->run(45);
        }
        $this->c->get(QueueBuilder::class)->build($this->c->get(CampaignRepository::class)->find($campaign), date('Y-m-d'), 'template');
        $this->leads = array_map('intval', $this->pdo->query('SELECT company_id FROM daily_queue ORDER BY company_id')->fetchAll(PDO::FETCH_COLUMN));
        foreach ($this->leads as $i => $id) {
            $this->pdo->exec("UPDATE companies SET email = 'contato{$i}@lead{$i}.com.br' WHERE id = {$id}");
        }
    }

    public function test_gmail_e_follow_ups_ate_o_terceiro_toque(): void
    {
        [$id] = $this->leads;
        $email = $this->c->get(EmailQueue::class);
        $this->c->get(SettingsCards::class)->save('email', ['gmail_conta' => 'eu@gmail.com']);

        self::assertSame('pronto', $email->status($id)['situacao']);
        parse_str((string) parse_url($email->gmailUrl($id), PHP_URL_QUERY), $q);
        self::assertSame(['eu@gmail.com', 'cm', 'contato0@lead0.com.br'], [$q['authuser'], $q['view'], $q['to']]);
        self::assertStringContainsString('tudo bem?', $q['body']);
        self::assertStringContainsString('Se não fizer sentido, me avisa que não envio mais.', $q['body']);

        $email->markSent($id);
        self::assertSame('enviado', $email->status($id)['situacao']);
        $daily = $this->c->get(DailyRepository::class);
        self::assertSame('abordado', $daily->pipeline($id)['etapa']);
        self::assertSame(date('Y-m-d', strtotime('+3 days')), substr($daily->pipeline($id)['proxima_acao_em'], 0, 10));

        // Dia 3: aparece em Hoje e, feito, agenda o dia 7.
        $follow = $this->c->get(FollowUps::class);
        $this->pdo->exec("UPDATE pipeline SET proxima_acao_em = NOW() WHERE company_id = {$id}");
        $due = $this->dueFor($follow, $id);
        self::assertSame([3, 'email'], [$due[0]['dia'], $due[0]['canal']]);
        $follow->markDone($id, 3, 'whatsapp');
        self::assertSame(date('Y-m-d', strtotime('+7 days')), substr($daily->pipeline($id)['proxima_acao_em'], 0, 10));

        // Dia 7 por e-mail, pelo Gmail, e a sequência acaba.
        $this->pdo->exec("UPDATE pipeline SET proxima_acao_em = NOW() WHERE company_id = {$id}");
        $due = $this->dueFor($follow, $id);
        self::assertSame([7, 'email'], [$due[0]['dia'], $due[0]['canal']]);
        parse_str((string) parse_url($email->gmailUrl($id, 7), PHP_URL_QUERY), $q);
        self::assertStringStartsWith('Re: ', $q['su']);
        $follow->markDone($id, 7, 'email');
        self::assertNull($daily->pipeline($id)['proxima_acao_em']);
        self::assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM outreach WHERE company_id = {$id}")->fetchColumn());
        self::assertSame([], $this->dueFor($follow, $id));
    }

    public function test_smtp_envia_um_por_vez_na_janela_e_trata_bounce(): void
    {
        [$a, $b] = $this->leads;
        $cards = $this->c->get(SettingsCards::class);
        $cards->save('email', ['modo' => 'smtp', 'host' => 'smtp.exemplo.com', 'usuario' => 'u', 'senha' => 's', 'remetente' => 'eu@exemplo.com',
            'janela_inicio' => '09:00', 'janela_fim' => '18:00', 'limite_diario' => 1]);
        $email = $this->c->get(EmailQueue::class);
        $dispatcher = $this->c->get(EmailDispatcher::class);

        self::assertSame([$a, $b], $email->approve([$a, $b])['aprovados']);
        self::assertSame('fila', $email->status($a)['situacao']);
        self::assertSame(['Já tem e-mail na fila ou enviado.'], array_values($email->approve([$a])['recusados']));

        $monday = new DateTimeImmutable('next monday 10:00');
        self::assertNull($dispatcher->tick($monday->setTime(8, 0)), 'fora da janela');
        self::assertNull($dispatcher->tick($monday->modify('next saturday 10:00')), 'fim de semana');
        self::assertStringContainsString('enviado', (string) $dispatcher->tick($monday));
        self::assertCount(1, $this->mail->sent);
        self::assertSame('abordado', $this->c->get(DailyRepository::class)->pipeline($a)['etapa']);
        self::assertNull($dispatcher->tick($monday->modify('+1 minute')), 'espaçamento de 2 a 5 minutos');
        $this->c->get(Settings::class)->delete('email.proximo_envio');
        // O envio aconteceu "agora"; para o limite, conta como se fosse na segunda simulada.
        $this->pdo->exec("UPDATE outreach SET enviado_em = '" . $monday->format('Y-m-d H:i:s') . "' WHERE status = 'enviado'");
        self::assertNull($dispatcher->tick($monday->modify('+10 minutes')), 'limite diário');

        // Endereço inexistente: vira bounce e entra na supressão.
        $cards->save('email', ['limite_diario' => 10]);
        $this->mail->failNext = 'SMTP Error: 550 5.1.1 User unknown';
        self::assertStringContainsString('não saiu', (string) $dispatcher->tick($monday->modify('+10 minutes')));
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM suppression WHERE valor = 'contato1@lead1.com.br'")->fetchColumn());
        self::assertSame('suprimido', $email->status($b)['situacao']);
    }

    public function test_leads_em_lote_e_pipeline(): void
    {
        [$a, $b] = $this->leads;
        $actions = $this->c->get(LeadActions::class);
        $reports = $this->c->get(ReportRepository::class);
        $this->pdo->exec('DELETE FROM daily_queue');

        self::assertSame(3, $reports->leads(['situacao' => 'fora_da_fila'], 1, 50)['total']);
        self::assertTrue($actions->queueToday($a));
        self::assertFalse($actions->queueToday($a), 'não repete');
        $actions->discard($b);
        self::assertSame(1, $reports->leads(['situacao' => 'na_fila'], 1, 50)['total']);
        self::assertSame(1, $reports->leads(['situacao' => 'descartado'], 1, 50)['total']);
        self::assertSame(3, $reports->leads(['fonte' => 'google_maps'], 1, 50)['total']);

        $writer = $this->c->get(StrategyWriter::class);
        $before = (int) $this->pdo->query("SELECT COALESCE(MAX(versao), 0) FROM strategies WHERE company_id = {$a}")->fetchColumn();
        $writer->rewriteTemplate($a);
        self::assertSame($before + 1, (int) $this->pdo->query("SELECT MAX(versao) FROM strategies WHERE company_id = {$a}")->fetchColumn());

        $actions->markSent($a);
        $actions->changeStage($a, 'reuniao', '2027-01-10', 'gostou');
        self::assertSame(1, $reports->metrics('canal', 30)[0]['abordados']);

        $actions->close($a);
        self::assertSame(['perdido', null], [$this->c->get(DailyRepository::class)->pipeline($a)['etapa'], $this->c->get(DailyRepository::class)->pipeline($a)['proxima_acao_em']]);
        self::assertSame('gostou', $this->c->get(DailyRepository::class)->pipeline($a)['notas']);

        // Quem respondeu (ou avançou) não recebe follow-up por e-mail.
        $this->expectException(ValidationException::class);
        $this->c->get(EmailQueue::class)->gmailUrl($a, 7);
    }

    public function test_guardar_a_fila_e_trazer_de_volta_por_campanha(): void
    {
        $actions = $this->c->get(LeadActions::class);
        $daily = $this->c->get(DailyRepository::class);
        $today = date('Y-m-d');
        [$a, $b] = $this->leads;
        $campaign = (int) $this->pdo->query('SELECT campaign_id FROM daily_queue LIMIT 1')->fetchColumn();
        $total = count($daily->queue($today));

        self::assertTrue($actions->park($a));
        self::assertTrue($actions->park($b));
        self::assertFalse($actions->park($b), 'já guardado');
        self::assertCount($total - 2, $daily->queue($today));
        self::assertSame([['campanha' => $campaign, 'total' => 2]], $daily->parked());
        self::assertSame($total - 2, $daily->stats($today)['na_fila']);

        self::assertTrue($actions->queueToday($a), 'volta um pela tela Leads');
        self::assertSame(1, $actions->restoreCampaign($campaign), 'volta o resto pela campanha');
        self::assertCount($total, $daily->queue($today));
        self::assertSame([], $daily->parked());
    }

    /** @return list<array<string,mixed>> */
    private function dueFor(FollowUps $follow, int $id): array
    {
        return array_values(array_filter($follow->due(date('Y-m-d')), static fn (array $f) => $f['id'] === $id));
    }
}
