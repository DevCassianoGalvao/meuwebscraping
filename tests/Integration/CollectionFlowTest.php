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
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;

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
        foreach (['jobs', 'raw_payloads', 'apify_runs', 'searches', 'settings', 'audit_log'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->api = new FakeApify(json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'),
            true,
        ));
        self::$c->set(ApifyApi::class, fn () => $this->api);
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
        $this->work();

        $search = $this->search($id);
        self::assertSame('pronto', $search['status']);
        self::assertSame(3, (int) $search['itens']);
        self::assertEqualsWithDelta(0.0121, (float) $search['custo_usd'], 0.00001);
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads'));
        self::assertSame([0, 2], $this->api->offsets);
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM jobs WHERE status <> 'concluido'"));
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
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads'));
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
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM raw_payloads'));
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
