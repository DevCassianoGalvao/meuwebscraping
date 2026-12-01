<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Repositories\CollectionRepository;
use App\Services\Apify\ApifyApi;
use App\Services\ApifyWebhook;
use App\Services\Jobs\JobQueue;
use App\Services\Jobs\Worker;
use App\Services\Searches;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Sources\Web\PageFetcher;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;

/**
 * Fluxo inteiro (busca → run → webhook/polling → importação) no MySQL de verdade, com a Apify falsa.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem nenhum usuário (ambiente descartável).
 */
final class CollectionFlowTest extends TestCase
{
    private static Container $c;
    private PDO $pdo;
    private FakeApify $api;

    public static function setUpBeforeClass(): void
    {
        if (getenv('MWS_INTEGRACAO') !== '1') {
            self::markTestSkipped('Defina MWS_INTEGRACAO=1 num ambiente descartável.');
        }
        self::$c = require dirname(__DIR__, 2) . '/app/bootstrap.php';
        if ((int) self::$c->get(PDO::class)->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            self::markTestSkipped('Este banco tem usuário: não vou apagar dados reais.');
        }
    }

    protected function setUp(): void
    {
        $this->pdo = self::$c->get(PDO::class);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['jobs', 'raw_payloads', 'apify_runs', 'searches', 'settings', 'audit_log', 'signals', 'scores', 'pipeline', 'social_profiles', 'companies', 'suppression', 'playbooks'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->api = new FakeApify(json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'),
            true,
        ));
        self::$c->set(ApifyApi::class, fn () => $this->api);
        // PageSpeed de mentira: nota 30 para qualquer site.
        self::$c->set(\App\Sources\PageSpeed::class, static fn (Container $c) => new \App\Sources\PageSpeed(
            new \GuzzleHttp\Client(['handler' => \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler(array_fill(0, 5,
                new \GuzzleHttp\Psr7\Response(200, [], '{"lighthouseResult":{"categories":{"performance":{"score":0.3}}}}')))), 'http_errors' => false]),
            $c->get(\App\Services\SettingsCards::class),
        ));
        // Nenhum teste visita a internet.
        self::$c->set(PageFetcher::class, static fn () => new FakeFetcher([
            'https://clinica-um.exemplo/' => '<html><body><a href="mailto:oi@clinica-um.exemplo">e</a> Copyright 2019</body></html>',
        ]));
        self::$c->set(\App\Sources\ContactSource::class, static fn (Container $c) => new \App\Sources\WebsiteContacts(
            $c->get(PageFetcher::class), $c->get(\App\Support\Link::class),
        ));
        // Recria quem guarda referência à API ou a dados em cache.
        self::$c->get(Settings::class)->refresh();
        $this->rebuild();
        $config = self::$c->get('apify.config');
        $config['itens_por_pagina'] = 2;
        self::$c->set('apify.config', static fn () => $config);
    }

    private function rebuild(): void
    {
        // O ApifyBudget memoriza a API: registra de novo com a falsa.
        self::$c->set(\App\Services\Apify\ApifyBudget::class, static fn (Container $c) => new \App\Services\Apify\ApifyBudget(
            $c->get(ApifyApi::class), $c->get(CollectionRepository::class), $c->get(SettingsCards::class),
        ));
    }

    private function work(): void
    {
        self::$c->get(Worker::class)->run(45);
    }

    /** Roda o worker até não sobrar nada vencido. */
    private function drain(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->work();
        }
    }

    /** Adianta o relógio dos jobs agendados. */
    private function due(): void
    {
        $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
    }

    private function search(int $id): array
    {
        return self::$c->get(CollectionRepository::class)->search($id);
    }

    private function scalar(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function test_busca_completa_por_polling_com_paginacao(): void
    {
        $id = self::$c->get(Searches::class)->createMaps('dentista', 'Nova Friburgo', 'rj', 20);
        self::assertSame('pendente', $this->search($id)['status']);

        $this->work();
        self::assertSame('coletando', $this->search($id)['status']);
        self::assertEqualsWithDelta(0.5, $this->api->lastMaxCharge, 0.0001);
        self::assertNull($this->api->lastWebhook, 'sem endereço público não há webhook');

        $this->due();
        $this->work(); // ainda rodando: agenda nova consulta
        self::assertSame('coletando', $this->search($id)['status']);

        $this->api->status = 'SUCCEEDED';
        $this->due();
        $this->drain();

        $search = $this->search($id);
        self::assertSame('pronto', $search['status']);
        self::assertSame(3, (int) $search['itens']);
        self::assertEqualsWithDelta(0.0121, (float) $search['custo_usd'], 0.00001);
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads WHERE fonte = "google_maps"'));
        self::assertSame([0, 2], $this->api->offsets);
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM jobs WHERE status <> 'concluido' AND tipo <> 'enrich.pagespeed'"));
        self::assertSame(1, $this->api->started);
    }

    public function test_webhook_adianta_a_consulta_e_nao_duplica_a_importacao(): void
    {
        self::$c->get(SettingsCards::class)->save('coleta', ['url_publica' => 'https://eu.exemplo.com.br/']);
        $id = self::$c->get(Searches::class)->createMaps('dentista', 'Nova Friburgo', 'RJ', 20, 'Centro');
        $this->work();
        self::assertStringStartsWith('https://eu.exemplo.com.br/webhooks/apify.php?token=', (string) $this->api->lastWebhook);
        parse_str((string) parse_url((string) $this->api->lastWebhook, PHP_URL_QUERY), $query);

        $webhook = self::$c->get(ApifyWebhook::class);
        $body = json_encode(['resource' => ['id' => 'run-1']]);
        self::assertSame(403, $webhook->receive('errado', $body));
        self::assertSame(400, $webhook->receive($query['token'], 'lixo'));

        $this->api->status = 'SUCCEEDED';
        self::assertSame(200, $webhook->receive($query['token'], $body));
        self::assertSame(200, $webhook->receive($query['token'], $body));
        $this->work();
        $this->due();
        $this->work(); // o polling agendado chega depois e não faz nada

        self::assertSame('pronto', $this->search($id)['status']);
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads WHERE fonte = "google_maps"'));
        self::assertSame(200, $webhook->receive($query['token'], $body));
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM jobs WHERE status = 'pendente'"));
    }

    public function test_teto_de_gasto_bloqueia_sem_iniciar_run(): void
    {
        $this->api->usage = 4.49;
        $id = self::$c->get(Searches::class)->createMaps('dentista', 'Nova Friburgo', 'RJ', 20);
        $this->work();

        self::assertSame('bloqueada', $this->search($id)['status']);
        self::assertSame(0, $this->api->started);
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM jobs WHERE status = 'falhou' AND ultimo_erro LIKE 'Teto da Apify%'"));
    }

    public function test_run_com_falha_importa_o_que_ja_foi_pago(): void
    {
        $id = self::$c->get(Searches::class)->createMaps('dentista', 'Nova Friburgo', 'RJ', 20);
        $this->work();
        $this->api->status = 'TIMED-OUT';
        $this->due();
        $this->work();

        self::assertSame('falhou', $this->search($id)['status']);
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads WHERE fonte = "google_maps"'));
    }

    public function test_importa_enriquece_diagnostica_e_pontua(): void
    {
        $this->pdo->exec("INSERT INTO playbooks (slug, nome, palavras_chave, prioridade) VALUES ('saude', 'Saúde', '[\"dentista\"]', 20)");
        self::$c->get(Searches::class)->createMaps('dentista', 'Nova Friburgo', 'RJ', 20);
        $this->work();
        $this->api->status = 'SUCCEEDED';
        $this->due();
        $this->drain();

        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM companies'));
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM pipeline'));
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM scores WHERE playbook_id IS NOT NULL'));
        // O site que abriu vai para o PageSpeed (nota 30 no falso) e ganha o sinal site_fraco.
        $this->due();
        $this->drain();
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM jobs WHERE status <> 'concluido'"));
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM raw_payloads WHERE fonte = 'pagespeed'"));
        self::assertStringContainsString('PageSpeed', (string) $this->pdo->query("SELECT evidencia FROM signals WHERE codigo = 'site_fraco'")->fetchColumn());

        $first = $this->pdo->query("SELECT * FROM companies WHERE place_id = 'ChIJsimulado0001'")->fetch();
        self::assertSame('oi@clinica-um.exemplo', $first['email']);
        self::assertSame('site', $first['email_origem']);
        self::assertSame('22900000001', $first['telefone_celular']);
        $codes = $this->pdo->query("SELECT codigo FROM signals WHERE company_id = {$first['id']} ORDER BY codigo")->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['sem_botao_whatsapp', 'sem_instagram', 'site_fraco'], $codes);
        $score = $this->pdo->query("SELECT * FROM scores WHERE company_id = {$first['id']}")->fetch();
        // 38 necessidade + 12 capacidade + 20 encaixe + 15 contato
        self::assertSame([38, 12, 20, 15, 85, 'A'], [(int) $score['necessidade'], (int) $score['capacidade'], (int) $score['encaixe'], (int) $score['contato'], (int) $score['total'], $score['faixa']]);
    }

    public function test_deduplica_preenche_so_o_vazio_e_respeita_supressao(): void
    {
        $importer = self::$c->get(\App\Services\LeadImporter::class);
        $base = ['nome' => 'Clínica', 'place_id' => 'p1', 'dominio' => 'c.com.br', 'website' => 'https://c.com.br',
            'telefone_normalizado' => '22999990001', 'fonte' => 'google_maps', 'bairro' => null];

        $id = $importer->import($base);
        self::assertSame($id, $importer->import(['nome' => 'Outro nome', 'bairro' => 'Centro'] + $base), 'mesmo place_id');
        self::assertSame($id, $importer->import(['nome' => 'Filial', 'place_id' => 'p2'] + $base), 'mesmo domínio');
        self::assertSame($id, $importer->import(['nome' => 'Fone', 'place_id' => 'p3', 'dominio' => null, 'website' => null] + $base), 'mesmo telefone');

        $company = self::$c->get(\App\Repositories\CompanyRepository::class)->find($id);
        self::assertSame(['Clínica', 'p1', 'Centro'], [$company['nome'], $company['place_id'], $company['bairro']]);

        self::$c->get(\App\Services\Suppression::class)->add('+55 22 98888-0000');
        self::assertNull($importer->import(['nome' => 'Saiu', 'place_id' => 'p9', 'telefone_normalizado' => '22988880000', 'fonte' => 'google_maps']));
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM companies'));
    }

    public function test_fila_respeita_agenda_prioridade_e_recupera_job_travado(): void
    {
        $queue = self::$c->get(JobQueue::class);
        $queue->push('depois', [], 3600);
        $normal = $queue->push('normal');
        $urgent = $queue->push('urgente', ['a' => 'á'], 0, 1);

        $first = $queue->claim('w');
        self::assertSame($urgent, $first->id);
        self::assertSame(['a' => 'á'], $first->payload);
        self::assertSame($normal, $queue->claim('w')->id);
        self::assertNull($queue->claim('w'));

        $this->pdo->exec("UPDATE jobs SET travado_em = NOW() - INTERVAL 30 MINUTE WHERE id = {$urgent}");
        self::assertSame([], $queue->releaseStale(10));
        self::assertSame(2, $queue->claim('w')->attempt);
    }
}
