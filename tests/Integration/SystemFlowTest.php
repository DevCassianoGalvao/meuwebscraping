<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Repositories\CompanyRepository;
use App\Repositories\ReportRepository;
use App\Services\LeadImporter;
use App\Services\Retention;
use App\Services\ScoreSettings;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\ValidationException;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * LGPD, score editável e tarefas com erro no MySQL de verdade.
 * APAGA dados: só roda com MWS_INTEGRACAO=1 num banco sem usuários.
 */
final class SystemFlowTest extends TestCase
{
    private Container $c;
    private PDO $pdo;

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
        foreach (['daily_queue', 'strategies', 'outreach', 'lead_events', 'jobs', 'raw_payloads', 'settings', 'signals', 'scores', 'pipeline',
            'social_profiles', 'companies', 'suppression', 'audit_log'] as $table) {
            $this->pdo->exec("TRUNCATE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function test_lgpd_apaga_bruto_antigo_e_anonimiza_quem_nunca_respondeu(): void
    {
        $importer = $this->c->get(LeadImporter::class);
        $old = (int) $importer->import(['nome' => 'Antiga', 'place_id' => 'a', 'email' => 'a@antiga.com.br', 'telefone_normalizado' => '2299990000', 'fonte' => 'google_maps']);
        $answered = (int) $importer->import(['nome' => 'Respondeu', 'place_id' => 'b', 'fonte' => 'google_maps']);
        $recent = (int) $importer->import(['nome' => 'Recente', 'place_id' => 'c', 'fonte' => 'google_maps']);
        $this->pdo->exec("UPDATE companies SET created_at = NOW() - INTERVAL 13 MONTH WHERE id IN ({$old}, {$answered})");
        $this->pdo->exec("UPDATE pipeline SET etapa = 'respondeu' WHERE company_id = {$answered}");
        $companies = $this->c->get(CompanyRepository::class);
        $companies->addPayload($recent, 'site', ['x' => 1]);
        $companies->addPayload($recent, 'site', ['x' => 2]);
        $this->pdo->exec("UPDATE raw_payloads SET created_at = NOW() - INTERVAL 100 DAY WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM raw_payloads) t)");
        $this->pdo->exec("INSERT INTO suppression (tipo, valor, motivo) VALUES ('email', 'a@antiga.com.br', 'pediu')");

        $retention = $this->c->get(Retention::class);
        self::assertSame([1, 1], $retention->run());

        $row = $companies->find($old);
        self::assertSame(['Lead anonimizado', null, null], [$row['nome'], $row['email'], $row['telefone_normalizado']]);
        self::assertNotNull($row['anonimizado_em']);
        self::assertSame('Respondeu', $companies->find($answered)['nome']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM suppression')->fetchColumn(), 'a supressão nunca é apagada');
        self::assertNotNull($retention->daily(date('Y-m-d')) ?? 'nada');
        self::assertNull($retention->daily(date('Y-m-d')), 'uma vez por dia');
    }

    public function test_score_editavel_recalcula_e_valida(): void
    {
        $importer = $this->c->get(LeadImporter::class);
        $importer->import(['nome' => 'Um', 'place_id' => 'a', 'fonte' => 'google_maps']);
        $importer->import(['nome' => 'Dois', 'place_id' => 'b', 'fonte' => 'google_maps']);
        $this->pdo->exec('DELETE FROM jobs');
        $score = $this->c->get(ScoreSettings::class);
        $state = $score->state();
        $state['pesos']['sem_site'] = 35;
        $state['limiares']['faixa_a'] = 75;

        self::assertSame(2, $score->save($state['pesos'], $state['limiares']));
        self::assertSame(0, $score->recalculate(), 'não duplica jobs pendentes');
        self::assertSame(35, $this->c->get(Settings::class)->getJson('score.pesos')['sem_site']);
        $rules = (require dirname(__DIR__, 2) . '/app/bootstrap.php')->get('diagnosis.rules');
        self::assertSame(75, $rules['limiares']['faixa_a']);

        $state['limiares']['faixa_b'] = 80;
        $this->expectException(ValidationException::class);
        $score->save($state['pesos'], $state['limiares']);
    }

    public function test_repetir_tarefa_com_erro_e_remover_chave(): void
    {
        $this->pdo->exec("INSERT INTO jobs (tipo, payload_json, status, tentativas, max_tentativas, ultimo_erro, executar_em) VALUES ('diagnose', '{}', 'falhou', 3, 3, 'falhou', NOW())");
        $reports = $this->c->get(ReportRepository::class);
        self::assertCount(1, $reports->failedJobs());
        $reports->retryJob((int) $this->pdo->query('SELECT id FROM jobs')->fetchColumn());
        self::assertSame('pendente', $this->pdo->query('SELECT status FROM jobs')->fetchColumn());

        $cards = $this->c->get(SettingsCards::class);
        $cards->save('coleta', ['apify_token' => 'apify_api_segredo123']);
        self::assertSame('apify_api_segredo123', $cards->value('coleta', 'apify_token'));
        $cards->removeSecret('coleta', 'apify_token');
        self::assertSame('', (string) $cards->value('coleta', 'apify_token'));
        $this->expectException(ValidationException::class);
        $cards->removeSecret('coleta', 'teto_usd');
    }
}
