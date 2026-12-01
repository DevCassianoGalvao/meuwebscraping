<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\SpendLedger;
use App\Services\Campaigns;
use App\Services\ForcedRun;
use App\Services\LeadActions;
use App\Services\LeadImporter;
use App\Services\SettingsCards;
use App\Sources\ContactSource;
use App\Sources\Web\PageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;

/**
 * Google Maps e Instagram numa rodada só, no MySQL de verdade com a Apify de mentira.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem usuários.
 */
final class InstagramFlowTest extends TestCase
{
    private const SEARCH = 'apify~instagram-search-scraper';
    private const PROFILE = 'apify~instagram-profile-scraper';

    private Container $c;
    private PDO $pdo;
    private FakeApify $api;
    private int $campaign;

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
        $this->api->byActor = [
            self::SEARCH => [
                ['username' => 'dentista.achado', 'fullName' => 'Dentista Achado', 'biography' => 'Nova Friburgo · agende pelo direct',
                    'followersCount' => 900, 'postsCount' => 40, 'latestPosts' => [['timestamp' => '2026-01-10T10:00:00.000Z']]],
                ['username' => 'de.outra.cidade', 'fullName' => 'Outro', 'biography' => 'Curitiba'],
                ['username' => 'conta.fechada', 'fullName' => 'Fechada', 'biography' => 'Nova Friburgo', 'private' => true],
            ],
            self::PROFILE => [
                ['username' => 'ficticio_dois', 'fullName' => 'Consultório Fictício Dois', 'biography' => 'WhatsApp (22) 98888-0002',
                    'followersCount' => 2000, 'postsCount' => 12, 'latestPosts' => [['timestamp' => '2026-02-01T10:00:00.000Z']]],
            ],
        ];
        $this->c->set(ApifyApi::class, fn () => $this->api);
        $this->c->set(PageFetcher::class, static fn () => new FakeFetcher());
        $this->c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));
        $this->c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget(
            $c->get(ApifyApi::class), $c->get(SpendLedger::class), $c->get(SettingsCards::class),
        ));
        // Sem informar fontes: Maps e Instagram ligados.
        $this->campaign = $this->c->get(Campaigns::class)->save([
            'nome' => 'Dentistas', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ',
            'nota_minima' => 0, 'leads_por_dia' => 30, 'ativa' => true,
        ]);
    }

    public function test_rodada_traz_leads_do_maps_e_do_instagram(): void
    {
        $report = $this->forceRun();

        self::assertSame(['maps', 'instagram', 'instagram_perfil'], $this->column('SELECT tipo FROM searches ORDER BY id'));
        self::assertSame(['pronto', 'pronto', 'pronto'], $this->column('SELECT status FROM searches ORDER BY id'));
        $searchRun = array_values(array_filter($this->api->runs, static fn (array $r) => $r['actor'] === self::SEARCH))[0];
        self::assertSame(['search' => 'dentista Nova Friburgo', 'searchType' => 'user', 'searchLimit' => 10], $searchRun['input']);

        // Achado no Instagram: entra só quem cita a cidade e tem conta aberta.
        self::assertSame(['dentista.achado'], $this->column("SELECT instagram FROM companies WHERE fonte = 'instagram'"));
        $found = (int) $this->column("SELECT id FROM companies WHERE instagram = 'dentista.achado'")[0];
        $signals = $this->column("SELECT codigo FROM signals WHERE company_id = {$found}");
        self::assertContains('sem_site', $signals);
        self::assertContains('instagram_parado', $signals);

        // Lead do Maps com @: perfil lido, telefone completado e novo diagnóstico.
        $maps = (int) $this->column("SELECT id FROM companies WHERE instagram = 'ficticio_dois'")[0];
        self::assertSame('22988880002', $this->c->get(CompanyRepository::class)->find($maps)['telefone_celular']);
        self::assertContains('instagram_parado', $this->column("SELECT codigo FROM signals WHERE company_id = {$maps}"));
        self::assertSame(2000, (int) $this->column("SELECT seguidores FROM social_profiles WHERE handle = 'ficticio_dois'")[0]);

        $queue = array_map('intval', array_column($this->c->get(DailyRepository::class)->queue(date('Y-m-d')), 'id'));
        self::assertContains($found, $queue, 'sem telefone, entra pela DM');
        self::assertSame([], $report['erros']);

        $actions = $this->c->get(LeadActions::class);
        $actions->markSent($found);
        self::assertSame(['instagram_dm'], $this->column('SELECT canal FROM outreach'));
        $actions->undo($found);
        self::assertSame([], $this->column('SELECT canal FROM outreach'));

        $actions->doNotContact($found);
        self::assertContains('dentista.achado', $this->column("SELECT valor FROM suppression WHERE tipo = 'instagram'"));
        self::assertNull($this->c->get(LeadImporter::class)->import(['nome' => 'x', 'instagram' => 'dentista.achado', 'fonte' => 'instagram']));
    }

    public function test_so_instagram_e_a_rotina_nao_repete_a_busca_na_mesma_semana(): void
    {
        $this->c->get(Campaigns::class)->save([
            'nome' => 'Dentistas', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ',
            'nota_minima' => 0, 'fontes' => ['instagram_busca'], 'instagram_so_cidade' => false, 'ativa' => true,
        ], $this->campaign);

        $this->forceRun();

        self::assertSame(['instagram'], $this->column('SELECT tipo FROM searches'));
        self::assertSame(['de.outra.cidade', 'dentista.achado'], $this->column('SELECT instagram FROM companies ORDER BY instagram'));
        self::assertSame(0, $this->c->get(\App\Services\CampaignRunner::class)->run($this->campaign));
    }

    /** @return array<string,mixed> */
    private function forceRun(): array
    {
        $forced = $this->c->get(ForcedRun::class);
        $forced->start($this->campaign, 'mcp', true, 10);
        for ($i = 0; $i < 25; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            $report = $forced->step(date('Y-m-d'));
            if ($report['fase'] === 'concluida') {
                return $report;
            }
        }
        self::fail('A rodada não terminou');
    }

    /** @return list<mixed> */
    private function column(string $sql): array
    {
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }
}
