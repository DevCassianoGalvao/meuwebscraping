<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Repositories\CompanyRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\SpendLedger;
use App\Services\CampaignRunner;
use App\Services\Campaigns;
use App\Services\ForcedRun;
use App\Services\SettingsCards;
use App\Services\ValidationException;
use App\Sources\BrasilApi;
use App\Sources\ContactSource;
use App\Sources\Web\PageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeApify;
use Tests\Support\FakeFetcher;

/**
 * TikTok, Biblioteca de Anúncios e CNPJ numa rodada, com a Apify e a BrasilAPI de mentira.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem usuários.
 */
final class OptionalSourcesTest extends TestCase
{
    private Container $c;
    private PDO $pdo;
    private FakeApify $api;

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
            'audit_log', 'signals', 'scores', 'pipeline', 'social_profiles', 'companies', 'suppression', 'campaigns'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->api = new FakeApify(json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/google-maps-simulado.json'), true));
        $this->api->status = 'SUCCEEDED';
        $this->api->byActor = [
            'clockworks~tiktok-scraper' => [
                ['authorMeta' => ['name' => 'lojinha.friburgo', 'nickName' => 'Lojinha Friburgo', 'signature' => 'Moda em Nova Friburgo · zap (22) 98888-1111',
                    'bioLink' => 'https://linktr.ee/lojinha', 'fans' => 5400, 'video' => 120, 'privateAccount' => false], 'hasTikTokShopProduct' => true, 'locationCreated' => 'BR'],
                ['authorMeta' => ['name' => 'lojinha.friburgo', 'nickName' => 'Lojinha Friburgo', 'signature' => 'Moda em Nova Friburgo', 'fans' => 5400], 'locationCreated' => 'BR'],
                ['authorMeta' => ['name' => 'gringo.shop', 'nickName' => 'Gringo', 'signature' => 'Nova Friburgo fan'], 'locationCreated' => 'US'],
            ],
            'apify~facebook-ads-scraper' => [
                ['pageId' => '111', 'pageName' => 'Clínica Fictícia Um', 'isActive' => true, 'snapshot' => ['pageProfileUri' => 'https://www.facebook.com/clinicaum/']],
                ['pageId' => '222', 'pageName' => 'Outra Marca Qualquer', 'isActive' => true],
            ],
            'gangary~new-brazilian-companies' => [
                ['cnpj' => '12345678000195', 'razao_social' => 'SORRISO NOVO ODONTOLOGIA LTDA', 'nome_fantasia' => 'SORRISO NOVO', 'cnae_formatado' => '8630-5/04',
                    'municipio' => 'NOVA FRIBURGO', 'uf' => 'RJ', 'porte' => 'MICRO EMPRESA', 'data_abertura' => date('Y-m-d', strtotime('-20 days')), 'tem_email' => true, 'tem_telefone' => true],
            ],
        ];
        $this->c->set(ApifyApi::class, fn () => $this->api);
        $this->c->set(PageFetcher::class, static fn () => new FakeFetcher());
        $this->c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));
        $this->c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget($c->get(ApifyApi::class), $c->get(SpendLedger::class), $c->get(SettingsCards::class)));
        $this->c->set(BrasilApi::class, static fn () => new BrasilApi(new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], (string) json_encode(['ddd_telefone_1' => '2299997777', 'email' => 'contato@sorrisonovo.com.br', 'logradouro' => 'Rua A', 'numero' => '10', 'bairro' => 'Centro'])),
        ])), 'http_errors' => false])));
    }

    public function test_campanha_com_tiktok_anuncios_e_cnpj(): void
    {
        $id = $this->c->get(Campaigns::class)->save(['nome' => 'Tudo', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ', 'nota_minima' => 0,
            'ativa' => true, 'fontes' => ['maps', 'tiktok', 'anuncios', 'cnpj'], 'cnae' => '8630']);
        $forced = $this->c->get(ForcedRun::class);
        $forced->start($id, 'template', true, 10);
        for ($i = 0; $i < 25; $i++) {
            $this->pdo->exec("UPDATE jobs SET executar_em = NOW() WHERE status = 'pendente'");
            if ($forced->step(date('Y-m-d'))['fase'] === 'concluida') {
                break;
            }
        }

        $types = $this->pdo->query('SELECT tipo FROM searches ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['maps', 'tiktok', 'anuncios', 'cnpj'], $types);
        $inputs = array_column($this->api->runs, 'input', 'actor');
        self::assertSame(['dentista Nova Friburgo'], $inputs['clockworks~tiktok-scraper']['searchQueries']);
        self::assertSame(['cnae' => '8630', 'ufs' => ['RJ'], 'municipio' => 'Nova Friburgo', 'dias' => 90, 'limit' => 10], $inputs['gangary~new-brazilian-companies']);
        self::assertStringContainsString('ads/library', $inputs['apify~facebook-ads-scraper']['startUrls'][0]['url']);

        // TikTok: um lead por autor brasileiro, vendedor sem site próprio.
        $tiktok = $this->pdo->query("SELECT * FROM companies WHERE fonte = 'tiktok'")->fetchAll();
        self::assertCount(1, $tiktok);
        self::assertSame(['lojinha.friburgo', '22988881111'], [$tiktok[0]['tiktok'], $tiktok[0]['telefone_celular']]);
        self::assertContains('vendedor_tiktok_sem_site', $this->codes((int) $tiktok[0]['id']));

        // Anúncios: marca o lead do Maps com o mesmo nome (soma em Capacidade).
        $maps = (int) $this->pdo->query("SELECT id FROM companies WHERE place_id = 'ChIJsimulado0001'")->fetchColumn();
        self::assertArrayHasKey('meta_ads', $this->c->get(CompanyRepository::class)->socialProfiles($maps));

        // CNPJ: empresa nova com contato da BrasilAPI.
        $cnpj = $this->pdo->query("SELECT * FROM companies WHERE fonte = 'cnpj'")->fetch();
        self::assertSame(['Sorriso Novo', 'ME', '2299997777', 'contato@sorrisonovo.com.br'],
            [$cnpj['nome'], $cnpj['porte'], $cnpj['telefone_normalizado'], $cnpj['email']]);
        self::assertContains('empresa_nova', $this->codes((int) $cnpj['id']));

        // A rotina não repete as fontes opcionais antes do intervalo.
        $this->pdo->exec("UPDATE searches SET status = 'pronto'");
        $plan = $this->c->get(CampaignRunner::class)->plan($this->c->get(\App\Repositories\CampaignRepository::class)->find($id));
        self::assertSame([], $plan['extras']);
    }

    public function test_cnpj_exige_cnae_e_opcionais_ficam_desligados_por_padrao(): void
    {
        $id = $this->c->get(Campaigns::class)->save(['nome' => 'Padrão', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ']);
        $campaign = $this->c->get(\App\Repositories\CampaignRepository::class)->find($id);
        self::assertSame(CampaignRunner::DEFAULT_SOURCES, CampaignRunner::sources($campaign));

        $this->expectException(ValidationException::class);
        $this->c->get(Campaigns::class)->save(['nome' => 'Sem CNAE', 'termos' => 'dentista', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ', 'fontes' => ['cnpj']]);
    }

    /** @return list<string> */
    private function codes(int $id): array
    {
        return $this->pdo->query("SELECT codigo FROM signals WHERE company_id = {$id}")->fetchAll(PDO::FETCH_COLUMN);
    }
}
